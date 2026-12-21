<?php

/**
 * 归档总览页。
 *
 * @var list<array{year: int, month: int, total: int}> $archives
 */

declare(strict_types=1);

require __DIR__ . '/header.php';
$archiveGroups = [];
foreach ($archives as $archive) {
    $archiveGroups[(int) $archive['year']][] = $archive;
}
?>
<section class="listing-head glass-panel">
    <div class="listing-head-copy">
        <p class="eyebrow">Archive</p>
        <h1>文章归档</h1>
        <p>时间会带走很多事，但写下来的文字会留下来。按月份，慢慢翻看。</p>
    </div>
    <div class="listing-head-mark" aria-hidden="true">
        <span><?= icon('calendar') ?></span>
        <small><?= count($archives) ?> 个月</small>
    </div>
</section>

<?php if ($archives === []) : ?>
    <section class="empty-state glass-panel">
        <span class="empty-mark" aria-hidden="true"><?= icon('calendar') ?></span>
        <h2>归档还是空的</h2>
        <p>等第一篇文章发布后，这里就会留下时间的刻度。</p>
        <a class="button button-primary" href="<?= e(url('/')) ?>">回到首页 <?= icon('arrow-right') ?></a>
    </section>
<?php else : ?>
    <section class="archive-panel glass-panel" aria-label="按年份归档">
        <?php foreach ($archiveGroups as $archiveYear => $months) : ?>
            <div class="archive-year">
                <div class="archive-year-head">
                    <h2><?= (int) $archiveYear ?></h2>
                    <span><?= array_sum(array_column($months, 'total')) ?> 篇文章</span>
                </div>
                <ol class="archive-months">
                    <?php foreach ($months as $archive) : ?>
                        <li>
                            <a href="<?= e(url(sprintf('/archive/%04d_%02d', (int) $archive['year'], (int) $archive['month']))) ?>">
                                <span class="archive-month-number"><?= sprintf('%02d', (int) $archive['month']) ?></span>
                                <span class="archive-month-label"><?= (int) $archive['year'] ?>年<?= (int) $archive['month'] ?>月</span>
                                <span class="archive-month-count"><?= (int) $archive['total'] ?> 篇</span>
                                <span class="archive-month-arrow" aria-hidden="true"><?= icon('arrow-right') ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ol>
            </div>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
<?php require __DIR__ . '/footer.php'; ?>
