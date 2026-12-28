<?php
/**
 * Banqiao 数据库连接类。
 *
 * 职责：按用户配置文件中的数据库参数创建并复用唯一的 PDO 连接，
 * 统一使用 utf8mb4 字符集、关闭模拟预处理并开启异常模式，防止 SQL 注入。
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
use PDOException;
use RuntimeException;

/**
 * PDO 连接单例。
 */
final class Database
{
    /**
     * 已建立的 PDO 连接实例。
     *
     * @var PDO|null
     */
    private static ?PDO $pdo = null;

    /**
     * 禁止实例化工具类。
     */
    private function __construct()
    {
    }

    /**
     * 根据配置创建并缓存 PDO 连接。
     *
     * @param array{host:string,port?:int,name:string,user:string,pass:string,charset?:string} $db 数据库配置
     * @return PDO 可复用的数据库连接
     * @throws RuntimeException 连接失败时抛出，便于上层给出友好提示
     */
    public static function connection(array $db): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $port = isset($db['port']) && $db['port'] > 0 ? (int) $db['port'] : 3306;
        $charset = $db['charset'] ?? 'utf8mb4';
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $db['host'], $port, $db['name'], $charset);

        try {
            // 使用真实预处理语句，避免模拟预处理带来的类型与转义隐患。
            self::$pdo = new PDO($dsn, $db['user'], $db['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ]);
        } catch (PDOException $e) {
            // 生产环境不直接暴露数据库账号信息，仅给出可操作的排查提示。
            throw new RuntimeException('数据库连接失败，请检查数据库地址、名称、账号与密码是否正确。', 0, $e);
        }

        return self::$pdo;
    }
}