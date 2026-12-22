<?php

declare(strict_types=1);

namespace Banqiao\System;

use PDO;

/**
 * comments 表访问。
 */
final class CommentRepository
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function approvedForPost(int $postId): array
    {
        $statement = Database::pdo()->prepare(
            "SELECT * FROM comments WHERE post_id = :post_id AND status = 'approved'
             ORDER BY created_at ASC, id ASC"
        );
        $statement->execute(['post_id' => $postId]);

        return $statement->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findById(int $id): ?array
    {
        $statement = Database::pdo()->prepare('SELECT * FROM comments WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * 查找同一篇文章下已审核通过的评论，用于验证回复目标。
     *
     * @return array<string, mixed>|null
     */
    public static function findApprovedOnPost(int $id, int $postId): ?array
    {
        $statement = Database::pdo()->prepare(
            "SELECT * FROM comments WHERE id = :id AND post_id = :post_id AND status = 'approved' LIMIT 1"
        );
        $statement->execute(['id' => $id, 'post_id' => $postId]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function create(array $data): int
    {
        $statement = Database::pdo()->prepare(
            'INSERT INTO comments (post_id, user_id, parent_id, author_name, author_email, '
            . 'notify_reply, author_url, content, status, ip_hash, user_agent, created_at) VALUES '
            . '(:post_id, :user_id, :parent_id, :author_name, :author_email, '
            . ':notify_reply, :author_url, :content, :status, :ip_hash, :user_agent, :created_at)'
        );
        $statement->execute([
            'post_id' => $data['post_id'],
            'user_id' => $data['user_id'],
            'parent_id' => $data['parent_id'] ?? null,
            'author_name' => $data['author_name'],
            'author_email' => $data['author_email'],
            'notify_reply' => (int) ($data['notify_reply'] ?? 0) === 1 ? 1 : 0,
            'author_url' => $data['author_url'],
            'content' => $data['content'],
            'status' => $data['status'],
            'ip_hash' => $data['ip_hash'],
            'user_agent' => $data['user_agent'],
            'created_at' => $data['created_at'],
        ]);

        return (int) Database::pdo()->lastInsertId();
    }

    public static function markEmailReplySent(int $id, string $sentAt): void
    {
        $statement = Database::pdo()->prepare(
            "UPDATE comments SET email_reply_sent_at = :sent_at, email_reply_error = '' WHERE id = :id"
        );
        $statement->execute(['sent_at' => $sentAt, 'id' => $id]);
    }

    public static function markEmailReplyFailed(int $id, string $error): void
    {
        $statement = Database::pdo()->prepare('UPDATE comments SET email_reply_error = :error WHERE id = :id');
        $statement->execute([
            'error' => mb_substr($error !== '' ? $error : '邮件发送失败。', 0, 255),
            'id' => $id,
        ]);
    }

    public static function updateStatus(int $id, string $status): void
    {
        $statement = Database::pdo()->prepare('UPDATE comments SET status = :status WHERE id = :id');
        $statement->execute(['status' => $status, 'id' => $id]);
    }

    public static function delete(int $id): void
    {
        $statement = Database::pdo()->prepare('DELETE FROM comments WHERE id = :id');
        $statement->execute(['id' => $id]);
    }

    /**
     * @return array{pending: int, approved: int, spam: int}
     */
    public static function counts(): array
    {
        $counts = ['pending' => 0, 'approved' => 0, 'spam' => 0];
        $rows = Database::pdo()->query('SELECT status, COUNT(*) AS total FROM comments GROUP BY status')->fetchAll();
        foreach ($rows as $row) {
            $status = (string) $row['status'];
            if (array_key_exists($status, $counts)) {
                $counts[$status] = (int) $row['total'];
            }
        }

        return $counts;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function adminPaginate(string $status, string $search, int $limit, int $offset): array
    {
        [$where, $params] = self::adminFilter($status, $search);
        $statement = Database::pdo()->prepare(
            "SELECT cm.*, p.title AS post_title, p.slug AS post_slug
             FROM comments cm INNER JOIN posts p ON p.id = cm.post_id
             WHERE " . $where . "
             ORDER BY FIELD(cm.status, 'pending', 'approved', 'spam'), cm.created_at DESC, cm.id DESC
             LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $name => $value) {
            $statement->bindValue(':' . $name, $value);
        }
        $statement->bindValue(':limit', max(1, min(100, $limit)), PDO::PARAM_INT);
        $statement->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

    public static function adminCount(string $status, string $search): int
    {
        [$where, $params] = self::adminFilter($status, $search);
        $statement = Database::pdo()->prepare(
            'SELECT COUNT(*) FROM comments cm INNER JOIN posts p ON p.id = cm.post_id WHERE ' . $where
        );
        $statement->execute($params);

        return (int) $statement->fetchColumn();
    }

    /**
     * @return array{0: string, 1: array<string, string>}
     */
    private static function adminFilter(string $status, string $search): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (in_array($status, ['pending', 'approved', 'spam'], true)) {
            $where[] = 'cm.status = :status';
            $params['status'] = $status;
        }
        if ($search !== '') {
            $where[] = '(cm.content LIKE :search_content OR cm.author_name LIKE :search_author '
                . 'OR cm.author_email LIKE :search_email OR p.title LIKE :search_post_title)';
            $like = '%' . $search . '%';
            $params['search_content'] = $like;
            $params['search_author'] = $like;
            $params['search_email'] = $like;
            $params['search_post_title'] = $like;
        }

        return [implode(' AND ', $where), $params];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function latestApproved(int $limit = 5, bool $topLevelOnly = false): array
    {
        $topLevelSql = $topLevelOnly ? ' AND cm.parent_id IS NULL' : '';
        $statement = Database::pdo()->prepare(
            "SELECT cm.id, cm.post_id, cm.author_name, cm.author_email, cm.content, cm.created_at, "
            . "p.title AS post_title, p.slug AS post_slug
             FROM comments cm INNER JOIN posts p ON p.id = cm.post_id
             WHERE cm.status = 'approved' AND p.status = 'published'" . $topLevelSql . "
             ORDER BY cm.created_at DESC, cm.id DESC LIMIT :limit"
        );
        $statement->bindValue(':limit', max(1, min(20, $limit)), PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }
}
