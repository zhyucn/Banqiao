<?php
/**
 * 后台公共页头模板。
 *
 * 输出后台 HTML 头部、顶部用户栏与侧边导航；每页唯一 h1 由具体页面模板提供。
 *
 * 可用变量：$title（页面标题）、$active（当前导航标识）。
 *
 * @package Banqiao\Admin
 */

declare(strict_types=1);
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

use Banqiao\Auth;

$adminUser = Auth::user();
$adminName = (string) ($adminUser['display_name'] ?? $adminUser['username'] ?? '管理员');
// 读取项目根目录 VERSION 文件作为程序版本号，显示在顶栏“管理后台”之后；读取失败时留空不显示。
$appVersion = app_version();
$active = (string) ($active ?? 'dashboard');
$title = (string) ($title ?? '后台');
$navItems = [
    'dashboard' => ['仪表盘', '概览站点数据'],
    'posts' => ['文章管理', '查看、编辑与删除内容'],
    'post-edit' => ['写文章', '使用 Tiptap 编辑正文'],
    'taxonomy' => ['分类与标签', '维护归档结构'],
    'comments' => ['留言管理', '审核与回复读者留言'],
    'style' => ['样式与功能', '网站各种功能设置'],
    'settings' => ['站点设置', '站点信息与账号安全'],
];
// “Gravatar 头像”至“SEO优化”七个设置页由“样式与功能”页头胶囊按钮进入，不再单列侧栏入口；访问这些页面时仍高亮“样式与功能”，保持导航上下文一致。
$navActive = in_array($active, ['avatar', 'links', 'comment-guard', 'mail-reply', 'security', 'seo'], true) ? 'style' : $active;
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title><?php echo e($title); ?> - Banqiao 后台</title>
  <link rel="icon" type="image/svg+xml" href="<?php echo e(admin_asset_url('favicon.svg')); ?>">
  <link rel="stylesheet" href="<?php echo e(admin_asset_url('admin.css')); ?>">
</head>
<body class="admin-body">
<a class="skip-link" href="#admin-main">跳到主要内容</a>
<div class="admin-shell">
  <header class="admin-topbar glass-bar">
    <a class="admin-brand" href="<?php echo e(admin_url('dashboard')); ?>">
      <span class="admin-brand-mark" aria-hidden="true">B</span>
      <span class="admin-brand-text">Banqiao <small>管理后台</small><?php if ($appVersion !== ''): ?><span class="admin-version" aria-label="程序版本">v<?php echo e($appVersion); ?></span><?php endif; ?></span>
    </a>
    <div class="admin-top-actions">
      <a class="glass-btn" href="<?php echo e(url('')); ?>" target="_blank" rel="noopener">查看站点</a>
      <span class="admin-user">你好，<?php echo e($adminName); ?></span>
      <form class="inline-form" method="post" action="<?php echo e(admin_url('logout')); ?>">
        <?php echo csrf_field(); ?>
        <button class="glass-btn" type="submit">退出登录</button>
      </form>
    </div>
  </header>

  <div class="admin-layout">
    <aside class="admin-sidebar glass-card" aria-label="后台导航">
      <nav class="admin-nav">
        <?php foreach ($navItems as $key => $item): ?>
          <?php
          // 仅当前页面标识与导航项一致时高亮，避免“文章管理”与“写文章”同时高亮；头像页归属“样式与功能”高亮。
          $isActive = ($navActive === $key);
          ?>
          <a class="admin-nav-link<?php echo $isActive ? ' is-active' : ''; ?>" href="<?php echo e(admin_url($key === 'post-edit' ? 'post-edit' : $key)); ?>"<?php echo $isActive ? ' aria-current="page"' : ''; ?>>
            <span class="admin-nav-title"><?php echo e($item[0]); ?></span>
            <span class="admin-nav-desc"><?php echo e($item[1]); ?></span>
          </a>
        <?php endforeach; ?>
      </nav>
    </aside>

    <main id="admin-main" class="admin-main">
      <?php $flashes = take_flashes(); ?>
      <?php if ($flashes !== []): ?>
        <div class="flash-list" role="status">
          <?php foreach ($flashes as $fl): ?>
            <p class="flash-item flash-<?php echo e($fl['type']); ?>"><?php echo e($fl['msg']); ?></p>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>