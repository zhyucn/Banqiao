<?php

declare(strict_types=1);

namespace Banqiao\System;

use PDOException;

/**
 * 分类与标签数据访问。
 */
final class TermRepository
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function categories(): array
    {
        $statement = Database::pdo()->query(
            "SELECT c.id, c.name, c.slug, c.description, c.sort_order, c.created_at,
                (SELECT COUNT(*) FROM posts p WHERE p.category_id = c.id AND p.status = 'published') AS post_count,
                (SELECT COUNT(*) FROM posts p2 WHERE p2.category_id = c.id) AS all_post_count
             FROM categories c ORDER BY c.sort_order ASC, c.name ASC"
        );

        return $statement->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function tags(): array
    {
        $statement = Database::pdo()->prepare(
            "SELECT t.id, t.name, t.slug, COUNT(p.id) AS post_count
             FROM tags t
             LEFT JOIN post_tags pt ON pt.tag_id = t.id
             LEFT JOIN posts p ON p.id = pt.post_id AND p.status = 'published' AND p.published_at <= :now
             GROUP BY t.id, t.name, t.slug
             ORDER BY post_count DESC, t.name ASC"
        );
        $statement->execute(['now' => now()]);

        return $statement->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function categoryBySlug(string $slug): ?array
    {
        $statement = Database::pdo()->prepare('SELECT * FROM categories WHERE slug = :slug LIMIT 1');
        $statement->execute(['slug' => $slug]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function tagBySlug(string $slug): ?array
    {
        $statement = Database::pdo()->prepare('SELECT * FROM tags WHERE slug = :slug LIMIT 1');
        $statement->execute(['slug' => $slug]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function categoryById(int $id): ?array
    {
        $statement = Database::pdo()->prepare('SELECT * FROM categories WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function tagById(int $id): ?array
    {
        $statement = Database::pdo()->prepare('SELECT * FROM tags WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    public static function slugExists(string $table, string $slug, ?int $exceptId = null): bool
    {
        if (!in_array($table, ['categories', 'tags'], true)) {
            throw new \InvalidArgumentException('不支持的别名表。');
        }
        if ($exceptId === null) {
            $statement = Database::pdo()->prepare(sprintf('SELECT COUNT(*) FROM %s WHERE slug = :slug', $table));
            $statement->execute(['slug' => $slug]);
        } else {
            $statement = Database::pdo()->prepare(
                sprintf('SELECT COUNT(*) FROM %s WHERE slug = :slug AND id <> :id', $table)
            );
            $statement->execute(['slug' => $slug, 'id' => $exceptId]);
        }

        return (int) $statement->fetchColumn() > 0;
    }

    public static function nameExists(string $table, string $name, ?int $exceptId = null): bool
    {
        if (!in_array($table, ['categories', 'tags'], true)) {
            throw new \InvalidArgumentException('不支持的名称表。');
        }
        if ($exceptId === null) {
            $statement = Database::pdo()->prepare(sprintf('SELECT COUNT(*) FROM %s WHERE name = :name', $table));
            $statement->execute(['name' => $name]);
        } else {
            $statement = Database::pdo()->prepare(
                sprintf('SELECT COUNT(*) FROM %s WHERE name = :name AND id <> :id', $table)
            );
            $statement->execute(['name' => $name, 'id' => $exceptId]);
        }

        return (int) $statement->fetchColumn() > 0;
    }

    public static function createCategory(string $name, string $slug, string $description, int $sortOrder): int
    {
        $statement = Database::pdo()->prepare(
            'INSERT INTO categories (name, slug, description, sort_order, created_at) '
            . 'VALUES (:name, :slug, :description, :sort_order, :created_at)'
        );
        $statement->execute([
            'name' => $name,
            'slug' => $slug,
            'description' => $description,
            'sort_order' => $sortOrder,
            'created_at' => now(),
        ]);

        return (int) Database::pdo()->lastInsertId();
    }

    public static function updateCategory(
        int $id,
        string $name,
        string $slug,
        string $description,
        int $sortOrder
    ): void {
        $statement = Database::pdo()->prepare(
            'UPDATE categories SET name = :name, slug = :slug, description = :description, '
            . 'sort_order = :sort_order WHERE id = :id'
        );
        $statement->execute([
            'name' => $name,
            'slug' => $slug,
            'description' => $description,
            'sort_order' => $sortOrder,
            'id' => $id,
        ]);
    }

    public static function deleteCategory(int $id): void
    {
        $count = Database::pdo()->prepare('SELECT COUNT(*) FROM posts WHERE category_id = :id');
        $count->execute(['id' => $id]);
        if ((int) $count->fetchColumn() > 0) {
            throw new HttpException(409, '该分类下仍有文章，请先移动或删除这些文章。');
        }
        $statement = Database::pdo()->prepare('DELETE FROM categories WHERE id = :id');
        $statement->execute(['id' => $id]);
    }

    public static function createTag(string $name, string $slug): int
    {
        $statement = Database::pdo()->prepare(
            'INSERT INTO tags (name, slug, created_at) VALUES (:name, :slug, :created_at)'
        );
        $statement->execute(['name' => $name, 'slug' => $slug, 'created_at' => now()]);

        return (int) Database::pdo()->lastInsertId();
    }

    public static function updateTag(int $id, string $name, string $slug): void
    {
        $statement = Database::pdo()->prepare('UPDATE tags SET name = :name, slug = :slug WHERE id = :id');
        $statement->execute(['name' => $name, 'slug' => $slug, 'id' => $id]);
    }

    public static function deleteTag(int $id): void
    {
        $statement = Database::pdo()->prepare('DELETE FROM tags WHERE id = :id');
        $statement->execute(['id' => $id]);
    }

    /**
     * 按名称查找或创建标签，返回标签 ID。
     */
    public static function findOrCreateTag(string $name): int
    {
        $pdo = Database::pdo();
        $normalized = trim((string) preg_replace('/\s+/u', ' ', $name));
        $select = $pdo->prepare('SELECT id FROM tags WHERE name = :name LIMIT 1');
        $select->execute(['name' => $normalized]);
        $id = $select->fetchColumn();
        if ($id !== false) {
            return (int) $id;
        }

        $slug = Slug::unique($pdo, 'tags', Slug::make($normalized, 'tag'));
        try {
            return self::createTag($normalized, $slug);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                $select->execute(['name' => $normalized]);
                $existing = $select->fetchColumn();
                if ($existing !== false) {
                    return (int) $existing;
                }
            }
            throw $exception;
        }
    }

    /**
     * @param list<int> $tagIds
     */
    public static function syncPostTags(int $postId, array $tagIds): void
    {
        $pdo = Database::pdo();
        $delete = $pdo->prepare('DELETE FROM post_tags WHERE post_id = :post_id');
        $delete->execute(['post_id' => $postId]);

        $tagIds = array_values(array_unique(array_filter(
            array_map('intval', $tagIds),
            static fn (int $id): bool => $id > 0
        )));
        if ($tagIds === []) {
            return;
        }
        $insert = $pdo->prepare('INSERT IGNORE INTO post_tags (post_id, tag_id) VALUES (:post_id, :tag_id)');
        foreach ($tagIds as $tagId) {
            $insert->execute(['post_id' => $postId, 'tag_id' => $tagId]);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function tagsForPost(int $postId): array
    {
        $statement = Database::pdo()->prepare(
            'SELECT t.id, t.name, t.slug FROM tags t
             INNER JOIN post_tags pt ON pt.tag_id = t.id
             WHERE pt.post_id = :post_id ORDER BY t.name ASC'
        );
        $statement->execute(['post_id' => $postId]);

        return $statement->fetchAll();
    }
}
