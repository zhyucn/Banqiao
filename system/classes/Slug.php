<?php

declare(strict_types=1);

namespace Banqiao\System;

use PDO;

/**
 * URL 别名（slug）生成与唯一性保障。
 */
final class Slug
{
    public static function isValid(string $slug): bool
    {
        return $slug !== ''
            && strlen($slug) <= 100
            && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) === 1;
    }

    public static function make(string $text, string $fallbackPrefix = 'item'): string
    {
        $normalized = mb_strtolower(trim($text));
        if (function_exists('iconv')) {
            $transliterated = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $normalized);
            if (is_string($transliterated) && $transliterated !== '') {
                $normalized = strtolower($transliterated);
            }
        }
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $normalized), '-');
        $slug = substr($slug, 0, 80);
        $slug = rtrim($slug, '-');
        if ($slug === '' || preg_match('/^[0-9]+$/', $slug) === 1) {
            $hash = substr(hash('sha256', mb_strtolower(trim($text))), 0, 8);
            $slug = $fallbackPrefix . '-' . $hash;
        }

        return $slug;
    }

    /**
     * 在指定表中生成唯一别名；表名只能来自内部白名单。
     */
    public static function unique(PDO $pdo, string $table, string $base, ?int $exceptId = null): string
    {
        if (!in_array($table, ['posts', 'categories', 'tags'], true)) {
            throw new \InvalidArgumentException('不支持的别名表。');
        }
        $base = rtrim(substr($base, 0, 90), '-');
        if ($base === '') {
            $base = 'item';
        }

        $candidate = $base;
        $suffix = 2;
        while (true) {
            if ($exceptId === null) {
                $statement = $pdo->prepare(sprintf('SELECT COUNT(*) FROM %s WHERE slug = :slug', $table));
                $statement->execute(['slug' => $candidate]);
            } else {
                $statement = $pdo->prepare(
                    sprintf('SELECT COUNT(*) FROM %s WHERE slug = :slug AND id <> :id', $table)
                );
                $statement->execute(['slug' => $candidate, 'id' => $exceptId]);
            }
            if ((int) $statement->fetchColumn() === 0) {
                return $candidate;
            }
            $candidate = $base . '-' . $suffix;
            $suffix++;
        }
    }
}
