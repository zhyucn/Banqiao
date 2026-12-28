<?php
/**
 * 主题首页/归档列表模板（index.php）。
 *
 * 用于首页、分类页、标签页与搜索结果页：右侧为文章卡片列表 + 分页，左侧为侧边栏。
 * 纯首页不再显示“最新文章”标题卡片，仅保留读屏器可见的 h1 以维持每页唯一 h1。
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
// 仅无筛选条件的首页隐藏标题卡片；日期归档、分类、标签、搜索页仍显示标题与说明。
$isPlainHome = ($route ?? '') === '' && ($pageTitle ?? '') === '' && ($heading ?? '') === '最新文章';
echo View::theme('header', [
    'pageTitle' => $pageTitle ?? '',
    'searchQuery' => $searchQuery ?? '',
    'bodyClass' => $isPlainHome ? 'page-home' : '',
    'metaDescription' => (string) ($metaDescription ?? ''),
    'canonicalUrl' => (string) ($canonicalUrl ?? ''),
    'pageKeywords' => is_array($pageKeywords ?? null) ? $pageKeywords : [],
    'ogType' => (string) ($ogType ?? 'website'),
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

    <?php if ($isPlainHome): ?>
      <?php // 首页不显示标题卡片，但保留唯一 h1 供读屏器与 SEO 使用。 ?>
      <h1 class="sr-only">最新文章</h1>
    <?php else: ?>
      <header class="section-head glass-card">
        <h1><?php echo e($heading); ?></h1>
        <p><?php echo e($subheading); ?></p>
      </header>
    <?php endif; ?>

    <div class="post-list">
      <?php if ($posts === []): ?>
        <div class="empty-state glass-card">
          <p><?php echo e($emptyText); ?></p>
        </div>
      <?php else: ?>
        <?php foreach ($posts as $post): ?>
          <?php View::partial('post-card', ['post' => $post]); ?>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <?php echo pagination_html($page, $pages, $route, $pageParams); ?>
  </main>

  <aside class="sidebar-column" aria-label="博客侧边栏">
    <?php View::partial('sidebar'); ?>
  </aside>
</div>
<?php echo View::theme('footer'); ?>