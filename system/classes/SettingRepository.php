<?php

declare(strict_types=1);

namespace Banqiao\System;

/**
 * settings 键值表访问。
 */
final class SettingRepository
{
    /**
     * @return array<string, string>
     */
    public static function all(): array
    {
        $rows = Database::pdo()->query('SELECT name, value FROM settings')->fetchAll();
        $settings = [];
        foreach ($rows as $row) {
            $settings[(string) $row['name']] = (string) $row['value'];
        }

        return $settings;
    }

    /**
     * @param array<string, string> $values
     */
    public static function updateMany(array $values): void
    {
        $pdo = Database::pdo();
        $statement = $pdo->prepare(
            'INSERT INTO settings (name, value) VALUES (:name, :value) '
            . 'ON DUPLICATE KEY UPDATE value = VALUES(value)'
        );
        $pdo->beginTransaction();
        try {
            foreach ($values as $name => $value) {
                $statement->execute(['name' => $name, 'value' => $value]);
            }
            $pdo->commit();
        } catch (\Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
        setting_refresh();
    }
}
