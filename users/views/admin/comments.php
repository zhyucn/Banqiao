<?php

/**
 * 评论审核。
 *
 * @var list<array<string, mixed>> $comments
 * @var array{page: int, perPage: int, total: int, pages: int, offset: int} $pagination
 * @var string $status
 * @var string $search
 * @var array{pending: int, approved: int, spam: int} $counts
 */

declare(strict_types=1);

$commentFilters = [
    '' => ['label' => '全部', 'count' => (int) $counts['pending'] + (int) $counts['approved'] + (int) $counts['spam']],
    'pending' => ['label' => '待审核', 'count' => (int) $counts['pending']],
    'approved' => ['label' => '已通过', 'count' => (int) $counts['approved']],
    'spam' => ['label' => '垃圾评论', 'count' => (int) $counts['spam']],
];
$commentListQuery = array_filter([
    'status' => $status,
    'search' => $search,
    'page' => $pagination['page'] > 1 ? $pagination['page'] : null,
], static fn (mixed $value): bool => $value !== null && $value !== '');
$returnPath = '/admin/comments' . ($commentListQuery !== [] ? '?' . http_build_query($commentListQuery) : '');
$statusLabels = ['pending' => '待审核', 'approved' => '已通过', 'spam' => '垃圾评论'];
?>
<div class="admin-toolbar">
    <nav class="admin-tabs" aria-label="评论状态筛选">
        <?php foreach ($commentFilters as $filterKey => $filter) : ?>
            <?php $filterUrl = url('/admin/comments') . ($filterKey === '' ? '' : '?' . http_build_query(['status' => $filterKey])); ?>
            <a class="admin-tab<?= $status === $filterKey ? ' is-active' : '' ?>" href="<?= e($filterUrl) ?>"<?= $status === $filterKey ? ' aria-current="page"' : '' ?>>
                <?= e($filter['label']) ?><span><?= (int) $filter['count'] ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
    <div class="admin-toolbar-actions">
        <form class="admin-search-form" method="get" action="<?= e(url('/admin/comments')) ?>" role="search">
            <?php if ($status !== '') :
                ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php
            endif; ?>
            <label class="sr-only" for="admin-comment-search">搜索评论内容、作者或文章</label>
            <input id="admin-comment-search" name="search" type="search" value="<?= e($search) ?>" maxlength="80" placeholder="搜索评论、作者或文章…">
            <button type="submit" aria-label="搜索评论"><?= icon('search') ?></button>
        </form>
    </div>
</div>

<?php if ($comments === []) : ?>
    <section class="admin-card">
        <div class="admin-empty">
            <span><?= icon('comment') ?></span>
            <h3><?= $search !== '' ? '没有匹配的评论' : ($status === 'pending' ? '没有待审核的评论' : '这里还没有评论') ?></h3>
            <p><?= $search !== '' ? '换一个关键词，或清空搜索条件再试试。' : ($status === 'pending' ? '所有读者的留言都已经处理完了。' : '等读者留下第一条留言，它会出现在这里等待你的回应。') ?></p>
            <?php if ($search !== '') : ?>
                <?php $clearSearchQuery = $status !== '' ? ['status' => $status] : []; ?>
                <a class="admin-button admin-button-ghost" href="<?= e(url('/admin/comments') . ($clearSearchQuery !== [] ? '?' . http_build_query($clearSearchQuery) : '')) ?>">清空搜索</a>
            <?php elseif ($status !== '') : ?>
                <a class="admin-button admin-button-ghost" href="<?= e(url('/admin/comments')) ?>">查看全部评论</a>
            <?php endif; ?>
        </div>
    </section>
<?php else : ?>
    <div class="admin-comment-list">
        <?php foreach ($comments as $comment) : ?>
            <?php $commentStatus = (string) $comment['status']; ?>
            <article class="admin-card admin-comment-card admin-comment-<?= e($commentStatus) ?>" aria-labelledby="admin-comment-<?= (int) $comment['id'] ?>-author">
                <header class="admin-comment-head">
                    <?= avatar_html(
                        (string) $comment['author_email'],
                        (string) $comment['author_name'],
                        'admin-avatar admin-avatar-soft',
                        36,
                        80
                    ) ?>
                    <div class="admin-comment-author">
                        <strong id="admin-comment-<?= (int) $comment['id'] ?>-author"><?= e((string) $comment['author_name']) ?></strong>
                        <?php if ((string) $comment['author_email'] !== '') : ?>
                            <span><?= e((string) $comment['author_email']) ?></span>
                        <?php endif; ?>
                        <?php if ((string) $comment['author_url'] !== '') : ?>
                            <a href="<?= e((string) $comment['author_url']) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= e((string) parse_url((string) $comment['author_url'], PHP_URL_HOST)) ?></a>
                        <?php endif; ?>
                    </div>
                    <span class="admin-status admin-status-comment-<?= e($commentStatus) ?>"><?= e($statusLabels[$commentStatus] ?? $commentStatus) ?></span>
                </header>
                <p class="admin-comment-context">
                    评论于
                    <a href="<?= e(post_url(['id' => (int) $comment['post_id'], 'slug' => (string) $comment['post_slug']], $commentStatus === 'approved' ? '#comment-' . (int) $comment['id'] : '')) ?>" target="_blank" rel="noopener"><?= e((string) $comment['post_title']) ?></a>
                    <span aria-hidden="true">·</span>
                    <time datetime="<?= e(date('c', strtotime((string) $comment['created_at']) ?: time())) ?>"><?= e(format_date((string) $comment['created_at'], 'Y-m-d H:i')) ?></time>
                </p>
                <div class="admin-comment-body"><?= nl2br(e((string) $comment['content']), false) ?></div>
                <footer class="admin-comment-actions">
                    <span class="admin-comment-id">#<?= (int) $comment['id'] ?></span>
                    <div class="admin-comment-buttons">
                        <?php if ($commentStatus !== 'approved') : ?>
                            <form method="post" action="<?= e(url('/admin/comments/' . (int) $comment['id'] . '/status')) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="_return" value="<?= e($returnPath) ?>">
                                <input type="hidden" name="status" value="approved">
                                <button class="admin-button admin-button-small admin-button-primary" type="submit"><?= icon('check') ?>通过</button>
                            </form>
                        <?php endif; ?>
                        <?php if ($commentStatus !== 'spam') : ?>
                            <form method="post" action="<?= e(url('/admin/comments/' . (int) $comment['id'] . '/status')) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="_return" value="<?= e($returnPath) ?>">
                                <input type="hidden" name="status" value="spam">
                                <button class="admin-button admin-button-small admin-button-ghost" type="submit">标记为垃圾</button>
                            </form>
                        <?php endif; ?>
                        <?php if ($commentStatus !== 'pending') : ?>
                            <form method="post" action="<?= e(url('/admin/comments/' . (int) $comment['id'] . '/status')) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="_return" value="<?= e($returnPath) ?>">
                                <input type="hidden" name="status" value="pending">
                                <button class="admin-button admin-button-small admin-button-ghost" type="submit">移回待审核</button>
                            </form>
                        <?php endif; ?>
                        <form method="post" action="<?= e(url('/admin/comments/' . (int) $comment['id'] . '/delete')) ?>" data-confirm="确定永久删除 <?= e((string) $comment['author_name']) ?> 的这条评论吗？此操作无法撤销。">
                            <?= csrf_field() ?>
                            <input type="hidden" name="_return" value="<?= e($returnPath) ?>">
                            <button class="admin-button admin-button-small admin-button-danger-ghost" type="submit"><?= icon('trash') ?>删除</button>
                        </form>
                    </div>
                </footer>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($pagination['pages'] > 1) : ?>
    <nav class="admin-pagination" aria-label="评论分页">
        <span>共 <?= (int) $pagination['total'] ?> 条 · 第 <?= (int) $pagination['page'] ?> / <?= (int) $pagination['pages'] ?> 页</span>
        <div>
            <?php if ($pagination['page'] > 1) : ?>
                <a class="admin-button admin-button-ghost admin-button-small" href="<?= e(url('/admin/comments') . '?' . http_build_query(array_filter(['status' => $status, 'search' => $search, 'page' => $pagination['page'] - 1], static fn (mixed $value): bool => $value !== null && $value !== ''))) ?>"><?= icon('arrow-left') ?>上一页</a>
            <?php endif; ?>
            <?php if ($pagination['page'] < $pagination['pages']) : ?>
                <a class="admin-button admin-button-ghost admin-button-small" href="<?= e(url('/admin/comments') . '?' . http_build_query(array_filter(['status' => $status, 'search' => $search, 'page' => $pagination['page'] + 1], static fn (mixed $value): bool => $value !== null && $value !== ''))) ?>">下一页<?= icon('arrow-right') ?></a>
            <?php endif; ?>
        </div>
    </nav>
<?php endif; ?>
