<?php

declare(strict_types=1);

namespace Banqiao\System;

/**
 * 后台登录 IP 地区查询与允许地区匹配。
 *
 * 仅使用服务端看到的 REMOTE_ADDR，不信任可伪造的转发头。
 * 公网 IP 地区通过 ipwho.is 查询并缓存 24 小时；本机与内网 IP 始终允许。
 */
final class IpRegion
{
    private const CACHE_TTL = 86400;

    /**
     * @return array{
     *     ok: bool,
     *     country: string,
     *     region: string,
     *     city: string,
     *     local: bool,
     *     label: string,
     *     message: string
     * }
     */
    public static function lookup(string $ip): array
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return self::failure('IP 地址无效，无法识别所在地。');
        }
        if (
            filter_var(
                $ip,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            ) === false
        ) {
            return [
                'ok' => true,
                'country' => '本地网络',
                'region' => '',
                'city' => '',
                'local' => true,
                'label' => '本地网络（始终允许）',
                'message' => '',
            ];
        }

        $cacheFile = BANQIAO_STORAGE . '/cache/ip-region-' . hash('sha256', $ip) . '.json';
        if (is_file($cacheFile)) {
            $cached = json_decode((string) @file_get_contents($cacheFile), true);
            if (
                is_array($cached)
                && ($cached['ok'] ?? false) === true
                && time() - (int) ($cached['checked'] ?? 0) < self::CACHE_TTL
                && isset($cached['country'], $cached['region'], $cached['city'])
            ) {
                $cached['local'] = false;
                $cached['label'] = self::label($cached);
                $cached['message'] = '';
                unset($cached['checked']);

                return $cached;
            }
        }

        if (!function_exists('curl_init')) {
            return self::failure('服务器未启用 cURL，无法查询 IP 所在地。');
        }
        $ch = curl_init('https://ipwho.is/' . rawurlencode($ip) . '?lang=zh-CN');
        if ($ch === false) {
            return self::failure('无法初始化 IP 地区查询。');
        }
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 2,
            CURLOPT_USERAGENT => 'Banqiao/' . BANQIAO_VERSION . ' (IP region lookup)',
        ];
        $caBundle = BANQIAO_SYSTEM . '/certs/cacert.pem';
        if (is_file($caBundle) && is_readable($caBundle)) {
            $options[CURLOPT_CAINFO] = $caBundle;
        }
        curl_setopt_array($ch, $options);
        $body = curl_exec($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if (!is_string($body) || $status < 200 || $status >= 300) {
            return self::failure(
                '暂时无法查询 IP 所在地' . ($error !== '' ? '：' . mb_substr($error, 0, 120) : '。')
            );
        }
        $data = json_decode($body, true);
        if (!is_array($data) || ($data['success'] ?? false) !== true) {
            $apiMessage = is_array($data) ? (string) ($data['message'] ?? '') : '';

            return self::failure(
                '无法识别 IP 所在地' . ($apiMessage !== '' ? '：' . mb_substr($apiMessage, 0, 120) : '。')
            );
        }
        $country = trim((string) ($data['country'] ?? ''));
        $region = trim((string) ($data['region'] ?? ''));
        $city = trim((string) ($data['city'] ?? ''));
        if ($country === '' && $region === '' && $city === '') {
            return self::failure('IP 地区查询结果为空，无法识别所在地。');
        }
        $result = [
            'ok' => true,
            'country' => $country,
            'region' => $region,
            'city' => $city,
            'local' => false,
            'label' => '',
            'message' => '',
        ];
        $result['label'] = self::label($result);
        @mkdir(dirname($cacheFile), 0700, true);
        @file_put_contents(
            $cacheFile,
            json_encode($result + ['checked' => time()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            LOCK_EX
        );

        return $result;
    }

    /**
     * @param array<string, mixed> $location
     */
    public static function label(array $location): string
    {
        if (($location['local'] ?? false) === true) {
            return '本地网络（始终允许）';
        }
        if (!($location['ok'] ?? false)) {
            return '未知地区';
        }
        $parts = [];
        foreach (['country', 'region', 'city'] as $key) {
            $value = trim((string) ($location[$key] ?? ''));
            if ($value !== '' && !in_array($value, $parts, true)) {
                $parts[] = $value;
            }
        }

        return $parts === [] ? '未知地区' : implode(' / ', $parts);
    }

    /**
     * 解析用户填写的地区关键词。
     *
     * @return list<string>
     */
    public static function keywords(string $value): array
    {
        $parts = preg_split('/[\s,，、;；|]+/u', trim($value), -1, PREG_SPLIT_NO_EMPTY);
        $keywords = [];
        foreach (is_array($parts) ? $parts : [] as $part) {
            $part = mb_strtolower(trim((string) $part), 'UTF-8');
            $aliases = [
                '中国大陆' => '中国',
                '中国内地' => '中国',
                '中华人民共和国' => '中国',
                '国内' => '中国',
                'cn' => '中国',
                'china' => '中国',
            ];
            $part = $aliases[$part] ?? $part;
            if ($part !== '') {
                $keywords[] = $part;
            }
        }

        return array_values(array_unique($keywords));
    }

    /**
     * @return array{allowed: bool, label: string, message: string}
     */
    public static function authorize(string $ip, string $allowedRegions): array
    {
        $location = self::lookup($ip);
        if (!$location['ok']) {
            return [
                'allowed' => false,
                'label' => self::label($location),
                'message' => $location['message'],
            ];
        }
        if ($location['local'] === true) {
            return ['allowed' => true, 'label' => $location['label'], 'message' => ''];
        }
        $haystack = mb_strtolower(
            implode(' ', [$location['country'], $location['region'], $location['city']]),
            'UTF-8'
        );
        foreach (self::keywords($allowedRegions) as $keyword) {
            if (mb_strpos($haystack, $keyword) !== false) {
                return ['allowed' => true, 'label' => $location['label'], 'message' => ''];
            }
        }

        return [
            'allowed' => false,
            'label' => $location['label'],
            'message' => '当前 IP 所在地区（' . $location['label'] . '）不在后台登录允许范围内。',
        ];
    }

    /**
     * @return array{
     *     ok: false,
     *     country: string,
     *     region: string,
     *     city: string,
     *     local: false,
     *     label: string,
     *     message: string
     * }
     */
    private static function failure(string $message): array
    {
        return [
            'ok' => false,
            'country' => '',
            'region' => '',
            'city' => '',
            'local' => false,
            'label' => '未知地区',
            'message' => $message,
        ];
    }
}
