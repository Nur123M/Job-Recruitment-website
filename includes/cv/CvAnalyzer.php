<?php
require_once __DIR__ . '/PdfTextExtractor.php';
require_once __DIR__ . '/DocxTextExtractor.php';
require_once __DIR__ . '/SkillExtractor.php';

class CvAnalyzer
{
    public function analyze(int $cvId): array
    {
        $pdo = db();

        // Load CV
        $stmt = $pdo->prepare("SELECT * FROM cvs WHERE cv_id = :cv LIMIT 1");
        $stmt->execute([':cv' => $cvId]);
        $cv = $stmt->fetch();
        if (!$cv) {
            return ['success' => false, 'error' => 'CV not found'];
        }

        $filePath = CV_UPLOAD_PATH . DIRECTORY_SEPARATOR . $cv['cv_stored_name'];
        if (!is_file($filePath)) {
            $this->markFailed($cvId, 'CV file missing on server');
            return ['success' => false, 'error' => 'CV file missing on server'];
        }

        // 1. Extract text
        $textResult = $cv['cv_file_type'] === 'pdf'
            ? (new PdfTextExtractor())->extract($filePath)
            : (new DocxTextExtractor())->extract($filePath);

        if (!$textResult['extractable'] || trim($textResult['text']) === '') {
            $this->markFailed($cvId, $textResult['error'] ?? 'Could not extract text');
            $this->invalidateRecommendations((int) $cv['seeker_id']);
            return ['success' => false, 'error' => $textResult['error'] ?? 'Could not extract text'];
        }

        $rawText = $textResult['text'];

        // 2. Extract skills
        $skills = []; // skill_id => confidence
        try {
            $skills = (new SkillExtractor($pdo))->extract($rawText);
        } catch (Throwable $e) {
            error_log('Skill extraction error: ' . $e->getMessage());
        }

        // 3. Heuristics: education, experience, certifications
        $education    = $this->extractEducation($rawText);
        $experience   = $this->extractExperience($rawText);
        $certifications = $this->extractCertifications($rawText);

        // 4. Persist in a transaction
        try {
            $pdo->beginTransaction();

            // Upsert cv_extracted_text
            $pdo->prepare("
                INSERT INTO cv_extracted_text
                    (cv_id, extracted_text, extracted_skills, extracted_education, extracted_experience,
                     extracted_certs, extraction_status, extraction_error, extracted_at)
                VALUES
                    (:cv, :txt, :sk, :ed, :ex, :ce, 'success', NULL, NOW())
                ON DUPLICATE KEY UPDATE
                    extracted_text = VALUES(extracted_text),
                    extracted_skills = VALUES(extracted_skills),
                    extracted_education = VALUES(extracted_education),
                    extracted_experience = VALUES(extracted_experience),
                    extracted_certs = VALUES(extracted_certs),
                    extraction_status = 'success',
                    extraction_error = NULL,
                    extracted_at = NOW()
            ")->execute([
                ':cv' => $cvId,
                ':txt' => $rawText,
                ':sk' => json_encode($skills),
                ':ed' => json_encode($education),
                ':ex' => json_encode($experience),
                ':ce' => json_encode($certifications),
            ]);

            // Replace cv_skills
            $pdo->prepare("DELETE FROM cv_skills WHERE cv_id = :cv")->execute([':cv' => $cvId]);
            if ($skills) {
                $ins = $pdo->prepare("INSERT INTO cv_skills (cv_id, skill_id, confidence) VALUES (:cv, :s, :cf)");
                foreach ($skills as $sid => $conf) {
                    $ins->execute([':cv' => $cvId, ':s' => $sid, ':cf' => $conf]);
                }
            }

            // Invalidate recommendations (Phase 6 will regenerate)
            $this->invalidateRecommendations((int) $cv['seeker_id'], $pdo);

            $pdo->commit();

            return [
                'success'        => true,
                'text_length'    => strlen($rawText),
                'skill_count'    => count($skills),
                'skills'         => $skills,
                'education'      => $education,
                'experience'     => $experience,
                'certifications' => $certifications,
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('CV persist failed: ' . $e->getMessage());
            $this->markFailed($cvId, 'Could not save analysis results');
            return ['success' => false, 'error' => 'Could not save analysis results'];
        }
    }

    /* ---------- failure helpers ---------- */

    private function markFailed(int $cvId, string $error): void
    {
        try {
            db()->prepare("
                INSERT INTO cv_extracted_text (cv_id, extraction_status, extraction_error, extracted_at)
                VALUES (:cv, 'failed', :err, NOW())
                ON DUPLICATE KEY UPDATE
                    extraction_status = 'failed',
                    extraction_error = VALUES(extraction_error),
                    extracted_at = NOW()
            ")->execute([':cv' => $cvId, ':err' => mb_substr($error, 0, 250)]);
        } catch (Throwable $e) { /* ignore */ }
    }

    private function invalidateRecommendations(int $seekerId, ?PDO $pdo = null): void
    {
        try {
            ($pdo ?? db())->prepare("DELETE FROM job_recommendations WHERE seeker_id = :s")
                ->execute([':s' => $seekerId]);
        } catch (Throwable $e) { /* ignore */ }
    }

    /* ---------- heuristic extractors ---------- */

    private function extractEducation(string $text): array
    {
        $levels = [
            'PhD'         => '/\b(ph\.?\s?d|doctor(ate)?)\b/i',
            'Master'      => '/\b(master|m\.?sc|m\.?a\.?|mba|msc)\b/i',
            'Bachelor'    => '/\b(bachelor|b\.?sc|b\.?a\.?|b\.?eng|ba|bsc)\b/i',
            'Diploma'     => '/\b(diploma|hnd)\b/i',
            'High School' => '/\b(high\s+school|kcse|secondary|a[- ]level|o[- ]level)\b/i',
        ];

        $found = [];
        foreach ($levels as $label => $pattern) {
            if (preg_match($pattern, $text)) {
                $found[] = $label;
            }
        }

        // Find institutions (a line containing a common institution keyword)
        $institutions = [];
        $institutionPatterns = [
            '/\b(university|college|institute|polytechnic|school)\b/i',
        ];
        foreach (preg_split('/\n+/', $text) as $line) {
            foreach ($institutionPatterns as $p) {
                if (preg_match($p, $line)) {
                    $clean = trim(preg_replace('/\s+/', ' ', $line));
                    if (strlen($clean) > 3 && strlen($clean) < 160) $institutions[] = $clean;
                    break;
                }
            }
        }
        $institutions = array_values(array_unique($institutions));

        return [
            'levels'       => $found,
            'institutions' => array_slice($institutions, 0, 5),
        ];
    }

    private function extractExperience(string $text): array
    {
        // Look for year ranges like "2019 - 2022" or "Jan 2019 – Present"
        $ranges = [];
        if (preg_match_all('/\b((?:19|20)\d{2})\s*[-–—to]+\s*((?:19|20)\d{2}|present|current|now)\b/i', $text, $m, PREG_SET_ORDER)) {
            foreach ($m as $match) {
                $start = (int) $match[1];
                $endRaw = strtolower($match[2]);
                $end = in_array($endRaw, ['present','current','now'], true) ? (int) date('Y') : (int) $endRaw;
                if ($end >= $start && $end <= (int) date('Y') + 1) {
                    $ranges[] = [$start, $end];
                }
            }
        }

        // Estimate total years: merge overlapping ranges
        usort($ranges, fn($a, $b) => $a[0] <=> $b[0]);
        $merged = [];
        foreach ($ranges as $r) {
            if (empty($merged) || $r[0] > $merged[count($merged) - 1][1] + 1) {
                $merged[] = $r;
            } else {
                $merged[count($merged) - 1][1] = max($merged[count($merged) - 1][1], $r[1]);
            }
        }
        $years = 0;
        foreach ($merged as $r) $years += ($r[1] - $r[0]);

        // Job-title-ish lines (lines containing common role keywords)
        $jobTitles = [];
        $titleKeywords = '/\b(developer|engineer|manager|analyst|designer|officer|assistant|specialist|coordinator|director|consultant|intern|technician|administrator)\b/i';
        foreach (preg_split('/\n+/', $text) as $line) {
            $clean = trim(preg_replace('/\s+/', ' ', $line));
            if (strlen($clean) >= 4 && strlen($clean) <= 90 && preg_match($titleKeywords, $clean)) {
                $jobTitles[] = $clean;
            }
        }
        $jobTitles = array_values(array_unique($jobTitles));

        return [
            'estimated_years' => $years,
            'ranges'          => array_slice($ranges, 0, 8),
            'job_titles'      => array_slice($jobTitles, 0, 8),
        ];
    }

    private function extractCertifications(string $text): array
    {
        $certKeywords = [
            'AWS', 'Azure', 'Google Cloud', 'GCP', 'CCNA', 'CCNP', 'CISSP', 'CompTIA',
            'PMP', 'PRINCE2', 'Scrum', 'Certified', 'Certificate', 'CISA', 'CISM',
            'ITIL', 'Oracle Certified', 'Microsoft Certified', 'MCSA', 'MCSE', 'LPIC', 'RHCSA',
        ];
        $found = [];
        foreach ($certKeywords as $kw) {
            if (preg_match('/\b' . preg_quote($kw, '/') . '\b/i', $text)) {
                $found[] = $kw;
            }
        }
        return array_values(array_unique($found));
    }
}