<?php

declare(strict_types=1);

namespace Banqiao\System;

/**
 * 在目标页面中检测指向本站的友情链接。
 *
 * 仅允许公网 HTTP(S) 目标，并在请求时固定已验证的 IP，防止 SSRF 与 DNS 重绑定。
 */
final class RemoteLinkChecker
{
    private const MAX_BYTES = 1048576;
    private const MAX_REDIRECTS = 3;

    /**
     * @return array{ok: bool, result: string, message: string}
     */
    public static function checkBacklink(string $pageUrl, string $siteUrl): array
    {
        $pageUrl = trim($pageUrl);
        if (self::validatePublicUrl($pageUrl) === null) {
            return ['ok' => false, 'result' => 'invalid', 'message' => '待检查页面不是可访问的公网 http(s) 地址。'];
        }
        if (parse_url($siteUrl, PHP_URL_HOST) === null) {
            return ['ok' => false, 'result' => 'invalid', 'message' => '本站地址配置无效，无法检测友情链接。'];
        }

        $fetch = self::fetch($pageUrl);
        if (!$fetch['ok']) {
            return ['ok' => false, 'result' => 'unreachable', 'message' => $fetch['message']];
        }
        if (self::containsSiteLink($fetch['body'], $fetch['final_url'], $siteUrl)) {
            return ['ok' => true, 'result' => 'ok', 'message' => '已在该页面检测到指向本站的链接。'];
        }

        return ['ok' => false, 'result' => 'missing', 'message' => '未在目标页面检测到指向 ' . $siteUrl . ' 的链接。'];
    }

    public static function isHttpUrl(string $url): bool
    {
        if ($url === '' || strlen($url) > 500) {
            return false;
        }
        if (preg_match('/[\x00-\x20\x7F]/', $url) === 1) {
            return false;
        }
        if (preg_match('/[^A-Za-z0-9\-._~:\/?#\[\]@!$&()*+,;=%]/', $url) === 1) {
            return false;
        }
        if (preg_match('/%(?![0-9A-Fa-f]{2})/', $url) === 1 || str_contains($url, '\\')) {
            return false;
        }
        if (preg_match('~^https?://~i', $url) !== 1) {
            return false;
        }
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return false;
        }
        if (isset($parts['port']) && ((int) $parts['port'] < 1 || (int) $parts['port'] > 65535)) {
            return false;
        }
        $host = strtolower(trim((string) $parts['host'], '[]'));
        if ($host === '' || strlen($host) > 253) {
            return false;
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return true;
        }
        if (!str_contains($host, '.') || str_ends_with($host, '.')) {
            return false;
        }
        foreach (explode('.', $host) as $label) {
            if (preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $label) !== 1) {
                return false;
            }
        }

        return true;
    }

    private static function validatePublicUrl(string $url): ?string
    {
        if (!self::isHttpUrl($url) || str_contains($url, "\0")) {
            return null;
        }
        $parts = parse_url($url);
        if (!is_array($parts) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        $host = trim((string) ($parts['host'] ?? ''), '[]');
        $ips = self::resolveHost($host);
        if ($ips === []) {
            return null;
        }
        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) {
                return null;
            }
        }

        return $url;
    }

    /**
     * @return list<string>
     */
    private static function resolveHost(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }
        $ips = [];
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $record) {
                if (!empty($record['ip'])) {
                    $ips[] = (string) $record['ip'];
                } elseif (!empty($record['ipv6'])) {
                    $ips[] = (string) $record['ipv6'];
                }
            }
        }
        if ($ips === []) {
            $ips = @gethostbynamel($host) ?: [];
        }

        return array_values(array_unique($ips));
    }

    private static function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        if (str_starts_with(strtolower($ip), '::ffff:')) {
            return false;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $long = ip2long($ip);
            if ($long === false) {
                return false;
            }
            $first = ($long >> 24) & 0xFF;
            $second = ($long >> 16) & 0xFF;
            if (
                $first === 0 || $first === 10 || $first === 127
                || ($first === 100 && $second >= 64 && $second <= 127)
                || ($first === 169 && $second === 254)
                || ($first === 172 && $second >= 16 && $second <= 31)
                || ($first === 192 && $second === 168)
                || $first >= 224
            ) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array{ok: bool, body: string, final_url: string, message: string}
     */
    private static function fetch(string $url): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'body' => '', 'final_url' => $url, 'message' => '服务器未启用 cURL，无法自动检测链接。'];
        }
        $current = $url;
        for ($redirect = 0; $redirect <= self::MAX_REDIRECTS; $redirect++) {
            if (self::validatePublicUrl($current) === null) {
                return ['ok' => false, 'body' => '', 'final_url' => $current, 'message' => '目标地址未通过公网安全校验。'];
            }
            $parts = parse_url($current);
            $host = trim((string) ($parts['host'] ?? ''), '[]');
            $port = (int) ($parts['port'] ?? (strtolower((string) ($parts['scheme'] ?? '')) === 'https' ? 443 : 80));
            $ips = self::resolveHost($host);
            if ($ips === []) {
                return ['ok' => false, 'body' => '', 'final_url' => $current, 'message' => '无法解析目标域名。'];
            }
            $ip = $ips[0];
            $resolve = $host . ':' . $port . ':' . $ip;
            $headers = [];
            $body = '';
            $ch = curl_init($current);
            if ($ch === false) {
                return ['ok' => false, 'body' => '', 'final_url' => $current, 'message' => '无法初始化 cURL。'];
            }
            $caBundle = BANQIAO_SYSTEM . '/certs/cacert.pem';
            $options = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_TIMEOUT => 8,
                CURLOPT_USERAGENT => 'Banqiao-LinkChecker/1.0',
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_RESOLVE => [$resolve],
                CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$headers): int {
                    $length = strlen($line);
                    if (str_contains($line, ':')) {
                        [$name, $value] = explode(':', $line, 2);
                        $headers[strtolower(trim($name))] = trim($value);
                    }

                    return $length;
                },
                CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$body): int {
                    if (strlen($body) + strlen($chunk) > self::MAX_BYTES) {
                        return 0;
                    }
                    $body .= $chunk;

                    return strlen($chunk);
                },
            ];
            if (is_file($caBundle) && is_readable($caBundle)) {
                $options[CURLOPT_CAINFO] = $caBundle;
            }
            if (defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
                $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
            }
            curl_setopt_array($ch, $options);
            $executed = curl_exec($ch);
            $errno = curl_errno($ch);
            $curlError = curl_error($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);

            if ($executed === false && $errno !== 23) {
                $sslFailure = in_array($errno, [35, 51, 53, 54, 58, 59, 60, 66, 77, 83, 90, 91], true);
                $detail = trim($curlError);
                $message = $sslFailure
                    ? '目标网站 HTTPS 证书校验失败（cURL ' . $errno . '）'
                    : '目标网站无法访问（连接失败或超时，cURL ' . $errno . '）';
                if ($detail !== '') {
                    $message .= '：' . mb_substr($detail, 0, 160);
                }
                return [
                    'ok' => false,
                    'body' => '',
                    'final_url' => $current,
                    'message' => $message,
                ];
            }
            if ($errno === 23) {
                return ['ok' => false, 'body' => '', 'final_url' => $current, 'message' => '目标页面内容过大，无法检测。'];
            }
            if ($status >= 300 && $status < 400 && isset($headers['location']) && $redirect < self::MAX_REDIRECTS) {
                $next = self::resolveUrl($headers['location'], $current);
                if ($next === '') {
                    break;
                }
                $current = $next;
                continue;
            }
            if ($status < 200 || $status >= 400) {
                return [
                    'ok' => false,
                    'body' => '',
                    'final_url' => $current,
                    'message' => '目标页面返回 HTTP ' . $status . '。',
                ];
            }
            if ($body === '') {
                return ['ok' => false, 'body' => '', 'final_url' => $current, 'message' => '目标页面没有可检查的内容。'];
            }

            return ['ok' => true, 'body' => $body, 'final_url' => $current, 'message' => ''];
        }

        return ['ok' => false, 'body' => '', 'final_url' => $current, 'message' => '目标页面重定向次数过多。'];
    }

    private static function containsSiteLink(string $html, string $baseUrl, string $siteUrl): bool
    {
        $document = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML(
            '<?xml encoding="utf-8" ?>' . $html,
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$loaded) {
            return false;
        }

        foreach ($document->getElementsByTagName('a') as $anchor) {
            $href = trim($anchor->getAttribute('href'));
            if ($href === '') {
                continue;
            }
            $absolute = self::resolveUrl($href, $baseUrl);
            if ($absolute !== '' && self::isSiteUrl($absolute, $siteUrl)) {
                return true;
            }
        }

        return false;
    }

    private static function isSiteUrl(string $url, string $siteUrl): bool
    {
        $target = parse_url($url);
        $site = parse_url($siteUrl);
        if (!is_array($target) || !is_array($site)) {
            return false;
        }
        $scheme = strtolower((string) ($target['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return false;
        }
        $targetHost = strtolower(trim((string) ($target['host'] ?? ''), '.'));
        $siteHost = strtolower(trim((string) ($site['host'] ?? ''), '.'));
        $siteAlt = str_starts_with($siteHost, 'www.') ? substr($siteHost, 4) : 'www.' . $siteHost;
        if ($targetHost !== $siteHost && $targetHost !== $siteAlt) {
            return false;
        }
        if (isset($target['port']) || isset($site['port'])) {
            $targetPort = (int) ($target['port'] ?? ($scheme === 'https' ? 443 : 80));
            $siteScheme = strtolower((string) ($site['scheme'] ?? 'http'));
            $sitePort = (int) ($site['port'] ?? ($siteScheme === 'https' ? 443 : 80));
            if ($targetPort !== $sitePort) {
                return false;
            }
        }
        $targetPath = rtrim((string) ($target['path'] ?? ''), '/');
        $sitePath = rtrim((string) ($site['path'] ?? ''), '/');

        return $targetPath === $sitePath;
    }

    private static function resolveUrl(string $reference, string $base): string
    {
        $reference = trim(html_entity_decode($reference, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($reference === '') {
            return '';
        }
        if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $reference) === 1) {
            return $reference;
        }
        $parts = parse_url($base);
        if (!is_array($parts) || empty($parts['host'])) {
            return '';
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? 'http'));
        $authority = $scheme . '://' . $parts['host'];
        if (isset($parts['port'])) {
            $authority .= ':' . (int) $parts['port'];
        }
        if (str_starts_with($reference, '//')) {
            return $scheme . ':' . $reference;
        }
        if (str_starts_with($reference, '/')) {
            return $authority . $reference;
        }
        $basePath = (string) ($parts['path'] ?? '/');
        if (str_starts_with($reference, '?')) {
            return $authority . $basePath . $reference;
        }
        $directory = substr($basePath, 0, (int) strrpos($basePath, '/') + 1);
        if ($directory === '') {
            $directory = '/';
        }

        return $authority . $directory . $reference;
    }
}
