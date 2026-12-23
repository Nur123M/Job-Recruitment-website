<?php
/**
 * Transparent match scoring engine.
 *
 * Component weights (percent, sum = 100):
 *   skills        40
 *   keywords      25
 *   education     15
 *   experience    15
 *   certifications 5
 *
 * Each component returns a 0..1 ratio; weighted sum -> 0..100 match_score.
 * Breakdown is stored as JSON so the UI can show "Skills 38/40 · ..." etc.
 */
class MatchEngine
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? db();
    }

    /**
     * Score a single (seeker, job) pair. Returns:
     *   [
     *     'score' => float (0..100),
     *     'breakdown' => [
     *        'skills' => ['earned'=>x, 'weight'=>40, 'ratio'=>r, 'detail'=>'3 of 6 skills'],
     *        ... etc
     *     ]
     *   ]
     */
    public function score(int $seekerId, int $jobId): array
    {
        $job = $this->loadJob($jobId);
        if (!$job) {
            return ['score' => 0.0, 'breakdown' => []];
        }

        $cv = $this->activeCvFor($seekerId);
        $seeker = $this->loadSeeker($seekerId);

        // Component ratios (0..1)
        $skillsRatio = $this->skillsRatio($cv, $jobId);
        $keywordsRatio = $this->keywordsRatio($cv, $job);
        $educationRatio = $this->educationRatio($seeker, $job);
        $experienceRatio = $this->experienceRatio($cv, $seeker, $job);
        $certsRatio = $this->certsRatio($cv);

                $w = match_weights();
        $total =
            $skillsRatio     * $w['skills'] +
            $keywordsRatio   * $w['keywords'] +
            $educationRatio  * $w['education'] +
            $experienceRatio * $w['experience'] +
            $certsRatio      * $w['certifications'];

        $breakdown = [
            'skills' => [
                'earned' => round($skillsRatio * $w['skills'], 1),
                'weight' => $w['skills'],
                'ratio'  => round($skillsRatio, 3),
                'detail' => $this->skillsDetail($cv, $jobId),
            ],
            'keywords' => [
                'earned' => round($keywordsRatio * $w['keywords'], 1),
                'weight' => $w['keywords'],
                'ratio'  => round($keywordsRatio, 3),
                'detail' => 'Token overlap with description',
            ],
            'education' => [
                'earned' => round($educationRatio * $w['education'], 1),
                'weight' => $w['education'],
                'ratio'  => round($educationRatio, 3),
                'detail' => $this->educationDetail($seeker, $job),
            ],
            'experience' => [
                'earned' => round($experienceRatio * $w['experience'], 1),
                'weight' => $w['experience'],
                'ratio'  => round($experienceRatio, 3),
                'detail' => $this->experienceDetail($cv, $seeker, $job),
            ],
            'certifications' => [
                'earned' => round($certsRatio * $w['certifications'], 1),
                'weight' => $w['certifications'],
                'ratio'  => round($certsRatio, 3),
                'detail' => $this->certsDetail($cv),
            ],
        ];

        return [
            'score'     => round($total, 2),
            'breakdown' => $breakdown,
        ];
    }

    /* ---------- component calculations ---------- */

    /**
     * Skills: weighted Jaccard-ish overlap between CV skills and job skills.
     * Job skills have weights (default 1.0); CV skills have confidence (0.5–1.0).
     * ratio = sum(matched weight * cv_confidence) / sum(job weights)
     */
    private function skillsRatio(?array $cv, int $jobId): float
    {
        if (!$cv) return 0.0;

        $stmt = $this->pdo->prepare("
            SELECT js.skill_id, js.weight, cs.confidence
            FROM job_skills js
            LEFT JOIN cv_skills cs ON cs.skill_id = js.skill_id AND cs.cv_id = :cv
            WHERE js.job_id = :job
        ");
        $stmt->execute([':cv' => (int) $cv['cv_id'], ':job' => $jobId]);
        $rows = $stmt->fetchAll();

        if (!$rows) return 0.0;
        $totalWeight = 0.0;
        $matchedWeight = 0.0;
        foreach ($rows as $r) {
            $w = (float) $r['weight'];
            $totalWeight += $w;
            if ($r['confidence'] !== null) {
                $matchedWeight += $w * (float) $r['confidence'];
            }
        }
        if ($totalWeight <= 0) return 0.0;
        return min(1.0, $matchedWeight / $totalWeight);
    }

    private function skillsDetail(?array $cv, int $jobId): string
    {
        if (!$cv) return 'No active CV';
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) AS total,
                   SUM(CASE WHEN cs.confidence IS NOT NULL THEN 1 ELSE 0 END) AS matched
            FROM job_skills js
            LEFT JOIN cv_skills cs ON cs.skill_id = js.skill_id AND cs.cv_id = :cv
            WHERE js.job_id = :job
        ");
        $stmt->execute([':cv' => (int) $cv['cv_id'], ':job' => $jobId]);
        $r = $stmt->fetch();
        if (!$r || (int) $r['total'] === 0) return 'Job has no tagged skills';
        return ((int) $r['matched']) . ' of ' . ((int) $r['total']) . ' job skills matched';
    }

    /**
     * Keywords: token overlap between CV text and job title + description + requirements.
     * Stopword-filtered, case-insensitive, min token length 3.
     * ratio = |intersection| / |job tokens| (capped at 1.0)
     */
    private function keywordsRatio(?array $cv, array $job): float
    {
        if (!$cv) return 0.0;

        $stmt = $this->pdo->prepare("SELECT extracted_text FROM cv_extracted_text WHERE cv_id = :cv LIMIT 1");
        $stmt->execute([':cv' => (int) $cv['cv_id']]);
        $row = $stmt->fetch();
        $cvText = (string) ($row['extracted_text'] ?? '');

        $jobText = trim(
            ($job['job_title'] ?? '') . ' ' .
            ($job['job_description'] ?? '') . ' ' .
            ($job['job_requirements'] ?? '')
        );

        $cvTokens  = $this->tokenize($cvText);
        $jobTokens = $this->tokenize($jobText);

        if (empty($jobTokens)) return 0.0;
        $intersection = array_intersect(array_unique($jobTokens), array_unique($cvTokens));
        return min(1.0, count($intersection) / count(array_unique($jobTokens)));
    }

    /**
     * Education: map detected education levels from CV vs seeker profile education_level.
     * Seeker's own declared education_level is authoritative when set; CV-derived levels boost it.
     * Entry-level jobs accept none; senior roles expect at least a bachelor.
     */
    private function educationRatio(?array $seeker, array $job): float
    {
        $levelOrder = ['none' => 0, 'high_school' => 1, 'diploma' => 2, 'bachelor' => 3, 'master' => 4, 'phd' => 5];
        $seekerLevel = $levelOrder[$seeker['education_level'] ?? 'none'] ?? 0;

        // If we extracted education from CV, take max
        if (!empty($seeker['_cv_edu_levels'])) {
            foreach ($seeker['_cv_edu_levels'] as $lbl) {
                $map = ['High School' => 1, 'Diploma' => 2, 'Bachelor' => 3, 'Master' => 4, 'PhD' => 5];
                if (isset($map[$lbl])) $seekerLevel = max($seekerLevel, $map[$lbl]);
            }
        }

        // Expected level by job.experience_level
        $expected = ['entry' => 0, 'mid' => 2, 'senior' => 3, 'lead' => 4][$job['experience_level'] ?? 'entry'] ?? 0;

        if ($expected <= 0) return 1.0; // any education fine for entry
        if ($seekerLevel >= $expected) return 1.0;
        // Partial credit for one step below
        if ($seekerLevel === $expected - 1) return 0.5;
        return 0.0;
    }

    private function educationDetail(?array $seeker, array $job): string
    {
        $seekerLbl = $seeker['education_level'] ?? 'none';
        $expected = ['entry' => 'any', 'mid' => 'diploma+', 'senior' => 'bachelor+', 'lead' => 'master+'][$job['experience_level'] ?? 'entry'] ?? 'any';
        return 'CV: ' . $seekerLbl . ' · expected: ' . $expected;
    }

    /**
     * Experience: compare CV-estimated years (from extracted JSON) with job.experience_level expectation.
     * entry=0-1, mid=2-4, senior=5-7, lead=8+
     */
    private function experienceRatio(?array $cv, ?array $seeker, array $job): float
    {
        // Prefer CV-estimated years if available; fall back to seeker's declared years
        $years = null;
        if ($cv) {
            $stmt = $this->pdo->prepare("SELECT extracted_experience FROM cv_extracted_text WHERE cv_id = :cv LIMIT 1");
            $stmt->execute([':cv' => (int) $cv['cv_id']]);
            $row = $stmt->fetch();
            if ($row && !empty($row['extracted_experience'])) {
                $exp = json_decode($row['extracted_experience'], true);
                if (is_array($exp) && isset($exp['estimated_years'])) {
                    $years = (int) $exp['estimated_years'];
                }
            }
        }
        if ($years === null) {
            $years = (int) ($seeker['years_experience'] ?? 0);
        }

        $expectedMin = ['entry' => 0, 'mid' => 2, 'senior' => 5, 'lead' => 8][$job['experience_level'] ?? 'entry'] ?? 0;
        $expectedMax = ['entry' => 1, 'mid' => 4, 'senior' => 7, 'lead' => 20][$job['experience_level'] ?? 'entry'] ?? 20;

        if ($expectedMin === 0) {
            // Entry-level: any years is fine, but very high over-qualification gets slight penalty
            if ($years <= $expectedMax) return 1.0;
            return 0.75;
        }
        if ($years < $expectedMin) {
            // Under-qualified: partial credit scaled by how close
            return max(0.0, $years / $expectedMin);
        }
        if ($years > $expectedMax + 5) {
            // Significantly over-qualified
            return 0.7;
        }
        return 1.0;
    }

    private function experienceDetail(?array $cv, ?array $seeker, array $job): string
    {
        $years = null;
        if ($cv) {
            $stmt = $this->pdo->prepare("SELECT extracted_experience FROM cv_extracted_text WHERE cv_id = :cv LIMIT 1");
            $stmt->execute([':cv' => (int) $cv['cv_id']]);
            $row = $stmt->fetch();
            if ($row && !empty($row['extracted_experience'])) {
                $exp = json_decode($row['extracted_experience'], true);
                if (is_array($exp) && isset($exp['estimated_years'])) $years = (int) $exp['estimated_years'];
            }
        }
        if ($years === null) $years = (int) ($seeker['years_experience'] ?? 0);
        $expected = ['entry' => '0-1 yrs', 'mid' => '2-4 yrs', 'senior' => '5-7 yrs', 'lead' => '8+ yrs'][$job['experience_level'] ?? 'entry'] ?? '0-1 yrs';
        return $years . ' yrs (from CV/profile) vs ' . $expected;
    }

    /**
     * Certifications: any detected certs in CV gives full credit; multiple certs still capped at 1.0.
     */
    private function certsRatio(?array $cv): float
    {
        if (!$cv) return 0.0;
        $stmt = $this->pdo->prepare("SELECT extracted_certs FROM cv_extracted_text WHERE cv_id = :cv LIMIT 1");
        $stmt->execute([':cv' => (int) $cv['cv_id']]);
        $row = $stmt->fetch();
        if (!$row || empty($row['extracted_certs'])) return 0.0;
        $certs = json_decode($row['extracted_certs'], true);
        if (!is_array($certs) || empty($certs)) return 0.0;
        // 1 cert = 0.8, 2+ = 1.0
        return count($certs) >= 2 ? 1.0 : 0.8;
    }

    private function certsDetail(?array $cv): string
    {
        if (!$cv) return 'No CV';
        $stmt = $this->pdo->prepare("SELECT extracted_certs FROM cv_extracted_text WHERE cv_id = :cv LIMIT 1");
        $stmt->execute([':cv' => (int) $cv['cv_id']]);
        $row = $stmt->fetch();
        if (!$row || empty($row['extracted_certs'])) return 'None detected';
        $certs = json_decode($row['extracted_certs'], true);
        return count($certs) . ' certificate(s) detected';
    }

    /* ---------- data loaders ---------- */

    private function loadJob(int $jobId): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM jobs WHERE job_id = :j LIMIT 1");
        $stmt->execute([':j' => $jobId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    private function loadSeeker(int $seekerId): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM job_seekers WHERE seeker_id = :s LIMIT 1");
        $stmt->execute([':s' => $seekerId]);
        $row = $stmt->fetch();
        return $row ?: [];
    }

    private function activeCvFor(int $seekerId): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM cvs WHERE seeker_id = :s AND is_active = 1 ORDER BY uploaded_at DESC LIMIT 1");
        $stmt->execute([':s' => $seekerId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    private function tokenize(string $text): array
    {
        if ($text === '') return [];
        $text = mb_strtolower($text);
        // Keep alphanumeric tokens; split on non-word
        $parts = preg_split('/[^a-z0-9+#]+/i', $text);
        if ($parts === false) return [];

        static $stop = [
            'the','and','for','with','you','your','our','are','will','have','has','this','that',
            'from','they','their','them','what','when','where','which','who','why','how','all',
            'any','can','could','should','would','may','might','must','shall','into','onto','over',
            'under','about','above','below','between','among','through','during','before','after',
            'also','such','than','then','there','here','more','most','less','least','very','much',
            'many','some','other','others','each','every','either','neither','both','few','own',
            'same','different','new','old','good','bad','great','well','just','only','not','but',
            'job','role','work','company','position','candidate','applicant','apply','application',
            'experience','experienced','years','year','skills','skill','ability','able','need',
            'needs','required','requirement','requirements','including','include','includes',
            'responsibility','responsibilities','duties','duty','please','submit','submission',
        ];

        $out = [];
        foreach ($parts as $p) {
            $p = trim($p);
            if (strlen($p) < 3) continue;
            if (in_array($p, $stop, true)) continue;
            $out[] = $p;
        }
        return $out;
    }
}