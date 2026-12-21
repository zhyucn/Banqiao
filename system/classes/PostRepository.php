<?php

declare(strict_types=1);

namespace Banqiao\System;

use DateTimeImmutable;
use PDO;

/**
 * posts 表查询与写入。
 */
final class PostRepository
{
    private const SELECT = "SELECT p.*, c.name AS category_name, c.slug AS category_slug,
        u.username AS author_name,
        (SELECT COUNT(*) FROM comments cm WHERE cm.post_id = p.id AND cm.status = 'approved') AS comment_count
        FROM posts p
        LEFT JOIN categories c ON c.id = p.category_id
        INNER JOIN users u ON u.id = p.user_id";

    /**
     * @return array<string, mixed>|null
     */
    public static function findPublishedBySlug(string $slug): ?array
    {
        $statement = Database::pdo()->prepare(
            self::SELECT . " WHERE p.slug = :slug AND p.status = 'published' AND p.published_at <= :now LIMIT 1"
        );
        $statement->execute(['slug' => $slug, 'now' => now()]);
        $post = $statement->fetch();

        return is_array($post) ? $post : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findById(int $id): ?array
    {
        $statement = Database::pdo()->prepare(self::SELECT . ' WHERE p.id = :id LIMIT 1');
        $statement->execute(['id' => $id]);
        $post = $statement->fetch();

        return is_array($post) ? $post : null;
    }

    /**
     * @return array{sql: string, params: array<string, mixed>}
     */
    private static function publishedFilter(
        ?int $categoryId,
        ?int $tagId,
        ?int $year,
        ?int $month,
        string $search
    ): array {
        $where = ["p.status = 'published'", 'p.published_at <= :now'];
        $params = ['now' => now()];

        if ($categoryId !== null) {
            $where[] = 'p.category_id = :category_id';
            $params['category_id'] = $categoryId;
        }
        if ($tagId !== null) {
            $where[] = 'EXISTS (SELECT 1 FROM post_tags ptf WHERE ptf.post_id = p.id AND ptf.tag_id = :tag_id)';
            $params['tag_id'] = $tagId;
        }
        if ($year !== null && $year >= 1900 && $year <= 2200) {
            $monthValue = ($month !== null && $month >= 1 && $month <= 12) ? $month : 1;
            $start = new DateTimeImmutable(sprintf('%04d-%02d-01 00:00:00', $year, $monthValue));
            $end = $month !== null ? $start->modify('+1 month') : $start->modify('+1 year');
            $where[] = 'p.published_at >= :date_start AND p.published_at < :date_end';
            $params['date_start'] = $start->format('Y-m-d H:i:s');
            $params['date_end'] = $end->format('Y-m-d H:i:s');
        }
        if ($search !== '') {
            $where[] = '(p.title LIKE :search_title OR p.excerpt LIKE :search_excerpt '
                . 'OR p.content LIKE :search_content)';
            $like = '%' . $search . '%';
            $params['search_title'] = $like;
            $params['search_excerpt'] = $like;
            $params['search_content'] = $like;
        }

        return ['sql' => implode(' AND ', $where), 'params' => $params];
    }

    public static function countPublished(
        ?int $categoryId = null,
        ?int $tagId = null,
        ?int $year = null,
        ?int $month = null,
        string $search = ''
    ): int {
        $filter = self::publishedFilter($categoryId, $tagId, $year, $month, $search);
        $statement = Database::pdo()->prepare('SELECT COUNT(*) FROM posts p WHERE ' . $filter['sql']);
        $statement->execute($filter['params']);

        return (int) $statement->fetchColumn();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function paginatePublished(
        int $limit,
        int $offset,
        ?int $categoryId = null,
        ?int $tagId = null,
        ?int $year = null,
        ?int $month = null,
        string $search = '',
        bool $respectPins = true
    ): array {
        $filter = self::publishedFilter($categoryId, $tagId, $year, $month, $search);
        $order = 'p.published_at DESC, p.id DESC';
        if ($respectPins) {
            if ($categoryId !== null) {
                $order = "CASE p.pin_scope WHEN 'global' THEN 0 WHEN 'category' THEN 1 ELSE 2 END, " . $order;
            } else {
                $order = "CASE p.pin_scope WHEN 'global' THEN 0 ELSE 1 END, " . $order;
            }
        }
        $sql = self::SELECT . ' WHERE ' . $filter['sql'] . ' ORDER BY ' . $order . ' LIMIT :limit OFFSET :offset';
        $statement = Database::pdo()->prepare($sql);
        foreach ($filter['params'] as $name => $value) {
            $statement->bindValue(':' . $name, $value);
        }
        $statement->bindValue(':limit', max(1, min(50, $limit)), PDO::PARAM_INT);
        $statement->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

    public static function publishedCount(): int
    {
        return self::countPublished();
    }

    public static function slugExists(string $slug, ?int $exceptId = null): bool
    {
        if ($exceptId === null) {
            $statement = Database::pdo()->prepare('SELECT COUNT(*) FROM posts WHERE slug = :slug');
            $statement->execute(['slug' => $slug]);
        } else {
            $statement = Database::pdo()->prepare('SELECT COUNT(*) FROM posts WHERE slug = :slug AND id <> :id');
            $statement->execute(['slug' => $slug, 'id' => $exceptId]);
        }

        return (int) $statement->fetchColumn() > 0;
    }

    /**
     * 生成下一个顺序文章地址（post-1、post-2……）。
     */
    public static function nextSlug(): string
    {
        $statement = Database::pdo()->query("SELECT slug FROM posts WHERE slug REGEXP '^post-[0-9]+$'");
        $next = 1;
        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $slug) {
            $next = max($next, (int) substr((string) $slug, 5) + 1);
        }
        do {
            $candidate = 'post-' . $next;
            $next++;
        } while (self::slugExists($candidate));

        return $candidate;
    }

    /**
     * 后台文章列表（全部状态）。
     *
     * @return list<array<string, mixed>>
     */
    public static function adminPaginate(string $status, string $search, int $limit, int $offset): array
    {
        [$where, $params] = self::adminFilter($status, $search);
        $statement = Database::pdo()->prepare(
            self::SELECT . ' WHERE ' . $where . ' ORDER BY p.updated_at DESC, p.id DESC LIMIT :limit OFFSET :offset'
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
        $statement = Database::pdo()->prepare('SELECT COUNT(*) FROM posts p WHERE ' . $where);
        $statement->execute($params);

        return (int) $statement->fetchColumn();
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private static function adminFilter(string $status, string $search): array
    {
        $where = ['1 = 1'];
        $params = [];
        if ($status === 'draft') {
            $where[] = 'p.status = :status';
            $params['status'] = $status;
        } elseif ($status === 'published') {
            $where[] = "p.status = 'published' AND p.published_at <= :now";
            $params['now'] = now();
        } elseif ($status === 'scheduled') {
            $where[] = "p.status = 'published' AND p.published_at > :now";
            $params['now'] = now();
        }
        if ($search !== '') {
            $where[] = '(p.title LIKE :search_title OR p.slug LIKE :search_slug)';
            $like = '%' . $search . '%';
            $params['search_title'] = $like;
            $params['search_slug'] = $like;
        }

        return [implode(' AND ', $where), $params];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function create(array $data): int
    {
        $statement = Database::pdo()->prepare(
            'INSERT INTO posts (user_id, category_id, title, slug, excerpt, content, status, allow_comments, '
            . 'pin_scope, published_at, created_at, updated_at) VALUES (:user_id, :category_id, :title, :slug, :excerpt, '
            . ':content, :status, :allow_comments, :pin_scope, :published_at, :created_at, :updated_at)'
        );
        $statement->execute([
            'user_id' => $data['user_id'],
            'category_id' => $data['category_id'],
            'title' => $data['title'],
            'slug' => $data['slug'],
            'excerpt' => $data['excerpt'],
            'content' => $data['content'],
            'status' => $data['status'],
            'allow_comments' => $data['allow_comments'],
            'pin_scope' => $data['pin_scope'],
            'published_at' => $data['published_at'],
            'created_at' => $data['created_at'],
            'updated_at' => $data['updated_at'],
        ]);

        return (int) Database::pdo()->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function update(int $id, array $data): void
    {
        $statement = Database::pdo()->prepare(
            'UPDATE posts SET category_id = :category_id, title = :title, slug = :slug, excerpt = :excerpt, '
            . 'content = :content, status = :status, allow_comments = :allow_comments, '
            . 'pin_scope = :pin_scope, published_at = :published_at, updated_at = :updated_at WHERE id = :id'
        );
        $statement->execute([
            'category_id' => $data['category_id'],
            'title' => $data['title'],
            'slug' => $data['slug'],
            'excerpt' => $data['excerpt'],
            'content' => $data['content'],
            'status' => $data['status'],
            'allow_comments' => $data['allow_comments'],
            'pin_scope' => $data['pin_scope'],
            'published_at' => $data['published_at'],
            'updated_at' => $data['updated_at'],
            'id' => $id,
        ]);
    }

    public static function delete(int $id): void
    {
        $statement = Database::pdo()->prepare('DELETE FROM posts WHERE id = :id');
        $statement->execute(['id' => $id]);
    }

    public static function incrementViews(int $id): void
    {
        $statement = Database::pdo()->prepare('UPDATE posts SET views = views + 1 WHERE id = :id');
        $statement->execute(['id' => $id]);
    }

    /**
     * 上下篇：previous 为更早发布，next 为更新发布。
     *
     * @param array<string, mixed> $post
     * @return array{previous: array<string, mixed>|null, next: array<string, mixed>|null}
     */
    public static function neighbors(array $post): array
    {
        $pdo = Database::pdo();
        $base = "SELECT p.id, p.title, p.slug, p.published_at FROM posts p
            WHERE p.status = 'published' AND p.published_at <= :now";
        $previous = $pdo->prepare(
            $base . ' AND (p.published_at < :date_prev OR (p.published_at = :date_prev_same AND p.id < :id_prev)) '
            . 'ORDER BY p.published_at DESC, p.id DESC LIMIT 1'
        );
        $previous->execute([
            'now' => now(),
            'date_prev' => $post['published_at'],
            'date_prev_same' => $post['published_at'],
            'id_prev' => $post['id'],
        ]);
        $next = $pdo->prepare(
            $base . ' AND (p.published_at > :date_next OR (p.published_at = :date_next_same AND p.id > :id_next)) '
            . 'ORDER BY p.published_at ASC, p.id ASC LIMIT 1'
        );
        $next->execute([
            'now' => now(),
            'date_next' => $post['published_at'],
            'date_next_same' => $post['published_at'],
            'id_next' => $post['id'],
        ]);
        $previousRow = $previous->fetch();
        $nextRow = $next->fetch();

        return [
            'previous' => is_array($previousRow) ? $previousRow : null,
            'next' => is_array($nextRow) ? $nextRow : null,
        ];
    }

    /**
     * 同分类优先的相关文章。
     *
     * @return list<array<string, mixed>>
     */
    public static function related(int $postId, ?int $categoryId, int $limit = 3): array
    {
        $params = ['now' => now(), 'post_id' => $postId];
        $order = 'p.published_at DESC, p.id DESC';
        if ($categoryId !== null) {
            $params['category_id'] = $categoryId;
            $order = 'CASE WHEN p.category_id = :category_id THEN 0 ELSE 1 END, p.published_at DESC, p.id DESC';
        }
        $statement = Database::pdo()->prepare(
            "SELECT p.id, p.title, p.slug, p.excerpt, p.published_at, c.name AS category_name
             FROM posts p LEFT JOIN categories c ON c.id = p.category_id
             WHERE p.status = 'published' AND p.published_at <= :now AND p.id <> :post_id
             ORDER BY " . $order . ' LIMIT ' . max(1, min(10, $limit))
        );
        $statement->execute($params);

        return $statement->fetchAll();
    }

    /**
     * 指定月份每天的文章数（用于日历）。
     *
     * @return array<int, int>
     */
    public static function dailyCounts(int $year, int $month): array
    {
        $start = new DateTimeImmutable(sprintf('%04d-%02d-01 00:00:00', $year, $month));
        $end = $start->modify('+1 month');
        $statement = Database::pdo()->prepare(
            "SELECT DAY(published_at) AS day_number, COUNT(*) AS total FROM posts
             WHERE status = 'published' AND published_at >= :date_start AND published_at < :date_end
             GROUP BY DAY(published_at)"
        );
        $statement->execute([
            'date_start' => $start->format('Y-m-d H:i:s'),
            'date_end' => $end->format('Y-m-d H:i:s'),
        ]);
        $counts = [];
        foreach ($statement->fetchAll() as $row) {
            $counts[(int) $row['day_number']] = (int) $row['total'];
        }

        return $counts;
    }

    /**
     * 指定年份每天的文章数（键为 Y-m-d，用于热力图）。
     *
     * @return array<string, int>
     */
    public static function dailyCountsForYear(int $year): array
    {
        $start = new DateTimeImmutable(sprintf('%04d-01-01 00:00:00', $year));
        $end = $start->modify('+1 year');
        $statement = Database::pdo()->prepare(
            "SELECT DATE(published_at) AS day_date, COUNT(*) AS total FROM posts
             WHERE status = 'published' AND published_at >= :date_start AND published_at < :date_end
             GROUP BY DATE(published_at)"
        );
        $statement->execute([
            'date_start' => $start->format('Y-m-d H:i:s'),
            'date_end' => $end->format('Y-m-d H:i:s'),
        ]);
        $counts = [];
        foreach ($statement->fetchAll() as $row) {
            $counts[(string) $row['day_date']] = (int) $row['total'];
        }

        return $counts;
    }

    /**
     * @return list<array{year: int, month: int, total: int}>
     */
    public static function monthlyArchives(): array
    {
        $statement = Database::pdo()->prepare(
            "SELECT YEAR(published_at) AS archive_year, MONTH(published_at) AS archive_month, COUNT(*) AS total
             FROM posts WHERE status = 'published' AND published_at <= :now
             GROUP BY YEAR(published_at), MONTH(published_at)
             ORDER BY archive_year DESC, archive_month DESC"
        );
        $statement->execute(['now' => now()]);
        $archives = [];
        foreach ($statement->fetchAll() as $row) {
            $archives[] = [
                'year' => (int) $row['archive_year'],
                'month' => (int) $row['archive_month'],
                'total' => (int) $row['total'],
            ];
        }

        return $archives;
    }
}
