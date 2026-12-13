<?php
// Entity definitions + validation for the content manager (single source of truth
// for both the form UI in content.php and the writes in content_actions.php).

if (!class_exists('UserError')) {
    // Exception whose message is safe to show to the admin user.
    class UserError extends Exception {}
}

function content_entities(): array {
    return [
        'portfolio' => [
            'table' => 'Portfolio_Company', 'pk' => 'portfolio_id', 'label' => 'Portfolio', 'singular' => 'company',
            'slug_from' => 'name', 'order' => 'sort_order, name',
            'list' => ['name' => 'Name', 'slug' => 'Slug', 'sector_name' => 'Sector', 'stage_name' => 'Stage', 'sort_order' => 'Order'],
            'fields' => [
                ['name' => 'name', 'label' => 'Name', 'type' => 'text', 'max' => 255, 'required' => true],
                ['name' => 'slug', 'label' => 'Slug', 'type' => 'slug', 'max' => 100, 'hint' => 'Lowercase letters, digits and hyphens. Leave blank to generate from the name.'],
                ['name' => 'logo', 'label' => 'Logo path', 'type' => 'path', 'max' => 255, 'hint' => 'Relative, e.g. Pictures/Company.png'],
                ['name' => 'short_description', 'label' => 'Short description', 'type' => 'text', 'max' => 255, 'full' => true],
                ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'max' => 20000, 'full' => true],
                ['name' => 'website', 'label' => 'Website', 'type' => 'url', 'max' => 255, 'hint' => 'Must start with http:// or https://'],
                ['name' => 'sector_id', 'label' => 'Sector', 'type' => 'sector'],
                ['name' => 'stage_id', 'label' => 'Stage', 'type' => 'stage'],
                ['name' => 'hq_city', 'label' => 'HQ city', 'type' => 'text', 'max' => 100],
                ['name' => 'hq_country', 'label' => 'HQ country', 'type' => 'text', 'max' => 100],
                ['name' => 'latitude', 'label' => 'Latitude', 'type' => 'decimal', 'min' => -90, 'maxv' => 90],
                ['name' => 'longitude', 'label' => 'Longitude', 'type' => 'decimal', 'min' => -180, 'maxv' => 180],
                ['name' => 'year_founded', 'label' => 'Year founded', 'type' => 'int', 'min' => 1800, 'maxv' => 2100],
                ['name' => 'year_invested', 'label' => 'Year invested', 'type' => 'int', 'min' => 1800, 'maxv' => 2100],
                ['name' => 'sort_order', 'label' => 'Sort order', 'type' => 'int', 'min' => -100000, 'maxv' => 100000, 'default' => 0, 'notnull' => true],
            ],
        ],
        'team' => [
            'table' => 'Team_Member', 'pk' => 'member_id', 'label' => 'Team', 'singular' => 'team member',
            'slug_from' => null, 'order' => 'sort_order, name',
            'list' => ['name' => 'Name', 'role' => 'Role', 'sort_order' => 'Order'],
            'fields' => [
                ['name' => 'name', 'label' => 'Name', 'type' => 'text', 'max' => 150, 'required' => true],
                ['name' => 'role', 'label' => 'Role', 'type' => 'text', 'max' => 150, 'required' => true],
                ['name' => 'bio', 'label' => 'Bio', 'type' => 'textarea', 'max' => 20000, 'full' => true],
                ['name' => 'photo', 'label' => 'Photo path', 'type' => 'path', 'max' => 255, 'hint' => 'Relative, e.g. Pictures/Name.jpg'],
                ['name' => 'linkedin_url', 'label' => 'LinkedIn URL', 'type' => 'url', 'max' => 255],
                ['name' => 'sort_order', 'label' => 'Sort order', 'type' => 'int', 'min' => -100000, 'maxv' => 100000, 'default' => 0, 'notnull' => true],
            ],
        ],
        'articles' => [
            'table' => 'Article', 'pk' => 'article_id', 'label' => 'Articles', 'singular' => 'article',
            'slug_from' => 'title', 'order' => 'published_at DESC',
            'list' => ['title' => 'Title', 'slug' => 'Slug', 'published_at' => 'Published'],
            'fields' => [
                ['name' => 'title', 'label' => 'Title', 'type' => 'text', 'max' => 255, 'required' => true, 'full' => true],
                ['name' => 'slug', 'label' => 'Slug', 'type' => 'slug', 'max' => 150, 'hint' => 'Lowercase letters, digits and hyphens. Leave blank to generate from the title.'],
                ['name' => 'published_at', 'label' => 'Publish date', 'type' => 'datetime', 'notnull' => true],
                ['name' => 'summary', 'label' => 'Summary', 'type' => 'textarea', 'max' => 500, 'full' => true, 'rows' => 3],
                ['name' => 'body', 'label' => 'Body', 'type' => 'textarea', 'max' => 200000, 'full' => true, 'rows' => 8, 'hint' => 'Leave empty if the article links out via the external URL.'],
                ['name' => 'image', 'label' => 'Image path', 'type' => 'path', 'max' => 255],
                ['name' => 'external_url', 'label' => 'External URL', 'type' => 'url', 'max' => 255],
                ['name' => 'tags', 'label' => 'Tags', 'type' => 'text', 'max' => 255, 'hint' => 'Comma separated'],
            ],
        ],
    ];
}

function content_slugify(string $s, int $max): string {
    $s = strtolower($s);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
    return substr(trim($s, '-'), 0, $max);
}

/**
 * Validate POSTed values for an entity. Returns [column => value] for every field
 * (not including is_published). Throws UserError with a message safe to display.
 */
function content_validate(PDO $pdo, array $ent, array $post): array {
    $out = [];
    foreach ($ent['fields'] as $f) {
        $name = $f['name'];
        $label = $f['label'];
        $raw = $post[$name] ?? '';
        if (!is_string($raw)) throw new UserError("Invalid value for $label.");
        $v = trim($raw);
        $type = $f['type'];

        if ($type === 'slug' && $v === '') {
            $src = $ent['slug_from'] ? trim((string)($post[$ent['slug_from']] ?? '')) : '';
            $v = content_slugify($src, $f['max']);
            if ($v === '') throw new UserError('Could not generate a slug automatically; please enter one (a-z, 0-9, hyphens).');
        }

        if ($v === '') {
            if (!empty($f['required'])) throw new UserError("$label is required.");
            if ($type === 'datetime') { $out[$name] = date('Y-m-d H:i:s'); continue; }
            if (!empty($f['notnull'])) { $out[$name] = $f['default'] ?? 0; continue; }
            $out[$name] = null;
            continue;
        }

        if (isset($f['max']) && in_array($type, ['text', 'textarea', 'url', 'path', 'slug'], true) && mb_strlen($v) > $f['max']) {
            throw new UserError("$label is too long (max {$f['max']} characters).");
        }

        switch ($type) {
            case 'text':
            case 'textarea':
                $out[$name] = $v;
                break;
            case 'slug':
                if (!preg_match('/^[a-z0-9-]+$/', $v)) throw new UserError("$label may only contain lowercase letters, digits and hyphens.");
                $out[$name] = $v;
                break;
            case 'url':
                if (!preg_match('~^https?://~i', $v) || filter_var($v, FILTER_VALIDATE_URL) === false) {
                    throw new UserError("$label must be a valid URL starting with http:// or https://.");
                }
                $out[$name] = $v;
                break;
            case 'path':
                // Relative path under Pictures/ only: no "..", no absolute paths, no URLs
                if (strpos($v, '..') !== false || !preg_match('~^Pictures/[A-Za-z0-9 _.()\-/]+$~', $v) || substr($v, -1) === '/') {
                    throw new UserError("$label must be a relative path under Pictures/ (e.g. Pictures/file.png).");
                }
                $out[$name] = $v;
                break;
            case 'int':
                if (!preg_match('/^-?\d+$/', $v)) throw new UserError("$label must be a whole number.");
                $n = (int)$v;
                if ($n < $f['min'] || $n > $f['maxv']) throw new UserError("$label must be between {$f['min']} and {$f['maxv']}.");
                $out[$name] = $n;
                break;
            case 'decimal':
                if (!is_numeric($v)) throw new UserError("$label must be a number.");
                $n = (float)$v;
                if ($n < $f['min'] || $n > $f['maxv']) throw new UserError("$label must be between {$f['min']} and {$f['maxv']}.");
                $out[$name] = round($n, 6);
                break;
            case 'sector':
            case 'stage':
                if (!preg_match('/^\d+$/', $v)) throw new UserError("Invalid $label.");
                $tbl = $type === 'sector' ? 'Sector' : 'Stage';
                $col = $type === 'sector' ? 'sector_id' : 'stage_id';
                $q = $pdo->prepare("SELECT COUNT(*) FROM $tbl WHERE $col = ?");
                $q->execute([(int)$v]);
                if (!$q->fetchColumn()) throw new UserError("Selected $label does not exist.");
                $out[$name] = (int)$v;
                break;
            case 'datetime':
                $dt = DateTime::createFromFormat('Y-m-d\TH:i', $v) ?: DateTime::createFromFormat('Y-m-d H:i:s', $v) ?: DateTime::createFromFormat('Y-m-d\TH:i:s', $v);
                if (!$dt) throw new UserError("$label is not a valid date/time.");
                $out[$name] = $dt->format('Y-m-d H:i:s');
                break;
            default:
                throw new UserError("Unsupported field $label.");
        }
    }
    return $out;
}
