<?php

/**
 * Banqiao 应用引导文件。
 *
 * 负责路径常量、自动加载、会话、时区、错误处理与数据库初始化。
 */

declare(strict_types=1);

use Banqiao\System\Database;
use Banqiao\System\Session;

if (!defined('BANQIAO_ROOT')) {
    define('BANQIAO_ROOT', dirname(__DIR__));
}

if (!defined('BANQIAO_VERSION')) {
    $versionFile = BANQIAO_ROOT . '/VERSION';
    $version = is_file($versionFile) ? trim((string) file_get_contents($versionFile)) : '';
    if (preg_match('/^[0-9]+\.[0-9]+\.[0-9]+(?:[-+][0-9A-Za-z.-]+)?$/', $version) !== 1) {
        $version = '0.4.5';
    }
    define('BANQIAO_VERSION', $version);
}

if (!defined('BANQIAO_TIPTAP_VERSION')) {
    $editorVersionFile = BANQIAO_ROOT . '/users/assets/vendor/tiptap/VERSION';
    $editorVersion = is_file($editorVersionFile) ? trim((string) file_get_contents($editorVersionFile)) : '';
    if (preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/', $editorVersion) !== 1) {
        $editorVersion = '3.35.3';
    }
    define('BANQIAO_TIPTAP_VERSION', $editorVersion);
}

if (!defined('BANQIAO_SYSTEM')) {
    define('BANQIAO_SYSTEM', BANQIAO_ROOT . '/system');
}

if (!defined('BANQIAO_STORAGE')) {
    define('BANQIAO_STORAGE', BANQIAO_ROOT . '/storage');
}

if (!defined('BANQIAO_CONFIG')) {
    define('BANQIAO_CONFIG', BANQIAO_SYSTEM . '/config.php');
}

mb_internal_encoding('UTF-8');
date_default_timezone_set('Asia/Shanghai');

// 根据 Web 根目录计算子目录部署前缀，例如 "/blog"；根目录部署时为空字符串。
$documentRoot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
$projectRoot = realpath(BANQIAO_ROOT);
$basePath = '';
if ($documentRoot !== false && $projectRoot !== false) {
    $normalizedRoot = str_replace('\\', '/', $projectRoot);
    $normalizedDocumentRoot = rtrim(str_replace('\\', '/', $documentRoot), '/');
    if (str_starts_with(strtolower($normalizedRoot), strtolower($normalizedDocumentRoot))) {
        $basePath = substr($normalizedRoot, strlen($normalizedDocumentRoot));
    }
}
define('BANQIAO_BASE', rtrim($basePath, '/'));

require_once BANQIAO_SYSTEM . '/helpers.php';

spl_autoload_register(static function (string $class): void {
    $prefixes = [
        'Banqiao\\System\\' => BANQIAO_SYSTEM . '/classes/',
        'Banqiao\\Users\\Controllers\\' => BANQIAO_ROOT . '/users/controllers/',
    ];

    foreach ($prefixes as $prefix => $directory) {
        if (!str_starts_with($class, $prefix)) {
            continue;
        }

        $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
        $file = $directory . $relative . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', BANQIAO_STORAGE . '/logs/php-error.log');

if (PHP_SAPI !== 'cli') {
    set_exception_handler(static function (Throwable $exception): void {
        banqiao_handle_exception($exception);
    });

    register_shutdown_function(static function (): void {
        $error = error_get_last();
        if ($error === null || !in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
            return;
        }

        banqiao_log('Fatal error: ' . $error['message'] . ' in ' . $error['file'] . ':' . $error['line']);
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/html; charset=UTF-8');
        }
        echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8"><title>服务暂时不可用</title></head>';
        echo '<body><h1>500</h1><p>服务暂时不可用，请稍后再试。</p></body></html>';
    });
}

Session::start();

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('X-Permitted-Cross-Domain-Policies: none');
    header(
        "Content-Security-Policy: default-src 'self'; base-uri 'self'; form-action 'self'; "
        . "frame-ancestors 'none'; object-src 'none'; "
        . "img-src 'self' data: https: http:; "
        . "style-src 'self' 'unsafe-inline'; script-src 'self'; connect-src 'self'; "
        . "font-src 'self' data:; media-src 'none'"
    );
}

$GLOBALS['banqiao_config'] = [
    'app' => [
        'version' => BANQIAO_VERSION,
        'debug' => false,
        'key' => '',
        'timezone' => 'Asia/Shanghai',
    ],
    'db' => [],
    'site' => ['url' => ''],
];

if (is_file(BANQIAO_CONFIG)) {
    /** @var array<string, mixed> $loadedConfig */
    $loadedConfig = require BANQIAO_CONFIG;
    $GLOBALS['banqiao_config'] = array_replace_recursive($GLOBALS['banqiao_config'], $loadedConfig);
    $timezone = (string) config('app.timezone', 'Asia/Shanghai');
    if (!in_array($timezone, timezone_identifiers_list(), true)) {
        $timezone = 'Asia/Shanghai';
    }
    date_default_timezone_set($timezone);
    define('BANQIAO_INSTALLED', true);
    define('BANQIAO_DEBUG', config('app.debug', false) === true);
    ini_set('display_errors', BANQIAO_DEBUG ? '1' : '0');
    define('BANQIAO_KEY', (string) config('app.key', ''));
    $siteUrl = rtrim((string) config('site.url', ''), '/');
    define('BANQIAO_SITE_URL', $siteUrl !== '' ? $siteUrl : 'http://localhost');

    $database = config('db', []);
    if (is_array($database)) {
        Database::init($database, $timezone);
    }
} else {
    define('BANQIAO_INSTALLED', false);
    define('BANQIAO_DEBUG', false);
    define('BANQIAO_KEY', '');
    define('BANQIAO_SITE_URL', 'http://localhost');

    if (!defined('BANQIAO_INSTALLER') && PHP_SAPI !== 'cli') {
        header('Location: ' . url('/install/'), true, 302);
        exit;
    }
}
