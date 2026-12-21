<?php

/**
 * 功能页友情链接选项卡右侧：后台友情链接审核与检测列表。
 *
 * @var list<array<string, mixed>> $links
 * @var array<string, int> $counts
 * @var list<array{type: string, message: string, placement?: string}> $linkFlashes
 */

declare(strict_types=1);

use Banqiao\System\FriendLinkService;

$statusLabels = ['pending' => '待审核', 'approved' => '已通过', 'rejected' => '已拒绝'];
$linkOrderValue = implode(',', array_column($links, 'id'));
?>
<section class="admin-card admin-links-card" id="friend-links-manage" aria-labelledby="friend-links-manage-title">
    <input type="hidden" name="link_order" value="<?= e($linkOrderValue) ?>">
    <header class="admin-card-head admin-card-head-compact">
        <div>
            <p class="admin-eyebrow">Friend links</p>
            <h2 id="friend-links-manage-title">管理友情链接</h2>
        </div>
        <div class="admin-link-head-actions">
            <button class="admin-button admin-button-ghost" type="submit" formnovalidate formaction="<?= e(url('/admin/settings/features/links/check-all')) ?>" name="from_features" value="1"><?= icon('refresh') ?>立即检测</button>
            <a class="admin-button admin-button-ghost" href="<?= e(url('/links')) ?>" target="_blank" rel="noopener"><?= icon('link') ?>查看前台</a>
        </div>
    </header>
    <?php if (($linkFlashes ?? []) !== []) : ?>
        <div class="form-actions-flashes admin-link-flashes" role="status" aria-live="polite">
            <?php foreach ($linkFlashes as $linkFlash) : ?>
                <p class="form-actions-flash form-actions-flash-<?= e((string) $linkFlash['type']) ?>"><?= e((string) $linkFlash['message']) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <p class="settings-card-desc">这里可以手动通过或拒绝申请，也可以对所有链接重新检测；拖动网站卡片可调整顺序，保存功能设置后生效。自动审核与定期检测在左侧设置。</p>
    <details class="admin-link-add">
        <summary class="admin-button admin-button-ghost"><?= icon('plus') ?>手动添加网站</summary>
        <div class="admin-link-add-body">
            <p class="admin-link-add-note">手动添加的网站会直接显示在前台；回链页面选填，留空时跳过自动检测。</p>
            <div class="form-grid two">
                <div class="form-field">
                    <label for="manual-link-site-name">网站名称</label>
                    <input id="manual-link-site-name" name="manual_site_name" type="text" form="friend-link-add-form" maxlength="80" required autocomplete="off">
                </div>
                <div class="form-field">
                    <label for="manual-link-site-url">网站地址</label>
                    <input id="manual-link-site-url" name="manual_site_url" type="url" form="friend-link-add-form" maxlength="500" required autocomplete="off" placeholder="https://example.com/">
                </div>
                <div class="form-field form-field-wide">
                    <label for="manual-link-description">网站简介（选填）</label>
                    <textarea id="manual-link-description" name="manual_link_description" rows="2" maxlength="255" form="friend-link-add-form"></textarea>
                </div>
                <div class="form-field">
                    <label for="manual-link-avatar-url">头像地址（选填）</label>
                    <input id="manual-link-avatar-url" name="manual_link_avatar_url" type="url" maxlength="500" form="friend-link-add-form" autocomplete="off" placeholder="https://example.com/avatar.png">
                </div>
                <div class="form-field">
                    <label for="manual-link-backlink-url">回链页面（选填）</label>
                    <input id="manual-link-backlink-url" name="manual_link_backlink_url" type="url" maxlength="500" form="friend-link-add-form" autocomplete="off" placeholder="https://example.com/friends">
                </div>
                <div class="form-field form-field-wide admin-link-add-actions">
                    <button class="admin-button admin-button-primary admin-button-small" type="submit" form="friend-link-add-form"><?= icon('plus') ?>添加网站</button>
                    <small class="form-help">添加后立即在前台展示；填写回链页面后可重新检测。</small>
                </div>
            </div>
        </div>
    </details>
    <div class="admin-link-summary">
        <span><strong><?= (int) $counts['pending'] ?></strong> 待审核</span>
        <span><strong><?= (int) $counts['approved'] ?></strong> 已通过</span>
        <span><strong><?= (int) $counts['rejected'] ?></strong> 已拒绝</span>
    </div>
    <?php if ($links === []) : ?>
        <div class="admin-links-empty">
            <strong>还没有友情链接申请</strong>
            <p>访客可以在前台“友情链接”页面提交申请。</p>
        </div>
    <?php else : ?>
        <div class="admin-link-list">
            <?php foreach ($links as $link) : ?>
                <?php
                $status = (string) $link['status'];
                $statusClass = isset($statusLabels[$status]) ? $status : 'pending';
                $lastChecked = $link['last_checked_at'] !== null && $link['last_checked_at'] !== ''
                    ? format_date((string) $link['last_checked_at'], 'Y-m-d H:i')
                    : '尚未检测';
                $avatarUrl = (string) $link['avatar_url'];
                $description = (string) ($link['description'] ?? '');
                $needsAttention = $status === 'approved'
                    && !in_array((string) $link['check_result'], ['ok', 'unchecked'], true);
                ?>
                <article class="admin-link-entry<?= $needsAttention ? ' is-attention' : '' ?>" draggable="true" data-friend-link-id="<?= (int) $link['id'] ?>" title="拖动卡片调整顺序">
                    <span class="admin-link-drag-handle" aria-hidden="true">⋮⋮</span>
                    <?php if ($avatarUrl !== '') : ?>
                        <img class="admin-link-avatar" src="<?= e($avatarUrl) ?>" alt="" width="48" height="48" loading="lazy" referrerpolicy="no-referrer">
                    <?php else : ?>
                        <span class="admin-link-avatar admin-link-avatar-placeholder" aria-hidden="true"><?= e(mb_substr((string) $link['site_name'], 0, 1)) ?></span>
                    <?php endif; ?>
                    <div class="admin-link-body">
                        <h3>
                            <a href="<?= e((string) $link['site_url']) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= e((string) $link['site_name']) ?></a>
                            <span class="admin-link-status is-<?= e($statusClass) ?>"><?= e($statusLabels[$status] ?? '待审核') ?></span>
                        </h3>
                        <p class="admin-link-description"><?= e($description) ?></p>
                        <p class="admin-link-urls">
                            <span>网站：<a href="<?= e((string) $link['site_url']) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= e((string) $link['site_url']) ?></a></span>
                            <?php if ((string) $link['backlink_url'] !== '') : ?>
                                <span>申请页面：<a href="<?= e((string) $link['backlink_url']) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= e((string) $link['backlink_url']) ?></a></span>
                            <?php endif; ?>
                            <?php if ($avatarUrl !== '') : ?>
                                <span>头像：<?= e($avatarUrl) ?></span>
                            <?php endif; ?>
                        </p>
                        <p class="admin-link-check<?= $needsAttention ? ' is-warning' : '' ?>">
                            最近检测：<?= e($lastChecked) ?> · <?= e(FriendLinkService::resultLabel((string) $link['check_result'])) ?>
                            <?php if ((string) $link['check_message'] !== '') : ?>
                                — <?= e((string) $link['check_message']) ?>
                            <?php endif; ?>
                        </p>
                    </div>
                    <div class="admin-link-actions">
                        <?php if ($status !== 'approved') : ?>
                            <button class="admin-button admin-button-primary" type="submit" formnovalidate formaction="<?= e(url('/admin/settings/features/links/' . (int) $link['id'] . '/approve')) ?>"><?= icon('check') ?>通过</button>
                        <?php endif; ?>
                        <?php if ($status !== 'rejected') : ?>
                            <button class="admin-button admin-button-ghost" type="submit" formnovalidate formaction="<?= e(url('/admin/settings/features/links/' . (int) $link['id'] . '/reject')) ?>"><?= icon('close') ?><?= $status === 'approved' ? '下架' : '拒绝' ?></button>
                        <?php endif; ?>
                        <button class="admin-button admin-button-ghost" type="submit" formnovalidate formaction="<?= e(url('/admin/settings/features/links/' . (int) $link['id'] . '/check')) ?>"><?= icon('refresh') ?>重新检测</button>
                        <button class="admin-button admin-button-ghost admin-button-danger-ghost" type="submit" formnovalidate formaction="<?= e(url('/admin/settings/features/links/' . (int) $link['id'] . '/delete')) ?>" data-confirm="确定删除这条友情链接申请吗？"><?= icon('trash') ?>删除</button>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
