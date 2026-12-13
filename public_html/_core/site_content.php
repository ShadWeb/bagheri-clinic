<?php
declare(strict_types=1);

/** Editable text and images are plain data; uploaded markup is never executed. */
function site_content_defaults(): array
{
    static $defaults;
    if ($defaults !== null) return $defaults;
    $source = (string) file_get_contents(WEB_ROOT . '/index.php');
    $source = preg_replace('/<\?php.*?\?>|<\?=.*?\?>/s', '', $source) ?? '';
    $source = preg_replace('#<(script|style|svg)\b[^>]*>.*?</\1>#s', '', $source) ?? '';
    preg_match_all('/>([^<>]+)</u', $source, $matches);
    $texts = [];
    foreach ($matches[1] as $text) {
        $text = trim(html_entity_decode($text, ENT_QUOTES, 'UTF-8'));
        if ($text !== '' && preg_match('/[\x{0600}-\x{06ff}]/u', $text)) $texts[hash('sha256', $text)] = $text;
    }
    // Plain strings inside PHP expressions (hero copy, booking mode labels).
    $template = (string) file_get_contents(WEB_ROOT . '/index.php');
    preg_match_all('/<\?(?:php|=).*?\?>/s', $template, $phpBlocks);
    foreach ($phpBlocks[0] as $block) {
        preg_match_all("/'([^'\\r\\n]{2,3000})'/u", $block, $strings);
        foreach ($strings[1] as $text) {
            if (preg_match('/[\x{0600}-\x{06ff}]/u', $text) && !str_contains($text, '<') && !str_contains($text, '>')) $texts[hash('sha256', $text)] = $text;
        }
    }
    preg_match_all('#src="(assets/img/[^"<]+)"#', $source, $images);
    $allImages = array_merge($images[1], array_map(static fn($n) => sprintf('assets/img/img-%02d.webp', $n), range(6, 11)));
    return $defaults = ['texts' => $texts, 'images' => array_values(array_unique($allImages))];
}

function site_content_values(): array
{
    $data = json_decode((string) setting('site_content', '{}'), true);
    return is_array($data) ? $data : [];
}

function site_image_allowed(string $path): bool
{
    return preg_match('#\A(?:assets/img/[A-Za-z0-9_-]+\.(?:svg|webp|png|jpe?g)|uploads/site/[a-f0-9]{32}\.(?:webp|png|jpg))\z#i', $path) === 1
        && is_file(WEB_ROOT . '/' . $path);
}

function site_customize_html(string $html): string
{
    $data = site_content_values();
    // Match visible text nodes only, excluding script, style and icon markup.
    $html = preg_replace_callback('#<(script|style|svg)\b[^>]*>.*?</\1>|>([^<>]+)<#su', static function ($m) use ($data) {
        if (!isset($m[2]) || $m[2] === '') return $m[0];
        $plain = trim(html_entity_decode($m[2], ENT_QUOTES, 'UTF-8'));
        $key = hash('sha256', $plain);
        if (!isset($data['texts'][$key]) || !is_string($data['texts'][$key])) return $m[0];
        return '>' . e($data['texts'][$key]) . '<';
    }, $html) ?? $html;
    foreach (($data['images'] ?? []) as $original => $path) {
        if (is_string($original) && is_string($path) && site_image_allowed($path)) {
            $html = str_replace('src="' . e($original) . '"', 'src="' . e($path) . '"', $html);
        }
    }
    $html = preg_replace_callback('/\balt="([^"]*)"/u', static function ($m) use ($data) {
        $key = hash('sha256', html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'));
        return isset($data['texts'][$key]) && is_string($data['texts'][$key]) ? 'alt="' . e($data['texts'][$key]) . '"' : $m[0];
    }, $html) ?? $html;
    foreach (['trust', 'about', 'services', 'advanced', 'process', 'gallery', 'brands', 'faq', 'location', 'cta'] as $section) {
        if (!empty($data['hidden'][$section])) {
            $html = preg_replace('#<section\b[^>]*\bid="' . $section . '"[^>]*>.*?</section>#s', '', $html) ?? $html;
            $html = preg_replace('#<a\b[^>]*href="\#' . $section . '"[^>]*>.*?</a>#s', '', $html) ?? $html;
        }
    }
    return $html;
}

function site_upload_image(array $file): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || ($file['size'] ?? 0) > 5 * 1024 * 1024) throw new RuntimeException('تصویر باید کمتر از ۵ مگابایت باشد.');
    $tmp = (string) ($file['tmp_name'] ?? '');
    $info = @getimagesize($tmp);
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!$info || !isset($types[$info['mime']]) || $info[0] > 8000 || $info[1] > 8000) throw new RuntimeException('فقط تصویر معتبر JPG، PNG یا WebP تا ابعاد ۸۰۰۰ پیکسل پذیرفته می‌شود.');
    $directory = WEB_ROOT . '/uploads/site';
    if (!is_dir($directory) && !mkdir($directory, 0755, true)) throw new RuntimeException('ساخت پوشهٔ تصاویر انجام نشد.');
    $rules = "Options -Indexes\n<FilesMatch \"\\.(php[0-9]?|phtml|phar|cgi|pl|shtml)$\">\nRequire all denied\n</FilesMatch>\n";
    if (file_put_contents($directory . '/.htaccess', $rules, LOCK_EX) === false) throw new RuntimeException('ایمن‌سازی پوشه انجام نشد.');
    $path = 'uploads/site/' . bin2hex(random_bytes(16)) . '.' . $types[$info['mime']];
    if (!move_uploaded_file($tmp, WEB_ROOT . '/' . $path)) throw new RuntimeException('آپلود تصویر انجام نشد.');
    chmod(WEB_ROOT . '/' . $path, 0644);
    return $path;
}
