<?php
/**
 * Banqiao CSRF 令牌类。
 *
 * 职责：为所有写操作表单生成并校验一次性会话令牌，防止跨站请求伪造。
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

/**
 * CSRF 防护工具。
 */
final class Csrf
{
    /**
     * 会话中的令牌键名。
     */
    private const SESSION_KEY = '_banqiao_csrf';

    /**
     * 禁止实例化工具类。
     */
    private function __construct()
    {
    }

    /**
     * 获取当前会话令牌，不存在时安全随机生成。
     *
     * @return string 32 字节十六进制令牌
     */
    public static function token(): string
    {
        if (empty($_SESSION[self::SESSION_KEY]) || !is_string($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::SESSION_KEY];
    }

    /**
     * 输出隐藏域形式的 CSRF 字段，供表单直接使用。
     *
     * @return string 已转义的 input 标签
     */
    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . htmlspecialchars(self::token(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">';
    }

    /**
     * 校验请求携带的令牌是否合法。
     *
     * @param string|null $token 请求中的令牌
     * @return bool 校验通过返回 true
     */
    public static function verify(?string $token): bool
    {
        $expected = $_SESSION[self::SESSION_KEY] ?? '';
        return is_string($token) && is_string($expected) && $expected !== '' && hash_equals($expected, $token);
    }

    /**
     * 要求 POST 请求携带合法令牌，否则返回 400 并终止。
     *
     * @return void
     */
    public static function requireValid(): void
    {
        $token = $_POST['_csrf'] ?? null;
        if (!is_string($token) || !self::verify($token)) {
            http_response_code(400);
            exit('请求校验失败，请返回刷新页面后重试。');
        }
    }
}