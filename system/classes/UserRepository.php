<?php

declare(strict_types=1);

namespace Banqiao\System;

/**
 * users 表查询。
 */
final class UserRepository
{
    /**
     * @return array<string, mixed>|null
     */
    public static function findById(int $id): ?array
    {
        $statement = Database::pdo()->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $id]);
        $user = $statement->fetch();

        return is_array($user) ? $user : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findByUsername(string $username): ?array
    {
        $statement = Database::pdo()->prepare('SELECT * FROM users WHERE username = :username LIMIT 1');
        $statement->execute(['username' => $username]);
        $user = $statement->fetch();

        return is_array($user) ? $user : null;
    }

    /**
     * 获取站点管理员，用于展示作者 Gravatar 头像。
     *
     * @return array<string, mixed>|null
     */
    public static function findAdmin(): ?array
    {
        $statement = Database::pdo()->query(
            "SELECT * FROM users WHERE role = 'admin' ORDER BY id ASC LIMIT 1"
        );
        $user = $statement === false ? false : $statement->fetch();

        return is_array($user) ? $user : null;
    }

    public static function updateEmail(int $id, string $email): void
    {
        $statement = Database::pdo()->prepare(
            'UPDATE users SET email = :email, updated_at = :updated_at WHERE id = :id'
        );
        $statement->execute([
            'email' => $email,
            'updated_at' => now(),
            'id' => $id,
        ]);
    }

    public static function updatePassword(int $id, string $passwordHash): void
    {
        $statement = Database::pdo()->prepare(
            'UPDATE users SET password_hash = :password_hash, updated_at = :updated_at WHERE id = :id'
        );
        $statement->execute([
            'password_hash' => $passwordHash,
            'updated_at' => now(),
            'id' => $id,
        ]);
    }

    public static function emailExists(string $email, int $exceptId): bool
    {
        $statement = Database::pdo()->prepare(
            'SELECT COUNT(*) FROM users WHERE email = :email AND id <> :id'
        );
        $statement->execute(['email' => $email, 'id' => $exceptId]);

        return (int) $statement->fetchColumn() > 0;
    }
}
