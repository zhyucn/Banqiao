<?php

/**
 * 友情链接展示与申请。
 *
 * @var list<array<string, mixed>> $links
 * @var array<string, string> $friendLinkOld
 * @var array<string, string> $pageText
 */

declare(strict_types=1);

require __DIR__ . '/header.php';
$friendLinkOld = $friendLinkOld ?? [];
$pageText = $pageText ?? \Banqiao\System\FriendLinkService::pageContent();
$siteAddress = rtrim(absolute_url('/'), '/');
?>
<section class="listing-head glass-panel">
    <div class="listing-head-copy">
        <p class="eyebrow"><?= e($pageText['links_page_eyebrow']) ?></p>
        <h1><?= e($pageText['links_page_title']) ?></h1>
        <p><?= e($pageText['links_page_subtitle']) ?></p>
    </div>
    <div class="listing-head-mark" aria-hidden="true">
        <span><?= icon('link') ?></span>
        <small><?= count($links) ?> 个链接</small>
    </div>
</section>

<section class="friend-links-panel glass-panel" aria-labelledby="friend-links-title">
    <div class="section-heading">
        <div>
            <p class="eyebrow"><?= e($pageText['links_list_eyebrow']) ?></p>
            <h2 id="friend-links-title"><?= e($pageText['links_list_title']) ?></h2>
        </div>
        <span class="heading-count"><?= count($links) ?> 个</span>
    </div>
    <?php if ($links === []) : ?>
        <div class="friend-links-empty">
            <span><?= icon('link') ?></span>
            <p><?= e($pageText['links_empty_text']) ?></p>
        </div>
    <?php else : ?>
        <div class="friend-links-grid">
            <?php foreach ($links as $link) : ?>
                <?php
                $siteHost = (string) (parse_url((string) $link['site_url'], PHP_URL_HOST) ?: $link['site_url']);
                $avatarUrl = (string) $link['avatar_url'];
                $description = (string) ($link['description'] ?? '');
                ?>
                <a class="friend-link-card" href="<?= e((string) $link['site_url']) ?>" target="_blank" rel="noopener noreferrer nofollow ugc">
                    <?php if ($avatarUrl !== '') : ?>
                        <img class="friend-link-avatar" src="<?= e($avatarUrl) ?>" alt="" width="46" height="46" loading="lazy" decoding="async" referrerpolicy="no-referrer">
                    <?php else : ?>
                        <span class="friend-link-avatar friend-link-avatar-placeholder" aria-hidden="true"><?= e(mb_substr((string) $link['site_name'], 0, 1)) ?></span>
                    <?php endif; ?>
                    <span class="friend-link-copy">
                        <strong><?= e((string) $link['site_name']) ?></strong>
                        <small><?= e($siteHost) ?></small>
                        <?php if ($description !== '') : ?>
                            <span class="friend-link-description"><?= e($description) ?></span>
                        <?php endif; ?>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<section class="friend-apply-panel glass-panel" id="apply" aria-labelledby="friend-apply-title">
    <div class="section-heading">
        <div>
            <p class="eyebrow"><?= e($pageText['links_apply_eyebrow']) ?></p>
            <h2 id="friend-apply-title"><?= e($pageText['links_apply_title']) ?></h2>
        </div>
    </div>
    <p class="friend-apply-note"><?= nl2br(str_replace(
        '{site_url}',
        '<a href="' . e($siteAddress) . '" target="_blank" rel="noopener">' . e($siteAddress) . '</a>',
        e($pageText['links_apply_note'])
    )) ?></p>
    <form class="friend-apply-form" method="post" action="<?= e(url('/links/apply')) ?>#apply">
        <?= csrf_field() ?>
        <div class="hp-field" aria-hidden="true">
            <label for="friend-website-confirm">请勿填写此字段</label>
            <input id="friend-website-confirm" name="website_confirm" type="text" tabindex="-1" autocomplete="off">
        </div>
        <div class="friend-fields">
            <div class="field">
                <label for="friend-site-name">网站名称 <span aria-hidden="true">*</span></label>
                <input id="friend-site-name" name="site_name" type="text" value="<?= e((string) ($friendLinkOld['site_name'] ?? '')) ?>" maxlength="80" required placeholder="你的网站名称">
            </div>
            <div class="field">
                <label for="friend-site-url">网站地址 <span aria-hidden="true">*</span></label>
                <input id="friend-site-url" name="site_url" type="url" value="<?= e((string) ($friendLinkOld['site_url'] ?? '')) ?>" maxlength="500" required placeholder="https://example.com/">
            </div>
            <div class="field">
                <label for="friend-description">网站简介 <span class="field-optional">（选填）</span></label>
                <textarea id="friend-description" name="description" rows="2" maxlength="255" placeholder="一句话介绍你的网站"><?= e((string) ($friendLinkOld['description'] ?? '')) ?></textarea>
            </div>
            <div class="field">
                <label for="friend-avatar-url">头像地址 <span class="field-optional">（选填）</span></label>
                <input id="friend-avatar-url" name="avatar_url" type="url" value="<?= e((string) ($friendLinkOld['avatar_url'] ?? '')) ?>" maxlength="500" placeholder="https://example.com/avatar.png">
                <small class="field-hint">公开可访问的头像图片地址；留空时显示网站名首字。</small>
            </div>
            <div class="field">
                <label for="friend-backlink-url">包含本站链接的页面地址 <span aria-hidden="true">*</span></label>
                <input id="friend-backlink-url" name="backlink_url" type="url" value="<?= e((string) ($friendLinkOld['backlink_url'] ?? '')) ?>" maxlength="500" required placeholder="https://example.com/friends">
                <small class="field-hint">自动审核会检查这个页面是否包含指向本站的链接。</small>
            </div>
        </div>
        <div class="friend-apply-foot">
            <button class="button button-primary" type="submit">提交申请</button>
            <small><?= e($pageText['links_apply_foot']) ?></small>
        </div>
    </form>
</section>
<?php require __DIR__ . '/footer.php'; ?>
