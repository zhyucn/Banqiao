<?php
/**
 * 搜索框模板（search.php）。
 *
 * 控制搜索框结构：兼容模式隐藏 r=search 字段，漂亮链接模式提交到 /search。
 *
 * @package Banqiao\Theme
 */

declare(strict_types=1);
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

$keyword = (string) ($searchQuery ?? '');
$pretty = setting('pretty_urls', '0') === '1';
$formAction = $pretty ? site_base() . '/search' : site_base() . '/index.php';
?>
<form class="search-form" role="search" method="get" action="<?php echo e($formAction); ?>">
  <?php if (!$pretty): ?>
    <input type="hidden" name="r" value="search">
  <?php endif; ?>
  <label class="sr-only" for="search-input">搜索文章</label>
  <span class="search-icon" aria-hidden="true"></span>
  <input id="search-input" class="search-input" type="search" name="q" value="<?php echo e($keyword); ?>" placeholder="搜索文章标题或正文…" maxlength="60" autocomplete="off">
  <button class="search-submit" type="submit">搜索</button>
</form>