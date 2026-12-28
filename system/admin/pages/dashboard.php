<?php
/**
 * 后台仪表盘页面。
 *
 * 展示已发布文章、草稿与定时发送、待审留言数量，以及最近更新的文章与最下方服务器状态卡片。
 * 最新留言卡片已按需求移除，留言审核与浏览统一在“留言管理”页面完成。
 *
 * @package Banqiao\Admin
 */

declare(strict_types=1);
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

use Banqiao\ServerStatus;

$count = static function (string $sql): int {
    return (int) db()->query($sql)->fetchColumn();
};

$stats = [
    ['label' => '已发布文章', 'value' => $count("SELECT COUNT(*) FROM posts WHERE type = 'post' AND status = 'publish'"), 'hint' => '前台可见的文章'],
    ['label' => '草稿与待发布', 'value' => $count("SELECT COUNT(*) FROM posts WHERE type = 'post' AND status IN ('draft', 'scheduled')"), 'hint' => '仅后台可见，含定时发送'],
    ['label' => '待审留言', 'value' => $count("SELECT COUNT(*) FROM comments WHERE status = 'pending'"), 'hint' => '需要处理的留言'],
];

$recentPosts = db()->query(
    "SELECT p.id, p.title, p.status, p.views, p.updated_at, c.name AS category_name
     FROM posts p LEFT JOIN categories c ON c.id = p.category_id
     WHERE p.type = 'post'
     ORDER BY p.updated_at DESC, p.id DESC LIMIT 6"
)->fetchAll(PDO::FETCH_ASSOC);

// 服务器状态：采集系统负载、磁盘、PHP 内存、服务器时间及运行环境版本，供仪表盘状态卡片展示。
$serverStatus = ServerStatus::collect();
?>
<div class="page-head">
  <div>
    <h1>仪表盘</h1>
    <p>快速了解站点内容概况，从这里开始写作与维护。</p>
  </div>
  <div class="page-actions">
    <a class="glass-btn glass-btn-primary" href="<?php echo e(admin_url('post-edit')); ?>">写文章</a>
  </div>
</div>

<section class="stat-grid" aria-label="站点统计">
  <?php foreach ($stats as $s): ?>
    <div class="stat-card glass-card">
      <span class="stat-value"><?php echo (int) $s['value']; ?></span>
      <span class="stat-label"><?php echo e($s['label']); ?></span>
      <span class="stat-hint"><?php echo e($s['hint']); ?></span>
    </div>
  <?php endforeach; ?>
</section>

<section class="panel glass-card" aria-labelledby="dash-posts-title">
  <div class="panel-head">
    <h2 id="dash-posts-title">最近文章</h2>
    <a class="panel-link" href="<?php echo e(admin_url('posts')); ?>">全部文章 →</a>
  </div>
  <?php if ($recentPosts === []): ?>
    <p class="panel-empty">还没有内容，点击右上角“写文章”发布第一篇吧。</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="admin-table">
        <thead>
          <tr>
            <th scope="col">标题</th>
            <th scope="col">状态</th>
            <th scope="col">分类</th>
            <th scope="col">阅读</th>
            <th scope="col">更新时间</th>
            <th scope="col">操作</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($recentPosts as $rp): ?>
            <tr>
              <td class="cell-title"><?php echo e((string) $rp['title']); ?></td>
              <td><span class="badge badge-<?php echo e((string) $rp['status']); ?>"><?php echo $rp['status'] === 'publish' ? '已发布' : ($rp['status'] === 'scheduled' ? '定时发送' : '草稿'); ?></span></td>
              <td><?php echo e((string) ($rp['category_name'] ?? '—')); ?></td>
              <td><?php echo (int) $rp['views']; ?></td>
              <td><?php echo e(format_date((string) $rp['updated_at'], 'Y-m-d H:i')); ?></td>
              <td><a class="text-link" href="<?php echo e(admin_url('post-edit', ['id' => (int) $rp['id']])); ?>">编辑</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<!-- 服务器状态卡片：固定放在仪表盘最下方（最近文章之后），每次打开页面重新采集当前状态 -->
<section class="panel glass-card server-status-card" aria-labelledby="dash-server-title">
  <div class="panel-head">
    <h2 id="dash-server-title">服务器状态</h2>
    <span class="server-status-refresh">每次打开仪表盘时更新</span>
  </div>
  <div class="server-status-grid">
    <?php foreach ($serverStatus as $serverItem): ?>
      <?php
      // 单个服务器状态项：名称、主要数值、辅助说明；带使用率的指标额外输出原生 progress 进度条。
      $serverMeter = $serverItem['meter'];
      ?>
      <div class="server-status-item">
        <span class="server-status-label"><?php echo e($serverItem['label']); ?></span>
        <strong class="server-status-value"><?php echo e($serverItem['value']); ?></strong>
        <span class="server-status-hint"><?php echo e($serverItem['hint']); ?></span>
        <?php if ($serverMeter !== null): ?>
          <progress class="server-status-meter" value="<?php echo (int) $serverMeter; ?>" max="100" aria-label="<?php echo e($serverItem['label'] . '使用率 ' . $serverItem['value']); ?>"><?php echo e($serverItem['value']); ?></progress>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</section>