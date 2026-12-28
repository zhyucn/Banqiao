<?php
/**
 * 文章详情页模板（post.php）。
 *
 * 控制文章页样式：正文卡片、文章元信息、标签、留言区；顶部保留搜索/管理/RSS 工具条与侧边栏。
 *
 * 可用变量：$post（文章记录）、$postTags（标签数组）、$comments（已审核评论数组）。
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
// 留言提示分离：target=comment 的留言提交结果交给下方留言模板显示在“发表留言”按钮旁，其余提示仍显示在文章页顶部。
$commentFlashes = [];
$otherFlashes = [];
foreach ($flashes as $fl) {
    if (($fl['target'] ?? '') === 'comment') {
        $commentFlashes[] = $fl;
    } else {
        $otherFlashes[] = $fl;
    }
}
$flashes = $otherFlashes;
$metaDescription = excerpt((string) $post['content_html'], 150);
$pubAt = (string) ($post['published_at'] ?? $post['created_at']);
// 文章页标签名作为自动提取关键词的数据来源；canonical 指向文章标准地址，Open Graph 类型为 article。
$postKeywords = array_map(static fn (array $tag): string => (string) ($tag['name'] ?? ''), is_array($postTags ?? null) ? $postTags : []);
echo View::theme('header', [
    'pageTitle' => $post['title'],
    'metaDescription' => $metaDescription,
    'canonicalUrl' => (string) ($canonicalUrl ?? post_url($post)),
    'pageKeywords' => $postKeywords,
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
        <?php if (!empty($post['category_name'])): ?>
          <a class="category-chip" href="<?php echo e(url('category/' . (string) $post['category_slug'])); ?>"><?php echo e((string) $post['category_name']); ?></a>
        <?php endif; ?>
        <h1 class="single-title"><?php echo e((string) $post['title']); ?></h1>
        <div class="post-meta">
          <time datetime="<?php echo e(date('c', (int) strtotime($pubAt))); ?>"><?php echo e(format_date($pubAt, 'Y年n月j日 H:i')); ?></time>
          <span class="meta-dot" aria-hidden="true">·</span>
          <span><?php echo (int) $post['views']; ?> 次阅读</span>
          <span class="meta-dot" aria-hidden="true">·</span>
          <span class="post-comment-count"><?php echo (int) ($commentPagination['total'] ?? $post['comment_count'] ?? count($comments)); ?> 条留言</span>
        </div>
      </header>
      <div class="entry-content">
        <?php echo sanitize_html((string) $post['content_html']); ?>
      </div>
      <?php if ($postTags !== []): ?>
        <footer class="single-foot">
          <span class="single-foot-label">标签：</span>
          <div class="tag-cloud">
            <?php foreach ($postTags as $tag): ?>
              <?php // 与侧边栏标签共用 tag_color_class()，同一标签在主页与文章页保持相同暖色。 ?>
              <a class="tag-link<?php echo e(tag_color_class($tag)); ?>" href="<?php echo e(tag_url($tag)); ?>"><?php echo e((string) $tag['name']); ?></a>
            <?php endforeach; ?>
          </div>
        </footer>
      <?php endif; ?>
    </article>

    <?php View::partial('comment', ['post' => $post, 'comments' => $comments, 'commentFlashes' => $commentFlashes, 'commentPagination' => $commentPagination ?? []]); ?>
  </main>

  <aside class="sidebar-column" aria-label="博客侧边栏">
    <?php View::partial('sidebar'); ?>
  </aside>
</div>
<!-- 留言无刷新提交脚本：拦截发表留言表单，在按钮旁显示提示并局部刷新留言列表，保持页面不弹动；脚本不可用时表单按原方式提交。 -->
<script src="<?php echo e(asset_url('comment.js')); ?>" defer></script>
<?php echo View::theme('footer'); ?>