<?php

/**
 * 分页导航。
 *
 * @var array{page: int, perPage: int, total: int, pages: int, offset: int} $pagination
 * @var string $basePath
 * @var array<string, string|int> $pageQuery
 */

declare(strict_types=1);

$pageQuery = $pageQuery ?? [];
$currentPage = (int) $pagination['page'];
$totalPages = (int) $pagination['pages'];
$pageItems = [];
$lastAdded = 0;
for ($pageNumber = 1; $pageNumber <= $totalPages; $pageNumber++) {
    if ($pageNumber === 1 || $pageNumber === $totalPages || abs($pageNumber - $currentPage) <= 2) {
        if ($lastAdded > 0 && $pageNumber - $lastAdded > 1) {
            $pageItems[] = 'ellipsis';
        }
        $pageItems[] = $pageNumber;
        $lastAdded = $pageNumber;
    }
}
?>
<?php if ($totalPages > 1) : ?>
    <nav class="pagination" aria-label="分页导航">
        <?php if ($currentPage > 1) : ?>
            <a class="pagination-arrow" href="<?= e(page_url($basePath, $currentPage - 1, $pageQuery)) ?>" rel="prev" aria-label="上一页">
                <?= icon('arrow-left') ?>
            </a>
        <?php else : ?>
            <span class="pagination-arrow is-disabled" aria-hidden="true"><?= icon('arrow-left') ?></span>
        <?php endif; ?>

        <div class="pagination-pages">
            <?php foreach ($pageItems as $item) : ?>
                <?php if ($item === 'ellipsis') : ?>
                    <span class="pagination-ellipsis" aria-hidden="true">…</span>
                <?php elseif ((int) $item === $currentPage) : ?>
                    <span class="pagination-page is-current" aria-current="page"><?= (int) $item ?></span>
                <?php else : ?>
                    <a class="pagination-page" href="<?= e(page_url($basePath, (int) $item, $pageQuery)) ?>" aria-label="第 <?= (int) $item ?> 页"><?= (int) $item ?></a>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>

        <?php if ($currentPage < $totalPages) : ?>
            <a class="pagination-arrow" href="<?= e(page_url($basePath, $currentPage + 1, $pageQuery)) ?>" rel="next" aria-label="下一页">
                <?= icon('arrow-right') ?>
            </a>
        <?php else : ?>
            <span class="pagination-arrow is-disabled" aria-hidden="true"><?= icon('arrow-right') ?></span>
        <?php endif; ?>
    </nav>
<?php endif; ?>

