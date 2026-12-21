<?php

/**
 * 搜索框：由 search.php 控制顶部搜索区域。
 */

declare(strict_types=1);

$searchValue = isset($searchKeyword) && is_string($searchKeyword) ? $searchKeyword : query_str('q');
?>
<form class="site-search" action="<?= e(url('/search')) ?>" method="get" role="search">
    <label class="sr-only" for="site-search-input">搜索文章</label>
    <span class="search-icon" aria-hidden="true"><?= icon('search') ?></span>
    <input
        id="site-search-input"
        name="q"
        type="search"
        value="<?= e($searchValue) ?>"
        placeholder="搜索文章…"
        maxlength="80"
        autocomplete="off"
        enterkeyhint="search"
    >
    <button type="submit" aria-label="提交搜索" title="提交搜索">
        <span class="search-submit-label">搜索</span>
        <?= icon('arrow-right') ?>
    </button>
</form>
