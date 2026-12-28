<?php
/**
 * 独立页面模板（page.php）。
 *
 * 用于“关于本站”等不进入文章列表的独立页面，结构与文章详情页一致但不显示留言区。
 *
 * @package Banqiao\Theme
 */

declare(strict_types=1);
use Banqiao\View;

if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

$flashes = take_flashes();
$metaDescription = excerpt((string) $pageRow['content_html'], 150);
echo View::theme('header', [
    'pageTitle' => $pageRow['title'],
    'metaDescription' => $metaDescription,
    'canonicalUrl' => (string) ($canonicalUrl ?? url('p/' . (string) $pageRow['slug'])),
    'ogType' => 'article',
]);
?>
<div class="layout">
  <main id="main" class="content-column">
    <?php if ($flashes !== []): ?>
      <div class="flash-list" role="status">
        <?php foreach ($flashes as $fl): ?>
          <p class="flash-item flash-<?php echo e($fl['type']); ?>"><?php echo e($fl['msg']); ?></p>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <article class="single-card glass-card">
      <header class="single-head">
        <h1 class="single-title"><?php echo e((string) $pageRow['title']); ?></h1>
        <div class="post-meta">
          <time datetime="<?php echo e(date('c', (int) strtotime((string) ($pageRow['published_at'] ?? $pageRow['created_at'])))); ?>"><?php echo e(format_date((string) ($pageRow['published_at'] ?? $pageRow['created_at']))); ?></time>
          <span class="meta-dot" aria-hidden="true">·</span>
          <span>独立页面</span>
        </div>
      </header>
      <div class="entry-content">
        <?php echo sanitize_html((string) $pageRow['content_html']); ?>
      </div>
    </article>
  </main>

  <aside class="sidebar-column" aria-label="博客侧边栏">
    <?php View::partial('sidebar'); ?>
  </aside>
</div>
<?php echo View::theme('footer'); ?>