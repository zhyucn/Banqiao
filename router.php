<?php

/**
 * PHP 内置服务器路由脚本（仅用于本地开发与测试）。
 *
 * 用法：php -S 127.0.0.1:8088 -t . router.php
 */

declare(strict_types=1);

$path = rawurldecode((string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/'));
$path = '/' . ltrim(str_replace('\\', '/', $path), '/');
$root = realpath(__DIR__) ?: __DIR__;

// 拒绝空字节、目录穿越、隐藏文件与后台私有路径。
$privatePathPattern = '~/(?:system/(?:config\.php|classes|controllers|themes|bootstrap\.php'
    . '|helpers\.php|routes\.php|config\.example\.php)|users/(?:controllers|views)|storage)(?:/|$)~i';
$blocked = str_contains($path, "\0")
    || preg_match('~(?:^|/)\.(?!well-known(?:/|$))~', $path) === 1
    || preg_match($privatePathPattern, $path) === 1
    || preg_match('~/content/uploads/.*\.(?:php\d?|phtml|phar|cgi|pl|py|sh|htaccess)$~i', $path) === 1;

if ($blocked) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo '404 Not Found';
    return true;
}

$staticPrefixes = [
    '/system/assets/',
    '/users/assets/',
    '/content/uploads/',
    '/install/style.css',
];

foreach ($staticPrefixes as $prefix) {
    if (!str_starts_with($path, $prefix)) {
        continue;
    }

    $candidate = realpath($root . $path);
    if (
        $candidate !== false
        && str_starts_with($candidate, $root . DIRECTORY_SEPARATOR)
        && is_file($candidate)
        && preg_match('/\.(?:php\d?|phtml|phar|cgi|pl|py|sh)$/i', $candidate) !== 1
    ) {
        return false;
    }

    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo '404 Not Found';
    return true;
}

if ($path === '/install' || str_starts_with($path, '/install/')) {
    if ($path === '/install' || $path === '/install/' || $path === '/install/index.php') {
        require __DIR__ . '/install/index.php';
        return true;
    }

    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo '404 Not Found';
    return true;
}

require __DIR__ . '/index.php';
return true;
