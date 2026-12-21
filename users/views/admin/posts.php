<?php

/**
 * 后台文章列表。
 *
 * @var list<array<string, mixed>> $posts
 * @var array{page: int, perPage: int, total: int, pages: int, offset: int} $pagination
 * @var string $status
 * @var string $search
 * @var array{all: int, published: int, scheduled: int, draft: int} $counts
 */

declare(strict_types=1);

$postFilters = [
    '' => ['label' => '全部', 'count' => (int) $counts['all']],
    'published' => ['label' => '已发布', 'count' => (int) $counts['published']],
    'scheduled' => ['label' => '定时发送', 'count' => (int) $counts['scheduled']],
    'draft' => ['label' => '草稿', 'count' => (int) $counts['draft']],
];
$postListQuery = array_filter(['status' => $status, 'search' => $search], static fn (string $v): bool => $v !== '');
?>
<div class="admin-toolbar">
    <nav class="admin-tabs" aria-label="文章状态筛选">
        <?php foreach ($postFilters as $filterKey => $filter) : ?>
            <?php $filterQuery = $filterKey === '' ? [] : ['status' => $filterKey]; ?>
            <a class="admin-tab<?= $status === $filterKey ? ' is-active' : '' ?>" href="<?= e(url('/admin/posts') . ($filterQuery !== [] ? '?' . http_build_query($filterQuery) : '')) ?>"<?= $status === $filterKey ? ' aria-current="page"' : '' ?>>
                <?= e($filter['label']) ?><span><?= (int) $filter['count'] ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
    <div class="admin-toolbar-actions">
        <form class="admin-search-form" method="get" action="<?= e(url('/admin/posts')) ?>" role="search">
            <?php if ($status !== '') :
                ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php
            endif; ?>
            <label class="sr-only" for="admin-post-search">搜索文章标题或别名</label>
            <input id="admin-post-search" name="search" type="search" value="<?= e($search) ?>" maxlength="80" placeholder="搜索标题或别名…">
            <button type="submit" aria-label="搜索文章"><?= icon('search') ?></button>
        </form>
        <a class="admin-button admin-button-primary" href="<?= e(url('/admin/posts/new')) ?>"><?= icon('plus') ?>写新文章</a>
    </div>
</div>

<section class="admin-card admin-card-flush" aria-labelledby="admin-posts-heading">
    <h2 id="admin-posts-heading" class="sr-only">文章列表</h2>
    <?php if ($posts === []) : ?>
        <div class="admin-empty">
            <span><?= icon('edit') ?></span>
            <h3><?= $search !== '' ? '没有匹配的文章' : '这里还没有文章' ?></h3>
            <p><?= $search !== '' ? '换一个关键词，或清空搜索条件再试试。' : '开始写下第一篇文章吧，它会成为这个博客的第一束光。' ?></p>
            <?php if ($search !== '') : ?>
                <a class="admin-button admin-button-ghost" href="<?= e(url('/admin/posts')) ?>">清空搜索</a>
            <?php else : ?>
                <a class="admin-button admin-button-primary" href="<?= e(url('/admin/posts/new')) ?>"><?= icon('plus') ?>写第一篇文章</a>
            <?php endif; ?>
        </div>
    <?php else : ?>
        <div class="admin-table-wrap">
            <table class="admin-table admin-table-posts">
                <thead>
                    <tr>
                        <th scope="col">文章</th>
                        <th scope="col">分类</th>
                        <th scope="col">状态</th>
                        <th scope="col">发布时间</th>
                        <th scope="col">数据</th>
                        <th scope="col"><span class="sr-only">操作</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($posts as $post) : ?>
                        <?php
                        $postEditUrl = url('/admin/posts/' . (int) $post['id'] . '/edit');
                        $postPublicUrl = post_url($post);
                        $postPublicPath = (string) (parse_url($postPublicUrl, PHP_URL_PATH) ?? '');
                        $displayStatus = post_display_status($post);
                        $displayStatusLabel = post_status_label($post);
                        $pinScope = post_pin_scope($post);
                        $pinLabel = post_pin_label($post);
                        ?>
                        <tr>
                            <td>
                                <a class="admin-table-title" href="<?= e($postEditUrl) ?>"><?= e((string) $post['title']) ?></a>
                                <?php if ($pinLabel !== '') : ?>
                                    <span class="admin-pin-badge<?= $pinScope === 'global' ? ' is-global' : '' ?>"><?= e($pinLabel) ?></span>
                                <?php endif; ?>
                                <small class="admin-table-subtitle"><?= e($postPublicPath !== '' ? $postPublicPath : '/post/' . (string) $post['slug']) ?></small>
                            </td>
                            <td><?= e((string) ($post['category_name'] ?? '未分类')) ?></td>
                            <td>
                                <span class="admin-status admin-status-<?= e($displayStatus) ?>"><?= e($displayStatusLabel) ?></span>
                            </td>
                            <td>
                                <?php if ($post['published_at'] !== null) : ?>
                                    <time datetime="<?= e(date('c', strtotime((string) $post['published_at']) ?: time())) ?>"><?= e(format_date((string) $post['published_at'], 'Y-m-d')) ?><small><?= e(format_date((string) $post['published_at'], 'H:i')) ?></small></time>
                                <?php else : ?>
                                    <span class="admin-muted">尚未发布</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="admin-data-pair" title="阅读数"><?= icon('eye') ?><?= (int) $post['views'] ?></span>
                                <span class="admin-data-pair" title="评论数"><?= icon('comment') ?><?= (int) $post['comment_count'] ?></span>
                            </td>
                            <td class="admin-table-actions">
                                <?php if ($displayStatus === 'published') : ?>
                                    <a class="admin-icon-button" href="<?= e($postPublicUrl) ?>" target="_blank" rel="noopener" aria-label="查看《<?= e((string) $post['title']) ?>》" title="查看文章"><?= icon('eye') ?></a>
                                <?php endif; ?>
                                <a class="admin-icon-button" href="<?= e($postEditUrl) ?>" aria-label="编辑《<?= e((string) $post['title']) ?>》" title="编辑"><?= icon('edit') ?></a>
                                <form class="admin-inline-form" method="post" action="<?= e(url('/admin/posts/' . (int) $post['id'] . '/delete')) ?>" data-confirm="确定删除《<?= e((string) $post['title']) ?>》吗？文章下的评论也会一并删除，此操作无法撤销。">
                                    <?= csrf_field() ?>
                                    <button class="admin-icon-button admin-icon-button-danger" type="submit" aria-label="删除《<?= e((string) $post['title']) ?>》" title="删除"><?= icon('trash') ?></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if ($pagination['pages'] > 1) : ?>
    <nav class="admin-pagination" aria-label="文章分页">
        <span>共 <?= (int) $pagination['total'] ?> 篇 · 第 <?= (int) $pagination['page'] ?> / <?= (int) $pagination['pages'] ?> 页</span>
        <div>
            <?php if ($pagination['page'] > 1) : ?>
                <a class="admin-button admin-button-ghost admin-button-small" href="<?= e(url('/admin/posts') . '?' . http_build_query(array_merge($postListQuery, ['page' => $pagination['page'] - 1]))) ?>"><?= icon('arrow-left') ?>上一页</a>
            <?php endif; ?>
            <?php if ($pagination['page'] < $pagination['pages']) : ?>
                <a class="admin-button admin-button-ghost admin-button-small" href="<?= e(url('/admin/posts') . '?' . http_build_query(array_merge($postListQuery, ['page' => $pagination['page'] + 1]))) ?>">下一页<?= icon('arrow-right') ?></a>
            <?php endif; ?>
        </div>
    </nav>
<?php endif; ?>
