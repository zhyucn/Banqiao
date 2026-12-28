<?php
/**
 * 网站安全工具类（system/lib/Security.php）。
 *
 * 职责：
 * 1. 后台登录验证码与前台评论验证码：生成 SVG 图形验证码并存入会话，校验后一次性销毁；
 * 2. 调试模式开关读取：开启后在引导阶段打开 PHP 错误显示；
 * 3. 后台 IP 地区限制：读取允许地区、查询当前公网 IP 归属地并判断是否允许访问后台。
 *
 * @package Banqiao
 */

declare(strict_types=1);

namespace Banqiao;

// 防止绕过入口直接请求类文件：必须由已定义根目录的入口脚本加载。
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

final class Security
{
    /** 验证码有效期（秒）。 */
    private const CAPTCHA_TTL = 300;

    /** IP 归属地会话缓存有效期（秒）。 */
    private const GEO_CACHE_TTL = 21600;

    /**
     * 当前请求内的地区限制结果缓存，避免同一次请求重复查询公网接口。
     *
     * @var array<string,mixed>|null
     */
    private static ?array $regionStatusCache = null;

    /**
     * 禁止实例化工具类。
     */
    private function __construct()
    {
    }

    /**
     * 是否开启后台登录验证码。
     *
     * @return bool 开启返回 true
     */
    public static function isLoginCaptchaEnabled(): bool
    {
        return setting('security_login_captcha', '0') === '1';
    }

    /**
     * 是否开启前台评论验证码。
     *
     * @return bool 开启返回 true
     */
    public static function isCommentCaptchaEnabled(): bool
    {
        return setting('security_comment_captcha', '0') === '1';
    }

    /**
     * 当前访问者是否需要填写评论验证码：开启评论验证码且未登录后台时需要，已登录管理员回复留言时跳过。
     *
     * @return bool 需要验证码返回 true
     */
    public static function commentCaptchaRequired(): bool
    {
        return self::isCommentCaptchaEnabled() && !Auth::check();
    }

    /**
     * 是否开启调试模式。
     *
     * @return bool 开启返回 true
     */
    public static function isDebugMode(): bool
    {
        return setting('security_debug_mode', '0') === '1';
    }

    /**
     * 生成指定场景的图形验证码，把验证码写入会话并返回 SVG 图片的 data URI。
     *
     * 场景值：login（后台登录）、comment（前台评论）。每次调用都会覆盖旧验证码，
     * 页面刷新即可获得新图片；图片以 data:image/svg+xml 内联输出，不依赖 GD 扩展与外链。
     *
     * @param string $scene 验证码场景标识
     * @return string SVG 图片 data URI
     */
    public static function newCaptcha(string $scene): string
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code = '';
        $max = strlen($chars) - 1;
        for ($i = 0; $i < 4; $i++) {
            $code .= $chars[random_int(0, $max)];
        }
        if (!isset($_SESSION['_banqiao_captcha']) || !is_array($_SESSION['_banqiao_captcha'])) {
            $_SESSION['_banqiao_captcha'] = [];
        }
        $_SESSION['_banqiao_captcha'][$scene] = [
            'code' => $code,
            'expires' => time() + self::CAPTCHA_TTL,
        ];
        $svg = self::buildCaptchaSvg($code);
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    /**
     * 校验并消费指定场景的验证码：无论成功失败都只允许使用一次，过期视为失败。
     *
     * @param string $scene 验证码场景标识
     * @param string $input 用户输入
     * @return bool 校验通过返回 true
     */
    public static function verifyCaptcha(string $scene, string $input): bool
    {
        $entry = $_SESSION['_banqiao_captcha'][$scene] ?? null;
        unset($_SESSION['_banqiao_captcha'][$scene]);
        if (!is_array($entry)) {
            return false;
        }
        if ((int) ($entry['expires'] ?? 0) < time()) {
            return false;
        }
        $normalized = strtoupper((string) preg_replace('/\s+/u', '', trim($input)));
        if ($normalized === '') {
            return false;
        }
        return hash_equals((string) ($entry['code'] ?? ''), $normalized);
    }

    /**
     * 生成验证码 SVG 字符串：浅色玻璃底、随机干扰线与噪点、四个随机抖动旋转的字符。
     *
     * @param string $code 四位验证码
     * @return string SVG 字符串
     */
    private static function buildCaptchaSvg(string $code): string
    {
        $width = 120;
        $height = 40;
        $palette = ['#2f4b61', '#3c6694', '#365a80', '#28465c'];
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $width . '" height="' . $height . '" viewBox="0 0 120 40">';
        $svg .= '<rect width="120" height="40" rx="8" fill="#eef3f7"/>';
        // 干扰线：5 条随机斜线，降低自动识别成功率。
        for ($i = 0; $i < 5; $i++) {
            $x1 = random_int(0, 40);
            $y1 = random_int(0, $height);
            $x2 = random_int(80, $width);
            $y2 = random_int(0, $height);
            $color = $palette[random_int(0, count($palette) - 1)];
            $svg .= '<line x1="' . $x1 . '" y1="' . $y1 . '" x2="' . $x2 . '" y2="' . $y2 . '" stroke="' . $color . '" stroke-width="1.2" stroke-opacity=".32"/>';
        }
        // 噪点：14 个随机小圆点。
        for ($i = 0; $i < 14; $i++) {
            $cx = random_int(4, $width - 4);
            $cy = random_int(4, $height - 4);
            $color = $palette[random_int(0, count($palette) - 1)];
            $svg .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . random_int(1, 2) . '" fill="' . $color . '" fill-opacity=".35"/>';
        }
        // 字符：按从左到右等距排布，逐字随机上下偏移、旋转与小范围颜色变化。
        $len = strlen($code);
        for ($i = 0; $i < $len; $i++) {
            $char = $code[$i];
            $x = 17 + $i * 28 + random_int(-2, 2);
            $y = 28 + random_int(-4, 3);
            $angle = random_int(-16, 16);
            $color = $palette[random_int(0, count($palette) - 1)];
            $svg .= '<text x="' . $x . '" y="' . $y . '" fill="' . $color . '" font-family="Arial,Helvetica,sans-serif" font-size="23" font-weight="700" text-anchor="middle" transform="rotate(' . $angle . ' ' . $x . ' ' . $y . ')">' . $char . '</text>';
        }
        $svg .= '</svg>';
        return $svg;
    }

    /**
     * 读取允许的后台访问地区关键词列表：支持逗号、顿号、分号、换行或空格分隔。
     *
     * @param string $raw 后台保存的原始地区文本
     * @return list<string> 去重后的关键词列表
     */
    public static function regionKeywords(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }
        $parts = preg_split('/[\s,，、;；]+/u', $raw) ?: [];
        $list = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part !== '' && !in_array($part, $list, true)) {
                $list[] = $part;
            }
        }
        return array_slice($list, 0, 20);
    }

    /**
     * 获取当前访问者的公网 IP（仅取 REMOTE_ADDR，不信任可伪造的转发头）。
     *
     * @return string 合法 IP 或空字符串
     */
    public static function clientIp(): string
    {
        $ip = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '';
    }

    /**
     * 查询指定 IP 的归属地信息：优先 ip-api.com（中文），失败回退 ipwho.is（HTTPS），会话缓存 6 小时。
     *
     * @param string $ip IPv4 或 IPv6 地址
     * @return array{ok:bool,country:string,region:string,city:string,country_code:string,error:string} 查询结果
     */
    public static function lookupIp(string $ip): array
    {
        $empty = ['ok' => false, 'country' => '', 'region' => '', 'city' => '', 'country_code' => '', 'error' => ''];
        if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            $empty['error'] = '无法识别有效的访问 IP';
            return $empty;
        }
        // 内网与保留地址无法通过公网归属地接口查询，直接返回明确错误。
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            $empty['error'] = '本地或内网 IP 无法查询归属地';
            return $empty;
        }
        $cached = $_SESSION['_banqiao_geo'][$ip] ?? null;
        if (is_array($cached) && (int) ($cached['expires'] ?? 0) >= time() && is_array($cached['data'] ?? null)) {
            return $cached['data'];
        }

        $result = self::lookupViaIpApi($ip);
        if ($result['ok'] !== true) {
            $result = self::lookupViaIpWho($ip);
        }
        if ($result['ok'] === true) {
            $_SESSION['_banqiao_geo'][$ip] = ['data' => $result, 'expires' => time() + self::GEO_CACHE_TTL];
        }
        return $result;
    }

    /**
     * 使用 ip-api.com 查询 IPv4/IPv6 归属地（中文返回）。
     *
     * @param string $ip 公网 IP
     * @return array{ok:bool,country:string,region:string,city:string,country_code:string,error:string} 查询结果
     */
    private static function lookupViaIpApi(string $ip): array
    {
        $url = 'http://ip-api.com/json/' . rawurlencode($ip) . '?lang=zh-CN&fields=status,message,country,countryCode,regionName,city,query';
        $data = self::httpGetJson($url);
        if (!is_array($data) || (string) ($data['status'] ?? '') !== 'success') {
            return ['ok' => false, 'country' => '', 'region' => '', 'city' => '', 'country_code' => '', 'error' => 'ip-api.com 查询失败'];
        }
        return [
            'ok' => true,
            'country' => trim((string) ($data['country'] ?? '')),
            'region' => trim((string) ($data['regionName'] ?? '')),
            'city' => trim((string) ($data['city'] ?? '')),
            'country_code' => strtoupper(trim((string) ($data['countryCode'] ?? ''))),
            'error' => '',
        ];
    }

    /**
     * 备用：使用 ipwho.is（HTTPS）查询归属地。
     *
     * @param string $ip 公网 IP
     * @return array{ok:bool,country:string,region:string,city:string,country_code:string,error:string} 查询结果
     */
    private static function lookupViaIpWho(string $ip): array
    {
        $url = 'https://ipwho.is/' . rawurlencode($ip) . '?lang=zh-CN';
        $data = self::httpGetJson($url);
        if (!is_array($data) || ($data['success'] ?? false) !== true) {
            return ['ok' => false, 'country' => '', 'region' => '', 'city' => '', 'country_code' => '', 'error' => '归属地查询接口请求失败，请稍后重试'];
        }
        return [
            'ok' => true,
            'country' => trim((string) ($data['country'] ?? '')),
            'region' => trim((string) ($data['region'] ?? '')),
            'city' => trim((string) ($data['city'] ?? '')),
            'country_code' => strtoupper(trim((string) ($data['country_code'] ?? ''))),
            'error' => '',
        ];
    }

    /**
     * 请求 JSON 接口：优先 cURL，失败或未启用时回退 allow_url_fopen。
     *
     * @param string $url 请求地址
     * @return array<string,mixed>|null 解析后的数组，失败返回 null
     */
    private static function httpGetJson(string $url): ?array
    {
        $body = false;
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch !== false) {
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT => 4,
                    CURLOPT_TIMEOUT => 6,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_USERAGENT => 'Banqiao/1.0',
                    CURLOPT_HTTPHEADER => ['Accept: application/json'],
                ]);
                $body = curl_exec($ch);
                curl_close($ch);
            }
        } elseif (filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
            $context = stream_context_create([
                'http' => ['method' => 'GET', 'timeout' => 6, 'header' => "Accept: application/json\r\n", 'user_agent' => 'Banqiao/1.0'],
                'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
            ]);
            $body = @file_get_contents($url, false, $context);
        }
        if (!is_string($body) || $body === '') {
            return null;
        }
        $decoded = json_decode($body, true);
        return is_array($decoded) ? $decoded : null;
    }

    /**
     * 判断归属地信息是否匹配任一地区关键词：可匹配国家、省份/州、城市或国家代码（如 CN）。
     *
     * 例如关键词“中国”匹配 country=中国，“四川”匹配 region=四川省，“成都”匹配 city=成都市。
     *
     * @param array{country:string,region:string,city:string,country_code:string} $geo 归属地信息
     * @param list<string> $keywords 地区关键词
     * @return bool 匹配返回 true
     */
    public static function matchRegion(array $geo, array $keywords): bool
    {
        foreach ($keywords as $keyword) {
            $keyword = trim($keyword);
            if ($keyword === '') {
                continue;
            }
            $code = (string) ($geo['country_code'] ?? '');
            if ($code !== '' && strcasecmp($keyword, $code) === 0) {
                return true;
            }
            foreach (['country', 'region', 'city'] as $field) {
                $value = (string) ($geo[$field] ?? '');
                if ($value !== '' && mb_stripos($value, $keyword, 0, 'UTF-8') !== false) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * 格式化归属地为“国家 省份 城市”可读文本。
     *
     * @param array{country:string,region:string,city:string} $geo 归属地信息
     * @return string 可读归属地
     */
    public static function formatGeo(array $geo): string
    {
        $parts = [];
        foreach (['country', 'region', 'city'] as $field) {
            $value = trim((string) ($geo[$field] ?? ''));
            if ($value !== '' && !in_array($value, $parts, true)) {
                $parts[] = $value;
            }
        }
        return $parts === [] ? '未知' : implode(' ', $parts);
    }

    /**
     * 用给定的地区关键词检查当前访问 IP 是否允许访问后台。
     *
     * @param list<string> $keywords 地区关键词列表
     * @return array{allowed:bool,ip:string,geo:array<string,string>|null,message:string} 检查结果
     */
    public static function evaluateCurrentIp(array $keywords): array
    {
        $ip = self::clientIp();
        if ($ip === '') {
            return ['allowed' => false, 'ip' => '', 'geo' => null, 'message' => '无法识别当前访问 IP，已拒绝访问后台。'];
        }
        $geo = self::lookupIp($ip);
        if ($geo['ok'] !== true) {
            return ['allowed' => false, 'ip' => $ip, 'geo' => null, 'message' => '无法获取当前 IP（' . $ip . '）的归属地：' . $geo['error'] . '，已拒绝访问后台。'];
        }
        $allowed = self::matchRegion($geo, $keywords);
        $place = self::formatGeo($geo);
        $kwText = implode('、', $keywords);
        if ($allowed) {
            $message = '当前 IP（' . $ip . '，归属地：' . $place . '）在允许的地区（' . $kwText . '）内，允许访问后台。';
        } else {
            $message = '当前 IP（' . $ip . '，归属地：' . $place . '）不在允许的后台访问地区（' . $kwText . '）内，禁止登录后台。';
        }
        return ['allowed' => $allowed, 'ip' => $ip, 'geo' => $geo, 'message' => $message];
    }

    /**
     * 获取后台 IP 地区限制的当前状态（同一次请求缓存结果）：未开启时直接放行，开启时按公网归属地判断。
     *
     * 开启限制且未配置地区、无法查询归属地或归属地不匹配时均返回 allowed=false（安全优先）。
     *
     * @return array{restricted:bool,allowed:bool,ip:string,keywords:list<string>,geo:array<string,string>|null,message:string} 状态数组
     */
    public static function adminRegionStatus(): array
    {
        if (self::$regionStatusCache !== null) {
            return self::$regionStatusCache;
        }
        $ip = self::clientIp();
        $keywords = self::regionKeywords(setting('security_admin_region', ''));
        $restricted = setting('security_admin_region_enabled', '0') === '1';
        if (!$restricted) {
            self::$regionStatusCache = ['restricted' => false, 'allowed' => true, 'ip' => $ip, 'keywords' => $keywords, 'geo' => null, 'message' => ''];
            return self::$regionStatusCache;
        }
        if ($keywords === []) {
            // 被地区限制拦截时对外只显示统一提示，不暴露服务器配置的地区或访问者归属地信息。
            self::$regionStatusCache = ['restricted' => true, 'allowed' => false, 'ip' => $ip, 'keywords' => [], 'geo' => null, 'message' => '禁止登录。'];
            return self::$regionStatusCache;
        }
        $check = self::evaluateCurrentIp($keywords);
        // 被拦截时只返回“禁止登录。”，不透露当前 IP 归属地、允许地区或查询失败细节，避免被探测站点防火墙规则。
        if ($check['allowed'] !== true) {
            $check['message'] = '禁止登录。';
        }
        self::$regionStatusCache = ['restricted' => true] + $check + ['keywords' => $keywords];
        return self::$regionStatusCache;
    }
}