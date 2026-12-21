<?php

declare(strict_types=1);

namespace Banqiao\System;

/**
 * 会话绑定的同步令牌（CSRF）。
 */
final class Csrf
{
    private static string $cliToken = '';

    public static function token(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            if (self::$cliToken === '') {
                self::$cliToken = bin2hex(random_bytes(32));
            }

            return self::$cliToken;
        }

        if (!isset($_SESSION['_csrf']) || !is_string($_SESSION['_csrf']) || strlen($_SESSION['_csrf']) !== 64) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['_csrf'];
    }

    public static function rotate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
            return;
        }
        self::$cliToken = bin2hex(random_bytes(32));
    }

    public static function verify(?string $token): bool
    {
        return is_string($token) && $token !== '' && hash_equals(self::token(), $token);
    }

    /**
     * 校验 POST 表单字段或 X-CSRF-Token 请求头。
     */
    public static function requireValid(?string $token = null): void
    {
        if ($token === null) {
            $token = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        }
        if (!is_string($token) || !self::verify($token)) {
            abort(419, '安全令牌无效或已过期，请刷新页面后重试。');
        }
    }
}
