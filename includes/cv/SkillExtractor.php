<?php
/**
 * Extracts skills from CV text using the skills + skill_aliases taxonomy.
 */
class SkillExtractor
{
    private array $aliases = []; // alias_lower => ['skill_id' => int, 'len' => int]

    public function __construct(?PDO $pdo = null)
    {
        $pdo = $pdo ?? db();
        $rows = $pdo->query("
            SELECT s.skill_id, s.skill_name AS alias FROM skills s WHERE s.is_active = 1
            UNION ALL
            SELECT s.skill_id, a.alias_text AS alias FROM skill_aliases a
            JOIN skills s ON s.skill_id = a.skill_id WHERE s.is_active = 1
        ")->fetchAll();

        foreach ($rows as $r) {
            $key = mb_strtolower(trim($r['alias']));
            if ($key === '') continue;
            // Keep the longest alias per skill (e.g. "Software Development" beats "Development")
            if (!isset($this->aliases[$key]) || strlen($key) > $this->aliases[$key]['len']) {
                $this->aliases[$key] = [
                    'skill_id' => (int) $r['skill_id'],
                    'len'      => strlen($key),
                ];
            }
        }
    }

    /**
     * @return array<int,float> skill_id => confidence (0.5–1.0)
     */
    public function extract(string $text): array
    {
        $found = [];
        if ($text === '') return $found;

        $haystack = mb_strtolower($text);

        foreach ($this->aliases as $alias => $meta) {
            $pattern = $this->buildPattern($alias);
            if ($pattern === null) continue;

            // preg_match_all count gives us a rough signal (mention frequency)
            $count = @preg_match_all($pattern, $haystack);
            if ($count === false || $count === 0) continue;

            // Confidence: 1.0 for 2+ mentions, 0.85 for 1 mention; long aliases slightly boosted
            $confidence = $count >= 2 ? 1.0 : 0.85;
            if ($meta['len'] >= 8) $confidence = min(1.0, $confidence + 0.05);

            $sid = $meta['skill_id'];
            if (!isset($found[$sid]) || $found[$sid] < $confidence) {
                $found[$sid] = round($confidence, 2);
            }
        }

        return $found;
    }

    private function buildPattern(string $alias): ?string
    {
        $quoted = preg_quote($alias, '/');
        // If alias has non-word characters (C++, Node.js, etc.), don't require full word boundary on those ends
        $left  = preg_match('/^[a-z0-9]/i', $alias) ? '(?<![A-Za-z0-9])' : '';
        $right = preg_match('/[a-z0-9]$/i', $alias)  ? '(?![A-Za-z0-9])'  : '';
        return '/' . $left . $quoted . $right . '/i';
    }
}