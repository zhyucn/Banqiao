<?php

declare(strict_types=1);

namespace Banqiao\System;

use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use PDO;

/**
 * PDO 连接工厂与全局连接容器。
 */
final class Database
{
    private static ?PDO $pdo = null;

    /**
     * @param array<string, mixed> $config
     */
    public static function init(array $config, string $timezone): void
    {
        self::$pdo = self::make($config, $timezone);
    }

    /**
     * 创建关闭模拟预处理、关闭多语句执行的 PDO 连接。
     *
     * @param array<string, mixed> $config
     */
    public static function make(array $config, string $timezone = 'Asia/Shanghai'): PDO
    {
        $host = (string) ($config['host'] ?? '127.0.0.1');
        $port = (int) ($config['port'] ?? 3306);
        $name = (string) ($config['name'] ?? '');
        $charset = (string) ($config['charset'] ?? 'utf8mb4');
        if (!in_array($charset, ['utf8mb4', 'utf8'], true)) {
            $charset = 'utf8mb4';
        }

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $name, $charset);
        $multiStatementsAttribute = defined('Pdo\\Mysql::ATTR_MULTI_STATEMENTS')
            ? (int) constant('Pdo\\Mysql::ATTR_MULTI_STATEMENTS')
            : PDO::MYSQL_ATTR_MULTI_STATEMENTS;
        $pdo = new PDO(
            $dsn,
            (string) ($config['user'] ?? ''),
            (string) ($config['pass'] ?? ''),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
                $multiStatementsAttribute => false,
            ]
        );

        try {
            $zone = new DateTimeZone($timezone);
        } catch (\Throwable) {
            $zone = new DateTimeZone('Asia/Shanghai');
        }
        $offset = (new DateTimeImmutable('now', $zone))->format('P');
        $pdo->exec('SET time_zone = ' . $pdo->quote($offset));
        $sqlMode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION,ERROR_FOR_DIVISION_BY_ZERO,'
            . 'NO_ZERO_DATE,NO_ZERO_IN_DATE';
        $pdo->exec('SET SESSION sql_mode = ' . $pdo->quote($sqlMode));

        return $pdo;
    }

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            throw new LogicException('数据库尚未初始化。');
        }

        return self::$pdo;
    }

    public static function reset(): void
    {
        self::$pdo = null;
    }
}
