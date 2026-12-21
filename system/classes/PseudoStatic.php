<?php

declare(strict_types=1);

namespace Banqiao\System;

/**
 * 文章页自定义伪静态模板、路径解析、服务器文件预览和规则写入。
 */
final class PseudoStatic
{
    public const POST_PATTERN_SETTING = 'pseudo_static_post_pattern';
    public const RECOMMENDED_POST_PATTERN = '{%host%}post/{%id%}.html';

    private const APACHE_BEGIN = '# BEGIN Banqiao custom post URL';
    private const APACHE_END = '# END Banqiao custom post URL';
    private const XML_BEGIN = '<!-- BEGIN Banqiao custom post URL -->';
    private const XML_END = '<!-- END Banqiao custom post URL -->';

    public static function postPattern(): string
    {
        $pattern = self::normalizePostPattern((string) setting(self::POST_PATTERN_SETTING, ''));

        return self::postPatternError($pattern) === null ? $pattern : '';
    }

    public static function normalizePostPattern(string $pattern): string
    {
        $pattern = trim($pattern);
        $pattern = (string) preg_replace('/^\{%host%\}\/+/u', '{%host%}', $pattern);

        return trim($pattern);
    }

    public static function postPatternError(string $pattern): ?string
    {
        if ($pattern === '') {
            return null;
        }
        if (!mb_check_encoding($pattern, 'UTF-8')) {
            return '文章页 URL 模板不是有效的 UTF-8 文本。';
        }
        if (mb_strlen($pattern) > 200) {
            return '文章页 URL 模板不能超过 200 个字符。';
        }
        if (preg_match('/[\x00-\x20\x7F]/', $pattern) === 1) {
            return '文章页 URL 模板不能包含空格、换行或控制字符。';
        }
        if (str_contains($pattern, '?') || str_contains($pattern, '#')) {
            return '文章页 URL 模板不能包含查询参数（?）或锚点（#）。';
        }
        if (
            substr_count($pattern, '{%host%}') > 1
            || (str_contains($pattern, '{%host%}') && !str_starts_with($pattern, '{%host%}'))
        ) {
            return '{%host%} 只能在模板开头使用一次。';
        }

        preg_match_all('/\{%([^{}]+)%\}/u', $pattern, $matches);
        foreach ($matches[1] as $token) {
            if (!in_array($token, ['host', 'id', 'slug'], true)) {
                return '不支持占位符 {%' . $token . '%}；可用占位符为 {%host%}、{%id%}、{%slug%}。';
            }
        }
        $remaining = (string) preg_replace('/\{%[^{}]+%\}/u', '', $pattern);
        if (str_contains($remaining, '{%') || str_contains($remaining, '%}')) {
            return '占位符格式不正确；请使用 {%host%}、{%id%}、{%slug%}。';
        }
        if (substr_count($pattern, '{%id%}') > 1 || substr_count($pattern, '{%slug%}') > 1) {
            return '{%id%} 和 {%slug%} 各最多使用一次。';
        }
        if (!str_contains($pattern, '{%id%}') && !str_contains($pattern, '{%slug%}')) {
            return '文章页 URL 模板至少需要包含 {%id%} 或 {%slug%}。';
        }
        if (str_contains($remaining, '://')) {
            return '请不要直接填写协议或域名，请用 {%host%} 表示站点地址。';
        }

        $path = self::pathTemplate($pattern);
        if ($path === '' || str_contains($path, '//')) {
            return '文章页 URL 模板的路径不能为空，也不能包含连续斜杠。';
        }
        if (preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $path) === 1) {
            return '文章页 URL 模板不能包含 . 或 .. 路径段。';
        }
        if (str_contains($remaining, '\\') || str_contains($remaining, ';')) {
            return '文章页 URL 模板包含不允许的字符。';
        }
        if (preg_match('~^[\p{L}\p{N}\-._\~/%]+$~u', $remaining) !== 1) {
            return '文章页 URL 模板只能包含文字、数字、- . _ ~ / 和 %，以及占位符。';
        }

        return null;
    }

    /**
     * 把当前请求路径按自定义文章模板解析为内部文章路径。
     */
    public static function resolvePostPath(string $path): ?string
    {
        $matches = self::matchPostPath($path);
        if ($matches === null) {
            return null;
        }

        $post = null;
        if (isset($matches['id'])) {
            $candidate = PostRepository::findById((int) $matches['id']);
            if (
                $candidate === null
                || (string) $candidate['status'] !== 'published'
                || strtotime((string) $candidate['published_at']) > time()
            ) {
                return null;
            }
            if (isset($matches['slug']) && (string) $candidate['slug'] !== $matches['slug']) {
                return null;
            }
            $post = $candidate;
        } elseif (isset($matches['slug'])) {
            $post = PostRepository::findPublishedBySlug($matches['slug']);
        }

        if ($post === null) {
            return null;
        }

        return '/post/' . rawurlencode((string) $post['slug']);
    }

    /**
     * @return array{id?: int, slug?: string}|null
     */
    public static function matchPostPath(string $path): ?array
    {
        $pattern = self::postPattern();
        if ($pattern === '') {
            return null;
        }
        $body = self::pathRegexBody(self::pathTemplate($pattern), true);
        if ($body === null) {
            return null;
        }
        $normalized = '/' . ltrim($path, '/');
        if (preg_match('~^/' . $body . '$~uD', $normalized, $matches) !== 1) {
            return null;
        }

        $result = [];
        if (isset($matches['id']) && $matches['id'] !== '') {
            $result['id'] = (int) $matches['id'];
        }
        if (isset($matches['slug']) && $matches['slug'] !== '') {
            $result['slug'] = (string) $matches['slug'];
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $post
     */
    public static function postUrl(array $post, string $suffix = ''): string
    {
        $pattern = self::postPattern();
        $slug = rawurlencode((string) $post['slug']);
        if ($pattern === '') {
            return url('post/' . $slug) . $suffix;
        }

        $url = strtr($pattern, [
            '{%host%}' => rtrim(BANQIAO_SITE_URL, '/') . '/',
            '{%id%}' => (string) (int) $post['id'],
            '{%slug%}' => $slug,
        ]);
        if (preg_match('~^https?://~i', $url) !== 1) {
            $url = rtrim(BANQIAO_SITE_URL, '/') . '/' . ltrim($url, '/');
        }

        return $url . $suffix;
    }

    /**
     * @param array<string, mixed> $post
     */
    public static function canonicalPostUrl(array $post): string
    {
        if (self::postPattern() === '') {
            return absolute_url('post/' . rawurlencode((string) $post['slug']));
        }

        return self::postUrl($post);
    }

    /**
     * 读取当前服务器文件，并在不破坏其他规则的前提下生成插入规则后的完整内容。
     *
     * @return array{ok: bool, message: string, file: string, path: string, content: string}
     */
    public static function previewServerRule(string $server, string $pattern): array
    {
        $pattern = self::normalizePostPattern($pattern);
        $error = self::postPatternError($pattern);
        if ($error !== null) {
            return self::ruleFailure($error, self::serverFileLabel($server));
        }

        return match ($server) {
            'apache' => self::buildApacheRule($pattern),
            'nginx' => self::buildNginxRule($pattern),
            'iis' => self::buildIisRule($pattern),
            default => self::ruleFailure('当前服务器类型不支持自动读取规则文件，请按下方规则手动配置。', self::serverFileLabel($server)),
        };
    }

    /**
     * 按所选服务器写入（或移除）自定义文章规则。
     *
     * @return array{ok: bool, message: string, file: string}
     */
    public static function writeServerRule(string $server, string $pattern): array
    {
        $pattern = self::normalizePostPattern($pattern);
        $preview = self::previewServerRule($server, $pattern);
        if (!$preview['ok']) {
            return self::writeFailure($preview['message'], $preview['file']);
        }
        if (@file_put_contents($preview['path'], $preview['content'], LOCK_EX) === false) {
            return self::writeFailure(
                '服务器文件无法写入。已读取当前服务器文件并在下方复制框生成好完整规则，请复制后手动加入服务器文件。',
                $preview['file']
            );
        }

        return ['ok' => true, 'message' => $preview['message'], 'file' => $preview['file']];
    }

    /**
     * @return array{ok: bool, message: string, file: string, path: string, content: string}
     */
    private static function buildApacheRule(string $pattern): array
    {
        $file = BANQIAO_ROOT . '/.htaccess';
        $content = @file_get_contents($file);
        if (!is_string($content)) {
            return self::ruleFailure('无法读取 Apache 规则文件 .htaccess。', '.htaccess');
        }

        $replacement = '';
        if ($pattern !== '') {
            $regex = self::serverPathRegex($pattern, false);
            if ($regex === null) {
                return self::ruleFailure('文章页 URL 模板无法生成 Apache 规则。', '.htaccess');
            }
            $replacement = "    " . self::APACHE_BEGIN . "\n"
                . "    RewriteRule " . $regex . " index.php [QSA,L]\n"
                . "    " . self::APACHE_END . "\n";
        }

        $blockPattern = '/[ \t]*# BEGIN Banqiao custom post URL\R.*?[ \t]*# END Banqiao custom post URL[ \t]*\R?/s';
        if (preg_match($blockPattern, $content) === 1) {
            $content = preg_replace($blockPattern, $replacement, $content, 1);
        } elseif ($replacement !== '') {
            $needle = "    RewriteCond %{REQUEST_FILENAME} -f [OR]";
            $position = strpos($content, $needle);
            if ($position === false) {
                return self::ruleFailure('无法定位 .htaccess 的前台入口规则，未写入。', '.htaccess');
            }
            $content = substr($content, 0, $position) . $replacement . "\n" . substr($content, $position);
        }
        if (!is_string($content)) {
            return self::ruleFailure('Apache 规则处理失败，未写入。', '.htaccess');
        }

        return [
            'ok' => true,
            'message' => $pattern === '' ? '已移除 Apache 自定义文章规则。' : '已写入 Apache 规则文件 .htaccess。',
            'file' => '.htaccess',
            'path' => $file,
            'content' => $content,
        ];
    }

    /**
     * @return array{ok: bool, message: string, file: string, path: string, content: string}
     */
    private static function buildNginxRule(string $pattern): array
    {
        $file = BANQIAO_STORAGE . '/nginx-custom-rewrite.conf';
        $content = @file_get_contents($file);
        if (!is_string($content)) {
            if (file_exists($file)) {
                return self::ruleFailure(
                    '无法读取 Nginx 规则文件 storage/nginx-custom-rewrite.conf。',
                    'storage/nginx-custom-rewrite.conf'
                );
            }
            $content = '';
        }

        // 兼容旧版被整体覆盖写入的规则块；只移除本程序旧生成的内容，其他规则原样保留。
        $legacyPattern = '/\A(?:\xEF\xBB\xBF)?# Banqiao custom post URL rules \(auto-generated\)\R'
            . '(?:location ~ [^\r\n]* \{\R    rewrite \^ [^\r\n]* last;\R\}\R?)?/';
        if (preg_match($legacyPattern, $content) === 1) {
            $content = preg_replace($legacyPattern, '', $content, 1);
        }

        $replacement = '';
        if ($pattern !== '') {
            $regex = self::serverPathRegex($pattern, true);
            if ($regex === null) {
                return self::ruleFailure('文章页 URL 模板无法生成 Nginx 规则。', 'storage/nginx-custom-rewrite.conf');
            }
            $base = trim(BANQIAO_BASE, '/');
            $target = '/' . ($base === '' ? '' : $base . '/') . 'index.php';
            $replacement = "# BEGIN Banqiao custom post URL\n"
                . "location ~ " . $regex . " {\n"
                . "    rewrite ^ " . $target . " last;\n"
                . "}\n"
                . "# END Banqiao custom post URL\n";
        }

        $blockPattern = '/[ \t]*# BEGIN Banqiao custom post URL\R.*?[ \t]*# END Banqiao custom post URL[ \t]*\R?/s';
        if (preg_match($blockPattern, $content) === 1) {
            $content = preg_replace($blockPattern, $replacement, $content, 1);
        } elseif ($replacement !== '') {
            $content = rtrim($content);
            if ($content !== '') {
                $content .= "\n\n";
            }
            $content .= $replacement;
        }
        if (!is_string($content)) {
            return self::ruleFailure('Nginx 规则处理失败，未写入。', 'storage/nginx-custom-rewrite.conf');
        }

        return [
            'ok' => true,
            'message' => $pattern === ''
                ? '已移除 Nginx 自定义文章规则。'
                : '已写入 Nginx 规则文件 storage/nginx-custom-rewrite.conf；Nginx 配置需 include 该文件并重载后生效。',
            'file' => 'storage/nginx-custom-rewrite.conf',
            'path' => $file,
            'content' => $content,
        ];
    }

    /**
     * @return array{ok: bool, message: string, file: string, path: string, content: string}
     */
    private static function buildIisRule(string $pattern): array
    {
        $file = BANQIAO_ROOT . '/web.config';
        $content = @file_get_contents($file);
        if (!is_string($content)) {
            return self::ruleFailure('无法读取 IIS 规则文件 web.config。', 'web.config');
        }

        $replacement = '';
        if ($pattern !== '') {
            $regex = self::serverPathRegex($pattern, false);
            if ($regex === null) {
                return self::ruleFailure('文章页 URL 模板无法生成 IIS 规则。', 'web.config');
            }
            $escaped = htmlspecialchars($regex, ENT_QUOTES | ENT_XML1, 'UTF-8');
            $replacement = "                " . self::XML_BEGIN . "\n"
                . "                <rule name=\"Banqiao custom post URL\" stopProcessing=\"true\">\n"
                . "                    <match url=\"" . $escaped . "\" />\n"
                . "                    <action type=\"Rewrite\" url=\"index.php\" appendQueryString=\"true\" />\n"
                . "                </rule>\n"
                . "                " . self::XML_END . "\n";
        }

        $blockPattern = '/[ \t]*<!-- BEGIN Banqiao custom post URL -->'
            . '.*?<!-- END Banqiao custom post URL -->[ \t]*\R?/s';
        if (preg_match($blockPattern, $content) === 1) {
            $content = preg_replace($blockPattern, $replacement, $content, 1);
        } elseif ($replacement !== '') {
            $frontController = '<rule name="Banqiao front controller"';
            $position = strpos($content, $frontController);
            if ($position === false) {
                return self::ruleFailure('无法定位 web.config 的现有规则插入位置，未写入。', 'web.config');
            }
            $lineStart = strrpos(substr($content, 0, $position), "\n");
            $insertAt = $lineStart === false ? $position : $lineStart + 1;
            $content = substr($content, 0, $insertAt) . $replacement . substr($content, $insertAt);
        }
        if (!is_string($content)) {
            return self::ruleFailure('IIS 规则处理失败，未写入。', 'web.config');
        }
        $xml = new \DOMDocument();
        if (!@$xml->loadXML($content)) {
            return self::ruleFailure('生成的 IIS web.config 不是有效 XML，未写入。', 'web.config');
        }

        return [
            'ok' => true,
            'message' => $pattern === '' ? '已移除 IIS 自定义文章规则。' : '已写入 IIS 规则文件 web.config。',
            'file' => 'web.config',
            'path' => $file,
            'content' => $content,
        ];
    }

    private static function serverPathRegex(string $pattern, bool $nginx): ?string
    {
        $body = self::pathRegexBody(self::pathTemplate($pattern), false);
        if ($body === null) {
            return null;
        }
        if ($nginx) {
            $base = trim(BANQIAO_BASE, '/');
            $prefix = $base === '' ? '/' : '/' . $base . '/';

            return '^' . preg_quote($prefix, '~') . $body . '$';
        }

        return '^' . $body . '$';
    }

    private static function serverFileLabel(string $server): string
    {
        return match ($server) {
            'apache' => '.htaccess',
            'nginx' => 'storage/nginx-custom-rewrite.conf',
            'iis' => 'web.config',
            'lighttpd' => 'lighttpd.conf',
            default => '',
        };
    }

    private static function pathTemplate(string $pattern): string
    {
        $path = (string) preg_replace('/^\{%host%\}/u', '', $pattern, 1);

        return ltrim($path, '/');
    }

    private static function pathRegexBody(string $pathTemplate, bool $named): ?string
    {
        $parts = preg_split('/(\{%[^{}]+%\})/u', $pathTemplate, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return null;
        }
        $body = '';
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            if (preg_match('/^\{%([a-z]+)%}$/u', $part, $match) === 1) {
                if ($match[1] === 'id') {
                    $body .= $named ? '(?P<id>[1-9][0-9]*)' : '([1-9][0-9]*)';
                } elseif ($match[1] === 'slug') {
                    $body .= $named ? '(?P<slug>[a-z0-9]+(?:-[a-z0-9]+)*)' : '([a-z0-9]+(?:-[a-z0-9]+)*)';
                } else {
                    return null;
                }
            } else {
                $body .= preg_quote($part, '~');
            }
        }

        return $body;
    }

    /**
     * @return array{ok: false, message: string, file: string, path: string, content: string}
     */
    private static function ruleFailure(string $message, string $file = ''): array
    {
        return ['ok' => false, 'message' => $message, 'file' => $file, 'path' => '', 'content' => ''];
    }

    /**
     * @return array{ok: false, message: string, file: string}
     */
    private static function writeFailure(string $message, string $file = ''): array
    {
        return ['ok' => false, 'message' => $message, 'file' => $file];
    }
}
