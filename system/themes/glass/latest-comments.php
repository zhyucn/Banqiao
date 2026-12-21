<?php

/**
 * 前台“最新留言”选项卡：显示最新审核通过的留言。
 *
 * @var list<array<string, mixed>> $latestComments
 */

declare(strict_types=1);

$latestCommentsList = isset($latestComments) && is_array($latestComments) ? $latestComments : [];
?>
<section class="sidebar-card glass-panel latest-comments-card" aria-labelledby="sidebar-latest-comments-title">
    <div class="latest-comments-tabbar">
        <h2 class="latest-comments-tab" id="sidebar-latest-comments-title">
            <?= icon('comment') ?><span>最新留言</span>
        </h2>
        <span class="sidebar-count"><?= count($latestCommentsList) ?></span>
    </div>
    <?php if ($latestCommentsList === []) : ?>
        <p class="sidebar-empty">还没有留言，等你来说第一句话。</p>
    <?php else : ?>
        <ol class="latest-comment-list">
            <?php foreach ($latestCommentsList as $latestComment) : ?>
                <?php
                $latestCommentTimestamp = strtotime((string) $latestComment['created_at']);
                $latestCommentIso = date('c', $latestCommentTimestamp !== false ? $latestCommentTimestamp : time());
                $latestCommentUrl = post_url(
                    ['id' => (int) $latestComment['post_id'], 'slug' => (string) $latestComment['post_slug']],
                    '#comment-' . (int) $latestComment['id']
                );
                ?>
                <li class="latest-comment-item">
                    <?= avatar_html(
                        (string) $latestComment['author_email'],
                        (string) $latestComment['author_name'],
                        'latest-comment-avatar',
                        36,
                        80
                    ) ?>
                    <div class="latest-comment-main">
                        <p class="latest-comment-meta">
                            <strong><?= e((string) $latestComment['author_name']) ?></strong>
                            <time datetime="<?= e($latestCommentIso) ?>" title="<?= e((string) $latestComment['created_at']) ?>"><?= e(time_ago((string) $latestComment['created_at'])) ?></time>
                        </p>
                        <a class="latest-comment-body" href="<?= e($latestCommentUrl) ?>" title="查看留言：<?= e((string) $latestComment['post_title']) ?>"><?= e(make_excerpt((string) $latestComment['content'], 48)) ?></a>
                    </div>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php endif; ?>
</section>
