<?php

declare(strict_types=1);

namespace Banqiao\System;

/**
 * 登录态、密码与角色校验。
 */
final class Auth
{
    /** @var array<string, mixed>|null */
    private static ?array $user = null;

    private static bool $resolved = false;

    /**
     * @return array<string, mixed>|null
     */
    public static function user(): ?array
    {
        if (self::$resolved) {
            return self::$user;
        }
        self::$resolved = true;
        $id = (int) ($_SESSION['user_id'] ?? 0);
        if ($id > 0) {
            self::$user = UserRepository::findById($id);
            if (self::$user === null) {
                unset($_SESSION['user_id']);
            }
        }

        return self::$user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function id(): ?int
    {
        $user = self::user();

        return $user === null ? null : (int) $user['id'];
    }

    /**
     * 建立登录态：更换会话 ID 并轮换 CSRF 令牌，防止会话固定。
     *
     * @param array<string, mixed> $user
     */
    public static function login(array $user): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['_created_at'] = time();
            $_SESSION['_last_activity'] = time();
        }
        Csrf::rotate();
        self::$user = $user;
        self::$resolved = true;
    }

    /**
     * 注销并销毁会话与 Cookie。
     */
    public static function logout(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = [];
            if ((bool) ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(session_name(), '', [
                    'expires' => time() - 42000,
                    'path' => $params['path'],
                    'domain' => $params['domain'],
                    'secure' => $params['secure'],
                    'httponly' => $params['httponly'],
                    'samesite' => 'Lax',
                ]);
            }
            session_destroy();
        }
        Csrf::rotate();
        self::$user = null;
        self::$resolved = true;
    }

    /**
     * @return array<string, mixed>
     */
    public static function requireLogin(): array
    {
        $user = self::user();
        if ($user === null) {
            flash('warning', '请先登录后再继续。');
            redirect('/login');
        }

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    public static function requireAdmin(): array
    {
        $user = self::requireLogin();
        if (!in_array((string) $user['role'], ['admin', 'editor'], true)) {
            abort(403, '当前账号没有后台访问权限。');
        }
        if (setting('security_admin_region_enabled', '0') === '1') {
            $access = IpRegion::authorize(Client::ip(), setting('security_admin_allowed_regions', ''));
            if (!$access['allowed']) {
                self::logout();
                Session::start();
                flash('error', $access['message'] !== '' ? $access['message'] : '当前 IP 所在地区不允许访问后台。');
                redirect('/login');
            }
        }

        return $user;
    }

    public static function isAdminRole(?array $user): bool
    {
        return $user !== null && in_array((string) ($user['role'] ?? ''), ['admin', 'editor'], true);
    }

    public static function hashPassword(string $password): string
    {
        $algorithm = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;

        return password_hash($password, $algorithm);
    }

    public static function verifyPassword(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    public static function needsRehash(string $hash): bool
    {
        $algorithm = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;

        return password_needs_rehash($hash, $algorithm);
    }

    public static function loginAttemptKey(string $username): string
    {
        return hash_hmac('sha256', mb_strtolower(trim($username)) . '|' . Client::ip(), BANQIAO_KEY);
    }
}
