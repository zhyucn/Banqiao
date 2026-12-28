<?php
/**
 * 页头右侧工具区模板（topbar.php）。
 *
 * 位于页眉最右边：从左到右依次为搜索框、管理按钮、归档按钮、RSS 按钮。
 * 由 header.php 在每个前台页面引入，不再放在右侧正文列顶部。
 *
 * @package Banqiao\Theme
 */

declare(strict_types=1);
use Banqiao\Auth;
use Banqiao\View;

if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

$isAdmin = Auth::check();
?>
<div class="header-tools">
  <?php View::partial('search', ['searchQuery' => (string) ($searchQuery ?? '')]); ?>
  <div class="topbar-actions">
    <a class="glass-btn glass-btn-primary" href="<?php echo e($isAdmin ? admin_url('dashboard') : admin_url('login')); ?>">管理</a>
    <a class="glass-btn" href="<?php echo e(url('archive')); ?>">归档</a>
    <a class="glass-btn" href="<?php echo e(url('rss')); ?>" title="订阅 RSS">RSS</a>
  </div>
</div>