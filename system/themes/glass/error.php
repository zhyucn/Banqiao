<?php

/**
 * 错误页。
 *
 * @var int $status
 * @var string $message
 */

declare(strict_types=1);

require __DIR__ . '/header.php';
?>
<section class="error-panel glass-panel">
    <div class="error-code" aria-hidden="true"><?= (int) $status ?></div>
    <p class="eyebrow">Lost in the quiet</p>
    <h1><?= (int) $status === 404 ? '这一页走丢了' : '暂时无法抵达' ?></h1>
    <p><?= e((string) $message) ?></p>
    <div class="error-actions">
        <a class="button button-primary" href="<?= e(url('/')) ?>"><?= icon('home') ?>回到首页</a>
        <a class="button button-ghost" href="<?= e(url('/archive')) ?>">浏览归档</a>
    </div>
</section>
<?php require __DIR__ . '/footer.php'; ?>

