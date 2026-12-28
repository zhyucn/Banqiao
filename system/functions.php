<?php
/**
 * Banqiao 全局函数库。
 *
 * 职责：提供转义、配置读取、数据库访问、站点配置缓存、URL 生成、CSRF 字段、
 *  Slug 生成、HTML 白名单净化、分页组件、日期格式化等前后台共用函数。
 *
 * @package Banqiao
 */

declare(strict_types=1);

// 防止绕过入口直接请求函数库：必须由已定义根目录的入口或引导文件加载。
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

use Banqiao\Auth;
use Banqiao\Csrf;
use Banqiao\Database;

/**
 * HTML 转义输出，所有用户可控内容进入模板前必须经过此函数。
 *
 * @param string|int|float|null $value 待转义内容
 * @return string 转义后的安全字符串
 */
function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * 读取用户配置文件 users/config.php。
 *
 * @param string|null $key 配置键；为 null 时返回完整配置
 * @param mixed $default 键不存在时的默认值
 * @return mixed 配置值
 */
function config(?string $key = null, mixed $default = null): mixed
{
    static $config = null;
    if ($config === null) {
        $file = BANQIAO_ROOT . '/users/config.php';
        $loaded = is_file($file) ? require $file : [];
        $config = is_array($loaded) ? $loaded : [];
    }
    if ($key === null) {
        return $config;
    }
    return $config[$key] ?? $default;
}

/**
 * 获取全局 PDO 连接。
 *
 * @return PDO 数据库连接
 */
function db(): PDO
{
    $db = config('db', []);
    if (!is_array($db)) {
        $db = [];
    }
    return Database::connection([
        'host' => (string) ($db['host'] ?? '127.0.0.1'),
        'port' => (int) ($db['port'] ?? 3306),
        'name' => (string) ($db['name'] ?? ''),
        'user' => (string) ($db['user'] ?? ''),
        'pass' => (string) ($db['pass'] ?? ''),
        'charset' => 'utf8mb4',
    ]);
}

/**
 * 自动升级数据库结构（幂等检查）。
 *
 * 数据库结构升级记录：
 * 版本 2：为文章表 posts 补充置顶模式字段 pin_mode 与置顶排序索引 idx_posts_pin；
 * 版本 3：把历史遗留的“已发布但发布时间在未来”的文章转为定时发送（status = 'scheduled'）；
 * 版本 4：为评论表 comments 补充游客回复邮件通知勾选字段 notify_reply（默认 0 未勾选，历史留言不发送回复提醒）。
 * 通过 settings 表的 db_schema_version 标记避免每次请求重复执行结构检查；
 * 新安装站点已在 schema.sql 中包含最新结构，本函数会在首次请求时直接补写版本标记。
 * 若数据库账号缺少 ALTER 权限或站点尚未安装完成，则静默跳过，不阻断页面加载。
 *
 * @return void
 */
function ensure_database_upgrades(): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    try {
        $pdo = db();
        $schemaVersion = (int) setting('db_schema_version', '0');
        // 已升级到当前结构版本（4）时直接跳过所有 SHOW / ALTER / 数据修正查询。
        if ($schemaVersion >= 4) {
            return;
        }

        // 版本 2：旧版本 posts 表没有 pin_mode 字段与置顶索引，需要先补充再执行后续步骤。
        if ($schemaVersion < 2) {
            // 旧版本 posts 表没有 pin_mode 字段：新增字段默认 none（不置顶），位于 category_id 之后。
            $columnStmt = $pdo->query("SHOW COLUMNS FROM posts LIKE 'pin_mode'");
            if ($columnStmt === false || $columnStmt->fetch(PDO::FETCH_ASSOC) === false) {
                $pdo->exec("ALTER TABLE posts ADD COLUMN pin_mode VARCHAR(16) NOT NULL DEFAULT 'none' AFTER category_id");
            }

            // 检查置顶排序索引：按 pin_mode + category_id + status + published_at 建立组合索引，加快分类页置顶排序。
            $indexStmt = $pdo->query("SHOW INDEX FROM posts WHERE Key_name = 'idx_posts_pin'");
            if ($indexStmt === false || $indexStmt->fetch(PDO::FETCH_ASSOC) === false) {
                $pdo->exec('ALTER TABLE posts ADD KEY idx_posts_pin (pin_mode, category_id, status, published_at)');
            }
        }

        // 版本 3：发布时间在未来的已发布文章自动转为定时发送，避免前台提前展示未到时间的文章。
        $normalizeStmt = $pdo->prepare(
            "UPDATE posts SET status = 'scheduled' WHERE type = 'post' AND status = 'publish' AND published_at IS NOT NULL AND published_at > :now"
        );
        $normalizeStmt->execute([':now' => date('Y-m-d H:i:s')]);

        // 版本 4：评论表新增 notify_reply 字段，记录游客留言时是否勾选“有新回复时邮件通知我”。
        // 历史留言与未勾选留言默认 0，站长回复时不会发送邮件提醒；仅在勾选后写入 1。
        if ($schemaVersion < 4) {
            $notifyColumnStmt = $pdo->query("SHOW COLUMNS FROM comments LIKE 'notify_reply'");
            if ($notifyColumnStmt === false || $notifyColumnStmt->fetch(PDO::FETCH_ASSOC) === false) {
                $pdo->exec('ALTER TABLE comments ADD COLUMN notify_reply TINYINT(1) NOT NULL DEFAULT 0 AFTER author_email');
            }
        }

        // 升级成功后写入版本标记，后续请求不再重复检查。
        set_setting('db_schema_version', '4');
    } catch (Throwable $e) {
        // 安装流程、网络异常或数据库权限不足时忽略升级错误，保持原有页面可用。
    }
}

/**
 * 将已到发布时间的定时文章自动转为已发布。
 *
 * 说明：共享主机不一定提供计划任务，因此在每次非命令行请求入口执行一次带索引的更新；
 * 只处理 type = 'post'、status = 'scheduled' 且 published_at 已到当前时间的记录，
 * 草稿、未来定时文章与已发布文章均不受影响；数据库异常时静默跳过，不阻断页面。
 *
 * @return void
 */
function publish_due_scheduled_posts(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $stmt = db()->prepare(
            "UPDATE posts SET status = 'publish' WHERE type = 'post' AND status = 'scheduled' AND published_at IS NOT NULL AND published_at <= :now"
        );
        $stmt->execute([':now' => date('Y-m-d H:i:s')]);
    } catch (Throwable $e) {
        // 数据库暂不可用或表不存在时忽略，避免影响页面响应。
    }
}

/**
 * 获取站点设置的内存缓存引用（单次请求内只查询一次 settings 表）。
 *
 * 返回引用而不是数组副本，方便后端的 set_setting() 写入数据库后同步更新同一份缓存，
 * 避免同一次请求内“先保存、后读取”拿到旧值。
 *
 * @return array<string,string> 设置键值对缓存（按引用返回）
 */
function &settings_cache(): array
{
    static $settings = null;
    if ($settings === null) {
        $settings = [];
        try {
            $rows = db()->query('SELECT option_name, option_value FROM settings')->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $settings[(string) $row['option_name']] = (string) $row['option_value'];
            }
        } catch (Throwable $e) {
            // 安装未完成时可能不存在 settings 表，此时使用默认值。
            $settings = [];
        }
    }
    return $settings;
}

/**
 * 读取站点设置（settings 表键值对），单次请求内缓存。
 *
 * @param string $key 设置键名
 * @param string $default 默认值
 * @return string 设置值
 */
function setting(string $key, string $default = ''): string
{
    $settings = &settings_cache();
    return array_key_exists($key, $settings) ? $settings[$key] : $default;
}

/**
 * 写入或更新一条站点设置，并同步刷新当前请求的设置缓存。
 *
 * @param string $key 设置键名
 * @param string $value 设置值
 * @return void
 */
function set_setting(string $key, string $value): void
{
    $stmt = db()->prepare(
        'INSERT INTO settings (option_name, option_value) VALUES (:k, :v) ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)'
    );
    $stmt->execute([':k' => $key, ':v' => $value]);
    // 同步写入内存缓存，确保同一请求内后续 setting() 能立即读取到最新值。
    $settings = &settings_cache();
    $settings[$key] = $value;
}

/**
 * 判断当前请求是否走 HTTPS。
 *
 * 直接连接时以 HTTPS 服务器变量为准；仅当请求来自本机/内网反向代理（私有或保留地址）
 * 或配置文件显式开启 trust_proxy 时，才信任客户端可伪造的 X-Forwarded-Proto 请求头，
 * 防止公网客户端直接伪造该头影响安全 Cookie 判断。
 *
 * @return bool HTTPS 返回 true
 */
function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    $forwardedHttps = isset($_SERVER['HTTP_X_FORWARDED_PROTO'])
        && strtolower(trim((string) $_SERVER['HTTP_X_FORWARDED_PROTO'])) === 'https';
    if (!$forwardedHttps) {
        return false;
    }
    // 显式配置 trust_proxy=true 时允许跨主机部署的反向代理。
    if ((bool) config('trust_proxy', false) === true) {
        return true;
    }
    $remoteAddr = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    if ($remoteAddr === '' || filter_var($remoteAddr, FILTER_VALIDATE_IP) === false) {
        return false;
    }
    // FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE 返回 false 表示本机/内网地址，视为可信代理。
    return filter_var($remoteAddr, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
}

/**
 * 获取站点根地址（不含末尾斜杠）。
 *
 * @return string 例如 https://knmo.cn
 */
function site_base(): string
{
    $base = rtrim(setting('site_url', ''), '/');
    if ($base !== '') {
        return $base;
    }
    // 安装后 site_url 必然存在；此处仅为兜底，按当前请求推导。
    $scheme = is_https() ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    return $scheme . '://' . $host;
}

/**
 * 生成站内链接。
 *
 * 默认使用 index.php?r=路由 的兼容模式，任何服务器均可直接运行；
 * 在后台“站点设置”开启“漂亮链接”后按以下规则生成，并配合服务器伪静态规则：
 * 文章 /post/{文章ID}.html（ID 从 1 开始）、分类 /category/{分类别名}、
 * 日历 /archive/{年-月-日}、标签 /tag/{标签别名}、归档 /archive、友情链接 /links。
 *
 * @param string $route 路由，例如 ''、post/1.html、category/tech、archive/2026-12-27、search、rss、sitemap
 * @param array<string,string|int|null> $params 附加查询参数
 * @return string 完整 URL
 */
function url(string $route = '', array $params = []): string
{
    $route = trim($route, '/');
    $base = site_base();
    $pretty = setting('pretty_urls', '0') === '1';

    if ($pretty) {
        $path = '';
        $query = $params;
        if ($route === '') {
            $page = (int) ($query['page'] ?? 1);
            unset($query['page']);
            $path = $page > 1 ? '/page/' . $page : '/';
        } elseif ($route === 'rss') {
            $path = '/rss.xml';
            $query = [];
        } elseif ($route === 'sitemap') {
            // 站点地图固定输出为 /sitemap.xml，不附加其他查询参数。
            $path = '/sitemap.xml';
            $query = [];
        } elseif (preg_match('~^(post|p|category|tag)/([^/]+)$~', $route, $rm) === 1) {
            $page = (int) ($query['page'] ?? 1);
            unset($query['page']);
            $segment = (string) $rm[2];
            // 文章规则为 post/{ID}.html（ID 从 1 开始），保留数字与扩展名；分类/标签/独立页面的别名统一 URL 编码，中文别名也可正常访问。
            $encoded = ($rm[1] === 'post' && preg_match('~^\d+\.html$~', $segment) === 1) ? $segment : rawurlencode($segment);
            $path = '/' . $rm[1] . '/' . $encoded . ($page > 1 ? '/page/' . $page : '');
        } elseif (preg_match('~^archive/(\d{4}-\d{2}-\d{2})$~', $route) === 1) {
            // 日历日期归档：/archive/年-月-日，分页时追加 /page/N。
            $page = (int) ($query['page'] ?? 1);
            unset($query['page']);
            $path = '/' . $route . ($page > 1 ? '/page/' . $page : '');
        } elseif ($route === 'search') {
            $path = '/search';
        } elseif ($route === 'archive') {
            // 归档页使用 /archive 友好地址，由各服务器伪静态规则统一交给入口解析。
            $path = '/archive';
        } elseif ($route === 'links') {
            // 友情链接页使用 /links 友好地址，由各服务器伪静态规则统一交给入口解析。
            $path = '/links';
        } else {
            $path = '/index.php';
            $query = ['r' => $route] + $query;
        }
        $qs = http_build_query($query);
        return $base . $path . ($qs !== '' ? '?' . $qs : '');
    }

    // 兼容模式：手动拼接以保留 r 中的斜杠，便于阅读与调试。
    $parts = [];
    if ($route !== '') {
        // 兼容模式下 Sitemap 仍使用 sitemap.xml 作为路由后缀，与漂亮链接模式的 /sitemap.xml 保持一致。
        $routeForQuery = $route === 'sitemap' ? 'sitemap.xml' : $route;
        $parts[] = 'r=' . str_replace('%2F', '/', rawurlencode($routeForQuery));
    }
    foreach ($params as $key => $value) {
        if ($value === null || $value === '') {
            continue;
        }
        $parts[] = rawurlencode((string) $key) . '=' . str_replace('%2F', '/', rawurlencode((string) $value));
    }
    return $base . '/index.php' . ($parts !== [] ? '?' . implode('&', $parts) : '');
}

/**
 * 生成后台页面链接。
 *
 * @param string $page 后台页面标识，例如 dashboard、posts、post-edit
 * @param array<string,string|int|null> $params 附加参数
 * @return string 后台 URL
 */
function admin_url(string $page = 'dashboard', array $params = []): string
{
    $query = ['p' => $page] + $params;
    return site_base() . '/system/admin/index.php?' . http_build_query($query);
}

/**
 * 输出后台七个扩展设置页共用的胶囊分段导航。
 *
 * 七个页面（样式与功能、Gravatar 头像、友情链接、评论安全、邮件自动回复、网站安全、SEO优化）
 * 统一调用本函数生成相同的导航结构，避免在多份模板中重复维护菜单项与链接顺序。
 *
 * @param string $active 当前页标识，不在白名单时回退到 style
 * @return string 胶囊导航 HTML
 */
function admin_settings_nav(string $active): string
{
    // 导航项顺序必须与后台胶囊滑块 CSS 的 translateX 位置一一对应。
    $items = [
        'style' => '样式与功能',
        'avatar' => 'Gravatar 头像',
        'links' => '友情链接',
        'comment-guard' => '评论安全',
        'mail-reply' => '邮件自动回复',
        'security' => '网站安全',
        'seo' => 'SEO优化',
    ];
    if (!array_key_exists($active, $items)) {
        $active = 'style';
    }
    $html = '<nav class="settings-pill" data-active="' . e($active) . '" aria-label="后台扩展设置切换">' . "\n";
    foreach ($items as $page => $label) {
        $isActive = $page === $active;
        $html .= '      <a class="settings-pill-link' . ($isActive ? ' is-active' : '') . '" href="'
            . e(admin_url($page)) . '"' . ($isActive ? ' aria-current="page"' : '') . '>' . e($label) . '</a>' . "\n";
    }
    $html .= '      <span class="settings-pill-slider" aria-hidden="true"></span>' . "\n    </nav>";
    return $html;
}

/**
 * 获取前台自定义网站背景图片的完整 URL。
 *
 * 设置项 site_background 只保存文件名（不含路径），实际文件位于 users/uploads/background/；
 * 若未上传或文件已被删除则返回空字符串，前台回退为默认珍珠白背景。
 *
 * @return string 背景图片 URL；无背景时为空字符串
 */
function site_background_url(): string
{
    // basename 防止设置值被写入路径穿越片段，只允许读取上传目录内的单个文件名。
    $file = basename(setting('site_background', ''));
    if ($file === '' || !is_file(BANQIAO_ROOT . '/users/uploads/background/' . $file)) {
        return '';
    }
    return site_base() . '/users/uploads/background/' . rawurlencode($file);
}

/**
 * 获取网站 Logo 的完整 URL。
 *
 * 设置项 site_logo 只保存文件名（不含路径），实际文件位于 users/uploads/logo/；
 * 若未上传或文件已被删除则返回空字符串，前台页眉自动回退为默认字母图标。
 *
 * @return string Logo 图片 URL；无 Logo 时为空字符串
 */
function site_logo_url(): string
{
    // basename 防止设置值被写入路径穿越片段，只允许读取上传目录内的单个文件名。
    $file = basename(setting('site_logo', ''));
    if ($file === '' || !is_file(BANQIAO_ROOT . '/users/uploads/logo/' . $file)) {
        return '';
    }
    return site_base() . '/users/uploads/logo/' . rawurlencode($file);
}

/**
 * 将页脚自定义文本安全转换为可输出 HTML。
 *
 * 支持三种写法并统一输出安全 HTML：
 * 1. 直接换行（textarea 换行符或 <br> 标签）转换为 <br>；
 * 2. 超链接支持原始 HTML <a href="https://…">文字</a>、Markdown 写法 [文字](https://…) 与直接输入裸网址；
 * 3. 除经过白名单校验的 http/https 超链接外，其余文本全部转义输出，防止 XSS。
 *
 * @param string $text 后台填写的页脚区域原始文本
 * @return string 可安全输出的 HTML；空文本返回空字符串
 */
function footer_text_html(string $text): string
{
    // 统一换行符并去掉首尾空白；空内容直接返回，避免输出多余换行。
    $text = str_replace(["\r\n", "\r"], "\n", trim($text));
    if ($text === '') {
        return '';
    }
    // 兼容后台直接输入 <br> 换行标签：统一替换成真实换行，避免被转义后原样显示。
    $text = preg_replace('~<br\s*/?>~i', "\n", $text) ?? $text;

    // 收集已生成的安全超链接，先以占位符替换，避免后续转义与裸网址识别误处理标签内部内容。
    $tokens = [];
    $storeLink = static function (string $url, string $label) use (&$tokens): string {
        $label = trim($label);
        if ($label === '') {
            $label = $url;
        }
        $index = count($tokens);
        $tokens[] = '<a class="footer-link" href="' . e($url) . '" target="_blank" rel="noopener noreferrer">' . e($label) . '</a>';
        return '@@BANQIAO_FOOTER_LINK_' . $index . '@@';
    };

    // 原始 HTML 超链接：只接受带引号的 http/https 地址，丢弃其它属性与标签内标记，链接文字仅保留纯文本。
    $text = preg_replace_callback(
        '~<a\s+[^>]*?href\s*=\s*(["\'])(https?://[^"\']+)\1[^>]*>(.*?)</a>~is',
        static function (array $m) use ($storeLink): string {
            return $storeLink((string) $m[2], strip_tags((string) $m[3]));
        },
        $text
    ) ?? $text;

    // Markdown 写法超链接：[显示文字](https://地址)，显示文字与地址均不支持换行。
    $text = preg_replace_callback(
        '~\[([^\]\n]+)\]\((https?://[^\s)]+)\)~u',
        static function (array $m) use ($storeLink): string {
            return $storeLink((string) $m[2], (string) $m[1]);
        },
        $text
    ) ?? $text;

    // 其余普通文本统一 HTML 转义，防止后台误输入尖括号破坏页脚结构。
    $html = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    // 裸网址自动转为新窗口打开的链接；剥离句末标点，避免把中文句号或右括号算进链接地址。
    $html = preg_replace_callback(
        '~https?://[^\s<]+~u',
        static function (array $m): string {
            $url = (string) $m[0];
            $trailing = '';
            while ($url !== '' && preg_match('~[.,;:!?，。；：！？、）)\]]$~u', $url) === 1) {
                $trailing = mb_substr($url, -1, 1, 'UTF-8') . $trailing;
                $url = mb_substr($url, 0, -1, 'UTF-8');
            }
            if ($url === '') {
                return (string) $m[0];
            }
            return '<a class="footer-link" href="' . $url . '" target="_blank" rel="noopener noreferrer">' . $url . '</a>' . $trailing;
        },
        $html
    ) ?? $html;

    // 还原前面收集的安全超链接，并把换行转换为 <br>（保留换行符便于阅读源码）。
    foreach ($tokens as $index => $anchorHtml) {
        $html = str_replace('@@BANQIAO_FOOTER_LINK_' . $index . '@@', $anchorHtml, $html);
    }
    return nl2br($html, false);
}

/**
 * 返回 Gravatar 头像源的默认地址。
 *
 * @return string 默认头像源（Cravatar，兼容 Gravatar 协议）
 */
function gravatar_default_source(): string
{
    return 'https://cravatar.cn/avatar/';
}

/**
 * 规范化并校验单个 Gravatar 头像源地址。
 *
 * 仅允许 http/https、无账号密码/查询串/锚点的纯地址，统一补全末尾斜杠；
 * 这样头像 URL 只需在末尾拼接邮箱 MD5 与查询参数，避免非法协议或路径注入。
 *
 * @param string $url 原始地址
 * @return string|null 合法时返回规范化地址，否则返回 null
 */
function gravatar_normalize_source(string $url): ?string
{
    $url = trim($url);
    if ($url === '' || strlen($url) > 300) {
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
    if (($scheme !== 'https' && $scheme !== 'http') || $host === '') {
        return null;
    }
    // 禁止携带账号密码、查询串与锚点，避免拼接头像路径后语义不可控。
    if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
        return null;
    }
    $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
    $path = rtrim((string) ($parts['path'] ?? ''), '/') . '/';
    return $scheme . '://' . $host . $port . $path;
}

/**
 * 读取后台添加的自定义 Gravatar 头像源列表（已规范化、去重、排除默认源）。
 *
 * @return array<int,string> 自定义头像源地址列表
 */
function gravatar_custom_sources(): array
{
    $raw = setting('gravatar_custom_sources', '[]');
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return [];
    }
    $default = gravatar_default_source();
    $out = [];
    foreach ($decoded as $item) {
        $normalized = is_string($item) ? gravatar_normalize_source($item) : null;
        // 自定义源最多保留 10 个，且不得与默认源或已有项重复。
        if ($normalized !== null && $normalized !== $default && !in_array($normalized, $out, true) && count($out) < 10) {
            $out[] = $normalized;
        }
    }
    return $out;
}

/**
 * 返回全部可用 Gravatar 头像源：默认源固定在首位，其后为自定义源。
 *
 * @return array<int,string> 头像源地址列表
 */
function gravatar_sources(): array
{
    return array_merge([gravatar_default_source()], gravatar_custom_sources());
}

/**
 * 返回当前选中的 Gravatar 头像源地址。
 *
 * 若设置值不在可用源列表中（例如自定义源已被删除），自动回退到默认源。
 *
 * @return string 当前生效的头像源地址
 */
function gravatar_active_source(): string
{
    $configured = gravatar_normalize_source(setting('gravatar_source', ''));
    $sources = gravatar_sources();
    if ($configured !== null && in_array($configured, $sources, true)) {
        return $configured;
    }
    return gravatar_default_source();
}

/**
 * 判断 Gravatar 全站头像功能是否开启。
 *
 * @return bool 开启返回 true，默认关闭
 */
function gravatar_enabled(): bool
{
    return setting('gravatar_enabled', '0') === '1';
}

/**
 * 返回作者卡片使用的 Gravatar 邮箱：优先读取专属设置，留空时回退到首个管理员账号邮箱。
 *
 * @return string 邮箱地址；均不可用时为空字符串
 */
function gravatar_author_email(): string
{
    $email = trim(setting('gravatar_author_email', ''));
    if ($email !== '') {
        return $email;
    }
    try {
        $row = db()->query("SELECT email FROM users ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? trim((string) $row['email']) : '';
    } catch (Throwable $e) {
        return '';
    }
}

/**
 * 获取全部管理员账号邮箱（小写去空格，单次请求内缓存）。
 *
 * 统一供“博主留言标识”与“博主回复邮件通知”判断使用，避免多处重复查询 users 表导致规则不一致。
 *
 * @return array<int,string> 管理员邮箱列表
 */
function admin_emails(): array
{
    static $emails = null;
    if ($emails === null) {
        $emails = [];
        try {
            $rows = db()->query("SELECT email FROM users WHERE role = 'admin'")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($rows as $adminEmail) {
                $normalized = strtolower(trim((string) $adminEmail));
                if ($normalized !== '') {
                    $emails[] = $normalized;
                }
            }
        } catch (Throwable $e) {
            // 数据库异常时返回空列表，由调用方按非管理员处理，不影响页面响应。
        }
    }
    return $emails;
}

/**
 * 判断一条留言是否由站长（管理员）发表，用于前台评论作者名称旁显示“博主”标识。
 *
 * 判定方式：留言邮箱（不区分大小写）与后台配置的作者 Gravatar 邮箱一致，或属于任一管理员账号邮箱；
 * 邮箱为空或无法匹配时返回 false，避免访客填写相同昵称被误标为博主。
 *
 * @param array<string,mixed> $comment 评论记录（需含 author_email）
 * @return bool 是站长留言返回 true
 */
function comment_is_author(array $comment): bool
{
    $email = strtolower(trim((string) ($comment['author_email'] ?? '')));
    if ($email === '') {
        return false;
    }
    $authorEmail = strtolower(trim(gravatar_author_email()));
    if ($authorEmail !== '' && $email === $authorEmail) {
        return true;
    }
    return in_array($email, admin_emails(), true);
}

/**
 * 生成 Gravatar 头像 URL。
 *
 * 遵循 Gravatar/Cravatar 协议：源地址 + 邮箱小写去空格后的 MD5；附带 d=identicon 默认头像、尺寸 s 与分级 r=g。
 *
 * @param string $email 邮箱地址
 * @param int $size 像素尺寸（1–2048）
 * @return string 头像 URL；邮箱无效时返回空字符串
 */
function gravatar_url(string $email, int $size = 80): string
{
    $email = trim($email);
    if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        return '';
    }
    $size = max(1, min(2048, $size));
    return gravatar_active_source() . md5(strtolower($email)) . '?d=identicon&s=' . $size . '&r=g';
}

/**
 * 生成带文件修改时间版本号的静态资源 URL，修改 CSS/JS 后自动破缓存。
 *
 * @param string $relative 相对于主题目录的资源路径
 * @return string 资源 URL
 */
function asset_url(string $relative): string
{
    $relative = ltrim($relative, '/');
    $file = \Banqiao\View::themeDir() . '/' . $relative;
    $version = is_file($file) ? (string) filemtime($file) : '1';
    $theme = basename(\Banqiao\View::themeDir());
    return site_base() . '/users/theme/' . rawurlencode($theme) . '/' . $relative . '?v=' . $version;
}

/**
 * 生成后台静态资源 URL。
 *
 * @param string $relative 相对于 system/admin/assets 的路径
 * @return string 资源 URL
 */
function admin_asset_url(string $relative): string
{
    $file = BANQIAO_ROOT . '/system/admin/assets/' . ltrim($relative, '/');
    $version = is_file($file) ? (string) filemtime($file) : '1';
    return site_base() . '/system/admin/assets/' . ltrim($relative, '/') . '?v=' . $version;
}

/**
 * 发送 302 跳转并终止脚本。
 *
 * @param string $target 目标地址
 * @return never
 */
function redirect(string $target): never
{
    header('Location: ' . $target, true, 302);
    exit;
}

/**
 * 写入一条一次性提示消息。
 *
 * @param string $type 类型：success、error、info
 * @param string $message 提示内容
 * @param string $target 可选展示位置标记（例如 comment 表示在留言表单提交按钮旁显示；留空按默认页面顶部显示）
 * @return void
 */
function flash(string $type, string $message, string $target = ''): void
{
    if (!isset($_SESSION['_banqiao_flash']) || !is_array($_SESSION['_banqiao_flash'])) {
        $_SESSION['_banqiao_flash'] = [];
    }
    $_SESSION['_banqiao_flash'][] = ['type' => $type, 'msg' => $message, 'target' => $target];
}

/**
 * 取出并清空所有提示消息。
 *
 * @return array<int,array{type:string,msg:string,target:string}> 消息列表
 */
function take_flashes(): array
{
    $list = $_SESSION['_banqiao_flash'] ?? [];
    unset($_SESSION['_banqiao_flash']);
    return is_array($list) ? $list : [];
}

/**
 * 输出 CSRF 隐藏域。
 *
 * @return string input 标签
 */
function csrf_field(): string
{
    return Csrf::field();
}

/**
 * 将标题转换为 URL 友好的 Slug：保留中文、字母、数字与连字符。
 *
 * @param string $text 原始标题
 * @return string Slug（可能为空字符串）
 */
function slugify(string $text): string
{
    $text = mb_strtolower(trim($text), 'UTF-8');
    $text = preg_replace('/[\s_]+/u', '-', $text) ?? '';
    $text = preg_replace('/[^\p{L}\p{N}\-]+/u', '', $text) ?? '';
    $text = preg_replace('/-+/', '-', $text) ?? '';
    return trim($text, '-');
}

/**
 * 生成在指定数据表中唯一的 Slug，冲突时追加 -2、-3 等序号。
 *
 * @param string $base 基础 Slug
 * @param string $table 表名（仅允许 posts、categories、tags）
 * @param int $ignoreId 编辑时忽略的记录主键
 * @return string 唯一 Slug
 */
function unique_slug(string $base, string $table, int $ignoreId = 0): string
{
    $allowed = ['posts', 'categories', 'tags'];
    if (!in_array($table, $allowed, true)) {
        $table = 'posts';
    }
    $base = $base !== '' ? $base : 'item-' . date('YmdHis');
    $slug = $base;
    $n = 1;
    while (true) {
        $sql = 'SELECT id FROM ' . $table . ' WHERE slug = :slug' . ($ignoreId > 0 ? ' AND id <> :id' : '') . ' LIMIT 1';
        $stmt = db()->prepare($sql);
        $params = [':slug' => $slug];
        if ($ignoreId > 0) {
            $params[':id'] = $ignoreId;
        }
        $stmt->execute($params);
        if ($stmt->fetch() === false) {
            return $slug;
        }
        $n++;
        $slug = $base . '-' . $n;
    }
}

/**
 * 从 HTML 正文提取纯文本摘要。
 *
 * @param string $html HTML 内容
 * @param int $length 摘要最大字符数
 * @return string 纯文本摘要
 */
function excerpt(string $html, int $length = 140): string
{
    // 块级标签结束处补一个空格，避免相邻段落、列表项与表格单元格文字粘连。
    $html = preg_replace('~</(p|h[1-6]|li|blockquote|pre|tr|div|figcaption|ul|ol|table|th|td)>~i', '$0 ', $html) ?? $html;
    $text = strip_tags($html);
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('/\s+/u', ' ', $text) ?? '';
    $text = trim($text);
    if (mb_strlen($text, 'UTF-8') > $length) {
        $text = mb_substr($text, 0, $length, 'UTF-8') . '…';
    }
    return $text;
}

/**
 * 提取文章正文中的第一张图片地址，供前台文章列表卡片显示缩略图。
 *
 * 优先读取 content_html 中第一个安全协议的 <img src>（仅允许 http/https 或站内根路径），
 * 若 HTML 中未找到图片（如旧文章仅有 JSON 内容），再递归查找 content_json 中第一个 image 节点；
 * 没有图片或地址协议不安全时返回空字符串，卡片将不渲染缩略图区域。
 *
 * @param array<string,mixed> $post 文章记录（需包含 content_html、content_json 字段）
 * @return string 可安全输出的图片地址；无图时为空字符串
 */
function post_thumbnail_url(array $post): string
{
    // 优先从已净化的 HTML 正文提取第一张图片，兼容双引号、单引号属性与额外属性。
    $html = (string) ($post['content_html'] ?? '');
    if ($html !== '' && preg_match('~<img\b[^>]*\bsrc\s*=\s*(["\'])(.*?)\1~is', $html, $m) === 1) {
        $src = html_entity_decode(trim((string) $m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // 仅放行 http/https 与单斜杠站内路径，避免 javascript:、data: 或协议相对地址带来安全风险。
        if (preg_match('~^(https?://|/(?!/))~i', $src) === 1) {
            return $src;
        }
    }

    // HTML 中没有可用图片时回退到 Tiptap JSON，兼容仅保存 JSON 或旧数据。
    $json = (string) ($post['content_json'] ?? '');
    if ($json === '') {
        return '';
    }
    $decoded = json_decode($json, true);
    if (!is_array($decoded)) {
        return '';
    }
    /**
     * 递归查找 Tiptap JSON 文档中的第一个 image 节点地址。
     *
     * @param array<string,mixed> $node 当前节点
     * @return string 找到时返回安全图片地址，否则返回空字符串
     */
    $findImage = static function (array $node) use (&$findImage): string {
        if (($node['type'] ?? '') === 'image') {
            $src = trim((string) ($node['attrs']['src'] ?? ''));
            if (preg_match('~^(https?://|/(?!/))~i', $src) === 1) {
                return $src;
            }
        }
        foreach (($node['content'] ?? []) as $child) {
            if (is_array($child)) {
                $found = $findImage($child);
                if ($found !== '') {
                    return $found;
                }
            }
        }
        return '';
    };
    return $findImage($decoded);
}

/**
 * 按白名单净化富文本 HTML，防止脚本、事件属性与危险协议注入。
 *
 * @param string $html 原始 HTML
 * @return string 净化后的 HTML
 */
function sanitize_html(string $html): string
{
    if (trim($html) === '') {
        return '';
    }
    $prev = libxml_use_internal_errors(true);
    $doc = new DOMDocument('1.0', 'UTF-8');
    $wrapped = '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head>'
        . '<body><div id="__banqiao_root">' . $html . '</div></body></html>';
    $loaded = $doc->loadHTML($wrapped, LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    if (!$loaded) {
        return e(strip_tags($html));
    }
    $root = $doc->getElementById('__banqiao_root');
    if (!$root instanceof DOMElement) {
        return '';
    }

    // 白名单标签 => 允许的属性列表；未列出的标签会被解包或整段移除。
    $allowed = [
        'p' => [], 'br' => [], 'h2' => [], 'h3' => [], 'h4' => [], 'strong' => [], 'b' => [],
        'em' => [], 'i' => [], 's' => [], 'del' => [], 'u' => [], 'code' => ['class'], 'pre' => [],
        'blockquote' => [], 'ul' => [], 'ol' => [], 'li' => [], 'a' => ['href', 'title', 'target', 'rel'],
        'hr' => [], 'table' => [], 'thead' => [], 'tbody' => [], 'tfoot' => [], 'tr' => [],
        'th' => ['colspan', 'rowspan'], 'td' => ['colspan', 'rowspan'], 'img' => ['src', 'alt', 'title'],
        'figure' => [], 'figcaption' => [], 'span' => [],
    ];
    // 这些标签若保留其子节点会造成信息泄漏或布局破坏，需连同内容整体移除。
    $dropWithContent = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'link', 'meta', 'base', 'svg', 'math', 'noscript'];

    /**
     * 递归清理节点。
     *
     * @param DOMNode $node 待清理节点
     * @return void
     */
    $clean = static function (DOMNode $node) use (&$clean, $allowed, $dropWithContent): void {
        // 先复制子节点数组，避免遍历过程中移动节点导致跳过元素。
        $children = [];
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }
        foreach ($children as $child) {
            if ($child instanceof DOMText) {
                continue;
            }
            if (!$child instanceof DOMElement) {
                $node->removeChild($child);
                continue;
            }
            $tag = strtolower($child->tagName);
            if (in_array($tag, $dropWithContent, true)) {
                $node->removeChild($child);
                continue;
            }
            if (!array_key_exists($tag, $allowed)) {
                // 非白名单标签：保留其文本与子元素，去掉标签本身。
                $clean($child);
                while ($child->firstChild !== null) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }
            // 清理属性。
            $attrs = [];
            foreach ($child->attributes as $attr) {
                $attrs[] = $attr->name;
            }
            foreach ($attrs as $attrName) {
                $attrLower = strtolower($attrName);
                $value = $child->getAttribute($attrName);
                if (!in_array($attrLower, $allowed[$tag], true)) {
                    $child->removeAttribute($attrName);
                    continue;
                }
                if ($attrLower === 'href') {
                    // 仅允许 http/https、邮件、电话、站内绝对路径与页内锚点；用 /(?!/) 排除协议相对地址 //example.com。
                    $safe = preg_match('~^(https?://|mailto:|tel:|/(?!/)|#)~i', trim($value)) === 1;
                    if (!$safe) {
                        $child->removeAttribute($attrName);
                    }
                } elseif ($attrLower === 'src') {
                    // 图片地址仅允许 http/https 与单斜杠站内根路径，拒绝 // 开头的协议相对地址。
                    $safe = preg_match('~^(https?://|/(?!/))~i', trim($value)) === 1;
                    if (!$safe) {
                        $child->removeAttribute($attrName);
                    }
                } elseif ($attrLower === 'class') {
                    // 仅允许代码语言类名，供高亮或样式使用。
                    if ($tag !== 'code' || preg_match('/^language-[a-z0-9_+\-]+$/i', $value) !== 1) {
                        $child->removeAttribute($attrName);
                    }
                } elseif (in_array($attrLower, ['colspan', 'rowspan'], true)) {
                    if (!ctype_digit($value) || (int) $value < 1 || (int) $value > 100) {
                        $child->removeAttribute($attrName);
                    }
                }
            }
            if ($tag === 'a' && $child->getAttribute('target') === '_blank') {
                $child->setAttribute('rel', 'noopener noreferrer');
            }
            $clean($child);
        }
    };
    $clean($root);

    $out = '';
    foreach ($root->childNodes as $child) {
        $out .= $doc->saveHTML($child);
    }
    return trim($out);
}

/**
 * 按站点时区格式化日期时间。
 *
 * @param string|null $datetime MySQL DATETIME 字符串
 * @param string $format 输出格式
 * @return string 格式化结果
 */
function format_date(?string $datetime, string $format = 'Y年n月j日'): string
{
    if ($datetime === null || $datetime === '' || $datetime === '0000-00-00 00:00:00') {
        return '';
    }
    $ts = strtotime($datetime);
    return $ts === false ? '' : date($format, $ts);
}

/**
 * 生成分页导航 HTML（保留现有查询参数，首页/末页自动禁用）。
 *
 * @param int $page 当前页码
 * @param int $totalPages 总页数
 * @param string $route 路由
 * @param array<string,string|int|null> $params 其他查询参数
 * @return string 分页 HTML；不足两页时返回空字符串
 */
function pagination_html(int $page, int $totalPages, string $route, array $params = []): string
{
    if ($totalPages <= 1) {
        return '';
    }
    $page = max(1, min($page, $totalPages));
    $html = '<nav class="pagination" aria-label="文章分页">';
    if ($page > 1) {
        $html .= '<a class="page-link page-prev" rel="prev" href="' . e(url($route, $params + ['page' => $page - 1])) . '">上一页</a>';
    } else {
        $html .= '<span class="page-link is-disabled" aria-disabled="true">上一页</span>';
    }
    $start = max(1, $page - 2);
    $end = min($totalPages, $page + 2);
    for ($i = $start; $i <= $end; $i++) {
        if ($i === $page) {
            $html .= '<span class="page-link is-current" aria-current="page">' . $i . '</span>';
        } else {
            $html .= '<a class="page-link" href="' . e(url($route, $params + ['page' => $i])) . '">' . $i . '</a>';
        }
    }
    if ($page < $totalPages) {
        $html .= '<a class="page-link page-next" rel="next" href="' . e(url($route, $params + ['page' => $page + 1])) . '">下一页</a>';
    } else {
        $html .= '<span class="page-link is-disabled" aria-disabled="true">下一页</span>';
    }
    return $html . '</nav>';
}

/**
 * 生成文章详情页路由片段。
 *
 * 规则：post/{文章ID}.html（ID 从 1 开始），兼容模式下会拼入 ?r= 参数；
 * 若记录缺少有效 ID（理论上不会出现），回退为 post/{slug} 旧路由。
 *
 * @param array<string,mixed> $post 文章记录
 * @return string 路由片段，例如 post/1.html
 */
function post_route(array $post): string
{
    $id = (int) ($post['id'] ?? 0);
    if ($id > 0) {
        return 'post/' . $id . '.html';
    }
    return 'post/' . (string) ($post['slug'] ?? '');
}

/**
 * 生成文章详情页 URL。
 *
 * @param array<string,mixed> $post 文章记录
 * @return string URL
 */
function post_url(array $post): string
{
    return url(post_route($post));
}

/**
 * 生成独立页面 URL。
 *
 * @param array<string,mixed> $page 页面记录
 * @return string URL
 */
function page_url(array $page): string
{
    return url('p/' . (string) $page['slug']);
}

/**
 * 生成分类归档 URL。
 *
 * @param array<string,mixed> $category 分类记录
 * @param int $page 页码
 * @return string URL
 */
function category_url(array $category, int $page = 1): string
{
    return url('category/' . (string) $category['slug'], $page > 1 ? ['page' => $page] : []);
}

/**
 * 生成标签归档 URL。
 *
 * @param array<string,mixed> $tag 标签记录
 * @param int $page 页码
 * @return string URL
 */
function tag_url(array $tag, int $page = 1): string
{
    return url('tag/' . (string) $tag['slug'], $page > 1 ? ['page' => $page] : []);
}

/**
 * 生成标签暖色配色类名，用于彩色标签模式下让同一标签在主页侧栏与文章页保持同一种颜色。
 *
 * 规则：按标签主键 id 固定映射到 1–8 号暖色，不随页面中标签排列顺序变化；
 * 后台未开启“彩色标签”时该类名不会命中任何样式，不影响默认标签外观。
 *
 * @param array<string,mixed> $tag 标签记录（需包含 id 字段）
 * @return string 形如 " tag-color-3" 的类名片段（带前导空格，便于直接拼接）
 */
function tag_color_class(array $tag): string
{
    // 主键缺失或异常时退回 1 号色，保证返回值始终落在 1–8 的合法范围。
    $id = max(1, (int) ($tag['id'] ?? 1));
    $colorIndex = ($id - 1) % 8 + 1;
    return ' tag-color-' . $colorIndex;
}

/**
 * 后台页面统一入口：未登录时跳转到登录页。
 *
 * @return void
 */
function require_admin(): void
{
    if (!Auth::check()) {
        redirect(admin_url('login'));
    }
}

/**
 * 生成用户显示名首字符，用于无头像时的字符头像。
 *
 * @param string $name 显示名
 * @return string 单个字符
 */
function initial_char(string $name): string
{
    $name = trim($name);
    return $name === '' ? 'B' : mb_substr($name, 0, 1, 'UTF-8');
}

/**
 * 获取首页侧栏可排序卡片的名称映射。
 *
 * 键名用于写入设置项 sidebar_order 与后台拖动列表的 data-widget-key，
 * 值用于后台列表展示；顺序即默认显示顺序：分类、标签、日历、最新留言。
 *
 * @return array<string,string> 卡片键名到中文名称的映射
 */
function sidebar_widget_labels(): array
{
    return [
        'category' => '分类',
        'tags' => '标签',
        'calendar' => '日历',
        'latest_comments' => '最新留言',
    ];
}

/**
 * 读取首页侧栏卡片的显示顺序。
 *
 * 设置项 sidebar_order 以英文逗号保存卡片键名；解析时过滤非法值与重复项，
 * 缺失的卡片按默认顺序补到末尾，保证始终返回完整的四项顺序且不会因脏数据导致卡片丢失。
 *
 * @return list<string> 卡片键名顺序数组
 */
function sidebar_widget_order(): array
{
    $defaults = array_keys(sidebar_widget_labels());
    $raw = (string) setting('sidebar_order', implode(',', $defaults));
    $order = [];
    foreach (explode(',', $raw) as $key) {
        $key = trim($key);
        if (in_array($key, $defaults, true) && !in_array($key, $order, true)) {
            $order[] = $key;
        }
    }
    foreach ($defaults as $key) {
        if (!in_array($key, $order, true)) {
            $order[] = $key;
        }
    }
    return $order;
}

/**
 * 读取项目根目录 VERSION 文件中的程序版本号。
 *
 * 后台顶栏版本徽标与前台页脚版本号共用，文件不存在或为空时返回空字符串。
 *
 * @return string 版本号（不含 v 前缀）
 */
function app_version(): string
{
    $versionFile = BANQIAO_ROOT . '/VERSION';
    return is_file($versionFile) ? trim((string) file_get_contents($versionFile)) : '';
}

/**
 * 读取经过 trim 的 POST 字符串字段。
 *
 * @param string $key 字段名
 * @param string $default 默认值
 * @return string 字段值
 */
function post_str(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

/**
 * 读取经过 trim 的 GET 字符串字段。
 *
 * @param string $key 字段名
 * @param string $default 默认值
 * @return string 字段值
 */
function get_str(string $key, string $default = ''): string
{
    $value = $_GET[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

/**
 * 读取正整数 GET 参数（用于页码）。
 *
 * @param string $key 参数名
 * @param int $default 默认值
 * @return int 正整数
 */
function get_page(string $key = 'page', int $default = 1): int
{
    $raw = $_GET[$key] ?? '';
    $n = is_string($raw) || is_int($raw) ? (int) $raw : 0;
    return max(1, $n > 0 ? $n : $default);
}