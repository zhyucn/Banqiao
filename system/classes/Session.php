<?php

declare(strict_types=1);

namespace Banqiao\System;

/**
 * 安全会话启动器：HttpOnly、SameSite=Lax、严格模式、空闲超时与定期轮换。
 */
final class Session
{
    private const IDLE_TIMEOUT = 7200;
    private const ROTATE_INTERVAL = 1800;

    public static function start(): void
    {
        if (PHP_SAPI === 'cli' || session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_samesite', 'Lax');
        ini_set('session.gc_maxlifetime', (string) self::IDLE_TIMEOUT);
        ini_set('session.use_trans_sid', '0');

        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
        $cookiePath = BANQIAO_BASE === '' ? '/' : BANQIAO_BASE . '/';

        $sessionDirectory = BANQIAO_STORAGE . '/sessions';
        if (!is_dir($sessionDirectory)) {
            @mkdir($sessionDirectory, 0700, true);
        }
        if (is_dir($sessionDirectory) && is_writable($sessionDirectory)) {
            session_save_path($sessionDirectory);
        }

        $sessionName = 'banqiao_session_' . substr(hash('sha256', BANQIAO_ROOT . '|' . BANQIAO_BASE), 0, 16);
        session_name($sessionName);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => $cookiePath,
            'domain' => '',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        if (!session_start()) {
            http_response_code(500);
            header('Content-Type: text/plain; charset=UTF-8');
            exit('无法启动会话，请检查 PHP 会话目录权限。');
        }

        $now = time();
        $lastActivity = (int) ($_SESSION['_last_activity'] ?? $now);
        if ($now - $lastActivity > self::IDLE_TIMEOUT) {
            $_SESSION = [];
            session_regenerate_id(true);
        }
        $_SESSION['_last_activity'] = $now;

        $createdAt = (int) ($_SESSION['_created_at'] ?? $now);
        if ($now - $createdAt > self::ROTATE_INTERVAL) {
            session_regenerate_id(true);
            $_SESSION['_created_at'] = $now;
        } elseif (!isset($_SESSION['_created_at'])) {
            $_SESSION['_created_at'] = $now;
        }
    }
}
