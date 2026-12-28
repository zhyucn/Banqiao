<?php
/**
 * Banqiao 前台数据查询类。
 *
 * 职责：集中封装文章列表、归档、搜索、标签、最新评论、日历统计等只读查询，
 * 所有 SQL 均使用 PDO 预处理，并在入口控制器中统一做输出转义。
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
use Throwable;

/**
 * 博客前台查询仓库。
 */
final class Blog
{
    /**
     * 禁止实例化工具类。
     */
    private function __construct()
    {
    }

    /**
     * 按条件分页查询已发布文章。
     *
     * @param array{category_id?:int,tag_id?:int,search?:string,date_from?:string,date_to?:string} $filters 过滤条件
     * @param int $page 当前页码
     * @param int $perPage 每页数量
     * @return array{posts:array<int,array<string,mixed>>,total:int,pages:int,page:int} 结果集（page 为夹紧后的有效页码）
     */
    public static function listPosts(array $filters, int $page, int $perPage): array
    {
        $where = ["p.type = 'post'", "p.status = 'publish'"];
        $params = [];
        $join = '';

        if (!empty($filters['category_id'])) {
            $where[] = 'p.category_id = :category_id';
            $params[':category_id'] = (int) $filters['category_id'];
        }
        if (!empty($filters['tag_id'])) {
            $join = ' INNER JOIN post_tags pt ON pt.post_id = p.id AND pt.tag_id = :tag_id';
            $params[':tag_id'] = (int) $filters['tag_id'];
        }
        if (!empty($filters['date_from']) && !empty($filters['date_to'])) {
            $where[] = 'p.published_at >= :date_from AND p.published_at < :date_to';
            $params[':date_from'] = (string) $filters['date_from'];
            $params[':date_to'] = (string) $filters['date_to'];
        }
        if (!empty($filters['search'])) {
            // 转义 LIKE 通配符，避免用户输入 % 或 _ 影响检索语义。
            $kw = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $filters['search']) . '%';
            $where[] = '(p.title LIKE :kw1 OR p.excerpt LIKE :kw2 OR p.content_html LIKE :kw3)';
            $params[':kw1'] = $kw;
            $params[':kw2'] = $kw;
            $params[':kw3'] = $kw;
        }
        $whereSql = implode(' AND ', $where);

        $countSql = 'SELECT COUNT(DISTINCT p.id) FROM posts p' . $join . ' WHERE ' . $whereSql;
        $stmt = db()->prepare($countSql);
        $stmt->execute($params);
        $total = (int) $stmt->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $pages));

        $sql = 'SELECT p.*, c.name AS category_name, c.slug AS category_slug,'
            . " (SELECT COUNT(*) FROM comments cm WHERE cm.post_id = p.id AND cm.status = 'approved') AS comment_count"
            . ' FROM posts p LEFT JOIN categories c ON c.id = p.category_id' . $join
            . ' WHERE ' . $whereSql;
        // 置顶排序：所有列表先按全局置顶优先；分类页额外将“分类置顶”且属于当前分类的文章排在普通文章之前。
        // 非分类页中分类置顶文章不享有优先权，仍按发布时间倒序排列；置顶组内同样按发布时间倒序。
        $listParams = $params;
        if (!empty($filters['category_id'])) {
            $sql .= " ORDER BY CASE WHEN p.pin_mode = 'global' THEN 0 WHEN p.pin_mode = 'category' AND p.category_id = :pin_category_id THEN 1 ELSE 2 END ASC";
            $listParams[':pin_category_id'] = (int) $filters['category_id'];
        } else {
            $sql .= " ORDER BY CASE WHEN p.pin_mode = 'global' THEN 0 ELSE 1 END ASC";
        }
        $sql .= ', COALESCE(p.published_at, p.created_at) DESC, p.id DESC'
            . ' LIMIT :limit OFFSET :offset';
        $stmt = db()->prepare($sql);
        foreach ($listParams as $k => $v) {
            $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $stmt->execute();
        $posts = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // 为当前页文章批量附加标签列表，供文章卡片左下角显示标签并按彩色标签开关着色，避免逐篇查询。
        $tagMap = self::tagsForPosts(array_map(static fn (array $postRow): int => (int) $postRow['id'], $posts));
        foreach ($posts as &$postRow) {
            $postRow['tags'] = $tagMap[(int) $postRow['id']] ?? [];
        }
        unset($postRow);

        return ['posts' => $posts, 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    /**
     * 按 Slug 查询已发布的文章或独立页面。
     *
     * @param string $slug 文章别名
     * @param string $type 类型：post 或 page
     * @return array<string,mixed>|null 未找到返回 null
     */
    public static function findPublishedBySlug(string $slug, string $type = 'post'): ?array
    {
        $sql = 'SELECT p.*, c.name AS category_name, c.slug AS category_slug,'
            . " (SELECT COUNT(*) FROM comments cm WHERE cm.post_id = p.id AND cm.status = 'approved') AS comment_count"
            . ' FROM posts p LEFT JOIN categories c ON c.id = p.category_id'
            . " WHERE p.slug = :slug AND p.type = :type AND p.status = 'publish' LIMIT 1";
        $stmt = db()->prepare($sql);
        $stmt->execute([':slug' => $slug, ':type' => $type]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * 按主键查询已发布的文章或独立页面（漂亮链接文章规则 /post/{ID}.html 使用）。
     *
     * @param int $id 文章/页面主键
     * @param string $type 类型：post 或 page
     * @return array<string,mixed>|null 未找到返回 null
     */
    public static function findPublishedById(int $id, string $type = 'post'): ?array
    {
        $sql = 'SELECT p.*, c.name AS category_name, c.slug AS category_slug,'
            . " (SELECT COUNT(*) FROM comments cm WHERE cm.post_id = p.id AND cm.status = 'approved') AS comment_count"
            . ' FROM posts p LEFT JOIN categories c ON c.id = p.category_id'
            . " WHERE p.id = :id AND p.type = :type AND p.status = 'publish' LIMIT 1";
        $stmt = db()->prepare($sql);
        $stmt->execute([':id' => $id, ':type' => $type]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * 查询全部分类及其已发布文章数量。
     *
     * @return array<int,array<string,mixed>>
     */
    public static function categories(): array
    {
        $sql = "SELECT c.id, c.name, c.slug, c.description, COUNT(p.id) AS post_count
                FROM categories c
                LEFT JOIN posts p ON p.category_id = c.id AND p.status = 'publish' AND p.type = 'post'
                GROUP BY c.id, c.name, c.slug, c.description, c.sort_order
                ORDER BY c.sort_order ASC, c.id ASC";
        return db()->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * 查询标签及其已发布文章数量（仅返回至少关联一篇文章的标签）。
     *
     * @return array<int,array<string,mixed>>
     */
    public static function tags(): array
    {
        $sql = "SELECT t.id, t.name, t.slug, COUNT(p.id) AS post_count
                FROM tags t
                INNER JOIN post_tags pt ON pt.tag_id = t.id
                INNER JOIN posts p ON p.id = pt.post_id AND p.status = 'publish' AND p.type = 'post'
                GROUP BY t.id, t.name, t.slug
                ORDER BY post_count DESC, t.id ASC";
        return db()->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * 查询最新已审核评论，关联所属文章标题与 Slug。
     *
     * @param int $limit 返回条数
     * @return array<int,array<string,mixed>>
     */
    public static function latestComments(int $limit = 5): array
    {
        $sql = "SELECT cm.id, cm.author_name, cm.content, cm.created_at, p.id AS post_id, p.title AS post_title, p.slug AS post_slug
                FROM comments cm
                INNER JOIN posts p ON p.id = cm.post_id AND p.status = 'publish'
                WHERE cm.status = 'approved'
                ORDER BY cm.created_at DESC, cm.id DESC
                LIMIT :limit";
        $stmt = db()->prepare($sql);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * 查询某篇文章关联的标签。
     *
     * @param int $postId 文章主键
     * @return array<int,array<string,mixed>>
     */
    public static function tagsForPost(int $postId): array
    {
        $stmt = db()->prepare(
            'SELECT t.id, t.name, t.slug FROM tags t INNER JOIN post_tags pt ON pt.tag_id = t.id WHERE pt.post_id = :id ORDER BY t.id ASC'
        );
        $stmt->execute([':id' => $postId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * 批量查询多篇文章关联的标签，供文章列表卡片统一展示标签与彩色标签。
     *
     * @param array<int,int> $postIds 文章主键列表
     * @return array<int,array<int,array<string,mixed>>> 文章 ID => 标签数组
     */
    public static function tagsForPosts(array $postIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $postIds), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }
        $placeholders = [];
        $params = [];
        foreach ($ids as $index => $id) {
            $key = ':id' . $index;
            $placeholders[] = $key;
            $params[$key] = $id;
        }
        $sql = 'SELECT pt.post_id, t.id, t.name, t.slug
                FROM post_tags pt INNER JOIN tags t ON t.id = pt.tag_id
                WHERE pt.post_id IN (' . implode(', ', $placeholders) . ')
                ORDER BY pt.post_id ASC, t.id ASC';
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $pid = (int) $row['post_id'];
            $map[$pid][] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'slug' => (string) $row['slug'],
            ];
        }
        return $map;
    }

    /**
     * 查询某篇文章的已审核评论（按时间正序，供模板组织为楼层列表）。
     *
     * @param int $postId 文章主键
     * @return array<int,array<string,mixed>>
     */
    public static function approvedComments(int $postId): array
    {
        $stmt = db()->prepare(
            "SELECT id, parent_id, author_name, author_email, author_url, content, created_at FROM comments
             WHERE post_id = :id AND status = 'approved' ORDER BY created_at ASC, id ASC"
        );
        $stmt->execute([':id' => $postId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * 分页查询某篇文章的已审核评论：每页最多显示指定数量的顶层留言，楼中楼回复随所属顶层留言整组返回。
     *
     * 说明：分页以顶层留言（parent_id 为空或父留言已不存在的评论）为单位，避免一条留言的回复被拆到不同页；
     * 传入 $focusCommentId 时自动定位到该评论所属顶层留言所在页，供回复链接与直接发布后的列表刷新使用。
     *
     * @param int $postId 文章主键
     * @param int $page 请求页码（从 1 开始）
     * @param int $perPage 每页顶层留言条数（默认 5）
     * @param int $focusCommentId 需要定位的评论 ID（0 表示不定位）
     * @return array{comments:array<int,array<string,mixed>>,total:int,top_total:int,page:int,pages:int,per_page:int}
     */
    public static function approvedCommentsPage(int $postId, int $page = 1, int $perPage = 5, int $focusCommentId = 0): array
    {
        $perPage = max(1, $perPage);
        $page = max(1, $page);
        $all = self::approvedComments($postId);

        // 建立评论 ID 集合、父子关系与顶层留言顺序：父留言不存在的评论按顶层留言处理，与模板展示逻辑保持一致。
        $idSet = [];
        $parentOf = [];
        $children = [];
        $roots = [];
        foreach ($all as $row) {
            $cid = (int) $row['id'];
            $idSet[$cid] = true;
            $parentOf[$cid] = $row['parent_id'] !== null ? (int) $row['parent_id'] : 0;
        }
        foreach ($all as $row) {
            $cid = (int) $row['id'];
            $pid = $parentOf[$cid];
            if ($pid > 0 && $pid !== $cid && isset($idSet[$pid])) {
                $children[$pid][] = $cid;
            } else {
                $roots[] = $cid;
            }
        }

        // 指定定位评论时，向上查找其所属顶层留言并把页码移动到该留言所在页；
        // 使用已访问集合防止异常父子环导致死循环，不限制正常回复嵌套层数。
        if ($focusCommentId > 0 && isset($idSet[$focusCommentId])) {
            $cursor = $focusCommentId;
            $visitedAncestors = [];
            while (
                !isset($visitedAncestors[$cursor])
                && isset($parentOf[$cursor])
                && $parentOf[$cursor] > 0
                && isset($idSet[$parentOf[$cursor]])
            ) {
                $visitedAncestors[$cursor] = true;
                $cursor = $parentOf[$cursor];
            }
            $rootIndex = array_search($cursor, $roots, true);
            if ($rootIndex !== false) {
                $page = intdiv((int) $rootIndex, $perPage) + 1;
            }
        }

        $topTotal = count($roots);
        $pages = max(1, (int) ceil($topTotal / $perPage));
        $page = min($page, $pages);
        $pageRoots = array_slice($roots, ($page - 1) * $perPage, $perPage);

        // 收集当前页顶层留言及其全部后代评论 ID，再按原时间正序返回给模板递归渲染。
        $selected = [];
        $stack = $pageRoots;
        while ($stack !== []) {
            $cid = (int) array_pop($stack);
            if ($cid <= 0 || isset($selected[$cid])) {
                continue;
            }
            $selected[$cid] = true;
            foreach ($children[$cid] ?? [] as $kid) {
                $stack[] = (int) $kid;
            }
        }
        $comments = [];
        foreach ($all as $row) {
            if (isset($selected[(int) $row['id']])) {
                $comments[] = $row;
            }
        }

        return [
            'comments' => $comments,
            'total' => count($all),
            'top_total' => $topTotal,
            'page' => $page,
            'pages' => $pages,
            'per_page' => $perPage,
        ];
    }

    /**
     * 统计指定年月每天发布的文章数量，用于侧边栏日历。
     *
     * @param int $year 年份
     * @param int $month 月份（1–12）
     * @return array<int,int> 日 => 文章数
     */
    public static function calendarCounts(int $year, int $month): array
    {
        $start = sprintf('%04d-%02d-01 00:00:00', $year, $month);
        $end = date('Y-m-d H:i:s', strtotime($start . ' +1 month'));
        $stmt = db()->prepare(
            "SELECT DAY(published_at) AS d, COUNT(*) AS c FROM posts
             WHERE status = 'publish' AND type = 'post' AND published_at >= :s AND published_at < :e
             GROUP BY DAY(published_at)"
        );
        $stmt->execute([':s' => $start, ':e' => $end]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[(int) $row['d']] = (int) $row['c'];
        }
        return $out;
    }

    /**
     * 按日期统计一段连续日期内每天发布的文章数量，用于侧边栏“热力”年度热力图。
     *
     * 说明：结束日期为闭区间，内部转换为次日零点作为排他上界，避免漏掉结束日当天发布的文章。
     *
     * @param string $startDate 起始日期（Y-m-d）
     * @param string $endDate 结束日期（Y-m-d，包含当天）
     * @return array<string,int> 日期（Y-m-d）=> 文章数
     */
    public static function dailyCounts(string $startDate, string $endDate): array
    {
        // 将结束日期转成次日零点，用 < 比较保证结束日当天 23:59:59 的文章也被统计。
        $start = $startDate . ' 00:00:00';
        $endExclusive = date('Y-m-d H:i:s', (int) strtotime($endDate . ' +1 day'));
        $stmt = db()->prepare(
            "SELECT DATE(published_at) AS d, COUNT(*) AS c FROM posts
             WHERE status = 'publish' AND type = 'post' AND published_at >= :s AND published_at < :e
             GROUP BY DATE(published_at)"
        );
        $stmt->execute([':s' => $start, ':e' => $endExclusive]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[(string) $row['d']] = (int) $row['c'];
        }
        return $out;
    }

    /**
     * 查询全部已发布文章，按发布时间倒序，供“归档”页按年份分组展示。
     *
     * @return array<int,array<string,mixed>> 文章列表
     */
    public static function archivePosts(): array
    {
        $sql = "SELECT p.id, p.title, p.slug, p.published_at, p.created_at, c.name AS category_name, c.slug AS category_slug
                FROM posts p LEFT JOIN categories c ON c.id = p.category_id
                WHERE p.type = 'post' AND p.status = 'publish'
                ORDER BY COALESCE(p.published_at, p.created_at) DESC, p.id DESC";
        return db()->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * 阅读计数：同一会话内同一篇文章只累加一次，避免刷新刷量。
     *
     * @param int $postId 文章主键
     * @return void
     */
    public static function addView(int $postId): void
    {
        if (!isset($_SESSION['_banqiao_viewed']) || !is_array($_SESSION['_banqiao_viewed'])) {
            $_SESSION['_banqiao_viewed'] = [];
        }
        if (!empty($_SESSION['_banqiao_viewed'][$postId])) {
            return;
        }
        $_SESSION['_banqiao_viewed'][$postId] = 1;
        try {
            $stmt = db()->prepare('UPDATE posts SET views = views + 1 WHERE id = :id');
            $stmt->execute([':id' => $postId]);
        } catch (Throwable $e) {
            // 计数失败不影响文章正文展示。
        }
    }
}