<?php
/**
 * 分类侧边栏组件（classify.php）。
 *
 * 控制分类列表样式：分类名称 + 文章数量徽标，点击进入分类归档页。
 *
 * @package Banqiao\Theme
 */

declare(strict_types=1);
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

use Banqiao\Blog;

$categories = Blog::categories();
?>
<section class="widget glass-card" aria-labelledby="widget-category-title">
  <h2 class="widget-title" id="widget-category-title">分类</h2>
  <?php if ($categories === []): ?>
    <p class="widget-empty">暂无分类。</p>
  <?php else: ?>
    <ul class="cat-list">
      <?php foreach ($categories as $cat): ?>
        <li>
          <a class="cat-link" href="<?php echo e(category_url($cat)); ?>">
            <span class="cat-name"><?php echo e((string) $cat['name']); ?></span>
            <span class="cat-count" aria-label="<?php echo e((string) $cat['post_count']); ?> 篇文章"><?php echo (int) $cat['post_count']; ?></span>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>