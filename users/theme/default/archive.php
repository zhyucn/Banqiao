<?php
/**
 * 文章归档页模板（archive.php）。
 *
 * 按年份分组列出全部已发布文章，每条显示月日与标题，点击进入文章详情。
 *
 * 可用变量：$groups（年份 => 文章数组）、$total（文章总数）。
 *
 * @package Banqiao\Theme
 */

declare(strict_types=1);
use Banqiao\View;

if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

echo View::theme('header', [
    'pageTitle' => '归档',
    'searchQuery' => '',
    'canonicalUrl' => (string) ($canonicalUrl ?? ''),
    'ogType' => 'website',
]);
?>
<div class="layout">
  <main id="main" class="content-column">
    <header class="section-head glass-card">
      <h1>文章归档</h1>
      <p>共 <?php echo (int) $total; ?> 篇文章，按发布时间倒序排列。</p>
    </header>

    <?php if ($groups === []): ?>
      <div class="empty-state glass-card">
        <p>还没有发布文章，归档区暂时是空的。</p>
      </div>
    <?php else: ?>
      <div class="archive-list-wrap">
        <?php foreach ($groups as $year => $yearPosts): ?>
          <section class="archive-year glass-card" aria-labelledby="archive-year-<?php echo e((string) $year); ?>">
            <h2 class="archive-year-title" id="archive-year-<?php echo e((string) $year); ?>">
              <span><?php echo e((string) $year); ?> 年</span>
              <small><?php echo count($yearPosts); ?> 篇</small>
            </h2>
            <ul class="archive-list">
              <?php foreach ($yearPosts as $ap): ?>
                <?php
                $apTime = (string) ($ap['published_at'] ?? $ap['created_at']);
                $apTs = (int) strtotime($apTime);
                ?>
                <li class="archive-item">
                  <time class="archive-date" datetime="<?php echo e(date('c', $apTs)); ?>"><?php echo e(date('m-d', $apTs)); ?></time>
                  <a class="archive-link" href="<?php echo e(post_url($ap)); ?>"><?php echo e((string) $ap['title']); ?></a>
                  <?php if (!empty($ap['category_name'])): ?>
                    <span class="archive-cat"><?php echo e((string) $ap['category_name']); ?></span>
                  <?php endif; ?>
                </li>
              <?php endforeach; ?>
            </ul>
          </section>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </main>

  <aside class="sidebar-column" aria-label="博客侧边栏">
    <?php View::partial('sidebar'); ?>
  </aside>
</div>
<?php echo View::theme('footer'); ?>