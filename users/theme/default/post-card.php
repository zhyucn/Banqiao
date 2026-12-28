<?php
/**
 * 文章列表卡片模板（post-card.php）。
 *
 * 首页、分类、标签与搜索列表中复用；$post 为文章记录数组。
 * 卡片为横向长条形：左侧内容区依次显示分类、标题与元信息、摘要，底部同一排左侧为文章标签、右侧为“阅读全文”；
 * 正文存在图片时在最右侧垂直居中显示首图缩略图（240×135），不改变卡片原有宽高。
 *
 * @package Banqiao\Theme
 */

declare(strict_types=1);
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

if (!isset($post) || !is_array($post)) {
    return;
}
$summary = trim((string) $post['excerpt']) !== '' ? (string) $post['excerpt'] : excerpt((string) $post['content_html'], 150);
$pubAt = (string) ($post['published_at'] ?? $post['created_at']);
// 缩略图：提取正文第一张安全图片地址；没有图片时不渲染缩略图区域，卡片保持原有纯文字布局。
$thumbnailUrl = post_thumbnail_url($post);
// 卡片左下角文章标签：由 Blog::listPosts() 批量附加；彩色标签开启时沿用 body.tag-colorful 下的同一套暖色映射。
$postTags = is_array($post['tags'] ?? null) ? $post['tags'] : [];
$postTitle = (string) ($post['title'] ?? '');
?>
<article class="post-card glass-card<?php echo $thumbnailUrl !== '' ? ' has-thumb' : ''; ?>">
  <!-- 左侧内容区：保持原有纵向信息顺序与卡片高度，宽度随右侧缩略图自适应，min-width:0 防止长标题或长链接撑破卡片。 -->
  <div class="post-card-main">
    <header class="post-card-head">
      <?php if (!empty($post['category_name'])): ?>
        <a class="category-chip" href="<?php echo e(url('category/' . (string) $post['category_slug'])); ?>"><?php echo e((string) $post['category_name']); ?></a>
      <?php endif; ?>
      <h2 class="post-card-title">
        <a href="<?php echo e(post_url($post)); ?>"><?php echo e($postTitle); ?></a>
      </h2>
      <div class="post-meta">
        <time datetime="<?php echo e(date('c', (int) strtotime($pubAt))); ?>"><?php echo e(format_date($pubAt)); ?></time>
        <span class="meta-dot" aria-hidden="true">·</span>
        <span><?php echo (int) $post['views']; ?> 次阅读</span>
        <span class="meta-dot" aria-hidden="true">·</span>
        <span><?php echo (int) $post['comment_count']; ?> 条留言</span>
      </div>
    </header>
    <p class="post-card-excerpt"><?php echo e($summary); ?></p>
    <footer class="post-card-foot">
      <?php if ($postTags !== []): ?>
        <!-- 文章标签：位于卡片左下角，与右下角“阅读全文”同一行；复用 tag-cloud 样式以自动响应彩色标签开关。 -->
        <div class="tag-cloud post-card-tags" aria-label="文章标签">
          <?php foreach ($postTags as $tag): ?>
            <a class="tag-link<?php echo e(tag_color_class($tag)); ?>" href="<?php echo e(tag_url($tag)); ?>"><?php echo e((string) ($tag['name'] ?? '')); ?></a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <a class="read-more" href="<?php echo e(post_url($post)); ?>">阅读全文<span aria-hidden="true"> →</span></a>
    </footer>
  </div>
  <?php if ($thumbnailUrl !== ''): ?>
    <!-- 文章缩略图：固定在横向卡片最右侧并垂直居中，240×135 高度小于左侧内容区，不会撑高卡片；点击图片进入文章详情。 -->
    <div class="post-card-thumb">
      <a href="<?php echo e(post_url($post)); ?>" tabindex="-1" aria-hidden="true">
        <img src="<?php echo e($thumbnailUrl); ?>" alt="<?php echo e($postTitle); ?>的缩略图" width="240" height="135" loading="lazy" decoding="async">
      </a>
    </div>
  <?php endif; ?>
</article>