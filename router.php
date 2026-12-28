<?php
/**
 * PHP 内置服务器路由脚本（仅用于本地开发调试）。
 *
 * 用法：在项目根目录执行 php -S 127.0.0.1:8181 router.php
 * 作用：真实存在的静态文件交给内置服务器；其余请求交给 index.php 前台控制器。
 *
 * @package Banqiao
 */

declare(strict_types=1);

$path = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?? '/');
$file = __DIR__ . $path;

// 真实文件（CSS/JS/图片或已存在的 PHP 文件）由内置服务器直接处理。
if ($path !== '/' && is_file($file)) {
    return false;
}

require __DIR__ . '/index.php';