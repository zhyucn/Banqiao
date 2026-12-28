<?php
/**
 * 最新留言侧边栏组件（latest-comments.php）。
 *
 * 控制最新留言样式：显示留言者、留言摘要与所属文章，点击跳转到文章对应评论区。
 *
 * @package Banqiao\Theme
 */

declare(strict_types=1);
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

use Banqiao\Blog;

$latestComments = Blog::latestComments(5);
?>
<section class="widget glass-card" aria-labelledby="widget-comments-title">
  <h2 class="widget-title" id="widget-comments-title">最新留言</h2>
  <?php if ($latestComments === []): ?>
    <p class="widget-empty">还没有留言，来抢沙发吧。</p>
  <?php else: ?>
    <ul class="latest-comment-list">
      <?php foreach ($latestComments as $lc): ?>
        <li class="latest-comment-item">
          <?php // focus 参数让文章页留言分页定位到该留言所属页（不打开回复表单），再滚动到对应评论锚点。 ?>
          <a class="latest-comment-link" href="<?php echo e(url(post_route(['id' => (int) $lc['post_id']]), ['focus' => (int) $lc['id']]) . '#comment-' . (int) $lc['id']); ?>">
            <span class="latest-comment-author"><?php echo e((string) $lc['author_name']); ?></span>
            <span class="latest-comment-text"><?php echo e(excerpt((string) $lc['content'], 42)); ?></span>
            <span class="latest-comment-post"><?php echo e(excerpt((string) $lc['post_title'], 20)); ?></span>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>