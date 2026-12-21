<?php

/**
 * 分类导航：由 classify.php 控制分类区域。
 */

declare(strict_types=1);

$activeCategorySlug = '';
if (preg_match('~^/category/([a-z0-9-]+)~', banqiao_request_path(), $categoryPathMatch) === 1) {
    $activeCategorySlug = $categoryPathMatch[1];
}
?>
<section class="sidebar-card glass-panel" aria-labelledby="sidebar-categories-title">
    <div class="sidebar-card-head">
        <h2 id="sidebar-categories-title"><?= icon('folder') ?><span>分类</span></h2>
        <span class="sidebar-count"><?= count($headerCategories) ?></span>
    </div>
    <?php if ($headerCategories === []) : ?>
        <p class="sidebar-empty">还没有分类，稍后再来看看。</p>
    <?php else : ?>
        <ul class="category-list">
            <?php foreach ($headerCategories as $category) : ?>
                <?php $isActiveCategory = $activeCategorySlug === (string) $category['slug']; ?>
                <li>
                    <a href="<?= e(url('/category/' . rawurlencode((string) $category['slug']))) ?>"<?= $isActiveCategory ? ' class="is-active" aria-current="page"' : '' ?>>
                        <span class="category-name"><i aria-hidden="true"></i><?= e((string) $category['name']) ?></span>
                        <span class="category-count"><?= (int) $category['post_count'] ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
