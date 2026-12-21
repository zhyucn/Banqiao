<?php

/**
 * 站点设置 → 样式：日历与标签样式、Logo、背景、配色与玻璃卡片效果。
 *
 * @var array<string, string> $settings
 * @var list<string> $errors
 * @var list<array{type: string, message: string, placement?: string}> $flashes
 */

declare(strict_types=1);

use Banqiao\System\SidebarCards;

$colorFields = [
    'theme_color_text' => ['主要文字', '标题、正文与作者名称等主要内容文字颜色。'],
    'theme_color_muted' => ['次要文字', '辅助说明、日期与摘要等次要文字颜色。'],
    'theme_color_primary' => ['主色', '按钮、强调与链接使用的主色；浅色背景会自动派生。'],
    'theme_color_primary_dark' => ['主色深色', '链接、标题强调与悬停状态使用的深色。'],
    'theme_color_accent' => ['强调色', '头像、徽章与装饰细节使用的暖色强调色。'],
];
$logoModeOrder = ['logo' => 0, 'title' => 1, 'both' => 2];
$logoMode = $settings['site_logo_mode'] ?? 'both';
if (!isset($logoModeOrder[$logoMode])) {
    $logoMode = 'both';
}
$logoModeIndex = $logoModeOrder[$logoMode];
$tagStyle = ($settings['tag_style'] ?? 'default') === 'colorful' ? 'colorful' : 'default';
$styleTabs = [
    'calendar' => ['label' => '日历与标签样式', 'panel' => 'settings-style'],
    'brand' => ['label' => 'Logo 与背景', 'panel' => 'settings-brand-layout'],
    'appearance' => ['label' => '整体配色与卡片效果', 'panel' => 'settings-appearance-layout'],
];
$sidebarCardOrder = SidebarCards::currentOrder();
$sidebarCardDefinitions = SidebarCards::definitions();
$requestedTab = $_GET['tab'] ?? $_POST['active_tab'] ?? '';
$activeTab = is_string($requestedTab) && isset($styleTabs[$requestedTab]) ? $requestedTab : 'calendar';
?>
<div class="settings-form-full">
    <form class="admin-form settings-form" method="post" action="<?= e(url('/admin/settings/style')) ?>" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <nav class="settings-tabs" data-settings-tabs role="tablist" aria-label="样式设置分类">
            <?php foreach ($styleTabs as $tabKey => $tab) : ?>
                <?php $isActive = $tabKey === $activeTab; ?>
                <a class="settings-tab<?= $isActive ? ' is-active' : '' ?>" id="style-tab-<?= e($tabKey) ?>" href="<?= e(url('/admin/settings/style') . '?tab=' . rawurlencode($tabKey)) ?>" role="tab" aria-controls="<?= e($tab['panel']) ?>" aria-selected="<?= $isActive ? 'true' : 'false' ?>" data-settings-tab="<?= e($tabKey) ?>"><?= e($tab['label']) ?></a>
            <?php endforeach; ?>
        </nav>
        <input type="hidden" name="active_tab" value="<?= e($activeTab) ?>">

        <div class="settings-sections">
            <section class="admin-card" id="settings-style" aria-labelledby="settings-style-title" role="tabpanel" data-tab-panel="calendar"<?= $activeTab === 'calendar' ? '' : ' hidden' ?>>
                <header class="admin-card-head admin-card-head-compact">
                    <div>
                        <p class="admin-eyebrow">Style · Calendar &amp; Tags</p>
                        <h2 id="settings-style-title">日历与标签样式</h2>
                    </div>
                </header>
                <p class="settings-card-desc">选择前台侧栏的日历显示方式，以及侧栏、文章卡片和文章底部标签的配色样式。</p>
                <span class="form-field-label" id="setting-calendar-style-label">日历显示样式</span>
                <div class="calendar-style-picker" role="radiogroup" aria-labelledby="setting-calendar-style-label">
                    <label class="calendar-style-option">
                        <input id="setting-calendar-month" name="calendar_style" type="radio" value="month"<?= $settings['calendar_style'] !== 'heatmap' ? ' checked' : '' ?>>
                        <span class="calendar-style-option-body">
                            <strong>传统月历</strong>
                            <small>按月查看，可切换月份。</small>
                        </span>
                    </label>
                    <label class="calendar-style-option">
                        <input id="setting-calendar-heatmap" name="calendar_style" type="radio" value="heatmap"<?= $settings['calendar_style'] === 'heatmap' ? ' checked' : '' ?>>
                        <span class="calendar-style-option-body">
                            <strong>GitHub 热力图</strong>
                            <small>按年显示每天的发布热力图，可切换年份与滑动查看。</small>
                        </span>
                    </label>
                </div>
                <div class="settings-tag-style">
                    <span class="form-field-label" id="setting-tag-style-label">标签样式</span>
                    <div class="calendar-style-picker" role="radiogroup" aria-labelledby="setting-tag-style-label">
                        <label class="calendar-style-option">
                            <input id="setting-tag-default" name="tag_style" type="radio" value="default"<?= $tagStyle !== 'colorful' ? ' checked' : '' ?>>
                            <span class="calendar-style-option-body">
                                <strong>传统标签</strong>
                                <small>沿用站点主色，保持简洁统一。</small>
                            </span>
                        </label>
                        <label class="calendar-style-option">
                            <input id="setting-tag-colorful" name="tag_style" type="radio" value="colorful"<?= $tagStyle === 'colorful' ? ' checked' : '' ?>>
                            <span class="calendar-style-option-body">
                                <strong>彩色标签</strong>
                                <small>按标签随机生成不同颜色，让侧栏与文章中的标签更有层次。</small>
                            </span>
                        </label>
                    </div>
                </div>
            </section>

            <div class="settings-brand-layout" id="settings-brand-layout" data-tab-panel="brand"<?= $activeTab === 'brand' ? '' : ' hidden' ?>>
            <section class="admin-card" id="settings-logo" aria-labelledby="settings-logo-title">
                <header class="admin-card-head admin-card-head-compact">
                    <div>
                        <p class="admin-eyebrow">Brand</p>
                        <h2 id="settings-logo-title">站点 Logo</h2>
                    </div>
                </header>
                <p class="settings-card-desc">上传站点 Logo，并选择页头展示 Logo、标题或两者。未上传 Logo 时使用默认的 Banqiao 字母标记。</p>
                <div class="appearance-logo-layout">
                    <div class="appearance-preview appearance-preview-logo">
                        <?php if ($settings['site_logo'] !== '') : ?>
                            <img src="<?= e($settings['site_logo']) ?>" alt="当前站点 Logo">
                        <?php else : ?>
                            <span class="appearance-preview-empty"><?= icon('image') ?>尚未上传 Logo</span>
                        <?php endif; ?>
                    </div>
                    <div class="appearance-logo-fields">
                        <div class="form-field">
                            <label for="setting-site-logo-file">上传 Logo</label>
                            <div class="theme-upload-actions">
                                <label class="admin-button admin-button-ghost theme-upload-button">
                                    <?= icon('upload') ?><span>选择 Logo 图片</span>
                                    <input class="sr-only" id="setting-site-logo-file" name="site_logo_file" type="file" accept="image/jpeg,image/png,image/webp,image/gif">
                                </label>
                                <?php if ($settings['site_logo'] !== '') : ?>
                                    <button class="admin-button admin-button-ghost" type="submit" name="remove_site_logo" value="1"><?= icon('trash') ?>移除 Logo</button>
                                <?php endif; ?>
                            </div>
                            <small class="form-help">支持 JPG、PNG、WebP 或 GIF，最大 2 MB；选择文件后点击“保存样式设置”。</small>
                        </div>
                        <div class="form-field">
                            <span class="form-field-label" id="setting-site-logo-mode-label">Logo 展示方式</span>
                            <div class="lever-control" data-lever-control style="--lever-count: 3; --lever-index: <?= $logoModeIndex ?>;" role="radiogroup" aria-labelledby="setting-site-logo-mode-label">
                                <label class="lever-option">
                                    <input id="setting-site-logo-mode-logo" name="site_logo_mode" type="radio" value="logo"<?= $logoMode === 'logo' ? ' checked' : '' ?>>
                                    <span>仅展示 Logo</span>
                                </label>
                                <label class="lever-option">
                                    <input id="setting-site-logo-mode-title" name="site_logo_mode" type="radio" value="title"<?= $logoMode === 'title' ? ' checked' : '' ?>>
                                    <span>仅展示标题</span>
                                </label>
                                <label class="lever-option">
                                    <input id="setting-site-logo-mode-both" name="site_logo_mode" type="radio" value="both"<?= $logoMode === 'both' ? ' checked' : '' ?>>
                                    <span>两者都展示</span>
                                </label>
                            </div>
                            <small class="form-help">仅展示标题时不会显示 Logo 或默认字母标记；仅展示 Logo 但尚未上传图片时，会显示默认的 Banqiao 字母标记。</small>
                        </div>
                    </div>
                </div>
            </section>

            <section class="admin-card" id="settings-background" aria-labelledby="settings-background-title">
                <header class="admin-card-head admin-card-head-compact">
                    <div>
                        <p class="admin-eyebrow">Background</p>
                        <h2 id="settings-background-title">背景</h2>
                    </div>
                </header>
                <div class="form-grid two">
                    <div class="form-field">
                        <label for="setting-theme-bg-color">背景颜色</label>
                        <input id="setting-theme-bg-color" name="theme_bg_color" type="color" value="<?= e($settings['theme_bg_color']) ?>">
                        <small class="form-help">修改页面背景底色，原有的柔和渐变仍会叠加在底色上。</small>
                    </div>
                    <div class="form-field">
                        <label>背景图片</label>
                        <?php if ($settings['theme_bg_image'] !== '') : ?>
                            <div class="appearance-preview appearance-preview-background">
                                <img src="<?= e($settings['theme_bg_image']) ?>" alt="当前背景图片">
                            </div>
                        <?php else : ?>
                            <div class="appearance-preview appearance-preview-background is-empty">
                                <span class="appearance-preview-empty"><?= icon('image') ?>未设置背景图片</span>
                            </div>
                        <?php endif; ?>
                        <div class="theme-upload-actions">
                            <label class="admin-button admin-button-ghost theme-upload-button">
                                <?= icon('upload') ?><span>选择背景图片</span>
                                <input class="sr-only" id="setting-theme-bg-image-file" name="theme_bg_image_file" type="file" accept="image/jpeg,image/png,image/webp,image/gif">
                            </label>
                            <?php if ($settings['theme_bg_image'] !== '') : ?>
                                <button class="admin-button admin-button-ghost" type="submit" name="remove_theme_bg_image" value="1"><?= icon('trash') ?>移除背景图</button>
                            <?php endif; ?>
                        </div>
                        <small class="form-help">支持 JPG、PNG、WebP 或 GIF，最大 2 MB；背景图片会铺满页面并固定显示。</small>
                    </div>
                </div>
            </section>
            </div>

            <div class="settings-appearance-layout" id="settings-appearance-layout" data-tab-panel="appearance"<?= $activeTab === 'appearance' ? '' : ' hidden' ?>>
                <aside class="admin-card appearance-live-preview" aria-label="网站外观实时预览" data-appearance-preview style="--pv-bg: <?= e($settings['theme_bg_color']) ?>; --pv-text: <?= e($settings['theme_color_text']) ?>; --pv-muted: <?= e($settings['theme_color_muted']) ?>; --pv-primary: <?= e($settings['theme_color_primary']) ?>; --pv-primary-dark: <?= e($settings['theme_color_primary_dark']) ?>; --pv-accent: <?= e($settings['theme_color_accent']) ?>; --pv-card-opacity: <?= e($settings['theme_card_opacity']) ?>; --pv-blur: <?= e($settings['theme_glass_blur']) ?>px; --pv-radius: <?= e($settings['theme_card_radius']) ?>px;">
                    <div class="appearance-preview-head">
                        <div>
                            <p class="admin-eyebrow">Live preview</p>
                            <h2>网站预览</h2>
                        </div>
                        <span class="appearance-preview-live">实时</span>
                    </div>
                    <div class="appearance-site-preview" aria-hidden="true">
                        <div class="preview-topbar">
                            <span class="preview-brand">B</span>
                            <span class="preview-nav"><span>首页</span><span>文章</span><span>分类</span></span>
                        </div>
                        <div class="preview-hero">
                            <span class="preview-kicker">Writing · Daily</span>
                            <strong>把博客搭成自己喜欢的样子</strong>
                            <p>记录每一段日常，也收藏那些慢慢想清楚的问题。</p>
                            <span class="preview-button">阅读全文</span>
                        </div>
                        <div class="preview-content-grid">
                            <div class="preview-post-card">
                                <span class="preview-post-date">2026 · 12 · 20</span>
                                <strong>慢下来，读一本没有目的的书</strong>
                                <p>让光从不同的方向照进来，这句话真好看。</p>
                                <span class="preview-link">继续阅读 →</span>
                            </div>
                            <div class="preview-side-stack">
                                <div class="preview-side-card">
                                    <small>作者</small>
                                    <strong>Banqiao</strong>
                                    <span>记录每一段日常</span>
                                </div>
                                <div class="preview-side-card">
                                    <small>最新留言</small>
                                    <span>页面看起来很舒服。</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <p class="form-help">调整右侧配色、透明度、模糊和圆角时，预览会立即更新；保存后前台生效。</p>
                </aside>

                <div class="settings-appearance-controls">
                    <section class="admin-card" id="settings-colors" aria-labelledby="settings-colors-title">
                        <header class="admin-card-head admin-card-head-compact">
                            <div>
                                <p class="admin-eyebrow">Palette</p>
                                <h2 id="settings-colors-title">整体配色</h2>
                            </div>
                        </header>
                        <p class="settings-card-desc">修改网站的主要文字、主色与强调色；浅色背景、边框和悬停颜色会根据这些颜色自动派生。</p>
                        <div class="theme-color-grid">
                            <?php foreach ($colorFields as $colorKey => [$colorLabel, $colorHelp]) : ?>
                                <label class="theme-color-field">
                                    <input id="setting-<?= e(str_replace('_', '-', $colorKey)) ?>" name="<?= e($colorKey) ?>" type="color" value="<?= e($settings[$colorKey]) ?>">
                                    <span>
                                        <strong><?= e($colorLabel) ?></strong>
                                        <small><?= e($colorHelp) ?></small>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </section>

                    <section class="admin-card" id="settings-glass" aria-labelledby="settings-glass-title">
                        <header class="admin-card-head admin-card-head-compact">
                            <div>
                                <p class="admin-eyebrow">Glass</p>
                                <h2 id="settings-glass-title">卡片与玻璃效果</h2>
                            </div>
                        </header>
                        <p class="settings-card-desc">调整所有主要玻璃卡片（页头、作者卡片、文章、侧栏、评论区与页脚）的透明度、磨砂模糊与圆角。</p>
                        <div class="theme-range-stack">
                            <div class="form-field theme-range-field">
                                <div class="theme-range-head">
                                    <label for="setting-theme-card-opacity">卡片透明度</label>
                                    <output id="setting-theme-card-opacity-value" for="setting-theme-card-opacity"><?= e($settings['theme_card_opacity']) ?></output>
                                </div>
                                <input id="setting-theme-card-opacity" name="theme_card_opacity" type="range" min="0.2" max="0.95" step="0.01" value="<?= e($settings['theme_card_opacity']) ?>" data-range-output="setting-theme-card-opacity-value">
                                <small class="form-help">拖动滑块调整；数值越小越透明（0.20–0.95）。</small>
                            </div>
                            <div class="form-field theme-range-field">
                                <div class="theme-range-head">
                                    <label for="setting-theme-glass-blur">磨砂玻璃效果</label>
                                    <output id="setting-theme-glass-blur-value" for="setting-theme-glass-blur"><?= e($settings['theme_glass_blur']) ?>px</output>
                                </div>
                                <input id="setting-theme-glass-blur" name="theme_glass_blur" type="range" min="0" max="60" step="1" value="<?= e($settings['theme_glass_blur']) ?>" data-range-output="setting-theme-glass-blur-value" data-range-unit="px">
                                <small class="form-help">拖动滑块调整模糊（0–60 px）；0 表示关闭，26 为默认。</small>
                            </div>
                            <div class="form-field theme-range-field">
                                <div class="theme-range-head">
                                    <label for="setting-theme-card-radius">卡片圆角大小</label>
                                    <output id="setting-theme-card-radius-value" for="setting-theme-card-radius"><?= e($settings['theme_card_radius']) ?>px</output>
                                </div>
                                <input id="setting-theme-card-radius" name="theme_card_radius" type="range" min="0" max="48" step="1" value="<?= e($settings['theme_card_radius']) ?>" data-range-output="setting-theme-card-radius-value" data-range-unit="px">
                                <small class="form-help">拖动滑块调整圆角（0–48 px）；28 为默认。</small>
                            </div>
                        </div>
                    </section>

                    <section class="admin-card" id="settings-sidebar-cards" aria-labelledby="settings-sidebar-cards-title">
                        <header class="admin-card-head admin-card-head-compact">
                            <div>
                                <p class="admin-eyebrow">Layout · Sidebar</p>
                                <h2 id="settings-sidebar-cards-title">主页卡片排序</h2>
                            </div>
                        </header>
                        <p class="settings-card-desc">拖动卡片即可调整首页及其他前台页面侧栏模块的显示顺序；作者卡片固定在顶部。以后新增的侧栏卡片也会自动出现在这里。</p>
                        <div class="sidebar-card-order" data-sidebar-card-order>
                            <input type="hidden" name="sidebar_card_order" value="<?= e(implode(',', $sidebarCardOrder)) ?>">
                            <ol class="sidebar-card-order-list">
                                <?php foreach ($sidebarCardOrder as $sidebarCardIndex => $sidebarCardKey) : ?>
                                    <li class="sidebar-card-order-item" draggable="true" data-sidebar-card-key="<?= e($sidebarCardKey) ?>">
                                        <span class="sidebar-card-order-handle" aria-hidden="true">⋮⋮</span>
                                        <span class="sidebar-card-order-number" aria-hidden="true"><?= $sidebarCardIndex + 1 ?></span>
                                        <span class="sidebar-card-order-label"><?= e($sidebarCardDefinitions[$sidebarCardKey] ?? $sidebarCardKey) ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ol>
                        </div>
                    </section>
                </div>
            </div>
        </div>

        <div class="settings-submit-row">
            <button class="admin-button admin-button-primary" type="submit"><?= icon('check') ?>保存样式设置</button>
            <button class="admin-button admin-button-ghost" type="submit" name="reset_theme" value="1"><?= icon('refresh') ?>恢复默认样式</button>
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
</div>
