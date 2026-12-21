<?php

declare(strict_types=1);

namespace Banqiao\System;

/**
 * 登录失败锁定：连续失败 5 次锁定 15 分钟（按账号 + IP 键）。
 */
final class LoginThrottle
{
    public const MAX_ATTEMPTS = 5;
    public const LOCK_SECONDS = 900;

    public static function isLocked(string $key): bool
    {
        $pdo = Database::pdo();
        $statement = $pdo->prepare('SELECT locked_until FROM login_attempts WHERE attempt_key = :attempt_key');
        $statement->execute(['attempt_key' => $key]);
        $lockedUntil = $statement->fetchColumn();
        if (!is_string($lockedUntil) || $lockedUntil === '') {
            return false;
        }

        $timestamp = strtotime($lockedUntil);
        if ($timestamp !== false && $timestamp > time()) {
            return true;
        }
        if ($timestamp !== false) {
            $delete = $pdo->prepare('DELETE FROM login_attempts WHERE attempt_key = :attempt_key');
            $delete->execute(['attempt_key' => $key]);
        }

        return false;
    }

    public static function fail(string $key): void
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $insert = $pdo->prepare(
                'INSERT IGNORE INTO login_attempts (attempt_key, attempts, locked_until, updated_at) '
                . 'VALUES (:attempt_key, 0, NULL, :updated_at)'
            );
            $insert->execute(['attempt_key' => $key, 'updated_at' => now()]);

            $select = $pdo->prepare(
                'SELECT attempts, locked_until FROM login_attempts WHERE attempt_key = :attempt_key FOR UPDATE'
            );
            $select->execute(['attempt_key' => $key]);
            $row = $select->fetch();
            $attempts = (int) ($row['attempts'] ?? 0) + 1;
            $lockedUntil = null;
            $existingLock = isset($row['locked_until']) ? strtotime((string) $row['locked_until']) : false;
            if ($existingLock !== false && $existingLock <= time()) {
                $attempts = 1;
            }
            if ($attempts >= self::MAX_ATTEMPTS) {
                $lockedUntil = date('Y-m-d H:i:s', time() + self::LOCK_SECONDS);
            }

            $update = $pdo->prepare(
                'UPDATE login_attempts SET attempts = :attempts, locked_until = :locked_until, '
                . 'updated_at = :updated_at WHERE attempt_key = :attempt_key'
            );
            $update->execute([
                'attempts' => $attempts,
                'locked_until' => $lockedUntil,
                'updated_at' => now(),
                'attempt_key' => $key,
            ]);
            $pdo->commit();
        } catch (\Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
    }

    public static function clear(string $key): void
    {
        $statement = Database::pdo()->prepare('DELETE FROM login_attempts WHERE attempt_key = :attempt_key');
        $statement->execute(['attempt_key' => $key]);
    }
}
