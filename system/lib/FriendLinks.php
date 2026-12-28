<?php
/**
 * 友情链接检测与每周自动检测工具类（system/lib/FriendLinks.php）。
 *
 * 职责：
 * 1. 校验并规范化友情链接地址（仅允许 http/https，禁止内网地址以防 SSRF）；
 * 2. 抓取申请方填写的“包含本站链接的页面地址”，检查页面 a[href] 是否真的指向本站；
 * 3. 批量检测全部未拒绝的友情链接，更新检测结果与检测时间，供后台标红提示（不自动撤下链接）；
 * 4. 注册每周三凌晨 2:00 的自动检测计划任务：仅在后台开启“每周自动检测”后生效，
 *    通过访问触发并在文件锁保护下每次到期只执行一次，兼容虚拟主机无系统 cron 的环境。
 *
 * @package Banqiao
 */

declare(strict_types=1);

namespace Banqiao;

use DateTimeImmutable;

// 防止绕过入口直接请求类文件：必须由已定义根目录的入口脚本加载。
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

final class FriendLinks
{
    /** 单次抓取最多读取的响应字节数，避免超大页面拖慢检测。 */
    private const MAX_BYTES = 614400;

    /** 单次 HTTP 请求超时时间（秒），兼顾慢站点与后台批量检测耗时。 */
    private const TIMEOUT = 6;

    /** 最多跟随的重定向次数，每次重定向后重新做公网地址校验。 */
    private const MAX_REDIRECTS = 3;

    /** 常见多级公共后缀：计算主域名时保留其后一级标签，例如 example.com.cn 的主域名为 example.com.cn。 */
    private const MULTI_PART_SUFFIXES = [
        'com.cn', 'net.cn', 'org.cn', 'gov.cn', 'edu.cn', 'ac.cn',
        'com.hk', 'com.tw', 'com.mo', 'co.uk', 'org.uk', 'ac.uk', 'gov.uk',
        'co.jp', 'ne.jp', 'or.jp', 'ac.jp', 'com.au', 'net.au', 'org.au',
        'com.sg', 'com.my', 'com.br', 'com.mx', 'co.kr', 'co.in', 'co.nz',
        'co.za', 'com.tr', 'com.ru',
    ];

    /**
     * 禁止实例化工具类。
     */
    private function __construct()
    {
    }

    /**
     * 校验并规范化链接地址。
     *
     * 仅允许 http/https 且必须包含主机名，禁止账号密码与空白/引号等控制字符；
     * 返回去除首尾空白后的原地址（保留查询串与锚点），长度超过限制时返回 null。
     *
     * @param string $url 原始地址
     * @param int $maxLength 最大长度（与数据库字段长度一致）
     * @return string|null 合法时返回清理后的地址，否则返回 null
     */
    public static function normalizeUrl(string $url, int $maxLength = 255): ?string
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > $maxLength) {
            return null;
        }
        // 地址中不允许空白、尖括号与引号，避免写入属性或请求头时产生注入风险。
        if (preg_match('~[\s<>"\']~u', $url) === 1) {
            return null;
        }
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }
        $parts = parse_url($url);
        if (!is_array($parts)) {
            return null;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');
        if (($scheme !== 'http' && $scheme !== 'https') || $host === '') {
            return null;
        }
        // 友情链接与头像地址不需要携带账号密码，直接拒绝可疑地址。
        if (isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        return $url;
    }

    /**
     * 提取地址的主域名（顶级域名 + 其前一级标签）：用于判断两个地址是否属于同一主域。
     *
     * 例：www.example.com 与 blog.example.com 均返回 example.com；
     * 对 com.cn、co.uk 等常见多级后缀保留两级，如 news.example.com.cn 返回 example.com.cn；
     * IP 地址原样返回，无法解析时返回空字符串。
     *
     * @param string $url 完整 http/https 地址
     * @return string 小写主域名；无效时返回空字符串
     */
    public static function rootDomain(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (!is_string($host)) {
            return '';
        }
        $host = strtolower(rtrim(trim($host, '[]'), '.'));
        if ($host === '') {
            return '';
        }
        // IP 地址没有主域概念，直接按完整主机名比较。
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return $host;
        }
        $labels = array_values(array_filter(explode('.', $host), static fn (string $label): bool => $label !== ''));
        if (count($labels) < 2) {
            return $host;
        }
        $lastTwo = $labels[count($labels) - 2] . '.' . $labels[count($labels) - 1];
        $keep = in_array($lastTwo, self::MULTI_PART_SUFFIXES, true) ? 3 : 2;
        return implode('.', array_slice($labels, -$keep));
    }

    /**
     * 判断两个地址是否拥有相同的主域名。
     *
     * @param string $urlA 地址 A
     * @param string $urlB 地址 B
     * @return bool 主域名相同返回 true；任一地址无法解析时返回 false
     */
    public static function sameRootDomain(string $urlA, string $urlB): bool
    {
        $rootA = self::rootDomain($urlA);
        $rootB = self::rootDomain($urlB);
        return $rootA !== '' && $rootB !== '' && $rootA === $rootB;
    }

    /**
     * 自动发现网站头像：抓取对方首页 HTML 中声明的 icon/apple-touch-icon，未声明时回退到站点根目录 /favicon.ico。
 *
 * 仅返回经公网校验且确认可访问为图片的地址；找不到、超时或返回非图片时返回空字符串，
 * 由前台回退显示网站名称首字。用于“无头像的友情链接自动获取对方网站头像”功能。
 *
 * @param string $siteUrl 对方网站首页地址
 * @return string 可用的头像地址，未找到返回空字符串
 */
public static function discoverAvatar(string $siteUrl): string
{
    $siteUrl = self::normalizeUrl($siteUrl, 1000);
    if ($siteUrl === null || !self::isPublicHttpUrl($siteUrl)) {
        return '';
    }
    $home = self::fetchWithRedirects($siteUrl);
    if ($home['ok'] !== true || (int) $home['status'] < 200 || (int) $home['status'] >= 300) {
        return '';
    }
    $baseUrl = (string) ($home['url'] ?? '') !== '' ? (string) $home['url'] : $siteUrl;
    $html = (string) $home['body'];
    $candidates = [];
    // 解析首页所有 <link> 标签，收集 rel 含 icon 的图标地址（含 shortcut icon、apple-touch-icon）。
    if (preg_match_all('~<link\b[^>]*>~i', $html, $tags) > 0) {
        foreach ($tags[0] as $tag) {
            if (preg_match('~\brel\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~i', $tag, $rm) !== 1) {
                continue;
            }
            $rel = strtolower(trim((string) ($rm[1] !== '' ? $rm[1] : ($rm[2] !== '' ? $rm[2] : ($rm[3] ?? '')))));
            if (!str_contains($rel, 'icon')) {
                continue;
            }
            if (preg_match('~\bhref\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~i', $tag, $hm) !== 1) {
                continue;
            }
            $href = html_entity_decode(trim((string) ($hm[1] !== '' ? $hm[1] : ($hm[2] !== '' ? $hm[2] : ($hm[3] ?? '')))), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($href === '' || str_starts_with($href, 'data:')) {
                continue;
            }
            $absolute = self::resolveUrl($baseUrl, $href);
            if (self::normalizeUrl($absolute) !== null && !in_array($absolute, $candidates, true)) {
                $candidates[] = $absolute;
            }
        }
    }
    // 回退地址：站点根目录 /favicon.ico。
    $baseParts = parse_url($baseUrl);
    if (is_array($baseParts) && (string) ($baseParts['host'] ?? '') !== '') {
        $origin = strtolower((string) ($baseParts['scheme'] ?? 'https')) . '://' . (string) $baseParts['host'] . (isset($baseParts['port']) ? ':' . (int) $baseParts['port'] : '');
        $fallback = $origin . '/favicon.ico';
        if (!in_array($fallback, $candidates, true)) {
            $candidates[] = $fallback;
        }
    }
    foreach (array_slice($candidates, 0, 5) as $candidate) {
        if (!self::isPublicHttpUrl($candidate)) {
            continue;
        }
        $res = self::fetchWithRedirects($candidate);
        if ($res['ok'] !== true || (int) $res['status'] < 200 || (int) $res['status'] >= 300) {
            continue;
        }
        $body = (string) $res['body'];
        if ($body === '' || !self::looksLikeImage($body)) {
            continue;
        }
        $finalUrl = trim((string) ($res['url'] ?? ''));
        $avatar = self::normalizeUrl($finalUrl !== '' ? $finalUrl : $candidate);
        if ($avatar !== null) {
            return $avatar;
        }
    }
    return '';
}

/**
 * 粗略判断响应内容是否为图片（支持 ICO/PNG/GIF/JPEG/WebP/SVG），避免把 200 的 HTML 错误页当头像。
 *
 * @param string $body 响应体
 * @return bool 是图片返回 true
 */
private static function looksLikeImage(string $body): bool
{
    if (str_starts_with($body, "\x00\x00\x01\x00")) {
        return true;
    }
    if (str_starts_with($body, "\x89PNG\r\n\x1a\n") || str_starts_with($body, 'GIF87a') || str_starts_with($body, 'GIF89a')) {
        return true;
    }
    if (str_starts_with($body, "\xFF\xD8\xFF")) {
        return true;
    }
    if (str_starts_with($body, 'RIFF') && substr($body, 8, 4) === 'WEBP') {
        return true;
    }
    $head = strtolower(ltrim(substr($body, 0, 300)));
    return str_starts_with($head, '<svg') || (str_contains($head, '<svg') && str_contains($head, '</svg>') && !str_contains($head, '<html'));
}

/**
     * 检测单个友情链接的回链页面是否包含指向本站的链接。
     *
     * 返回 state：
     * - ok：抓取成功且页面中存在指向本站的链接；
     * - missing：抓取成功但页面中未找到本站链接；
     * - error：地址非法、内网地址、无法访问、超时或 HTTP 状态异常。
     *
     * @param string $backlinkUrl 包含本站链接的页面地址
     * @return array{state:string,message:string} 检测状态与中文说明
     */
    public static function checkBacklink(string $backlinkUrl): array
    {
        $url = self::normalizeUrl($backlinkUrl);
        if ($url === null) {
            return ['state' => 'error', 'message' => '检测地址格式无效'];
        }
        if (!self::isPublicHttpUrl($url)) {
            return ['state' => 'error', 'message' => '检测地址无法解析或指向内网，已跳过抓取'];
        }
        $response = self::fetchWithRedirects($url);
        if ($response['ok'] !== true) {
            return ['state' => 'error', 'message' => $response['error']];
        }
        $status = (int) $response['status'];
        if ($status < 200 || $status >= 300) {
            return ['state' => 'error', 'message' => '目标页面返回 HTTP ' . $status];
        }
        if (self::htmlContainsSiteLink((string) $response['body'], $url, site_base())) {
            return ['state' => 'ok', 'message' => '检测到指向本站的友情链接'];
        }
        return ['state' => 'missing', 'message' => '页面中未找到指向本站的友情链接'];
    }

    /**
     * 批量检测全部未拒绝的友情链接并写回检测结果。
     *
     * 说明：只更新 check_state / check_message / checked_at，不修改审核状态，也不会自动撤下已通过的链接；
     * 若对方下掉本站链接或检测异常，后台列表根据 check_state 标红展示，由管理员人工决定如何处理。
     *
     * @return array{checked:int,ok:int,missing:int,error:int} 检测统计
     */
    public static function checkAll(): array
    {
        // 后台批量检测可能逐个访问多个站点，适当放宽脚本超时时间（共享主机不允许时静默忽略）。
        @set_time_limit(120);
        $stmt = db()->query("SELECT id, url, avatar_url, backlink_url FROM friend_links WHERE status <> 'rejected' ORDER BY id ASC");
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $update = db()->prepare('UPDATE friend_links SET check_state = :state, check_message = :msg, checked_at = :at, avatar_url = :avatar WHERE id = :id');
        $now = date('Y-m-d H:i:s');
        $counts = ['checked' => 0, 'ok' => 0, 'missing' => 0, 'error' => 0];
        foreach ($rows as $row) {
            // 优先检测申请时填写的回链页面；后台人工添加若未填写回链页，则退化为检测对方首页。
            $target = trim((string) ($row['backlink_url'] ?? '')) !== '' ? (string) $row['backlink_url'] : (string) $row['url'];
            $result = self::checkBacklink($target);
            $state = (string) $result['state'];
            // 无头像的记录在检测时顺带自动获取对方网站头像；已有头像或获取失败时保持原值。
            $avatar = (string) ($row['avatar_url'] ?? '');
            if ($avatar === '') {
                $avatar = self::discoverAvatar((string) $row['url']);
            }
            $update->execute([
                ':state' => $state,
                ':msg' => (string) $result['message'],
                ':at' => $now,
                ':avatar' => $avatar,
                ':id' => (int) $row['id'],
            ]);
            $counts['checked']++;
            $counts[$state]++;
        }
        return $counts;
    }

    /**
     * 注册每周自动检测：只有当后台开启“每周自动检测”时才注册收尾任务。
     *
     * 采用 register_shutdown_function 在页面输出完成后执行，尽量不阻塞访客请求；
     * 每次仅在实际到期（已经过本周三 02:00 且上次执行早于该时间）时检测一次。
     *
     * @return void
     */
    public static function registerAutoCheck(): void
    {
        if (setting('friend_link_weekly_check', '0') !== '1') {
            return;
        }
        register_shutdown_function(static function (): void {
            // PHP-FPM 环境先结束响应，再执行后台检测；其他环境在脚本收尾阶段执行。
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            self::runDueAutoCheck();
        });
    }

    /**
     * 判断是否到了执行每周自动检测的时间，并在文件锁保护下执行一次。
     *
     * 计划时间：每周三凌晨 02:00（使用站点时区）。若服务器在 02:00 无访问，
     * 则在下一次访问（前台或后台）时补执行，并记录本次执行时间，同一周期不会重复执行。
     *
     * @return void
     */
    public static function runDueAutoCheck(): void
    {
        if (setting('friend_link_weekly_check', '0') !== '1') {
            return;
        }
        $due = self::latestDueTimestamp();
        $lastRaw = setting('friend_link_last_auto_check', '');
        $last = $lastRaw !== '' ? strtotime($lastRaw) : false;
        if ($last !== false && $last >= $due) {
            return;
        }
        // 文件锁：避免并发访问同时触发批量检测；拿不到锁直接退出，下一个请求会再次判断到期。
        $lockFile = rtrim(sys_get_temp_dir(), '/\\') . '/banqiao_friend_links_auto_check.lock';
        $fp = @fopen($lockFile, 'c');
        if ($fp === false) {
            return;
        }
        if (!@flock($fp, LOCK_EX | LOCK_NB)) {
            fclose($fp);
            return;
        }
        try {
            $counts = self::checkAll();
            $now = date('Y-m-d H:i:s');
            set_setting('friend_link_last_auto_check', $now);
            set_setting(
                'friend_link_last_auto_result',
                '自动检测完成：共 ' . $counts['checked'] . ' 条，通过 ' . $counts['ok'] . ' 条，未找到 ' . $counts['missing'] . ' 条，异常 ' . $counts['error'] . ' 条。'
            );
        } finally {
            @flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    /**
     * 计算最近一次已经到期的“周三 02:00”时间戳。
     *
     * 例：当前为周三 01:30，则最近到期时间是上周三 02:00；周三 02:05 则为本周三 02:00。
     *
     * @return int Unix 时间戳
     */
    public static function latestDueTimestamp(): int
    {
        $now = new DateTimeImmutable('now');
        $candidate = $now->setTime(2, 0, 0);
        $dow = (int) $candidate->format('N'); // 1=周一 … 7=周日，周三为 3。
        $diff = ($dow - 3 + 7) % 7;
        if ($diff > 0) {
            $candidate = $candidate->modify('-' . $diff . ' days');
        } elseif ($candidate > $now) {
            // 周三但还没到 02:00：最近到期的是上周三 02:00。
            $candidate = $candidate->modify('-7 days');
        }
        return $candidate->getTimestamp();
    }

    /**
     * 计算下一次“周三 02:00”计划时间戳，用于后台展示。
     *
     * @return int Unix 时间戳
     */
    public static function nextDueTimestamp(): int
    {
        $now = new DateTimeImmutable('now');
        $candidate = $now->setTime(2, 0, 0);
        $dow = (int) $candidate->format('N');
        $diff = (3 - $dow + 7) % 7;
        if ($diff > 0) {
            $candidate = $candidate->modify('+' . $diff . ' days');
        } elseif ($candidate <= $now) {
            $candidate = $candidate->modify('+7 days');
        }
        return $candidate->getTimestamp();
    }

    /**
     * 校验目标地址是否为可公开访问的 http/https 地址（基础 SSRF 防护）。
     *
     * 拒绝 localhost、.local/.internal 主机名、私有/保留/回环 IP，以及解析结果包含内网 IP 的域名。
     *
     * @param string $url 已通过 normalizeUrl 的地址
     * @return bool 可安全抓取返回 true
     */
    private static function isPublicHttpUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            return false;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($scheme !== 'http' && $scheme !== 'https') {
            return false;
        }
        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return false;
        }
        // 主机直接是 IP：校验是否为公网 IP。
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return self::isPublicIp($host);
        }
        // 域名需解析出至少一个公网 IP，且不能解析到内网地址；IPv4 优先，兼顾 IPv6-only 域名。
        $hasPublic = false;
        $ips = @gethostbynamel($host);
        if (is_array($ips)) {
            foreach ($ips as $ip) {
                if (!self::isPublicIp((string) $ip)) {
                    return false;
                }
                $hasPublic = true;
            }
        }
        if (!$hasPublic) {
            $records = @dns_get_record($host, DNS_AAAA);
            if (is_array($records)) {
                foreach ($records as $record) {
                    $ipv6 = (string) ($record['ipv6'] ?? '');
                    if ($ipv6 !== '' && self::isPublicIp($ipv6)) {
                        $hasPublic = true;
                    }
                }
            }
        }
        return $hasPublic;
    }

    /**
     * 判断单个 IP 是否属于公网地址。
     *
     * @param string $ip IPv4 或 IPv6 地址
     * @return bool 公网地址返回 true
     */
    private static function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        // 额外拒绝 0.0.0.0/8、127.0.0.0/8、100.64.0.0/10、169.254.0.0/16、192.0.0.0/24 等特殊 IPv4 网段。
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $long = ip2long($ip);
            if ($long === false) {
                return false;
            }
            $blocked = [
                ['0.0.0.0', 8],
                ['10.0.0.0', 8],
                ['100.64.0.0', 10],
                ['127.0.0.0', 8],
                ['169.254.0.0', 16],
                ['172.16.0.0', 12],
                ['192.0.0.0', 24],
                ['192.168.0.0', 16],
            ];
            foreach ($blocked as [$base, $bits]) {
                $mask = -1 << (32 - $bits);
                if (($long & $mask) === (ip2long($base) & $mask)) {
                    return false;
                }
            }
            return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }
        // IPv6：拒绝回环、私有与保留网段。
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    /**
     * 抓取页面并在每次重定向时重新校验公网地址，最多跟随 MAX_REDIRECTS 次。
     *
     * @param string $url 起始地址
     * @return array{ok:bool,status:int,body:string,location:string,error:string,url?:string} 抓取结果（url 为当前实际请求地址）
     */
    private static function fetchWithRedirects(string $url): array
    {
        $current = $url;
        for ($i = 0; $i <= self::MAX_REDIRECTS; $i++) {
            if (!self::isPublicHttpUrl($current)) {
                return ['ok' => false, 'status' => 0, 'body' => '', 'location' => '', 'error' => '重定向后地址指向内网或无效，已终止抓取'];
            }
            $one = self::requestOnce($current);
            if ($one['ok'] !== true) {
                return $one;
            }
            $location = trim((string) $one['location']);
            if ($location !== '' && in_array($one['status'], [301, 302, 303, 307, 308], true)) {
                $current = self::resolveUrl($current, $location);
                continue;
            }
            $one['url'] = $current;
            return $one;
        }
        return ['ok' => false, 'status' => 0, 'body' => '', 'location' => '', 'error' => '重定向次数过多，已终止抓取'];
    }

    /**
     * 发起单次 GET 请求（不自动跟随重定向），优先使用 cURL，无 cURL 时回退到流封装。
     *
     * @param string $url 目标地址
     * @return array{ok:bool,status:int,body:string,location:string,error:string} 响应结果
     */
    private static function requestOnce(string $url): array
    {
        $userAgent = 'Mozilla/5.0 (compatible; BanqiaoFriendLinkBot/1.0; +' . site_base() . ')';
        if (function_exists('curl_init')) {
            // 先按严格证书校验请求；部分共享主机 cURL/OpenSSL 版本过旧，会把正常 HTTPS 证书误报为
            // “Certificate key usage inadequate”，此时再降级为不校验证书重试一次，避免误判为检测异常。
            $first = self::curlRequest($url, $userAgent, true);
            if ($first['ok'] === false && $first['ssl_error'] === true) {
                $second = self::curlRequest($url, $userAgent, false);
                if ($second['ok'] === true) {
                    return ['ok' => true, 'status' => $second['status'], 'body' => $second['body'], 'location' => $second['location'], 'error' => ''];
                }
                return ['ok' => false, 'status' => $second['status'], 'body' => '', 'location' => '', 'error' => '请求失败：' . $second['error']];
            }
            return ['ok' => $first['ok'], 'status' => $first['status'], 'body' => $first['ok'] ? $first['body'] : '', 'location' => $first['ok'] ? $first['location'] : '', 'error' => $first['ok'] ? '' : '请求失败：' . $first['error']];
        }
        // 回退方案：无 cURL 扩展时使用 stream context 抓取，保持不跟随重定向与相同超时/大小限制。
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => self::TIMEOUT,
                'ignore_errors' => true,
                'follow_location' => 0,
                'max_redirects' => 1,
                'header' => "User-Agent: {$userAgent}\r\nAccept: text/html,application/xhtml+xml;q=0.9,*/*;q=0.5\r\n",
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);
        $body = @file_get_contents($url, false, $context, 0, self::MAX_BYTES);
        if ($body === false) {
            return ['ok' => false, 'status' => 0, 'body' => '', 'location' => '', 'error' => '请求失败：无法访问目标页面'];
        }
        $status = 0;
        $location = '';
        $headers = is_array($http_response_header ?? null) ? $http_response_header : [];
        foreach ($headers as $header) {
            if (preg_match('~^HTTP/\S+\s+(\d{3})~', (string) $header, $hm) === 1) {
                $status = (int) $hm[1];
            } elseif (stripos((string) $header, 'Location:') === 0) {
                $location = trim(substr((string) $header, 9));
            }
        }
        return ['ok' => true, 'status' => $status, 'body' => $body, 'location' => $location, 'error' => ''];
    }

    /**
     * 使用 cURL 发起一次不跟随重定向的 GET 请求。
     *
     * @param string $url 目标地址
     * @param string $userAgent 请求 UA
     * @param bool $verifyTls 是否严格校验 HTTPS 证书
     * @return array{ok:bool,status:int,body:string,location:string,error:string,ssl_error:bool} 响应结果与是否 SSL 错误
     */
    private static function curlRequest(string $url, string $userAgent, bool $verifyTls): array
    {
        $body = '';
        $location = '';
        $ch = curl_init($url);
        if ($ch === false) {
            return ['ok' => false, 'status' => 0, 'body' => '', 'location' => '', 'error' => '无法初始化 HTTP 请求', 'ssl_error' => false];
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => self::TIMEOUT,
            CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => $userAgent,
            CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml;q=0.9,*/*;q=0.5'],
            CURLOPT_SSL_VERIFYPEER => $verifyTls,
            CURLOPT_SSL_VERIFYHOST => $verifyTls ? 2 : 0,
            // 记录重定向目标，后续单独做公网地址校验。
            CURLOPT_HEADERFUNCTION => static function ($ch, string $header) use (&$location): int {
                if (stripos($header, 'Location:') === 0) {
                    $location = trim(substr($header, 9));
                }
                return strlen($header);
            },
            // 限制累计响应体大小，超过上限的后续分块直接丢弃，避免占用内存。
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$body): int {
                $remain = self::MAX_BYTES - strlen($body);
                if ($remain > 0) {
                    $body .= substr($chunk, 0, $remain);
                }
                return strlen($chunk);
            },
        ]);
        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        curl_close($ch);
        // cURL 错误码 35/51/53/54/58/59/60/64/66/77/80/82/83/90/91 均与 SSL/TLS 握手或证书校验有关。
        $sslError = $err !== '' && in_array($errno, [35, 51, 53, 54, 58, 59, 60, 64, 66, 77, 80, 82, 83, 90, 91], true);
        if ($err !== '') {
            return ['ok' => false, 'status' => $status, 'body' => '', 'location' => '', 'error' => $err, 'ssl_error' => $sslError];
        }
        return ['ok' => true, 'status' => $status, 'body' => $body, 'location' => $location, 'error' => '', 'ssl_error' => false];
    }

    /**
     * 将页面中的相对/协议相对链接解析为绝对 URL。
     *
     * @param string $baseUrl 当前页面地址
     * @param string $href 原始 href
     * @return string 解析后的绝对地址
     */
    private static function resolveUrl(string $baseUrl, string $href): string
    {
        $href = trim($href);
        if (preg_match('~^https?://~i', $href) === 1) {
            return $href;
        }
        $base = parse_url($baseUrl);
        if (!is_array($base)) {
            return $href;
        }
        $scheme = strtolower((string) ($base['scheme'] ?? 'https'));
        $origin = $scheme . '://' . (string) ($base['host'] ?? '') . (isset($base['port']) ? ':' . (int) $base['port'] : '');
        if (str_starts_with($href, '//')) {
            return $scheme . ':' . $href;
        }
        if (str_starts_with($href, '/')) {
            return $origin . $href;
        }
        $basePath = (string) ($base['path'] ?? '/');
        $dir = rtrim(substr($basePath, 0, (int) strrpos($basePath, '/') + 1), '/');
        return $origin . ($dir !== '' ? $dir : '') . '/' . $href;
    }

    /**
     * 判断 HTML 页面中是否存在指向本站的 a[href] 链接。
     *
     * 比较域名时忽略大小写、末尾点与开头的 www.；站点部署在子目录时还要求链接路径落在该子目录内。
     * 支持绝对链接、协议相对链接（//host/path）、相对路径与 HTML 实体转义。
     *
     * @param string $html 页面 HTML 源码
     * @param string $pageUrl 页面地址（用于解析相对链接）
     * @param string $siteUrl 本站地址（来自设置 site_url）
     * @return bool 检测到本站链接返回 true
     */
    private static function htmlContainsSiteLink(string $html, string $pageUrl, string $siteUrl): bool
    {
        if ($html === '') {
            return false;
        }
        $siteParts = parse_url($siteUrl);
        if (!is_array($siteParts) || (string) ($siteParts['host'] ?? '') === '') {
            return false;
        }
        $siteHost = self::normalizeHost((string) $siteParts['host']);
        $sitePath = trim(rawurldecode((string) ($siteParts['path'] ?? '')), '/');
        if (preg_match_all('~\bhref\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~i', $html, $matches, PREG_SET_ORDER) < 1) {
            return false;
        }
        foreach ($matches as $match) {
            $href = (string) ($match[1] !== '' ? $match[1] : ($match[2] !== '' ? $match[2] : ($match[3] ?? '')));
            $href = trim(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($href === '' || str_starts_with($href, '#') || preg_match('~^(javascript|mailto|tel|data):~i', $href) === 1) {
                continue;
            }
            $absolute = self::resolveUrl($pageUrl, $href);
            $linkParts = parse_url($absolute);
            if (!is_array($linkParts) || (string) ($linkParts['host'] ?? '') === '') {
                continue;
            }
            if (self::normalizeHost((string) $linkParts['host']) !== $siteHost) {
                continue;
            }
            // 站点位于根目录时任意本站路径都算；位于子目录时要求链接路径以该子目录开头。
            if ($sitePath !== '') {
                $linkPath = trim(rawurldecode((string) ($linkParts['path'] ?? '')), '/');
                if ($linkPath !== $sitePath && !str_starts_with($linkPath, $sitePath . '/')) {
                    continue;
                }
            }
            return true;
        }
        return false;
    }

    /**
     * 规范化主机名用于比较：小写、去掉末尾点并忽略开头的 www.。
     *
     * @param string $host 原始主机名
     * @return string 规范化主机名
     */
    private static function normalizeHost(string $host): string
    {
        $host = strtolower(rtrim(trim($host), '.'));
        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }
        return $host;
    }
}