<?php

/**
 * Banqiao 全局辅助函数。
 *
 * 模板与控制器共用，保持无副作用、易测试。
 */

declare(strict_types=1);

use Banqiao\System\HttpException;
use Banqiao\System\PseudoStatic;
use Banqiao\System\View;

/**
 * HTML 转义（文本节点与属性值通用）。
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

/**
 * 生成站内 URL（考虑子目录部署）。
 */
function url(string $path = ''): string
{
    if (preg_match('~^https?://~i', $path) === 1) {
        return $path;
    }

    $path = pseudo_static_path($path);

    return BANQIAO_BASE . '/' . ltrim($path, '/');
}

/**
 * 按伪静态设置给文章、分类、标签和归档地址追加 .html 后缀。
 */
function pseudo_static_path(string $path): string
{
    if (setting('pseudo_static_style', 'default') !== 'html') {
        return $path;
    }
    $splitAt = strcspn($path, '?#');
    $pathPart = substr($path, 0, $splitAt);
    $tail = substr($path, $splitAt);
    $normalized = ltrim($pathPart, '/');
    if ($normalized === '' || str_ends_with($normalized, '.html')) {
        return $path;
    }
    $slug = '[a-z0-9]+(?:-[a-z0-9]+)*';
    $patterns = [
        '~^post/' . $slug . '$~',
        '~^category/' . $slug . '(?:/page/[1-9][0-9]*)?$~',
        '~^tag/' . $slug . '(?:/page/[1-9][0-9]*)?$~',
        '~^archive/[0-9]{4}_(?:0[1-9]|1[0-2])(?:/page/[1-9][0-9]*)?$~',
        '~^archive/[0-9]{4}/(?:0[1-9]|1[0-2])(?:/page/[1-9][0-9]*)?$~',
    ];
    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $normalized) === 1) {
            return $pathPart . '.html' . $tail;
        }
    }

    return $path;
}

/**
 * 生成静态资源 URL。
 */
function asset(string $path): string
{
    return url($path);
}

/**
 * 读取有效的 Gravatar 源地址列表；非法地址会被忽略，空配置回退到官方源。
 */
function gravatar_sources(): array
{
    $raw = setting('gravatar_sources', 'https://www.gravatar.com/avatar/');
    $sources = [];
    foreach (preg_split('/\R/u', $raw) ?: [] as $line) {
        $source = trim($line);
        if ($source === '' || filter_var($source, FILTER_VALIDATE_URL) === false) {
            continue;
        }
        $parts = parse_url($source);
        if (
            !is_array($parts)
            || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
        ) {
            continue;
        }
        $sources[] = rtrim($source, '/') . '/';
    }

    return $sources === [] ? ['https://www.gravatar.com/avatar/'] : array_values(array_unique($sources));
}

/**
 * 根据邮箱生成按配置源顺序排列的 Gravatar 头像地址列表；无效邮箱返回空数组。
 *
 * MD5 是 Gravatar 协议要求的公开邮箱哈希，不用于密码或安全校验。
 *
 * @return list<string>
 */
function gravatar_urls(string $email, int $size = 240): array
{
    $email = strtolower(trim($email));
    if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        return [];
    }
    $size = max(32, min(512, $size));
    $query = http_build_query(['s' => $size, 'd' => 'mp', 'r' => 'g'], '', '&', PHP_QUERY_RFC3986);
    $urls = [];
    foreach (gravatar_sources() as $source) {
        $urls[] = rtrim($source, '/') . '/' . md5($email) . '?' . $query;
    }

    return $urls;
}

/**
 * 返回第一个 Gravatar 头像地址；无效邮箱返回空字符串。
 */
function gravatar_url(string $email, int $size = 240): string
{
    return gravatar_urls($email, $size)[0] ?? '';
}

/**
 * 输出统一的 Gravatar 头像组件；无有效邮箱或图片加载失败时显示首字回退。
 *
 * @param string $class 额外的外层样式类（如 author-avatar、admin-avatar admin-avatar-soft）
 */
function avatar_html(string $email, string $name, string $class = '', int $size = 64, int $pixelSize = 0): string
{
    $initial = mb_substr(trim($name), 0, 1);
    if ($initial === '') {
        $initial = 'B';
    }
    $urls = gravatar_urls($email, $pixelSize > 0 ? $pixelSize : max(64, $size * 2));
    $url = $urls[0] ?? '';
    $classes = trim('gravatar-avatar ' . $class);
    if ($url !== '') {
        $classes .= ' has-image';
    }
    $html = '<span class="' . e($classes) . '" aria-hidden="true">';
    $html .= '<span class="gravatar-fallback">' . e($initial) . '</span>';
    if ($url !== '') {
        $fallbackAttribute = count($urls) > 1
            ? ' data-fallback-srcs="' . e((string) json_encode(array_slice($urls, 1))) . '"'
            : '';
        $html .= '<img class="gravatar-image" src="' . e($url) . '" width="' . $size . '" height="' . $size
            . '" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer"' . $fallbackAttribute . '>';
    }

    return $html . '</span>';
}

/**
 * 生成基于安装时站点地址的绝对 URL，避免依赖 Host 请求头。
 */
function absolute_url(string $path = ''): string
{
    $path = pseudo_static_path($path);

    return rtrim(BANQIAO_SITE_URL, '/') . '/' . ltrim($path, '/');
}

/**
 * 生成文章详情链接；使用自定义文章 URL 模板时按模板生成完整地址。
 *
 * @param array<string, mixed> $post
 */
function post_url(array $post, string $suffix = ''): string
{
    return PseudoStatic::postUrl($post, $suffix);
}

/**
 * 生成文章详情的规范绝对地址。
 *
 * @param array<string, mixed> $post
 */
function post_canonical_url(array $post): string
{
    return PseudoStatic::canonicalPostUrl($post);
}

/**
 * 为彩色标签生成稳定色相，让同一标签在不同页面保持相同颜色。
 */
function tag_color_hue(string $slug): int
{
    $slug = trim($slug);
    if ($slug === '') {
        return 160;
    }

    return (int) (hexdec(substr(md5($slug), 0, 6)) % 360);
}

/**
 * 将已发布且日期在未来的文章显示为“定时发送”。
 */
function post_display_status(array $post): string
{
    if ((string) ($post['status'] ?? '') !== 'published') {
        return 'draft';
    }
    $publishedTimestamp = strtotime((string) ($post['published_at'] ?? ''));
    if ($publishedTimestamp !== false && $publishedTimestamp > time()) {
        return 'scheduled';
    }

    return 'published';
}

function post_status_label(array $post): string
{
    $labels = ['published' => '已发布', 'scheduled' => '定时发送', 'draft' => '草稿'];
    $status = post_display_status($post);

    return $labels[$status] ?? '草稿';
}

/**
 * 返回文章的置顶范围：none、category 或 global。
 */
function post_pin_scope(array $post): string
{
    $scope = (string) ($post['pin_scope'] ?? 'none');

    return in_array($scope, ['category', 'global'], true) ? $scope : 'none';
}

function post_pin_label(array $post): string
{
    $labels = ['category' => '分类置顶', 'global' => '全局置顶'];
    $scope = post_pin_scope($post);

    return $labels[$scope] ?? '';
}

/**
 * 将页脚中的 Markdown 风格链接转换为锚点；标签和地址分别转义，交由 HTML 清洗器再次校验。
 */
function footer_markdown_links(string $text): string
{
    $pattern = '/\[([^\[\]]{1,200})\]\(\s*([^()]*+(?:\([^()]*+\)[^()]*)*)\s*\)/u';

    return preg_replace_callback(
        $pattern,
        static function (array $match): string {
            $label = trim($match[1]);
            $url = trim($match[2]);
            if ($label === '' || $url === '') {
                return $match[0];
            }

            return '<a href="' . e($url) . '">' . e($label) . '</a>';
        },
        $text
    ) ?? $text;
}

/**
 * 输出页脚文本：支持安全 HTML 链接和 Markdown 风格链接，保留换行。
 */
function footer_html(string $text): string
{
    $clean = \Banqiao\System\HtmlSanitizer::clean(footer_markdown_links($text));

    return nl2br($clean, false);
}

/**
 * 读取配置值，支持 "app.debug" 点号路径。
 */
function config(string $key, mixed $default = null): mixed
{
    $value = $GLOBALS['banqiao_config'] ?? [];
    foreach (explode('.', $key) as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            return $default;
        }
        $value = $value[$segment];
    }

    return $value;
}

/**
 * 读取站点设置（静态缓存，保存设置后调用 setting_refresh）。
 */
function setting(string $key, string $default = ''): string
{
    $settings = $GLOBALS['banqiao_settings'] ?? null;
    if (!is_array($settings)) {
        if (!defined('BANQIAO_INSTALLED') || BANQIAO_INSTALLED !== true) {
            return $default;
        }
        $settings = \Banqiao\System\SettingRepository::all();
        $GLOBALS['banqiao_settings'] = $settings;
    }

    return array_key_exists($key, $settings) ? (string) $settings[$key] : $default;
}

/**
 * 清除站点设置缓存。
 */
function setting_refresh(): void
{
    unset($GLOBALS['banqiao_settings']);
}

/**
 * 当前会话 CSRF 令牌。
 */
function csrf_token(): string
{
    return \Banqiao\System\Csrf::token();
}

/**
 * 输出 CSRF 隐藏字段。
 */
function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

/**
 * 写入一条一次性提示。
 */
function flash(string $type, string $message, string $placement = ''): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    $_SESSION['_flashes'][] = ['type' => $type, 'message' => $message, 'placement' => $placement];
}

/**
 * 取出并清空全部提示。
 *
 * @return list<array{type: string, message: string, placement?: string}>
 */
function take_flashes(): array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return [];
    }
    $flashes = $_SESSION['_flashes'] ?? [];
    unset($_SESSION['_flashes']);

    return is_array($flashes) ? $flashes : [];
}

/**
 * 保存一条显示在指定表单内的一次性错误提示。
 */
function form_error(string $key, string $message): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    $_SESSION['_form_errors'][$key] = $message;
}

/**
 * 取出并清空指定表单的错误提示。
 */
function take_form_error(string $key): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return '';
    }
    $message = $_SESSION['_form_errors'][$key] ?? '';
    unset($_SESSION['_form_errors'][$key]);

    return is_string($message) ? $message : '';
}

/**
 * 保存一条显示在指定表单内的一次性成功提示。
 */
function form_notice(string $key, string $message): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    $_SESSION['_form_notices'][$key] = $message;
}

/**
 * 取出并清空指定表单的成功提示。
 */
function take_form_notice(string $key): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return '';
    }
    $message = $_SESSION['_form_notices'][$key] ?? '';
    unset($_SESSION['_form_notices'][$key]);

    return is_string($message) ? $message : '';
}

/**
 * 读取字符串型 POST 字段；数组或非标量输入按默认值处理。
 */
function post_str(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;

    return is_string($value) ? trim($value) : $default;
}

/**
 * 读取原始字符串型 POST 字段（不裁剪，用于正文）。
 */
function post_raw(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;

    return is_string($value) ? $value : $default;
}

/**
 * 读取字符串型查询参数。
 */
function query_str(string $key, string $default = ''): string
{
    $value = $_GET[$key] ?? $default;

    return is_string($value) ? trim($value) : $default;
}

/**
 * 读取正整数查询参数，非法时返回默认值。
 */
function query_int(string $key, int $default = 1): int
{
    $value = filter_var($_GET[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    return $value === false ? $default : (int) $value;
}

/**
 * 读取正整数 POST 字段，非法时返回 null。
 */
function post_int(string $key): ?int
{
    $value = filter_var($_POST[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    return $value === false ? null : (int) $value;
}

/**
 * 当前数据库时间字符串。
 */
function now(): string
{
    return date('Y-m-d H:i:s');
}

/**
 * 站内重定向。
 */
function redirect(string $path, int $status = 303): never
{
    header('Location: ' . url($path), true, $status);
    exit;
}

/**
 * 校验后台表单中的返回地址，只允许站内绝对路径，防止开放重定向。
 */
function safe_return_path(?string $candidate, string $fallback = '/'): string
{
    if (!is_string($candidate) || $candidate === '') {
        return $fallback;
    }
    if (
        $candidate[0] !== '/'
        || str_starts_with($candidate, '//')
        || str_contains($candidate, '\\')
        || preg_match('/[\x00-\x1F\x7F]/', $candidate) === 1
    ) {
        return $fallback;
    }

    return $candidate;
}

/**
 * 返回经校验的站内返回地址。
 */
function return_to(string $fallback = '/'): string
{
    return safe_return_path(post_str('_return', $fallback), $fallback);
}

/**
 * 输出 JSON 并终止请求。
 *
 * @param array<string, mixed> $payload
 */
function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}

/**
 * 请求是否期望 JSON 响应。
 */
function wants_json(): bool
{
    $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
    $requestedWith = (string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '');

    // 仅当客户端明确只接受 JSON，或标记为 XHR 时返回 JSON；
    // 同时接受 HTML 与 JSON 的请求（如部分抓取工具）仍获得可读的错误页面。
    return strtolower($requestedWith) === 'xmlhttprequest'
        || (str_contains($accept, 'application/json') && !str_contains($accept, 'text/html'));
}

/**
 * 抛出 HTTP 异常。
 */
function abort(int $status, string $message = ''): never
{
    throw new HttpException($status, $message);
}

/**
 * 解析入口路径并去除部署前缀。
 */
function banqiao_request_path(): string
{
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    $path = parse_url($uri, PHP_URL_PATH);
    if (!is_string($path) || $path === '') {
        $path = '/';
    }
    $path = rawurldecode($path);
    if (str_contains($path, "\0")) {
        abort(400, '请求地址无效。');
    }
    if (BANQIAO_BASE !== '' && str_starts_with($path, BANQIAO_BASE)) {
        $path = substr($path, strlen(BANQIAO_BASE));
    }
    $path = '/' . trim(str_replace('\\', '/', $path), '/');

    return $path === '/' ? '/' : rtrim($path, '/');
}

/**
 * 写入应用日志（不记录密码、Cookie 或完整正文）。
 */
function banqiao_log(string $message): void
{
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;
    $file = BANQIAO_STORAGE . '/logs/app.log';
    if (is_dir(dirname($file))) {
        @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
    }
}

/**
 * 统一异常输出：HTTP 异常保留状态与安全文案，其余只记录日志并显示 500。
 */
function banqiao_handle_exception(Throwable $exception): void
{
    $status = $exception instanceof HttpException ? $exception->getStatusCode() : 500;
    $message = $exception instanceof HttpException ? $exception->getMessage() : '';

    if (!$exception instanceof HttpException) {
        banqiao_log(
            get_class($exception) . ': ' . $exception->getMessage()
            . ' in ' . $exception->getFile() . ':' . $exception->getLine()
        );
    }

    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $exception->getMessage() . PHP_EOL);
        return;
    }

    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store');
    }

    if (wants_json() || str_starts_with((string) ($_SERVER['REQUEST_URI'] ?? ''), BANQIAO_BASE . '/admin/upload')) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=UTF-8');
        }
        echo json_encode([
            'ok' => false,
            'message' => $message !== '' ? $message : '服务器内部错误。',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return;
    }

    try {
        echo View::error($status, $message);
    } catch (Throwable $renderError) {
        banqiao_log('Error view failed: ' . $renderError->getMessage());
        echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8"><title>错误</title></head>';
        echo '<body><h1>' . e((string) $status) . '</h1><p>请求未能完成。</p></body></html>';
    }
}

/**
 * 输出站点图标 SVG。
 */
function icon(string $name, string $class = ''): string
{
    $paths = [
        'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>',
        'rss' => '<path d="M5 11a8 8 0 0 1 8 8"/><path d="M5 5a14 14 0 0 1 14 14"/>'
            . '<circle cx="6" cy="18" r="1.5" fill="currentColor" stroke="none"/>',
        'lock' => '<rect x="5" y="10" width="14" height="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>',
        'arrow-right' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'arrow-left' => '<path d="M19 12H5m6-6-6 6 6 6"/>',
        'arrow-up' => '<path d="M12 19V5m-6 6 6-6 6 6"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
        'folder' => '<path d="M3 7a2 2 0 0 1 2-2h5l2 2h7a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
        'tag' => '<path d="M20 13 11 4H4v7l9 9a2 2 0 0 0 3 0l4-4a2 2 0 0 0 0-3Z"/>'
            . '<circle cx="8" cy="8" r="1" fill="currentColor" stroke="none"/>',
        'home' => '<path d="m3 11 9-8 9 8"/><path d="M5 10v10h14V10"/>',
        'edit' => '<path d="M4 20h4l11-11-4-4L4 16z"/><path d="m13 6 4 4"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'eye' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
        'trash' => '<path d="M4 7h16M9 7V4h6v3m3 0-1 13H7L6 7"/><path d="M10 11v5M14 11v5"/>',
        'check' => '<path d="m5 12 4 4L19 6"/>',
        'comment' => '<path d="M4 5h16v12H9l-5 4z"/>',
        'reply' => '<path d="m9 7-5 5 5 5"/><path d="M4 12h10a6 6 0 0 1 6 6v1"/>',
        'logout' => '<path d="M10 4H5v16h5M14 8l4 4-4 4M8 12h10"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/>'
            . '<path d="M19 12a7 7 0 0 0-.1-1l2-1.5-2-3.4-2.4 1a7 7 0 0 0-1.7-1L14.5 3h-5l-.3 2.6'
            . 'a7 7 0 0 0-1.7 1l-2.4-1-2 3.4 2 1.5a7 7 0 0 0 0 2l-2 1.5 2 3.4 2.4-1a7 7 0 0 0 1.7 1'
            . 'l.3 2.6h5l.3-2.6a7 7 0 0 0 1.7-1l2.4 1 2-3.4-2-1.5c.1-.3.1-.7.1-1Z"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'close' => '<path d="m6 6 12 12M18 6 6 18"/>',
        'chevron-left' => '<path d="m15 6-6 6 6 6"/>',
        'chevron-right' => '<path d="m9 6 6 6-6 6"/>',
        'image' => '<rect x="3" y="4" width="18" height="16" rx="2"/>'
            . '<circle cx="8" cy="9" r="1.5"/><path d="m21 15-5-5L5 20"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'send' => '<path d="m3 11 18-8-7 18-3-7z"/><path d="M11 14 21 3"/>',
        'spark' => '<path d="m12 3 1.7 5.3L19 10l-5.3 1.7L12 17l-1.7-5.3L5 10l5.3-1.7z"/>'
            . '<path d="m19 16 .6 1.9L21 19l-1.4.6L19 21l-.6-1.4L17 19l1.4-1.1z"/>',
        'upload' => '<path d="M12 16V4m0 0L7 9m5-5 5 5"/><path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/>',
        'palette' => '<path d="M12 3a9 9 0 1 0 0 18c1.2 0 2-.8 2-2 0-.6-.2-1-.5-1.4-.3-.4-.5-.8-.5-1.3'
            . ' 0-1 .8-1.8 1.8-1.8h1.7A4.5 4.5 0 0 0 21 10c0-4-4-7-9-7Z"/>'
            . '<circle cx="7.5" cy="11" r="1" fill="currentColor" stroke="none"/>'
            . '<circle cx="10.5" cy="7.5" r="1" fill="currentColor" stroke="none"/>'
            . '<circle cx="15" cy="7.5" r="1" fill="currentColor" stroke="none"/>',
        'refresh' => '<path d="M20 11a8 8 0 0 0-14-5L4 8"/><path d="M4 4v4h4"/>'
            . '<path d="M4 13a8 8 0 0 0 14 5l2-2"/><path d="M20 20v-4h-4"/>',
        'link' => '<path d="M10 13a5 5 0 0 0 7 0l2-2a5 5 0 0 0-7-7l-1 1"/>'
            . '<path d="M14 11a5 5 0 0 0-7 0l-2 2a5 5 0 0 0 7 7l1-1"/>',
    ];

    $body = $paths[$name] ?? '';
    $classAttr = $class !== '' ? ' ' . e($class) : '';

    return '<svg class="icon' . $classAttr . '" viewBox="0 0 24 24" width="24" height="24" fill="none" '
        . 'stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" '
        . 'aria-hidden="true" focusable="false">' . $body . '</svg>';
}

/**
 * 格式化文章日期。
 */
function format_date(?string $datetime, string $format = 'Y年n月j日'): string
{
    if ($datetime === null || $datetime === '') {
        return '';
    }
    $timestamp = strtotime($datetime);

    return $timestamp === false ? '' : date($format, $timestamp);
}

/**
 * 相对时间（用于评论、列表）。
 */
function time_ago(string $datetime): string
{
    $timestamp = strtotime($datetime);
    if ($timestamp === false) {
        return '';
    }
    $diff = time() - $timestamp;
    if ($diff < 60 && $diff >= 0) {
        return '刚刚';
    }
    if ($diff < 3600 && $diff >= 0) {
        return intdiv($diff, 60) . ' 分钟前';
    }
    if ($diff < 86400 && $diff >= 0) {
        return intdiv($diff, 3600) . ' 小时前';
    }
    if ($diff < 2592000 && $diff >= 0) {
        return intdiv($diff, 86400) . ' 天前';
    }

    return date('Y-m-d', $timestamp);
}

/**
 * 由文本生成摘要。
 */
function make_excerpt(string $html, int $length = 140): string
{
    $plainSource = str_replace(['</p>', '<br>', '</div>'], ' ', $html);
    $plain = html_entity_decode(strip_tags($plainSource), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $plain = trim((string) preg_replace('/\s+/u', ' ', $plain));
    if (mb_strlen($plain) <= $length) {
        return $plain;
    }

    return rtrim(mb_substr($plain, 0, $length)) . '…';
}

/**
 * 提取文章正文中的第一张图片地址，用于主页文章卡片缩略图。
 */
function first_content_image(string $html): string
{
    if (stripos($html, '<img') === false) {
        return '';
    }
    $document = new \DOMDocument('1.0', 'UTF-8');
    $previous = libxml_use_internal_errors(true);
    $loaded = $document->loadHTML(
        '<?xml encoding="utf-8" ?>' . $html,
        LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
    );
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    if (!$loaded) {
        return '';
    }
    foreach ($document->getElementsByTagName('img') as $image) {
        $src = trim($image->getAttribute('src'));
        if ($src !== '') {
            return $src;
        }
    }

    return '';
}

/**
 * 生成主页文章卡片摘要：最多指定字数，并尽量截断在第三个句号后。
 */
function make_card_excerpt(string $text, int $maxChars = 80, int $maxSentences = 3): string
{
    $text = trim((string) preg_replace('/\s+/u', ' ', $text));
    if ($text === '') {
        return '';
    }
    $limited = mb_substr($text, 0, max(1, $maxChars));
    $cut = null;
    $offset = 0;
    for ($sentence = 0; $sentence < max(1, $maxSentences); $sentence++) {
        $period = mb_strpos($limited, '。', $offset);
        if ($period === false) {
            break;
        }
        $cut = $period + 1;
        $offset = $cut;
    }

    return rtrim($cut === null ? $limited : mb_substr($limited, 0, $cut));
}

/**
 * 分页数据结构。
 *
 * @return array{page: int, perPage: int, total: int, pages: int, offset: int}
 */
function pagination(int $total, int $perPage, int $page): array
{
    $perPage = max(1, min(50, $perPage));
    $pages = max(1, (int) ceil($total / $perPage));
    $page = max(1, min($page, $pages));

    return [
        'page' => $page,
        'perPage' => $perPage,
        'total' => $total,
        'pages' => $pages,
        'offset' => ($page - 1) * $perPage,
    ];
}

/**
 * 生成分页链接。
 *
 * @param array<string, string|int> $query
 */
function page_url(string $basePath, int $page, array $query = []): string
{
    if ($page <= 1) {
        $path = $basePath === '' ? '/' : $basePath;
    } elseif ($basePath === '/search') {
        $path = '/search';
        $query['page'] = $page;
    } else {
        $path = rtrim($basePath, '/') . '/page/' . $page;
    }
    if ($basePath === '/search' && $page <= 1) {
        unset($query['page']);
    }
    $query = array_filter($query, static fn (mixed $value): bool => $value !== '' && $value !== null);

    return url($path) . ($query !== [] ? '?' . http_build_query($query) : '');
}
