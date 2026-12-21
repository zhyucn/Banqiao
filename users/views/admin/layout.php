<?php

/**
 * 后台整体布局。
 *
 * @var string $content
 * @var string $pageTitle
 * @var array<string, mixed> $adminUser
 */

declare(strict_types=1);

use Banqiao\System\CommentRepository;

$adminCurrentPath = banqiao_request_path();
$adminPendingComments = CommentRepository::counts()['pending'];
$adminNavItems = [
    ['path' => '/admin', 'label' => '概览', 'icon' => 'home', 'exact' => true],
    ['path' => '/admin/posts', 'label' => '文章', 'icon' => 'edit', 'exact' => false],
    ['path' => '/admin/categories', 'label' => '分类', 'icon' => 'folder', 'exact' => false],
    ['path' => '/admin/tags', 'label' => '标签', 'icon' => 'tag', 'exact' => false],
    ['path' => '/admin/comments', 'label' => '评论', 'icon' => 'comment', 'exact' => false],
    ['path' => '/admin/settings', 'label' => '站点设置', 'icon' => 'settings', 'exact' => false],
    ['path' => '/admin/security', 'label' => '安全中心', 'icon' => 'lock', 'exact' => false],
];
$adminSettingsSubItems = [
    ['path' => '/admin/settings', 'label' => '基础设置', 'exact' => true],
    ['path' => '/admin/settings/features', 'label' => '功能'],
    ['path' => '/admin/settings/style', 'label' => '样式'],
];
$adminFlashes = take_flashes();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#213c33">
    <title><?= e($pageTitle) ?> · Banqiao 后台</title>
    <link rel="icon" type="image/svg+xml" href="<?= e(asset('system/assets/images/favicon.svg')) ?>">
    <link rel="stylesheet" href="<?= e(asset('users/assets/css/admin.css')) ?>">
    <?php if (preg_match('~^/admin/posts/(?:new|[0-9]+/edit)$~', $adminCurrentPath) === 1) : ?>
        <link rel="stylesheet" href="<?= e(asset('system/assets/vendor/fluent-editor/style.css')) ?>">
    <?php endif; ?>
</head>
<body class="admin-body">
<a class="skip-link" href="#admin-main">跳到主要内容</a>
<div class="admin-shell">
    <aside class="admin-sidebar" id="admin-sidebar" aria-label="后台导航">
        <a class="admin-brand" href="<?= e(url('/admin')) ?>">
            <span class="admin-brand-mark" aria-hidden="true">B</span>
            <span class="admin-brand-text">
                <strong>Banqiao</strong>
                <small>写作者工作台 · v<?= e(BANQIAO_VERSION) ?></small>
            </span>
        </a>

        <nav class="admin-nav" aria-label="后台菜单">
            <p class="admin-nav-label">内容</p>
            <?php foreach ($adminNavItems as $item) : ?>
                <?php
                $isActiveNav = ($item['exact'] || $item['path'] === '/admin/settings')
                    ? $adminCurrentPath === $item['path']
                    : str_starts_with($adminCurrentPath, $item['path']);
                ?>
                <?php if ($item['path'] === '/admin/settings') : ?>
                    <?php $isSettingsSection = $adminCurrentPath === '/admin/settings'
                        || str_starts_with($adminCurrentPath, '/admin/settings/'); ?>
                    <details class="admin-nav-group"<?= $isSettingsSection ? ' open' : '' ?>>
                        <summary class="admin-nav-link admin-nav-group-toggle<?= $isSettingsSection ? ' is-active' : '' ?>">
                            <?= icon($item['icon']) ?>
                            <span><?= e($item['label']) ?></span>
                            <?= icon('chevron-right') ?>
                        </summary>
                        <nav class="admin-nav-submenu" id="admin-settings-submenu" aria-label="站点设置子菜单">
                            <?php foreach ($adminSettingsSubItems as $subItem) : ?>
                                <?php $isActiveSub = $adminCurrentPath === $subItem['path']
                                    || (empty($subItem['exact']) && str_starts_with($adminCurrentPath, $subItem['path'] . '/')); ?>
                                <a
                                    class="admin-nav-sublink<?= $isActiveSub ? ' is-active' : '' ?>"
                                    href="<?= e(url($subItem['path'])) ?>"
                                    <?= $isActiveSub ? 'aria-current="page"' : '' ?>
                                >
                                    <?= e($subItem['label']) ?>
                                </a>
                            <?php endforeach; ?>
                        </nav>
                    </details>
                <?php else : ?>
                    <a
                        class="admin-nav-link<?= $isActiveNav ? ' is-active' : '' ?>"
                        href="<?= e(url($item['path'])) ?>"
                        <?= $isActiveNav ? 'aria-current="page"' : '' ?>
                    >
                        <?= icon($item['icon']) ?>
                        <span><?= e($item['label']) ?></span>
                        <?php if ($item['path'] === '/admin/comments' && $adminPendingComments > 0) : ?>
                            <span class="admin-nav-badge"><span class="sr-only">待审核 </span><?= $adminPendingComments ?></span>
                        <?php endif; ?>
                    </a>
                    <?php if ($item['path'] === '/admin/comments') : ?>
                        <p class="admin-nav-label admin-nav-label-spaced">系统</p>
                    <?php endif; ?>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>

        <div class="admin-sidebar-foot">
            <a class="admin-view-site" href="<?= e(url('/')) ?>" target="_blank" rel="noopener">
                <?= icon('eye') ?><span>查看前台</span><?= icon('arrow-right') ?>
            </a>
            <div class="admin-sidebar-meta">
                <span>Banqiao <?= e(BANQIAO_VERSION) ?> · 简洁、专注、安全</span>
                <span><?= e(date('Y年n月j日')) ?></span>
            </div>
        </div>
    </aside>

    <button class="admin-overlay" type="button" tabindex="-1" aria-label="关闭导航" data-admin-overlay></button>

    <div class="admin-main">
        <header class="admin-topbar">
            <button class="admin-menu-toggle" type="button" aria-controls="admin-sidebar" aria-expanded="false" data-admin-menu>
                <?= icon('menu') ?><span class="sr-only">打开导航</span>
            </button>
            <div class="admin-topbar-title">
                <p class="admin-eyebrow">Workspace</p>
                <h1><?= e($pageTitle) ?></h1>
            </div>
            <div class="admin-topbar-account">
                <div class="admin-topbar-user">
                    <?= avatar_html((string) $adminUser['email'], (string) $adminUser['username'], 'admin-avatar', 34, 80) ?>
                    <span>
                        <strong><?= e((string) $adminUser['username']) ?></strong>
                        <small><?= e((string) ($adminUser['role'] === 'admin' ? '管理员' : '编辑')) ?></small>
                    </span>
                </div>
                <form class="admin-topbar-logout" method="post" action="<?= e(url('/logout')) ?>">
                    <?= csrf_field() ?>
                    <button class="admin-topbar-logout-button" type="submit" aria-label="退出登录" title="退出登录"><?= icon('logout') ?><span>退出登录</span></button>
                </form>
            </div>
        </header>

<?php if ($adminFlashes !== []) : ?>
            <div class="admin-flashes" role="status" aria-live="polite">
                <?php foreach ($adminFlashes as $flash) : ?>
                    <div class="admin-flash admin-flash-<?= e((string) $flash['type']) ?>">
                        <span class="admin-flash-dot" aria-hidden="true"></span>
                        <p><?= e((string) $flash['message']) ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
<?php endif; ?>

        <main id="admin-main" class="admin-content" tabindex="-1">
<?= $content ?>
        </main>

    </div>
</div>
<script src="<?= e(asset('users/assets/js/admin.js')) ?>" defer></script>
</body>
</html>
