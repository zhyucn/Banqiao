<?php

/**
 * 后台概览。
 *
 * @var array<string, int> $stats
 * @var list<array<string, mixed>> $latestPosts
 * @var array<string, string> $environment
 */

declare(strict_types=1);

?>
<div class="stat-grid">
    <a class="stat-card stat-card-sage" href="<?= e(url('/admin/posts?status=published')) ?>">
        <span class="stat-icon"><?= icon('eye') ?></span>
        <span class="stat-copy"><small>已发布文章</small><strong><?= (int) $stats['published'] ?></strong><span>查看全部公开内容 <?= icon('arrow-right') ?></span></span>
    </a>
    <a class="stat-card stat-card-peach" href="<?= e(url('/admin/posts?status=draft')) ?>">
        <span class="stat-icon"><?= icon('edit') ?></span>
        <span class="stat-copy"><small>草稿箱</small><strong><?= (int) $stats['draft'] ?></strong><span>还有想法等待完成 <?= icon('arrow-right') ?></span></span>
    </a>
    <a class="stat-card stat-card-sky" href="<?= e(url('/admin/comments?status=pending')) ?>">
        <span class="stat-icon"><?= icon('comment') ?></span>
        <span class="stat-copy"><small>待审核评论</small><strong><?= (int) $stats['comments_pending'] ?></strong><span>去回应读者的声音 <?= icon('arrow-right') ?></span></span>
    </a>
    <a class="stat-card stat-card-lilac" href="<?= e(url('/admin/comments?status=approved')) ?>">
        <span class="stat-icon"><?= icon('check') ?></span>
        <span class="stat-copy"><small>已通过评论</small><strong><?= (int) $stats['comments_approved'] ?></strong><span>已经公开的对话 <?= icon('arrow-right') ?></span></span>
    </a>
</div>

<div class="admin-columns">
    <div class="admin-dashboard-main">
    <section class="admin-card admin-card-wide" aria-labelledby="dashboard-recent-posts">
        <header class="admin-card-head">
            <div>
                <p class="admin-eyebrow">Recent posts</p>
                <h2 id="dashboard-recent-posts">最近文章</h2>
            </div>
            <a class="admin-link" href="<?= e(url('/admin/posts')) ?>">全部文章 <?= icon('arrow-right') ?></a>
        </header>
        <?php if ($latestPosts === []) : ?>
            <div class="admin-empty">
                <span><?= icon('edit') ?></span>
                <h3>还没有文章</h3>
                <p>写下第一篇文章，让这个空间开始生长。</p>
                <a class="admin-button admin-button-primary" href="<?= e(url('/admin/posts/new')) ?>"><?= icon('plus') ?>写第一篇文章</a>
            </div>
        <?php else : ?>
            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th scope="col">文章</th>
                            <th scope="col">状态</th>
                            <th scope="col">最近更新</th>
                            <th scope="col"><span class="sr-only">操作</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($latestPosts as $post) : ?>
                            <?php $displayStatus = post_display_status($post); ?>
                            <tr>
                                <td>
                                    <a class="admin-table-title" href="<?= e(url('/admin/posts/' . (int) $post['id'] . '/edit')) ?>"><?= e((string) $post['title']) ?></a>
                                    <small class="admin-table-subtitle"><?= e((string) ($post['category_name'] ?? '未分类')) ?> · <?= e((string) $post['slug']) ?></small>
                                </td>
                                <td>
                                    <span class="admin-status admin-status-<?= e($displayStatus) ?>"><?= e(post_status_label($post)) ?></span>
                                </td>
                                <td><time datetime="<?= e(date('c', strtotime((string) $post['updated_at']) ?: time())) ?>"><?= e(format_date((string) $post['updated_at'], 'Y-m-d H:i')) ?></time></td>
                                <td class="admin-table-actions">
                                    <a class="admin-icon-button" href="<?= e(url('/admin/posts/' . (int) $post['id'] . '/edit')) ?>" aria-label="编辑《<?= e((string) $post['title']) ?>》" title="编辑"><?= icon('edit') ?></a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="admin-card admin-site-card" aria-labelledby="dashboard-site">
        <header class="admin-card-head">
            <div>
                <p class="admin-eyebrow">Runtime</p>
                <h2 id="dashboard-site">站点状态</h2>
            </div>
            <span class="admin-status admin-status-approved">运行中</span>
        </header>
        <dl class="admin-meta-list admin-runtime-grid">
            <div><dt>程序版本</dt><dd>Banqiao <?= e(BANQIAO_VERSION) ?></dd></div>
            <div><dt>PHP 版本</dt><dd><?= e(PHP_VERSION) ?></dd></div>
            <div><dt>PHP SAPI</dt><dd><?= e($environment['php_sapi']) ?></dd></div>
            <div><dt>服务器类型</dt><dd><?= e($environment['server_type']) ?></dd></div>
            <div><dt>Web 服务器</dt><dd><?= e($environment['web_server']) ?></dd></div>
            <div><dt>数据库版本</dt><dd><?= e($environment['database']) ?></dd></div>
            <div><dt>操作系统</dt><dd><?= e($environment['os']) ?></dd></div>
            <div><dt>系统架构</dt><dd><?= e($environment['architecture']) ?></dd></div>
            <div><dt>时区</dt><dd><?= e($environment['timezone']) ?></dd></div>
            <div><dt>内存限制</dt><dd><?= e($environment['memory_limit']) ?></dd></div>
            <div><dt>上传 / POST 限制</dt><dd><?= e($environment['upload_limit']) ?></dd></div>
            <div><dt>PHP 扩展</dt><dd><?= e($environment['extensions']) ?></dd></div>
            <div><dt>调试模式</dt><dd><?= e($environment['debug']) ?></dd></div>
        </dl>
    </section>
    </div>

    <aside class="admin-side-stack admin-side-stack-single" aria-label="快速开始">
        <section class="admin-card" aria-labelledby="dashboard-quick-actions">
            <header class="admin-card-head">
                <div>
                    <p class="admin-eyebrow">Quick actions</p>
                    <h2 id="dashboard-quick-actions">快速开始</h2>
                </div>
            </header>
            <div class="quick-actions">
                <a class="quick-action quick-action-primary" href="<?= e(url('/admin/posts/new')) ?>">
                    <span><?= icon('plus') ?></span>
                    <span><strong>写新文章</strong><small>打开 Tiptap 开始创作</small></span>
                    <?= icon('arrow-right') ?>
                </a>
                <a class="quick-action" href="<?= e(url('/admin/comments')) ?>">
                    <span><?= icon('comment') ?></span>
                    <span><strong>审核评论</strong><small><?= (int) $stats['comments_pending'] ?> 条等待处理</small></span>
                    <?= icon('arrow-right') ?>
                </a>
                <a class="quick-action" href="<?= e(url('/admin/categories')) ?>">
                    <span><?= icon('folder') ?></span>
                    <span><strong>整理分类</strong><small><?= (int) $stats['categories'] ?> 个分类</small></span>
                    <?= icon('arrow-right') ?>
                </a>
                <a class="quick-action" href="<?= e(url('/admin/tags')) ?>">
                    <span><?= icon('tag') ?></span>
                    <span><strong>管理标签</strong><small><?= (int) $stats['tags'] ?> 个标签</small></span>
                    <?= icon('arrow-right') ?>
                </a>
            </div>
        </section>

    </aside>
</div>
