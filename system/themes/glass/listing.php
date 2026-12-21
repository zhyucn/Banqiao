<?php

/**
 * 文章列表（首页、分类、标签、搜索、月份归档共用）。
 *
 * @var list<array<string, mixed>> $posts
 * @var array{page: int, perPage: int, total: int, pages: int, offset: int} $pagination
 * @var string $basePath
 * @var array<string, string|int> $pageQuery
 * @var string $kicker
 * @var string $heading
 * @var string $description
 * @var string $emptyTitle
 * @var string $emptyText
 */

declare(strict_types=1);

require __DIR__ . '/header.php';
$hasArchives = !empty($archives) && is_array($archives);
$activeArchivePath = isset($basePath) && str_starts_with((string) $basePath, '/archive/') ? (string) $basePath : '';
?>
<?php if (($bodyClass ?? '') !== 'page-home') : ?>
<section class="listing-head glass-panel">
    <div class="listing-head-copy">
        <p class="eyebrow"><?= e((string) ($kicker ?? 'Journal')) ?></p>
        <h1><?= e((string) $heading) ?></h1>
        <?php if ((string) ($description ?? '') !== '') : ?>
            <p><?= e((string) $description) ?></p>
        <?php endif; ?>
    </div>
    <div class="listing-head-mark" aria-hidden="true">
        <span><?= icon('spark') ?></span>
        <small><?= (int) $pagination['total'] ?> 篇</small>
    </div>
    <?php if ($hasArchives && ($kicker ?? '') === '归档') : ?>
        <nav class="archive-chips" aria-label="按月份筛选">
            <?php foreach ($archives as $archive) : ?>
                <?php $archivePath = sprintf('/archive/%04d_%02d', (int) $archive['year'], (int) $archive['month']); ?>
                <a class="archive-chip<?= $archivePath === $activeArchivePath ? ' is-active' : '' ?>" href="<?= e(url($archivePath)) ?>"<?= $archivePath === $activeArchivePath ? ' aria-current="page"' : '' ?>>
                    <?= (int) $archive['year'] ?>.<?= sprintf('%02d', (int) $archive['month']) ?><small><?= (int) $archive['total'] ?></small>
                </a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>
</section>
<?php else : ?>
<h1 class="sr-only"><?= e((string) ($heading ?? '最近文章')) ?></h1>
<?php endif; ?>

<?php if ($posts === []) : ?>
    <section class="empty-state glass-panel">
        <span class="empty-mark" aria-hidden="true"><?= icon('search') ?></span>
        <h2><?= e((string) $emptyTitle) ?></h2>
        <p><?= e((string) $emptyText) ?></p>
        <div class="empty-actions">
            <a class="button button-primary" href="<?= e(url('/')) ?>">回到首页 <?= icon('arrow-right') ?></a>
            <a class="button button-ghost" href="<?= e(url('/archive')) ?>">浏览归档</a>
        </div>
    </section>
<?php else : ?>
    <div class="post-list">
        <?php foreach ($posts as $post) : ?>
            <?php $detail = false;
            require __DIR__ . '/post.php'; ?>
        <?php endforeach; ?>
    </div><?php require __DIR__ . '/pagination.php'; ?>
<?php endif; ?>
<?php require __DIR__ . '/footer.php'; ?>
