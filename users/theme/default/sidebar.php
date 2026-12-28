<?php
/**
 * 侧边栏模板（sidebar.php）。
 *
 * 顺序：作者卡片 → 分类 / 标签 / 日历 / 最新留言四张卡片按后台“首页侧栏卡片排序”自由排列（默认：分类 → 标签 → 日历 → 最新留言）。
 *
 * @package Banqiao\Theme
 */

declare(strict_types=1);
use Banqiao\View;

if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

$authorName = setting('author_name', setting('site_title', 'Banqiao'));
$authorBio = setting('author_bio', '');
$authorAvatar = trim(setting('author_avatar', ''));
// 全站 Gravatar 头像开关：开启且作者邮箱有效时优先使用当前 Gravatar 头像源，否则沿用后台自定义头像或字符头像。
$gravatarAuthorUrl = gravatar_enabled() ? gravatar_url(gravatar_author_email(), 176) : '';
?>
<section class="widget author-card glass-card" aria-labelledby="widget-author-title">
  <div class="author-head">
    <?php if ($gravatarAuthorUrl !== ''): ?>
      <!-- 作者头像：150×150 大号头像框；形状由后台“样式与功能 → 作者头像框”切换圆形或正方形。 -->
      <img class="author-avatar" src="<?php echo e($gravatarAuthorUrl); ?>" alt="<?php echo e($authorName); ?>的 Gravatar 头像" width="150" height="150" loading="lazy" referrerpolicy="no-referrer">
    <?php elseif ($authorAvatar !== ''): ?>
      <img class="author-avatar" src="<?php echo e($authorAvatar); ?>" alt="<?php echo e($authorName); ?>的头像" width="150" height="150" loading="lazy">
    <?php else: ?>
      <span class="author-avatar author-avatar-text" aria-hidden="true"><?php echo e(initial_char($authorName)); ?></span>
    <?php endif; ?>
    <div class="author-info">
      <h2 class="widget-title author-name" id="widget-author-title"><?php echo e($authorName); ?></h2>
    </div>
  </div>
  <?php if ($authorBio !== ''): ?>
    <p class="author-bio"><?php echo e($authorBio); ?></p>
  <?php endif; ?>
  <?php // 作者卡片底部按钮组：左侧“主页”返回博客首页，右侧“友情链接”进入友情链接展示与申请页。 ?>
  <div class="author-actions">
    <a class="author-home-btn glass-btn" href="<?php echo e(url('')); ?>">主页</a>
    <a class="author-home-btn glass-btn" href="<?php echo e(url('links')); ?>">友情链接</a>
  </div>
</section>
<?php
// 侧栏卡片局部模板映射：键名与设置项 sidebar_order 保持一致，按后台保存的顺序依次渲染四张卡片。
$sidebarPartials = [
    'category' => 'classify',
    'tags' => 'tags',
    'calendar' => 'calendar',
    'latest_comments' => 'latest-comments',
];
foreach (sidebar_widget_order() as $sidebarWidgetKey) {
    if (isset($sidebarPartials[$sidebarWidgetKey])) {
        View::partial($sidebarPartials[$sidebarWidgetKey]);
    }
}
?>