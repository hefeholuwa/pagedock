<?php

class Templates {
    private static ?array $cachedIndex = null;

    /**
     * Get all curated templates
     */
    public static function getAll(): array {
        return self::getIndex();
    }

    /**
     * Get template by slug with full HTML content
     */
    public static function get(string $slug): ?array {
        $all = self::getIndex();
        if (!isset($all[$slug])) {
            return null;
        }

        $template = $all[$slug];
        $filePath = DATA_DIR . '/templates/' . ($template['file'] ?? ($slug . '.html'));

        if (file_exists($filePath)) {
            $template['html'] = file_get_contents($filePath);
        } else {
            $template['html'] = '<h1>' . htmlspecialchars($template['title']) . '</h1>';
        }

        return $template;
    }

    /**
     * Get list of unique categories
     */
    public static function getCategories(): array {
        $categories = [];
        foreach (self::getIndex() as $template) {
            $cat = $template['category'];
            if (!in_array($cat, $categories)) {
                $categories[] = $cat;
            }
        }
        sort($categories);
        return $categories;
    }

    /**
     * Get category => count map sorted alphabetically
     */
    public static function getCategoryCounts(): array {
        $counts = [];
        foreach (self::getIndex() as $template) {
            $cat = $template['category'] ?? 'Other';
            $counts[$cat] = ($counts[$cat] ?? 0) + 1;
        }
        ksort($counts);
        return $counts;
    }

    /**
     * Extract lightweight design metadata (colors, fonts, sections, forms) from template HTML
     */
    public static function extractMetadata(array $template): array {
        $html = $template['html'] ?? '';

        // Colors: extract top distinct 6-char hex colors
        $colors = [];
        if (preg_match_all('/#([0-9a-fA-F]{6})\b/', $html, $m)) {
            $freq = array_count_values(array_map('strtolower', $m[1]));
            arsort($freq);
            foreach (array_keys($freq) as $hex) {
                $colors[] = '#' . $hex;
                if (count($colors) >= 6) break;
            }
        }

        // Fonts: extract Google Fonts families or CSS font-family declarations
        $fonts = [];
        if (preg_match_all('/fonts\.googleapis\.com\/css2?\?[^"\']*family=([^"\'&>]+)/i', $html, $fm)) {
            foreach ($fm[1] as $raw) {
                $name = urldecode(explode(':', $raw)[0]);
                $name = str_replace('+', ' ', trim($name));
                if ($name !== '' && !in_array($name, $fonts, true)) {
                    $fonts[] = $name;
                }
            }
        }
        if (empty($fonts) && preg_match_all('/font-family\s*:\s*[\'"]([A-Za-z0-9\s\-]+)[\'"]/i', $html, $fm2)) {
            foreach ($fm2[1] as $name) {
                $name = trim($name);
                if (!in_array(strtolower($name), ['sans-serif', 'serif', 'monospace', 'system-ui', 'inherit'], true) && !in_array($name, $fonts, true)) {
                    $fonts[] = $name;
                    if (count($fonts) >= 3) break;
                }
            }
        }

        $sections = preg_match_all('/<(?:section|header|footer|main|article)\b/i', $html);
        $forms = preg_match_all('/<form\b/i', $html);

        return [
            'colors' => $colors,
            'fonts' => array_slice($fonts, 0, 4),
            'sections' => max(1, (int)$sections),
            'forms' => (int)$forms,
            'size_kb' => max(1, (int)round(strlen($html) / 1024)),
        ];
    }

    /**
     * Get related templates in the same category (with fallback)
     */
    public static function getRelated(string $slug, int $limit = 3): array {
        $all = self::getIndex();
        $current = $all[$slug] ?? null;
        $cat = $current['category'] ?? '';
        $sameCat = [];
        $others = [];

        foreach ($all as $s => $t) {
            if ($s === $slug) continue;
            if ($cat !== '' && ($t['category'] ?? '') === $cat) {
                $sameCat[] = $t;
            } else {
                $others[] = $t;
            }
        }

        return array_slice(array_merge($sameCat, $others), 0, $limit);
    }

    /**
     * Load index from data/templates_index.json
     */
    private static function getIndex(): array {
        if (self::$cachedIndex !== null) {
            return self::$cachedIndex;
        }

        $indexPath = DATA_DIR . '/templates_index.json';
        if (file_exists($indexPath)) {
            $json = file_get_contents($indexPath);
            self::$cachedIndex = json_decode($json, true) ?: [];
        } else {
            self::$cachedIndex = [];
        }

        return self::$cachedIndex;
    }
}
