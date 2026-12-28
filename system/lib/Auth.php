<?php
/**
 * Banqiao 管理员认证类。
 *
 * 职责：基于会话维护后台登录状态，提供登录、退出、当前用户查询与登录校验。
 *
 * @package Banqiao
 */

declare(strict_types=1);

namespace Banqiao;

// 防止绕过入口直接请求类文件：必须由已定义根目录的入口脚本加载。
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

use PDO;

/**
 * 后台身份认证工具。
 */
final class Auth
{
    /**
     * 会话中的用户主键键名。
     */
    private const SESSION_KEY = '_banqiao_uid';

    /**
     * 当前请求缓存的用户记录。
     *
     * @var array<string,mixed>|null
     */
    private static ?array $user = null;

    /**
     * 禁止实例化工具类。
     */
    private function __construct()
    {
    }

    /**
     * 使用用户名与密码尝试登录，成功后重置会话 ID 防止会话固定攻击。
     *
     * @param string $username 登录名
     * @param string $password 明文密码
     * @return bool 登录是否成功
     */
    public static function attempt(string $username, string $password): bool
    {
        $stmt = db()->prepare('SELECT id, username, email, display_name, password_hash FROM users WHERE username = :u LIMIT 1');
        $stmt->execute([':u' => $username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        // 即使用户不存在也执行一次哈希校验，降低账号枚举的时序差异。
        $hash = is_array($user) ? (string) $user['password_hash'] : '$2y$10$invalidinvalidinvalidinvalidinvalidinvalidinvalidinvalidi';
        $ok = password_verify($password, $hash);
        if (!is_array($user) || !$ok) {
            return false;
        }

        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            // 算法升级时无感更新密码哈希。
            $up = db()->prepare('UPDATE users SET password_hash = :h WHERE id = :id');
            $up->execute([':h' => password_hash($password, PASSWORD_DEFAULT), ':id' => (int) $user['id']]);
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION[self::SESSION_KEY] = (int) $user['id'];
        self::$user = null;
        return true;
    }

    /**
     * 判断当前请求是否已登录。
     *
     * @return bool 已登录返回 true
     */
    public static function check(): bool
    {
        return self::user() !== null;
    }

    /**
     * 获取当前登录用户记录（不含密码哈希）。
     *
     * @return array<string,mixed>|null 未登录返回 null
     */
    public static function user(): ?array
    {
        if (self::$user !== null) {
            return self::$user;
        }
        $uid = (int) ($_SESSION[self::SESSION_KEY] ?? 0);
        if ($uid <= 0) {
            return null;
        }
        $stmt = db()->prepare('SELECT id, username, email, display_name, role, created_at FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $uid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            unset($_SESSION[self::SESSION_KEY]);
            return null;
        }
        self::$user = $row;
        return $row;
    }

    /**
     * 退出登录并清理会话。
     *
     * @return void
     */
    public static function logout(): void
    {
        unset($_SESSION[self::SESSION_KEY]);
        self::$user = null;
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }
}