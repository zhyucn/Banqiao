<?php

/**
 * 文章样式：$detail 为 true 时渲染文章详情，否则渲染列表卡片。
 *
 * @var array<string, mixed> $post
 * @var bool $detail
 * @var list<array<string, mixed>> $tags
 */

declare(strict_types=1);

use Banqiao\System\HtmlSanitizer;
use Banqiao\System\TermRepository;

$detail = $detail ?? false;
$colorfulTags = $colorfulTags ?? (setting('tag_style', 'colorful') !== 'default');
$cardTags = $tags ?? ($detail ? [] : TermRepository::tagsForPost((int) $post['id']));
$postUrl = post_url($post);
$postTimestamp = strtotime((string) $post['published_at']);
$postIso = date('c', $postTimestamp !== false ? $postTimestamp : time());
$plainForReading = HtmlSanitizer::plainText((string) $post['content']);
$readMinutes = max(1, (int) ceil(mb_strlen($plainForReading) / 300));
$categoryUrl = !empty($post['category_slug'])
    ? url('/category/' . rawurlencode((string) $post['category_slug']))
    : '';
$commentCount = (int) ($post['comment_count'] ?? 0);
$viewCount = (int) ($post['views'] ?? 0);
$pinScope = post_pin_scope($post);
$pinLabel = post_pin_label($post);
$cardExcerpt = make_card_excerpt((string) $post['excerpt']);
$cardImage = '';
if (!$detail && ($bodyClass ?? '') === 'page-home') {
    $cardImage = first_content_image((string) $post['content']);
}
?>
<?php if ($detail) : ?>
    <article class="article-panel glass-panel">
        <header class="article-head">
            <div class="article-meta">
                <?php if ($categoryUrl !== '') : ?>
                    <a class="meta-category" href="<?= e($categoryUrl) ?>"><?= e((string) $post['category_name']) ?></a>
                <?php else : ?>
                    <span class="meta-category">未分类</span>
                <?php endif; ?>
                <?php if ($pinLabel !== '') : ?>
                    <span class="post-pin-badge<?= $pinScope === 'global' ? ' is-global' : '' ?>"><?= e($pinLabel) ?></span>
                <?php endif; ?>
                <span class="meta-separator" aria-hidden="true"></span>
                <time datetime="<?= e($postIso) ?>"><?= e(format_date((string) $post['published_at'])) ?></time>
                <span class="meta-separator" aria-hidden="true"></span>
                <span class="article-meta-stat"><?= icon('eye') ?><?= $viewCount ?> 次阅读</span>
            </div>
            <h1 class="article-title"><?= e((string) $post['title']) ?></h1>
            <?php $bylineAuthor = (string) ($authorName ?? setting('author_name', 'Banqiao 作者')); ?>
            <div class="article-byline">
                <?= avatar_html(
                    (string) ($headerAdminUser['email'] ?? ''),
                    $bylineAuthor,
                    'mini-avatar',
                    28,
                    64
                ) ?>
                <span class="byline-author"><?= e($bylineAuthor) ?></span>
                <span class="byline-dot" aria-hidden="true"></span>
                <span class="byline-stat"><?= icon('comment') ?><?= $commentCount ?> 条评论</span>
            </div>
        </header>

        <div class="article-content prose">
            <?= $post['content'] ?>
        </div>

        <?php if ($cardTags !== []) : ?>
            <footer class="article-footer">
                <span class="article-footer-label"><?= icon('tag') ?>标签</span>
                <div class="article-tags">
                    <?php foreach ($cardTags as $tag) : ?>
                        <a class="tag-pill" href="<?= e(url('/tag/' . rawurlencode((string) $tag['slug']))) ?>"<?= $colorfulTags ? ' style="--tag-hue: ' . tag_color_hue((string) $tag['slug']) . '"' : '' ?>>
                            <span>#</span><?= e((string) $tag['name']) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </footer>
        <?php endif; ?>
    </article>
<?php else : ?>
    <article class="post-card glass-panel<?= $cardImage !== '' ? ' has-thumbnail' : '' ?>">
        <div class="post-card-meta">
            <?php if ($categoryUrl !== '') : ?>
                <a class="meta-category" href="<?= e($categoryUrl) ?>"><?= e((string) $post['category_name']) ?></a>
            <?php else : ?>
                <span class="meta-category">未分类</span>
            <?php endif; ?>
            <?php if ($pinLabel !== '') : ?>
                <span class="post-pin-badge<?= $pinScope === 'global' ? ' is-global' : '' ?>"><?= e($pinLabel) ?></span>
            <?php endif; ?>
            <time datetime="<?= e($postIso) ?>"><?= e(format_date((string) $post['published_at'], 'Y.m.d')) ?></time>
            <span class="post-reading-time"><?= $readMinutes ?> 分钟阅读</span>
        </div>
        <h2 class="post-card-title"><a href="<?= e($postUrl) ?>"><?= e((string) $post['title']) ?></a></h2>
        <p class="post-card-excerpt"><?= e($cardExcerpt) ?></p>
        <?php if ($cardImage !== '') : ?>
            <a class="post-card-thumbnail" href="<?= e($postUrl) ?>" aria-label="阅读全文：<?= e((string) $post['title']) ?>">
                <img src="<?= e($cardImage) ?>" alt="" loading="lazy" decoding="async">
            </a>
        <?php endif; ?>
        <div class="post-card-footer">
            <div class="post-card-tags">
                <?php foreach (array_slice($cardTags, 0, 3) as $tag) : ?>
                    <a class="tag-pill tag-pill-soft" href="<?= e(url('/tag/' . rawurlencode((string) $tag['slug']))) ?>"<?= $colorfulTags ? ' style="--tag-hue: ' . tag_color_hue((string) $tag['slug']) . '"' : '' ?>>
                        <span>#</span><?= e((string) $tag['name']) ?>
                    </a>
                <?php endforeach; ?>
            </div>
            <a class="read-more" href="<?= e($postUrl) ?>" aria-label="阅读全文：<?= e((string) $post['title']) ?>">
                阅读全文 <?= icon('arrow-right') ?>
            </a>
        </div>
    </article>
<?php endif; ?>
