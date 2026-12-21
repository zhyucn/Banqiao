<?php

/**
 * 标签云：由 tags.php 控制标签区域。
 */

declare(strict_types=1);

$visibleTags = array_values(array_filter(
    $headerTags,
    static fn (array $tag): bool => (int) $tag['post_count'] > 0
));
$visibleTags = array_slice($visibleTags, 0, 18);
$colorfulTags = $colorfulTags ?? (setting('tag_style', 'colorful') !== 'default');
$activeTagSlug = '';
if (preg_match('~^/tag/([a-z0-9-]+)~', banqiao_request_path(), $tagPathMatch) === 1) {
    $activeTagSlug = $tagPathMatch[1];
}
?>
<section class="sidebar-card glass-panel" aria-labelledby="sidebar-tags-title">
    <div class="sidebar-card-head">
        <h2 id="sidebar-tags-title"><?= icon('tag') ?><span>标签</span></h2>
        <span class="sidebar-count"><?= count($visibleTags) ?></span>
    </div>
    <?php if ($visibleTags === []) : ?>
        <p class="sidebar-empty">文章带上标签后，会在这里出现。</p>
    <?php else : ?>
        <div class="tag-cloud">
            <?php foreach ($visibleTags as $index => $tag) : ?>
                <?php
                $tagSize = min(3, (int) floor(((int) $tag['post_count']) / 2));
                $isActiveTag = $activeTagSlug === (string) $tag['slug'];
                $tagHue = tag_color_hue((string) $tag['slug']);
                ?>
                <a
                    class="tag-chip tag-size-<?= $tagSize ?><?= $isActiveTag ? ' is-active' : '' ?>"
                    href="<?= e(url('/tag/' . rawurlencode((string) $tag['slug']))) ?>"
                    <?= $isActiveTag ? 'aria-current="page"' : '' ?>
                    <?= $colorfulTags ? 'style="--tag-hue: ' . $tagHue . '"' : '' ?>
                >
                    <span>#</span><?= e((string) $tag['name']) ?><small><?= (int) $tag['post_count'] ?></small>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
