<?php
/**
 * Banqiao 应用引导文件。
 *
 * 职责：定义根目录常量、注册类自动加载、加载函数库、设置时区与会话、
 * 发送基础安全响应头；若尚未安装则引导到 install 目录。
 *
 * @package Banqiao
 */

declare(strict_types=1);

// 防止被直接请求执行：引导文件只允许被入口脚本包含。
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

// 注册 PSR-4 风格的轻量自动加载：Banqiao\Xxx 映射到 system/lib/Xxx.php。
spl_autoload_register(static function (string $class): void {
    $prefix = 'Banqiao\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $short = substr($class, strlen($prefix));
    if (!preg_match('/^[A-Za-z0-9_]+$/', $short)) {
        return;
    }
    $file = BANQIAO_ROOT . '/system/lib/' . $short . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

require_once BANQIAO_ROOT . '/system/functions.php';

// 统一站点时区，保证发布时间、日历与 RSS 的日期一致。
date_default_timezone_set('Asia/Shanghai');

// 未配置数据库时转到安装程序（安装程序自身通过 BANQIAO_INSTALLING 跳过此分支）。
if (!defined('BANQIAO_INSTALLING') && !is_file(BANQIAO_ROOT . '/users/config.php')) {
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $base = rtrim(dirname($script), '/');
    $base = preg_replace('~/system/admin$~', '', $base) ?? '';
    $base = preg_replace('~/system$~', '', $base) ?? '';
    header('Location: ' . $base . '/install/index.php', true, 302);
    exit;
}

// 数据库结构自动升级：已有站点替换新版本代码后自动补充置顶字段与索引，并修正定时发送历史数据。
ensure_database_upgrades();

// 定时发送到点自动发布：每次非命令行请求入口把已到发布时间的定时文章转为已发布，前台列表与文章页随后正常可见。
if (PHP_SAPI !== 'cli') {
    publish_due_scheduled_posts();
}

if (PHP_SAPI !== 'cli' && setting('security_debug_mode', '0') === '1') {
    // 后台“网站安全”开启调试模式后：打开全部错误级别并在页面直接显示 PHP 错误与警告，便于定位问题。
    error_reporting(E_ALL);
    @ini_set('display_errors', '1');
    @ini_set('display_startup_errors', '1');
}

if (PHP_SAPI !== 'cli') {
    // 会话 Cookie 启用 HttpOnly 与 SameSite=Lax，HTTPS 下自动启用 Secure。
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true,
            'secure' => is_https(),
            'samesite' => 'Lax',
        ]);
        session_name('banqiao_session');
        session_start();
    }

    // 基础安全响应头：禁止 MIME 嗅探、限制嵌入与外部脚本，降低 XSS 与点击劫持风险。
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: https: http:; font-src 'self' data:; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
    if (str_contains((string) ($_SERVER['REQUEST_URI'] ?? ''), '/system/admin/')) {
        // 后台页面禁止被搜索引擎收录。
        header('X-Robots-Tag: noindex, nofollow');
    }
}