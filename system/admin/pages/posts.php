<?php
/**
 * 后台文章管理页面。
 *
 * 功能：按状态筛选文章、分页查看、进入编辑或新建；POST 请求可删除文章（同时清理标签关联与留言）。
 *
 * @package Banqiao\Admin
 */

declare(strict_types=1);
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

use Banqiao\Csrf;

// ---------- 删除处理（POST） ----------
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    Csrf::requireValid();
    $action = post_str('action');
    $id = (int) ($_POST['id'] ?? 0);
    if ($action === 'delete' && $id > 0) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            // 依次清理标签关联、留言与文章本身，保证无孤儿数据。
            $pdo->prepare('DELETE FROM post_tags WHERE post_id = :id')->execute([':id' => $id]);
            $pdo->prepare('DELETE FROM comments WHERE post_id = :id')->execute([':id' => $id]);
            $pdo->prepare('DELETE FROM posts WHERE id = :id')->execute([':id' => $id]);
            $pdo->commit();
            flash('success', '文章已删除。');
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash('error', '删除失败：' . $e->getMessage());
        }
    }
    redirect(admin_url('posts'));
}

// ---------- 筛选与分页 ----------
$statusFilter = get_str('status');
if (!in_array($statusFilter, ['publish', 'draft', 'scheduled'], true)) {
    $statusFilter = '';
}
$page = get_page('page', 1);
$perPage = 15;
// 后台仅管理文章（type = post），不再提供独立页面类型与新建页面入口。
$where = ["p.type = 'post'"];
$params = [];
if ($statusFilter !== '') {
    $where[] = 'p.status = :status';
    $params[':status'] = $statusFilter;
}
$whereSql = implode(' AND ', $where);

$countStmt = db()->prepare('SELECT COUNT(*) FROM posts p WHERE ' . $whereSql);
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();
$pages = max(1, (int) ceil($total / $perPage));
$page = max(1, min($page, $pages));

$sql = 'SELECT p.id, p.title, p.slug, p.status, p.views, p.comment_status, p.published_at, p.updated_at, c.name AS category_name,'
    . ' (SELECT COUNT(*) FROM comments cm WHERE cm.post_id = p.id) AS comment_count'
    . ' FROM posts p LEFT JOIN categories c ON c.id = p.category_id'
    . ' WHERE ' . $whereSql . ' ORDER BY p.updated_at DESC, p.id DESC LIMIT :limit OFFSET :offset';
$stmt = db()->prepare($sql);
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v);
}
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$filterParams = array_filter(['status' => $statusFilter], static fn(string $v): bool => $v !== '');
?>
<div class="page-head">
  <div>
    <h1>文章管理</h1>
    <p>共 <?php echo $total; ?> 篇文章，发布、定时发送与草稿都在这里统一维护。</p>
  </div>
  <div class="page-actions">
    <a class="glass-btn glass-btn-primary" href="<?php echo e(admin_url('post-edit')); ?>">写文章</a>
  </div>
</div>

<div class="filter-bar glass-card">
  <nav class="filter-group" aria-label="按状态筛选">
    <a class="filter-pill<?php echo $statusFilter === '' ? ' is-active' : ''; ?>" href="<?php echo e(admin_url('posts')); ?>">全部状态</a>
    <a class="filter-pill<?php echo $statusFilter === 'publish' ? ' is-active' : ''; ?>" href="<?php echo e(admin_url('posts', ['status' => 'publish'])); ?>">已发布</a>
    <a class="filter-pill<?php echo $statusFilter === 'scheduled' ? ' is-active' : ''; ?>" href="<?php echo e(admin_url('posts', ['status' => 'scheduled'])); ?>">定时发送</a>
    <a class="filter-pill<?php echo $statusFilter === 'draft' ? ' is-active' : ''; ?>" href="<?php echo e(admin_url('posts', ['status' => 'draft'])); ?>">草稿</a>
  </nav>
</div>

<section class="panel glass-card" aria-label="文章列表">
  <?php if ($rows === []): ?>
    <p class="panel-empty">当前筛选条件下没有文章。</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="admin-table">
        <thead>
          <tr>
            <th scope="col">标题</th>
            <th scope="col">状态</th>
            <th scope="col">分类</th>
            <th scope="col">留言</th>
            <th scope="col">阅读</th>
            <th scope="col">发布时间</th>
            <th scope="col">操作</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td class="cell-title">
                <a class="text-link-strong" href="<?php echo e(admin_url('post-edit', ['id' => (int) $r['id']])); ?>"><?php echo e((string) $r['title']); ?></a>
                <span class="cell-slug">/<?php echo e((string) $r['slug']); ?></span>
              </td>
              <td><span class="badge badge-<?php echo e((string) $r['status']); ?>"><?php echo $r['status'] === 'publish' ? '已发布' : ($r['status'] === 'scheduled' ? '定时发送' : '草稿'); ?></span></td>
              <td><?php echo e((string) ($r['category_name'] ?? '—')); ?></td>
              <td><?php echo (int) $r['comment_count']; ?></td>
              <td><?php echo (int) $r['views']; ?></td>
              <td><?php echo e(format_date((string) ($r['published_at'] ?? $r['updated_at']), 'Y-m-d H:i')); ?></td>
              <td class="cell-actions">
                <?php if ($r['status'] === 'publish'): ?>
                  <a class="text-link" href="<?php echo e(post_url($r)); ?>" target="_blank" rel="noopener">查看</a>
                <?php endif; ?>
                <a class="text-link" href="<?php echo e(admin_url('post-edit', ['id' => (int) $r['id']])); ?>">编辑</a>
                <form class="inline-form" method="post" action="<?php echo e(admin_url('posts')); ?>" data-confirm="确定删除《<?php echo e((string) $r['title']); ?>》吗？其留言与标签关联也会一并删除。">
                  <?php echo csrf_field(); ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                  <button class="text-danger" type="submit">删除</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php if ($pages > 1): ?>
  <nav class="admin-pagination" aria-label="文章分页">
    <?php if ($page > 1): ?>
      <a class="glass-btn" href="<?php echo e(admin_url('posts', $filterParams + ['page' => $page - 1])); ?>">上一页</a>
    <?php endif; ?>
    <span class="admin-pagination-info">第 <?php echo $page; ?> / <?php echo $pages; ?> 页</span>
    <?php if ($page < $pages): ?>
      <a class="glass-btn" href="<?php echo e(admin_url('posts', $filterParams + ['page' => $page + 1])); ?>">下一页</a>
    <?php endif; ?>
  </nav>
<?php endif; ?>