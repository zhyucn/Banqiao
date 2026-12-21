<?php

declare(strict_types=1);

namespace Banqiao\System;

/**
 * 友情链接申请与审核数据。
 */
final class FriendLinkRepository
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function all(): array
    {
        return Database::pdo()->query(
            "SELECT * FROM friend_links
             ORDER BY sort_order ASC, FIELD(status, 'pending', 'approved', 'rejected'), created_at DESC, id DESC"
        )->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function approved(): array
    {
        return Database::pdo()->query(
            "SELECT * FROM friend_links WHERE status = 'approved'
             ORDER BY sort_order ASC, approved_at DESC, id DESC"
        )->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(int $id): ?array
    {
        $statement = Database::pdo()->prepare('SELECT * FROM friend_links WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findActiveBySiteUrl(string $siteUrl): ?array
    {
        $statement = Database::pdo()->prepare(
            "SELECT * FROM friend_links WHERE site_url = :site_url AND status IN ('pending', 'approved') LIMIT 1"
        );
        $statement->execute(['site_url' => $siteUrl]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function create(array $data): int
    {
        $now = now();
        $pdo = Database::pdo();
        if (!isset($data['sort_order'])) {
            $data['sort_order'] = (int) $pdo->query(
                'SELECT COALESCE(MAX(sort_order), 0) + 1 FROM friend_links'
            )->fetchColumn();
        }
        $statement = $pdo->prepare(
            'INSERT INTO friend_links
                (site_name, site_url, avatar_url, description, backlink_url, status, check_result, '
            . 'check_message, last_checked_at, approved_at, sort_order, created_at, updated_at)
             VALUES
                (:site_name, :site_url, :avatar_url, :description, :backlink_url, :status, :check_result, '
            . ':check_message, :last_checked_at, :approved_at, :sort_order, :created_at, :updated_at)'
        );
        $statement->execute([
            'site_name' => $data['site_name'],
            'site_url' => $data['site_url'],
            'avatar_url' => $data['avatar_url'],
            'description' => $data['description'] ?? '',
            'backlink_url' => $data['backlink_url'],
            'status' => $data['status'] ?? 'pending',
            'check_result' => $data['check_result'] ?? 'unchecked',
            'check_message' => $data['check_message'] ?? '',
            'last_checked_at' => $data['last_checked_at'] ?? null,
            'approved_at' => $data['approved_at'] ?? null,
            'sort_order' => (int) $data['sort_order'],
            'created_at' => $data['created_at'] ?? $now,
            'updated_at' => $data['updated_at'] ?? $now,
        ]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * 按给定 ID 顺序保存网站卡片排序；未出现在列表中的记录会追加到末尾。
     *
     * @param list<int> $ids
     */
    public static function reorder(array $ids): void
    {
        $pdo = Database::pdo();
        $existing = array_map(
            'intval',
            $pdo->query('SELECT id FROM friend_links ORDER BY sort_order ASC, id DESC')->fetchAll(\PDO::FETCH_COLUMN)
        );
        $ordered = [];
        foreach ($ids as $id) {
            $id = (int) $id;
            if (in_array($id, $existing, true) && !in_array($id, $ordered, true)) {
                $ordered[] = $id;
            }
        }
        foreach ($existing as $id) {
            if (!in_array($id, $ordered, true)) {
                $ordered[] = $id;
            }
        }
        $statement = $pdo->prepare('UPDATE friend_links SET sort_order = :sort_order WHERE id = :id');
        $pdo->beginTransaction();
        try {
            foreach ($ordered as $index => $id) {
                $statement->execute(['sort_order' => $index + 1, 'id' => $id]);
            }
            $pdo->commit();
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public static function recordCheck(
        int $id,
        string $result,
        string $message,
        ?string $status = null
    ): void {
        $sql = 'UPDATE friend_links SET check_result = :result, check_message = :message, '
            . 'last_checked_at = :checked_now, updated_at = :updated_now';
        $params = [
            'id' => $id,
            'result' => mb_substr($result, 0, 20),
            'message' => mb_substr($message, 0, 255),
            'checked_now' => now(),
            'updated_now' => now(),
        ];
        if ($status !== null) {
            $sql .= ', status = :status';
            $params['status'] = $status;
            if ($status === 'approved') {
                $sql .= ', approved_at = COALESCE(approved_at, :approved_now)';
                $params['approved_now'] = now();
            }
        }
        $sql .= ' WHERE id = :id';

        $statement = Database::pdo()->prepare($sql);
        $statement->execute($params);
    }

    public static function approve(int $id): bool
    {
        $statement = Database::pdo()->prepare(
            "UPDATE friend_links SET status = 'approved', approved_at = COALESCE(approved_at, :approved_now), "
            . 'updated_at = :updated_now WHERE id = :id'
        );

        return $statement->execute([
            'id' => $id,
            'approved_now' => now(),
            'updated_now' => now(),
        ]) && $statement->rowCount() > 0;
    }

    public static function reject(int $id): bool
    {
        $statement = Database::pdo()->prepare(
            "UPDATE friend_links SET status = 'rejected', updated_at = :now WHERE id = :id"
        );

        return $statement->execute(['id' => $id, 'now' => now()]) && $statement->rowCount() > 0;
    }

    public static function delete(int $id): bool
    {
        $statement = Database::pdo()->prepare('DELETE FROM friend_links WHERE id = :id');

        return $statement->execute(['id' => $id]) && $statement->rowCount() > 0;
    }
}
