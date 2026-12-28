<?php
/**
 * 后台留言管理页面。
 *
 * 功能：按状态筛选留言（全部/待审核/已通过/垃圾留言），执行通过、转为待审、标记垃圾或删除。
 *
 * @package Banqiao\Admin
 */

declare(strict_types=1);
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

use Banqiao\Csrf;

$statusFilter = get_str('status');
if (!in_array($statusFilter, ['pending', 'approved', 'spam'], true)) {
    $statusFilter = '';
}
// 留言搜索关键词：按留言内容、昵称、邮箱、所属文章标题或 IP 模糊检索，限制长度避免过长查询。
$searchQuery = trim(get_str('q'));
if (mb_strlen($searchQuery, 'UTF-8') > 50) {
    $searchQuery = trim(mb_substr($searchQuery, 0, 50, 'UTF-8'));
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    Csrf::requireValid();
    $action = post_str('action');
    $id = (int) ($_POST['id'] ?? 0);
    $returnStatus = post_str('return_status');
    $returnQ = trim(post_str('return_q'));
    if (mb_strlen($returnQ, 'UTF-8') > 50) {
        $returnQ = trim(mb_substr($returnQ, 0, 50, 'UTF-8'));
    }
    $backParams = [];
    if (in_array($returnStatus, ['pending', 'approved', 'spam'], true)) {
        $backParams['status'] = $returnStatus;
    }
    if ($returnQ !== '') {
        $backParams['q'] = $returnQ;
    }
    if ($id > 0) {
        $pdo = db();
        if ($action === 'set_status') {
            $target = post_str('target');
            if (in_array($target, ['pending', 'approved', 'spam'], true)) {
                $pdo->prepare('UPDATE comments SET status = :s WHERE id = :id')->execute([':s' => $target, ':id' => $id]);
                flash('success', '留言状态已更新。');
            }
        } elseif ($action === 'delete') {
            // 删除父留言时把其回复提升为顶层留言，避免回复丢失。
            $pdo->prepare('UPDATE comments SET parent_id = NULL WHERE parent_id = :id')->execute([':id' => $id]);
            $pdo->prepare('DELETE FROM comments WHERE id = :id')->execute([':id' => $id]);
            flash('success', '留言已删除。');
        }
    }
    redirect(admin_url('comments', $backParams));
}

$page = get_page('page', 1);
// 后台留言列表每排显示 4 条，分页每页按 4 的倍数取 16 条，保证每排四张卡片对齐。
$perPage = 16;
$whereParts = [];
$params = [];
if ($statusFilter !== '') {
    $whereParts[] = 'cm.status = :status';
    $params[':status'] = $statusFilter;
}
if ($searchQuery !== '') {
    // 转义 LIKE 通配符，避免用户输入 % 或 _ 影响留言搜索结果；关键词同时匹配留言内容、昵称、邮箱、文章标题与 IP。
    $kw = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $searchQuery) . '%';
    $whereParts[] = '(cm.author_name LIKE :kw_name OR cm.author_email LIKE :kw_email OR cm.content LIKE :kw_content OR p.title LIKE :kw_title OR cm.ip LIKE :kw_ip)';
    $params[':kw_name'] = $kw;
    $params[':kw_email'] = $kw;
    $params[':kw_content'] = $kw;
    $params[':kw_title'] = $kw;
    $params[':kw_ip'] = $kw;
}
$where = $whereParts === [] ? '1 = 1' : implode(' AND ', $whereParts);
$countStmt = db()->prepare('SELECT COUNT(*) FROM comments cm LEFT JOIN posts p ON p.id = cm.post_id WHERE ' . $where);
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();
$pages = max(1, (int) ceil($total / $perPage));
$page = max(1, min($page, $pages));

$sql = 'SELECT cm.*, p.title AS post_title, p.slug AS post_slug
        FROM comments cm LEFT JOIN posts p ON p.id = cm.post_id
        WHERE ' . $where . ' ORDER BY cm.created_at DESC, cm.id DESC LIMIT :limit OFFSET :offset';
$stmt = db()->prepare($sql);
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v);
}
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
$stmt->execute();
$comments = $stmt->fetchAll(PDO::FETCH_ASSOC);

$statusMap = ['pending' => '待审核', 'approved' => '已通过', 'spam' => '垃圾留言'];
?>
<div class="page-head">
  <div>
    <h1>留言管理</h1>
    <p>共 <?php echo $total; ?> 条留言，审核通过后才会在前台展示。</p>
  </div>
</div>

<div class="filter-bar glass-card">
  <nav class="filter-group" aria-label="按留言状态筛选">
    <?php // 状态筛选链接保留当前搜索关键词，切换审核状态时不会丢失搜索条件。 ?>
    <?php $filterQuery = $searchQuery !== '' ? ['q' => $searchQuery] : []; ?>
    <a class="filter-pill<?php echo $statusFilter === '' ? ' is-active' : ''; ?>" href="<?php echo e(admin_url('comments', $filterQuery)); ?>">全部</a>
    <?php foreach ($statusMap as $key => $label): ?>
      <a class="filter-pill<?php echo $statusFilter === $key ? ' is-active' : ''; ?>" href="<?php echo e(admin_url('comments', array_merge($filterQuery, ['status' => $key]))); ?>"><?php echo e($label); ?></a>
    <?php endforeach; ?>
  </nav>
  <!-- 留言搜索表单：GET 提交到后台入口并固定携带 p=comments，保留当前状态筛选；清空关键词后显示全部留言。 -->
  <form class="comment-search-form" method="get" action="<?php echo e(site_base() . '/system/admin/index.php'); ?>">
    <input type="hidden" name="p" value="comments">
    <?php if ($statusFilter !== ''): ?>
      <input type="hidden" name="status" value="<?php echo e($statusFilter); ?>">
    <?php endif; ?>
    <label class="sr-only" for="comment-search-q">搜索留言</label>
    <input class="comment-search-input" id="comment-search-q" name="q" type="search" maxlength="50" value="<?php echo e($searchQuery); ?>" placeholder="搜索内容、昵称、邮箱、文章或 IP">
    <button class="glass-btn" type="submit">搜索</button>
    <?php if ($searchQuery !== ''): ?>
      <a class="glass-btn" href="<?php echo e(admin_url('comments', $statusFilter !== '' ? ['status' => $statusFilter] : [])); ?>">清除</a>
    <?php endif; ?>
  </form>
</div>

<?php if ($comments === []): ?>
  <section class="panel glass-card"><p class="panel-empty"><?php echo $searchQuery !== '' ? '没有找到包含“' . e($searchQuery) . '”的留言。' : '当前筛选条件下没有留言。'; ?></p></section>
<?php else: ?>
  <div class="comment-admin-list">
    <?php foreach ($comments as $c): ?>
      <article class="comment-admin-card glass-card">
        <header class="comment-admin-head">
          <div class="comment-admin-meta">
            <strong><?php echo e((string) $c['author_name']); ?></strong>
            <span class="badge badge-<?php echo e((string) $c['status']); ?>"><?php echo e($statusMap[(string) $c['status']] ?? '未知'); ?></span>
            <span>来自《<?php echo e((string) ($c['post_title'] ?? '已删除文章')); ?>》</span>
            <time><?php echo e(format_date((string) $c['created_at'], 'Y-m-d H:i')); ?></time>
          </div>
          <div class="comment-admin-contact">
            <?php if ((string) $c['author_email'] !== ''): ?><span>邮箱：<?php echo e((string) $c['author_email']); ?></span><?php endif; ?>
            <?php if ((string) $c['ip'] !== ''): ?><span>IP：<?php echo e((string) $c['ip']); ?></span><?php endif; ?>
          </div>
        </header>
        <div class="comment-admin-text"><?php echo nl2br(e((string) $c['content'])); ?></div>
        <footer class="comment-admin-actions">
          <?php if ($c['status'] !== 'approved'): ?>
            <form class="inline-form" method="post" action="<?php echo e(admin_url('comments')); ?>">
              <?php echo csrf_field(); ?>
              <input type="hidden" name="action" value="set_status"><input type="hidden" name="id" value="<?php echo (int) $c['id']; ?>">
              <input type="hidden" name="target" value="approved"><input type="hidden" name="return_status" value="<?php echo e($statusFilter); ?>">
              <input type="hidden" name="return_q" value="<?php echo e($searchQuery); ?>">
              <button class="glass-btn glass-btn-primary" type="submit">通过审核</button>
            </form>
          <?php endif; ?>
          <?php if ($c['status'] !== 'pending'): ?>
            <form class="inline-form" method="post" action="<?php echo e(admin_url('comments')); ?>">
              <?php echo csrf_field(); ?>
              <input type="hidden" name="action" value="set_status"><input type="hidden" name="id" value="<?php echo (int) $c['id']; ?>">
              <input type="hidden" name="target" value="pending"><input type="hidden" name="return_status" value="<?php echo e($statusFilter); ?>">
              <input type="hidden" name="return_q" value="<?php echo e($searchQuery); ?>">
              <button class="glass-btn" type="submit">转为待审</button>
            </form>
          <?php endif; ?>
          <?php if ($c['status'] !== 'spam'): ?>
            <form class="inline-form" method="post" action="<?php echo e(admin_url('comments')); ?>">
              <?php echo csrf_field(); ?>
              <input type="hidden" name="action" value="set_status"><input type="hidden" name="id" value="<?php echo (int) $c['id']; ?>">
              <input type="hidden" name="target" value="spam"><input type="hidden" name="return_status" value="<?php echo e($statusFilter); ?>">
              <input type="hidden" name="return_q" value="<?php echo e($searchQuery); ?>">
              <button class="glass-btn" type="submit">标记垃圾</button>
            </form>
          <?php endif; ?>
          <form class="inline-form" method="post" action="<?php echo e(admin_url('comments')); ?>" data-confirm="确定删除这条留言吗？如果它有待显示的回复，会保留回复并提升为顶层。">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?php echo (int) $c['id']; ?>">
            <input type="hidden" name="return_status" value="<?php echo e($statusFilter); ?>">
            <input type="hidden" name="return_q" value="<?php echo e($searchQuery); ?>">
            <button class="text-danger" type="submit">删除</button>
          </form>
        </footer>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php if ($pages > 1): ?>
  <nav class="admin-pagination" aria-label="留言分页">
    <?php
    // 分页链接保留当前状态与搜索关键词，翻页后继续显示同一搜索条件。
    $fp = [];
    if ($statusFilter !== '') {
        $fp['status'] = $statusFilter;
    }
    if ($searchQuery !== '') {
        $fp['q'] = $searchQuery;
    }
    ?>
    <?php if ($page > 1): ?><a class="glass-btn" href="<?php echo e(admin_url('comments', $fp + ['page' => $page - 1])); ?>">上一页</a><?php endif; ?>
    <span class="admin-pagination-info">第 <?php echo $page; ?> / <?php echo $pages; ?> 页</span>
    <?php if ($page < $pages): ?><a class="glass-btn" href="<?php echo e(admin_url('comments', $fp + ['page' => $page + 1])); ?>">下一页</a><?php endif; ?>
  </nav>
<?php endif; ?>