<?php
/**
 * 标签侧边栏组件（tags.php）。
 *
 * 控制标签云样式：胶囊标签 + 文章数量，按文章数从多到少排列。
 *
 * @package Banqiao\Theme
 */

declare(strict_types=1);
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

use Banqiao\Blog;

$tags = Blog::tags();
?>
<section class="widget glass-card" aria-labelledby="widget-tags-title">
  <h2 class="widget-title" id="widget-tags-title">标签</h2>
  <?php if ($tags === []): ?>
    <p class="widget-empty">暂无标签。</p>
  <?php else: ?>
    <div class="tag-cloud">
      <?php foreach ($tags as $tag): ?>
        <?php // tag_color_class() 按标签 id 固定分配暖色类名，保证与文章页同一个标签颜色一致。 ?>
        <a class="tag-link<?php echo e(tag_color_class($tag)); ?>" href="<?php echo e(tag_url($tag)); ?>">
          <?php echo e((string) $tag['name']); ?><span class="tag-count"><?php echo (int) $tag['post_count']; ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>