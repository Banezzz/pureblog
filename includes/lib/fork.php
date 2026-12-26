<?php

declare(strict_types=1);

// ---------------------------------------------------------------------------
// Extra helpers for this repository
// Keep these together so they are easier to re-apply after later version upgrades.
// ---------------------------------------------------------------------------

function normalize_admin_path(string $raw): string
{
    $path = preg_replace('/[^a-z0-9_-]/', '', strtolower(trim(trim($raw), '/'))) ?? '';

    // "admin" is the default location and "api" belongs to the REST API.
    return in_array($path, ['admin', 'api'], true) ? '' : $path;
}

function custom_admin_path(): string
{
    static $path = null;
    if ($path !== null) {
        return $path;
    }

    $config = load_config();

    return $path = normalize_admin_path((string) ($config['admin_path'] ?? ''));
}

function is_custom_admin_routed(): bool
{
    return !empty($GLOBALS['__pureblog_custom_admin_routed']);
}

function admin_login_url(): string
{
    $custom = custom_admin_path();
    return $custom !== ''
        ? base_path() . '/' . $custom . '/'
        : base_path() . '/admin/index.php';
}

// Links from public pages use the custom path, because a session restored from the
// remember-me cookie has not been through it yet and /admin/ would answer 404.
function admin_url(string $file): string
{
    $custom = custom_admin_path();

    return base_path() . '/' . ($custom !== '' ? $custom : 'admin') . '/' . $file;
}

/**
 * Block direct /admin/ access when a custom admin path is configured.
 *
 * Must only be called from admin PHP files, never from public templates.
 * Public pages also start a session for the logged-in edit button.
 */
function guard_admin_path(): void
{
    $custom = custom_admin_path();
    if ($custom === '') {
        return;
    }

    if (is_custom_admin_routed()) {
        $_SESSION['admin_path_verified'] = true;
        return;
    }

    if (!empty($_SESSION['admin_path_verified'])) {
        return;
    }

    http_response_code(404);
    exit('Not found.');
}

function route_custom_admin_request(string $requestPath): void
{
    $customAdminPath = custom_admin_path();
    if ($customAdminPath === '') {
        return;
    }

    if ($requestPath !== $customAdminPath && !str_starts_with($requestPath, $customAdminPath . '/')) {
        return;
    }

    $adminRelativePath = $requestPath === $customAdminPath
        ? 'index.php'
        : substr($requestPath, strlen($customAdminPath) + 1);
    $adminRelativePath = trim((string) $adminRelativePath, '/');
    if ($adminRelativePath === '') {
        $adminRelativePath = 'index.php';
    }
    if (!str_ends_with($adminRelativePath, '.php')) {
        $adminRelativePath .= '.php';
    }

    $adminRoot = realpath(PUREBLOG_BASE_PATH . '/admin');
    $adminTarget = realpath(PUREBLOG_BASE_PATH . '/admin/' . $adminRelativePath);
    if (
        $adminRoot === false
        || $adminTarget === false
        || !str_starts_with($adminTarget, $adminRoot . DIRECTORY_SEPARATOR)
        || !is_file($adminTarget)
    ) {
        require PUREBLOG_BASE_PATH . '/404.php';
        exit;
    }

    $adminQueryString = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY);
    if ($adminQueryString !== null && $adminQueryString !== '') {
        $_SERVER['QUERY_STRING'] = $adminQueryString;
        parse_str($adminQueryString, $parsedQuery);
        $_GET = array_merge($_GET, $parsedQuery);
    }

    $GLOBALS['__pureblog_custom_admin_routed'] = true;
    require $adminTarget;
    exit;
}

// "v3.9.7-custom" and "3.9.7" are the same release; "3.9.7.1" is newer than both.
function release_version_core(string $version): string
{
    $version = ltrim(strtolower(trim($version)), 'v');

    return preg_replace('/-custom.*$/', '', $version) ?? $version;
}

function is_newer_release(string $latest, string $current): bool
{
    $latestCore = release_version_core($latest);
    $currentCore = release_version_core($current);
    if (!preg_match('/^\d/', $latestCore) || !preg_match('/^\d/', $currentCore)) {
        return !versions_match($current, $latest);
    }

    return version_compare($latestCore, $currentCore, '>');
}

// Non-ASCII file names (Chinese, for example) sanitise to nothing. A content hash keeps
// them visible and stops different images from colliding on one fallback name.
function image_base_name(string $sanitized, string $sourcePath): string
{
    if ($sanitized !== '') {
        return $sanitized;
    }

    $hash = @hash_file('sha256', $sourcePath);

    return 'image-' . substr($hash !== false ? $hash : bin2hex(random_bytes(4)), 0, 8);
}

function prepare_heading_ids(string $html): array
{
    $toc = [];
    $used = [];

    $html = preg_replace_callback(
        '/<h([23])(\s[^>]*)?>(.*?)<\/h\1>/is',
        static function (array $match) use (&$toc, &$used): string {
            $level = (int) $match[1];
            $attrs = $match[2] ?? '';
            $inner = $match[3];
            $text = trim(html_entity_decode(strip_tags($inner), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($text === '') {
                return $match[0];
            }

            if (preg_match('/\bid\s*=\s*([\'"])([^\'"]+)\1/i', $attrs, $idMatch)) {
                $id = $idMatch[2];
            } else {
                $id = function_exists('slugify') ? slugify($text) : strtolower(preg_replace('/[^a-z0-9]+/i', '-', $text) ?? 'section');
                if ($id === '') {
                    $id = 'section';
                }
                $base = $id;
                $suffix = 2;
                while (isset($used[$id])) {
                    $id = $base . '-' . $suffix;
                    $suffix++;
                }
                $attrs .= ' id="' . htmlspecialchars($id, ENT_QUOTES) . '"';
            }

            $used[$id] = true;
            $toc[] = [
                'id' => $id,
                'text' => $text,
                'level' => $level,
            ];

            return '<h' . $level . $attrs . '>' . $inner . '</h' . $level . '>';
        },
        $html
    ) ?? $html;

    return ['html' => $html, 'toc' => $toc];
}

function render_post_toc(array $toc): string
{
    if (count($toc) < 2) {
        return '';
    }

    $out = '<nav class="post-toc" aria-label="' . e(t('frontend.toc_heading')) . '">';
    $out .= '<p class="post-toc-heading">' . e(t('frontend.toc_heading')) . '</p><ol>';
    foreach ($toc as $item) {
        $out .= '<li class="toc-h' . (int) $item['level'] . '"><a href="#' . e((string) $item['id']) . '">' . e((string) $item['text']) . '</a></li>';
    }
    $out .= '</ol></nav>';

    return $out;
}

function get_related_posts(array $post, int $limit = 3): array
{
    $slug = (string) ($post['slug'] ?? '');
    $tags = [];
    foreach ($post['tags'] ?? [] as $tag) {
        $normalized = normalize_tag((string) $tag);
        if ($normalized !== '') {
            $tags[$normalized] = true;
        }
    }

    if ($slug === '' || $tags === []) {
        return [];
    }

    $scored = [];
    foreach (get_all_posts(false) as $candidate) {
        $candidateSlug = (string) ($candidate['slug'] ?? '');
        if ($candidateSlug === '' || $candidateSlug === $slug) {
            continue;
        }

        $overlap = 0;
        foreach ($candidate['tags'] ?? [] as $tag) {
            if (isset($tags[normalize_tag((string) $tag)])) {
                $overlap++;
            }
        }
        if ($overlap < 1) {
            continue;
        }

        $scored[] = [
            'score' => $overlap,
            'date' => (string) ($candidate['date'] ?? ''),
            'post' => $candidate,
        ];
    }

    usort($scored, static function (array $left, array $right): int {
        return $right['score'] <=> $left['score'] ?: strcmp($right['date'], $left['date']);
    });

    return array_map(static fn(array $row): array => $row['post'], array_slice($scored, 0, $limit));
}

function render_related_posts(array $posts): string
{
    if ($posts === []) {
        return '';
    }

    $out = '<section class="related-posts" aria-labelledby="related-posts-heading">';
    $out .= '<h2 id="related-posts-heading">' . e(t('frontend.related_posts')) . '</h2><ul>';
    foreach ($posts as $related) {
        $slug = (string) ($related['slug'] ?? '');
        $title = (string) ($related['title'] ?? $slug);
        if ($slug === '') {
            continue;
        }
        $out .= '<li><a href="' . e(base_path() . '/' . $slug) . '">' . e($title) . '</a></li>';
    }
    $out .= '</ul></section>';

    return $out;
}

function get_posts_grouped_by_year(bool $includeDrafts = false): array
{
    $grouped = [];
    foreach (get_all_posts($includeDrafts) as $post) {
        $date = (string) ($post['date'] ?? '');
        $year = $date !== '' ? substr($date, 0, 4) : '0000';
        if (!preg_match('/^\d{4}$/', $year)) {
            $year = '0000';
        }
        $grouped[$year][] = $post;
    }
    krsort($grouped);

    return $grouped;
}

function render_jsonld_script(array $config, ?array $post, ?array $page, string $canonicalUrl, string $ogImage): string
{
    if (array_key_exists('show_jsonld', $config) && empty($config['show_jsonld'])) {
        return '';
    }

    $siteTitle = (string) ($config['site_title'] ?? '');
    $description = trim((string) ($config['site_description'] ?? ''));

    if (is_array($post)) {
        $postDescription = trim((string) ($post['description'] ?? ''));
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'BlogPosting',
            'headline' => (string) ($post['title'] ?? $siteTitle),
            'description' => $postDescription !== '' ? $postDescription : $description,
            'url' => $canonicalUrl,
            'mainEntityOfPage' => $canonicalUrl,
            'datePublished' => (string) ($post['date'] ?? ''),
            'publisher' => [
                '@type' => 'Organization',
                'name' => $siteTitle,
            ],
        ];
        if (!empty($post['tags']) && is_array($post['tags'])) {
            $data['keywords'] = implode(', ', array_map('strval', $post['tags']));
        }
    } elseif (is_array($page)) {
        $pageDescription = trim((string) ($page['description'] ?? ''));
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'WebPage',
            'name' => (string) ($page['title'] ?? $siteTitle),
            'description' => $pageDescription !== '' ? $pageDescription : $description,
            'url' => $canonicalUrl,
            'isPartOf' => [
                '@type' => 'WebSite',
                'name' => $siteTitle,
                'url' => get_base_url() . '/',
            ],
        ];
    } else {
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => $siteTitle,
            'description' => $description,
            'url' => get_base_url() . '/',
        ];
    }

    if ($ogImage !== '') {
        $data['image'] = $ogImage;
    }

    $data = array_filter($data, static fn($value) => $value !== '' && $value !== null);

    return '<script type="application/ld+json">' . json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>';
}
