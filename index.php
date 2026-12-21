<?php

/**
 * Banqiao 前台唯一入口。
 *
 * 所有面向访客与后台的 HTTP 请求均由此处进入，再由 Router 分发。
 */

declare(strict_types=1);

require __DIR__ . '/system/bootstrap.php';

// 有访问时在请求结束后检查到期的友情链接；不阻塞正常输出。
if (PHP_SAPI !== 'cli' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    register_shutdown_function(static function (): void {
        try {
            \Banqiao\System\FriendLinkService::runScheduledIfDue();
        } catch (Throwable $exception) {
            banqiao_log('Friend link scheduler failed: ' . $exception->getMessage());
        }
    });
}

try {
    /** @var \Banqiao\System\Router $router */
    $router = require BANQIAO_SYSTEM . '/routes.php';
    $requestPath = banqiao_request_path();
    $resolvedPostPath = \Banqiao\System\PseudoStatic::resolvePostPath($requestPath);
    if ($resolvedPostPath !== null) {
        $requestPath = $resolvedPostPath;
    }
    $router->dispatch((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), $requestPath);
} catch (Throwable $exception) {
    banqiao_handle_exception($exception);
}
