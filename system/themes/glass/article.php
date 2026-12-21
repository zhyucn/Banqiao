<?php

/**
 * 文章详情页。
 *
 * @var array<string, mixed> $post
 * @var list<array<string, mixed>> $tags
 * @var list<array<string, mixed>> $comments
 * @var array{previous: array<string, mixed>|null, next: array<string, mixed>|null} $neighbors
 * @var list<array<string, mixed>> $related
 */

declare(strict_types=1);

require __DIR__ . '/header.php';
$detail = true;
require __DIR__ . '/post.php';
$detail = false;
?>

<?php if ($neighbors['previous'] !== null || $neighbors['next'] !== null) : ?>
    <nav class="post-neighbors glass-panel" aria-label="相邻文章">
        <?php if ($neighbors['previous'] !== null) : ?>
            <a class="neighbor-link neighbor-prev" href="<?= e(post_url($neighbors['previous'])) ?>" rel="prev">
                <span class="neighbor-direction"><?= icon('arrow-left') ?> 上一篇</span>
                <strong><?= e((string) $neighbors['previous']['title']) ?></strong>
            </a>
        <?php else : ?>
            <span class="neighbor-link neighbor-placeholder"></span>
        <?php endif; ?>
        <?php if ($neighbors['next'] !== null) : ?>
            <a class="neighbor-link neighbor-next" href="<?= e(post_url($neighbors['next'])) ?>" rel="next">
                <span class="neighbor-direction">下一篇 <?= icon('arrow-right') ?></span>
                <strong><?= e((string) $neighbors['next']['title']) ?></strong>
            </a>
        <?php endif; ?>
    </nav>
<?php endif; ?>

<?php if ($related !== []) : ?>
    <section class="related-panel glass-panel" aria-labelledby="related-title">
        <header class="section-heading">
            <div>
                <p class="eyebrow">Keep reading</p>
                <h2 id="related-title">继续阅读</h2>
            </div>
            <span class="section-mark" aria-hidden="true"><?= icon('spark') ?></span>
        </header>
        <div class="related-grid">
            <?php foreach ($related as $relatedPost) : ?>
                <article class="related-card">
                    <p class="related-meta"><?= e((string) ($relatedPost['category_name'] ?? '未分类')) ?> <span aria-hidden="true">·</span> <?= e(format_date((string) $relatedPost['published_at'], 'Y.m.d')) ?></p>
                    <h3><a href="<?= e(post_url($relatedPost)) ?>"><?= e((string) $relatedPost['title']) ?></a></h3>
                    <p><?= e((string) $relatedPost['excerpt']) ?></p>
                    <a class="read-more" href="<?= e(post_url($relatedPost)) ?>" aria-label="阅读：<?= e((string) $relatedPost['title']) ?>">阅读 <?= icon('arrow-right') ?></a>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/comment.php'; ?>
<?php require __DIR__ . '/footer.php'; ?>
