<?php

/**
 * 站点设置：站点信息、基本资料、显示与互动、页脚。
 *
 * @var array<string, string> $settings
 * @var list<string> $errors
 * @var list<array{type: string, message: string, placement?: string}> $flashes
 * @var array<string, mixed> $adminUser
 */

declare(strict_types=1);

$footerPreviewSegments = [];
$footerPreviewDefaults = [
    'footer_left' => '由 Banqiao {version} 驱动',
    'footer_middle' => '用心记录每一段日常',
    'footer_right' => '© {year} 保留所有权利',
];
foreach ($footerPreviewDefaults as $previewKey => $previewDefault) {
    $footerPreviewSegments[$previewKey] = trim(str_replace(
        ['{version}', '{year}'],
        [BANQIAO_VERSION, date('Y')],
        $settings[$previewKey] ?? $previewDefault
    ));
}
$footerPreviewHasContent = implode('', $footerPreviewSegments) !== '';
$avatarShape = $settings['avatar_shape'] === 'square' ? 'square' : 'circle';
$avatarPreviewHtml = avatar_html(
    (string) ($settings['account_email'] ?? $adminUser['email'] ?? ''),
    (string) $settings['author_name'],
    'admin-avatar avatar-shape-avatar',
    64,
    128
);

?>
<form class="admin-form settings-form" method="post" action="<?= e(url('/admin/settings')) ?>">
    <?= csrf_field() ?>

    <div class="settings-sections">
        <div class="settings-basic-grid">
            <section class="admin-card" id="settings-site" aria-labelledby="settings-site-title">
                <header class="admin-card-head admin-card-head-compact">
                    <div>
                        <p class="admin-eyebrow">Site identity</p>
                        <h2 id="settings-site-title">站点信息</h2>
                    </div>
                </header>
                <div class="form-grid two">
                    <div class="form-field">
                        <label for="setting-site-title">站点名称 <span class="required-mark" aria-hidden="true">*</span></label>
                        <input id="setting-site-title" name="site_title" type="text" value="<?= e($settings['site_title']) ?>" maxlength="60" required>
                    </div>
                    <div class="form-field">
                        <label for="setting-site-tagline">站点副标题</label>
                        <input id="setting-site-tagline" name="site_tagline" type="text" value="<?= e($settings['site_tagline']) ?>" maxlength="120">
                        <small class="form-help">仅用于浏览器标签标题，格式为“站点名称 - 副标题”，不在首页显示。</small>
                    </div>
                    <div class="form-field form-field-wide">
                        <label for="setting-site-description">站点描述</label>
                        <textarea id="setting-site-description" name="site_description" rows="3" maxlength="255"><?= e($settings['site_description']) ?></textarea>
                        <small class="form-help">用于首页描述与 RSS 频道说明，建议 50–150 个字符。</small>
                    </div>
                </div>

                <section class="settings-subsection" id="settings-display" aria-labelledby="settings-display-title">
                    <header class="settings-subsection-head">
                        <p class="admin-eyebrow">Display &amp; interaction</p>
                        <h3 id="settings-display-title">显示与互动</h3>
                    </header>
                    <div class="form-grid two">
                        <div class="form-field">
                            <label for="setting-posts-per-page">每页文章数</label>
                            <input id="setting-posts-per-page" name="posts_per_page" type="number" value="<?= e($settings['posts_per_page']) ?>" min="1" max="20" step="1" required>
                            <small class="form-help">首页、分类、标签与归档页共用的分页大小。</small>
                        </div>
                        <div class="form-field">
                            <label id="setting-comment-moderation-label">评论审核</label>
                            <div class="lever-control comment-moderation-control" data-lever-control style="--lever-count: 2; --lever-index: <?= $settings['comment_moderation'] === '0' ? 1 : 0 ?>;" role="radiogroup" aria-labelledby="setting-comment-moderation-label">
                                <label class="lever-option">
                                    <input id="setting-comment-moderation-review" name="comment_moderation" type="radio" value="1"<?= $settings['comment_moderation'] === '1' ? ' checked' : '' ?>>
                                    <span>审核</span>
                                </label>
                                <label class="lever-option">
                                    <input id="setting-comment-moderation-skip" name="comment_moderation" type="radio" value="0"<?= $settings['comment_moderation'] === '0' ? ' checked' : '' ?>>
                                    <span>不审核</span>
                                </label>
                            </div>
                            <small class="form-help">“审核”：访客评论先进入待审核；“不审核”：访客评论直接公开。</small>
                        </div>
                    </div>
                </section>
            </section>

            <section class="admin-card" id="settings-author" aria-labelledby="settings-author-title">
                <header class="admin-card-head admin-card-head-compact">
                    <div>
                        <p class="admin-eyebrow">Basic profile</p>
                        <h2 id="settings-author-title">基本资料</h2>
                    </div>
                </header>
                <div class="form-grid">
                    <div class="form-field">
                        <label for="setting-account-username">用户名</label>
                        <input id="setting-account-username" type="text" value="<?= e((string) ($settings['account_username'] ?? $adminUser['username'] ?? '')) ?>" disabled autocomplete="username">
                        <small class="form-help">用户名用于登录，当前版本不支持在后台修改。</small>
                    </div>
                    <div class="form-field">
                        <label for="setting-author-name">作者名称 <span class="required-mark" aria-hidden="true">*</span></label>
                        <input id="setting-author-name" name="author_name" type="text" value="<?= e($settings['author_name']) ?>" maxlength="40" required>
                    </div>
                    <div class="form-field">
                        <label for="setting-account-email">电子邮箱</label>
                        <input id="setting-account-email" name="account_email" type="email" value="<?= e((string) ($settings['account_email'] ?? $adminUser['email'] ?? '')) ?>" maxlength="190" autocomplete="email">
                        <small class="form-help">可留空；填写后用于后台头像（Gravatar）与账号邮箱，不会公开显示。</small>
                    </div>
                    <div class="form-field">
                        <span class="form-field-label" id="setting-avatar-shape-label">作者头像形状</span>
                        <div class="avatar-shape-picker" role="radiogroup" aria-labelledby="setting-avatar-shape-label">
                            <label class="avatar-shape-option avatar-shape-option-circle">
                                <input type="radio" name="avatar_shape" value="circle"<?= $avatarShape === 'circle' ? ' checked' : '' ?>>
                                <span class="avatar-shape-preview"><?= $avatarPreviewHtml ?></span>
                                <span class="avatar-shape-option-title">圆形头像</span>
                                <span class="avatar-shape-option-button">选择圆形</span>
                            </label>
                            <label class="avatar-shape-option avatar-shape-option-square">
                                <input type="radio" name="avatar_shape" value="square"<?= $avatarShape === 'square' ? ' checked' : '' ?>>
                                <span class="avatar-shape-preview"><?= $avatarPreviewHtml ?></span>
                                <span class="avatar-shape-option-title">方形头像</span>
                                <span class="avatar-shape-option-button">选择方形</span>
                            </label>
                        </div>
                        <small class="form-help">头像从管理员邮箱对应的 Gravatar 自动加载，修改上方电子邮箱即可更换。</small>
                    </div>
                    <div class="form-field">
                        <label for="setting-author-bio">作者简介</label>
                        <textarea id="setting-author-bio" name="author_bio" rows="3" maxlength="300"><?= e($settings['author_bio']) ?></textarea>
                        <small class="form-help">最多 300 个字符；是否显示由下方开关控制。</small>
                    </div>
                    <div class="form-field">
                        <div class="form-check">
                            <input id="setting-show-author-bio" name="show_author_bio" type="checkbox" value="1"<?= $settings['show_author_bio'] === '1' ? ' checked' : '' ?>>
                            <label for="setting-show-author-bio">
                                <strong>在作者卡片中显示作者简介</strong>
                                <small>关闭只隐藏左侧作者卡片中的简介，不会删除已填写的文字。</small>
                            </label>
                        </div>
                    </div>
                </div>
            </section>

            <section class="admin-card" id="settings-footer" aria-labelledby="settings-footer-title">
            <header class="admin-card-head admin-card-head-compact">
                <div>
                    <p class="admin-eyebrow">Footer</p>
                    <h2 id="settings-footer-title">页脚</h2>
                </div>
            </header>
            <p class="settings-card-desc">页脚平均分成左、中、右三栏，每栏文字均可单独编辑并支持换行。<code>{version}</code> 会自动替换为当前版本号，<code>{year}</code> 会自动替换为当前年份。支持超链接：写 <code>[文字](https://example.com)</code> 或安全 HTML <code>&lt;a href="https://example.com"&gt;文字&lt;/a&gt;</code>；三栏都留空时隐藏页脚。</p>
            <div class="footer-segments-fields">
                <div class="form-field">
                    <label for="setting-footer-left">左侧文字</label>
                    <textarea id="setting-footer-left" name="footer_left" rows="3" maxlength="200" placeholder="由 Banqiao {version} 驱动"><?= e($settings['footer_left']) ?></textarea>
                </div>
                <div class="form-field">
                    <label for="setting-footer-middle">中间文字</label>
                    <textarea id="setting-footer-middle" name="footer_middle" rows="3" maxlength="200" placeholder="用心记录每一段日常"><?= e($settings['footer_middle']) ?></textarea>
                </div>
                <div class="form-field">
                    <label for="setting-footer-right">右侧文字</label>
                    <textarea id="setting-footer-right" name="footer_right" rows="3" maxlength="200" placeholder="© {year} 保留所有权利"><?= e($settings['footer_right']) ?></textarea>
                </div>
            </div>
            <div class="settings-footer-preview" id="setting-footer-preview-help">
                <small class="form-help">前台预览</small>
                <?php if ($footerPreviewHasContent) : ?>
                    <div class="settings-footer-preview-bar">
                        <span class="settings-footer-preview-left"><?= footer_html($footerPreviewSegments['footer_left']) ?></span>
                        <span class="settings-footer-preview-middle"><?= footer_html($footerPreviewSegments['footer_middle']) ?></span>
                        <span class="settings-footer-preview-right"><?= footer_html($footerPreviewSegments['footer_right']) ?></span>
                    </div>
                <?php else : ?>
                    <div class="settings-footer-preview-bar is-empty">三栏均留空，前台将隐藏页脚。</div>
                <?php endif; ?>
            </div>
            </section>
        </div>
    </div>

    <div class="settings-submit-row">
        <button class="admin-button admin-button-primary" type="submit"><?= icon('check') ?>保存全部设置</button>
        <?php if ($errors !== []) : ?>
            <ul class="form-actions-error" role="alert">
                <?php foreach ($errors as $error) : ?>
                    <li><?= e($error) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if ($flashes !== []) : ?>
            <div class="form-actions-flashes" role="status" aria-live="polite">
                <?php foreach ($flashes as $flash) : ?>
                    <p class="form-actions-flash form-actions-flash-<?= e((string) $flash['type']) ?>"><?= e((string) $flash['message']) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</form>
