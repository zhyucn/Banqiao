<?php

/**
 * 站点设置 → 功能：SEO/Sitemap、Gravatar 头像源、友情链接与评论安全/邮件。
 *
 * @var array<string, string> $settings
 * @var list<string> $errors
 * @var list<array{type: string, message: string, placement?: string}> $flashes
 */

declare(strict_types=1);

use Banqiao\System\FriendLinkRepository;
use Banqiao\System\FriendLinkService;
use Banqiao\System\PseudoStatic;

$flashes = $flashes ?? [];
$settingsFlashes = [];
$linkFlashes = [];
$mailTestFlashes = ['smtp' => [], 'pop3' => [], 'imap' => []];
foreach ($flashes as $flash) {
    $placement = (string) ($flash['placement'] ?? '');
    if ($placement === 'friend-links') {
        $linkFlashes[] = $flash;
    } elseif (preg_match('/^mail-test-(smtp|pop3|imap)$/', $placement, $mailMatch) === 1) {
        $mailTestFlashes[$mailMatch[1]][] = $flash;
    } else {
        $settingsFlashes[] = $flash;
    }
}

$links = FriendLinkRepository::all();
$counts = ['pending' => 0, 'approved' => 0, 'rejected' => 0];
foreach ($links as $link) {
    $linkStatus = (string) $link['status'];
    if (isset($counts[$linkStatus])) {
        $counts[$linkStatus]++;
    }
}
$recheckSchedule = FriendLinkService::normalizeSchedule($settings['links_recheck_schedule'] ?? 'three_days');
$recheckEnabled = ($settings['links_auto_recheck'] ?? '0') === '1';
$recheckIndex = !$recheckEnabled ? 2 : ($recheckSchedule === 'weekly' ? 1 : 0);
$nextRecheck = setting('links_next_recheck_at', '');
$lastRecheck = setting('links_last_recheck_at', '');
$pseudoStaticPattern = (string) ($settings['pseudo_static_post_pattern'] ?? '');
$pseudoStaticRecommendedPattern = PseudoStatic::RECOMMENDED_POST_PATTERN;
$pseudoStaticStyle = (string) ($settings['pseudo_static_style'] ?? 'default');
$pseudoStaticRecommendedSelected = $pseudoStaticPattern === $pseudoStaticRecommendedPattern
    || $pseudoStaticStyle === 'recommended';
$featureTabs = [
    'seo' => ['label' => 'SEO 与伪静态设置', 'panel' => 'features-seo-layout'],
    'avatar' => ['label' => 'Gravatar 头像源', 'panel' => 'settings-gravatar'],
    'links' => ['label' => '友情链接', 'panel' => 'settings-friend-links'],
    'comments' => ['label' => '评论安全与邮件', 'panel' => 'settings-comment-safety'],
    'ai' => ['label' => 'AI 配图', 'panel' => 'settings-ai-image'],
];
$pseudoStaticServer = $settings['pseudo_static_server'] ?? 'apache';
if (!in_array($pseudoStaticServer, ['apache', 'iis', 'nginx', 'lighttpd'], true)) {
    $pseudoStaticServer = 'apache';
}
$apacheRule = trim((string) @file_get_contents(BANQIAO_ROOT . '/.htaccess'));
$pseudoStaticRules = [
    'apache' => [
        'label' => 'Apache + .htaccess',
        'file' => '.htaccess',
        'code' => $apacheRule !== '' ? $apacheRule : "Options -Indexes\nDirectoryIndex index.php\n\n<IfModule mod_rewrite.c>\n    RewriteEngine On\n    RewriteCond %{REQUEST_FILENAME} !-f\n    RewriteCond %{REQUEST_FILENAME} !-d\n    RewriteRule ^ index.php [QSA,L]\n</IfModule>",
    ],
    'iis' => [
        'label' => 'IIS 7 及以上 + URL Rewrite Module',
        'file' => 'web.config',
        'code' => <<<'IIS'
<?xml version="1.0" encoding="UTF-8"?>
<configuration>
  <system.webServer>
    <rewrite>
      <rules>
        <rule name="Banqiao Front Controller" stopProcessing="true">
          <match url=".*" />
          <conditions logicalGrouping="MatchAll">
            <add input="{REQUEST_FILENAME}" matchType="IsFile" negate="true" />
            <add input="{REQUEST_FILENAME}" matchType="IsDirectory" negate="true" />
          </conditions>
          <action type="Rewrite" url="index.php" appendQueryString="true" />
        </rule>
      </rules>
    </rewrite>
  </system.webServer>
</configuration>
IIS,
    ],
    'nginx' => [
        'label' => 'Nginx',
        'file' => 'nginx.conf',
        'code' => <<<'NGINX'
location / {
    try_files $uri $uri/ /index.php?$query_string;
}
NGINX,
    ],
    'lighttpd' => [
        'label' => 'Lighttpd',
        'file' => 'lighttpd.conf',
        'code' => <<<'LIGHTTPD'
url.rewrite-if-not-file = (
    "^/(.*)$" => "/index.php/$1"
)
LIGHTTPD,
    ],
];
foreach (['apache', 'iis', 'nginx'] as $previewServer) {
    $preview = PseudoStatic::previewServerRule($previewServer, $pseudoStaticPattern);
    if ($preview['ok']) {
        $pseudoStaticRules[$previewServer]['code'] = $preview['content'];
        $pseudoStaticRules[$previewServer]['file'] = $preview['file'];
    }
}
$requestedTab = $_GET['tab'] ?? $_POST['active_tab'] ?? '';
$activeTab = is_string($requestedTab) && isset($featureTabs[$requestedTab]) ? $requestedTab : 'seo';
$gravatarSourceMode = (string) ($settings['gravatar_source_mode'] ?? 'custom');
if (!in_array($gravatarSourceMode, ['official', 'cravatar', 'custom'], true)) {
    $gravatarSourceMode = 'custom';
}
?>
<div class="features-settings-page">
    <form class="admin-form settings-form features-settings-form" method="post" action="<?= e(url('/admin/settings/features')) ?>">
        <?= csrf_field() ?>
        <nav class="settings-tabs" data-settings-tabs role="tablist" aria-label="功能设置分类">
            <?php foreach ($featureTabs as $tabKey => $tab) : ?>
                <?php $isActive = $tabKey === $activeTab; ?>
                <a class="settings-tab<?= $isActive ? ' is-active' : '' ?>" id="feature-tab-<?= e($tabKey) ?>" href="<?= e(url('/admin/settings/features') . '?tab=' . rawurlencode($tabKey)) ?>" role="tab" aria-controls="<?= e($tab['panel']) ?>" aria-selected="<?= $isActive ? 'true' : 'false' ?>" data-settings-tab="<?= e($tabKey) ?>"><?= e($tab['label']) ?></a>
            <?php endforeach; ?>
        </nav>
        <input type="hidden" name="active_tab" value="<?= e($activeTab) ?>">

        <div class="settings-sections features-settings-grid">
            <div class="features-seo-layout" id="features-seo-layout" data-tab-panel="seo"<?= $activeTab === 'seo' ? '' : ' hidden' ?>>
            <section class="admin-card feature-card" id="settings-features" aria-labelledby="feature-tab-seo">
                <header class="admin-card-head admin-card-head-compact">
                    <div>
                        <p class="admin-eyebrow">Seo</p>
                        <h2 id="settings-features-title">SEO 设置</h2>
                    </div>
                </header>
                <p class="settings-card-desc">设置关键词与页面 SEO 开关；描述统一从站点描述、摘要或正文自动生成。</p>
                <div class="feature-options">
                    <div class="form-field form-field-wide">
                        <label for="setting-seo-keywords">SEO 关键词</label>
                        <input id="setting-seo-keywords" name="seo_keywords" type="text" value="<?= e($settings['seo_keywords']) ?>" maxlength="200" placeholder="例如：博客, 写作, 技术">
                    </div>
                    <div class="form-field">
                        <div class="form-check feature-check">
                            <input id="setting-seo-auto-description" name="seo_auto_description" type="checkbox" value="1"<?= $settings['seo_auto_description'] === '1' ? ' checked' : '' ?>>
                            <label for="setting-seo-auto-description">
                                <strong>自动提取描述</strong>
                                <small>首页用站点描述，文章页用摘要或正文开头。</small>
                            </label>
                        </div>
                    </div>
                    <div class="form-field">
                        <div class="form-check feature-check">
                            <input id="setting-seo-auto-keywords" name="seo_auto_keywords" type="checkbox" value="1"<?= $settings['seo_auto_keywords'] === '1' ? ' checked' : '' ?>>
                            <label for="setting-seo-auto-keywords">
                                <strong>自动提取关键词</strong>
                                <small>文章页用标签，分类/标签页用自身名称。</small>
                            </label>
                        </div>
                    </div>
                    <div class="form-field">
                        <div class="form-check feature-check">
                            <input id="setting-seo-canonical" name="seo_canonical" type="checkbox" value="1"<?= $settings['seo_canonical'] === '1' ? ' checked' : '' ?>>
                            <label for="setting-seo-canonical">
                                <strong>输出 canonical</strong>
                                <small>输出指向当前页面的 canonical 链接。</small>
                            </label>
                        </div>
                    </div>
                    <div class="form-field">
                        <div class="form-check feature-check">
                            <input id="setting-seo-open-graph" name="seo_open_graph" type="checkbox" value="1"<?= $settings['seo_open_graph'] === '1' ? ' checked' : '' ?>>
                            <label for="setting-seo-open-graph">
                                <strong>输出 Open Graph</strong>
                                <small>输出 og:site_name、og:title 等分享标签。</small>
                            </label>
                        </div>
                    </div>
                    <div class="form-field">
                        <div class="form-check feature-check">
                            <input id="setting-seo-index" name="seo_index" type="checkbox" value="1"<?= $settings['seo_index'] === '1' ? ' checked' : '' ?>>
                            <label for="setting-seo-index">
                                <strong>允许搜索引擎索引</strong>
                                <small>关闭后默认输出 noindex, nofollow。</small>
                            </label>
                        </div>
                    </div>
                    <div class="form-field form-field-wide sitemap-setting">
                        <div class="form-check feature-check">
                            <input id="setting-sitemap-enabled" name="sitemap_enabled" type="checkbox" value="1"<?= $settings['sitemap_enabled'] === '1' ? ' checked' : '' ?>>
                            <label for="setting-sitemap-enabled">
                                <strong>启用 Sitemap</strong>
                                <small>自动生成标准 XML Sitemap，包含首页、已发布文章、分类、标签与归档；开启后在页脚最后显示 Sitemap 链接。</small>
                            </label>
                        </div>
                        <p class="settings-inline-preview">Sitemap 地址：<code>/sitemap.xml</code><?php if ($settings['sitemap_enabled'] === '1') : ?> · <a href="<?= e(url('/sitemap.xml')) ?>" target="_blank" rel="noopener">打开 Sitemap</a><?php endif; ?></p>
                    </div>
                </div>
            </section>

            <section class="admin-card feature-card" id="settings-pseudo-static" aria-labelledby="settings-pseudo-static-title" data-pseudo-settings data-pseudo-recommended="<?= e($pseudoStaticRecommendedPattern) ?>">
                <header class="admin-card-head admin-card-head-compact">
                    <div>
                        <p class="admin-eyebrow">Pseudo static</p>
                        <h2 id="settings-pseudo-static-title">伪静态设置</h2>
                    </div>
                </header>
                <p class="settings-card-desc">可自由设置文章详情的 URL 模板，也可选择内容地址风格；保存后文章、分类、标签和归档链接会按设置生成。</p>
                <p class="settings-card-desc">本程序其他类目已经做好了SEO优化准备，其他如类别，标签，日期无需设置伪静态。</p>
                <span class="form-field-label" id="setting-pseudo-static-style-label">内容地址风格</span>
                <div class="calendar-style-picker pseudo-static-picker" role="radiogroup" aria-labelledby="setting-pseudo-static-style-label">
                    <label class="calendar-style-option">
                        <input id="setting-pseudo-static-default" name="pseudo_static_style" type="radio" value="default"<?= $pseudoStaticRecommendedSelected ? '' : ' checked' ?>>
                        <span class="calendar-style-option-body">
                            <strong>默认地址</strong>
                            <small>/post/post-1、/category/tech</small>
                        </span>
                    </label>
                    <label class="calendar-style-option">
                        <input id="setting-pseudo-static-recommended" name="pseudo_static_style" type="radio" value="recommended"<?= $pseudoStaticRecommendedSelected ? ' checked' : '' ?>>
                        <span class="calendar-style-option-body">
                            <strong>推荐设置</strong>
                            <small>/post/1.html（点击一键填入文章页模板）</small>
                        </span>
                    </label>
                </div>
                <div class="form-field form-field-wide">
                    <label for="setting-pseudo-static-post-pattern">文章页 URL 模板</label>
                    <input id="setting-pseudo-static-post-pattern" name="pseudo_static_post_pattern" type="text" value="<?= e($pseudoStaticPattern) ?>" maxlength="200" autocomplete="off" spellcheck="false" placeholder="{%host%}post/{%id%}.html" data-pseudo-post-pattern>
                    <small class="form-help">可用 <code>{%host%}</code>（站点地址，含结尾斜杠）、<code>{%id%}</code>（文章 ID）、<code>{%slug%}</code>（文章别名）。至少包含 <code>{%id%}</code> 或 <code>{%slug%}</code>。留空时使用上方“内容地址风格”；例如 <code>{%host%}post/{%id%}.html</code> 会生成 <code>/post/1.html</code>。</small>
                </div>
                <div class="pseudo-static-rules" data-pseudo-static-rules>
                    <span class="form-field-label" id="setting-pseudo-static-server-label">服务器伪静态规则</span>
                    <small class="form-help">选择服务器环境后，可复制规则手动配置，也可点击下方按钮自动写入对应规则文件。服务器文件不可写时，会自动读取原文件，在下方复制框生成已插入规则的完整内容；只增加本程序的规则，不删除或修改已有其他规则。</small>
                    <div class="pseudo-static-rule-tabs" role="radiogroup" aria-labelledby="setting-pseudo-static-server-label">
                        <?php foreach ($pseudoStaticRules as $serverKey => $serverRule) : ?>
                            <label class="pseudo-static-rule-tab">
                                <input type="radio" name="pseudo_static_server" value="<?= e($serverKey) ?>"<?= $pseudoStaticServer === $serverKey ? ' checked' : '' ?>>
                                <span><?= e($serverRule['label']) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="pseudo-static-rule-panels">
                        <?php foreach ($pseudoStaticRules as $serverKey => $serverRule) : ?>
                            <div class="pseudo-static-rule-panel" data-pseudo-static-rule="<?= e($serverKey) ?>"<?= $pseudoStaticServer === $serverKey ? '' : ' hidden' ?>>
                                <div class="pseudo-static-rule-panel-head">
                                    <strong><?= e($serverRule['label']) ?></strong>
                                    <span class="pseudo-static-rule-file"><?= e($serverRule['file']) ?></span>
                                    <button class="admin-button admin-button-ghost admin-button-small" type="button" data-copy-pseudo-rule>复制规则</button>
                                </div>
                                <pre><code><?= e($serverRule['code']) ?></code></pre>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="form-actions">
                        <button class="admin-button admin-button-ghost admin-button-small" type="submit" name="write_pseudo_static_rules" value="1">保存并自动添加规则到服务器文件</button>
                    </div>
                    <p class="form-help">按钮会按当前选择的服务器类型，将文章页 URL 模板生成的规则写入对应规则文件（Apache：.htaccess；IIS：web.config；Nginx：storage/nginx-custom-rewrite.conf）。复制框显示的是读取当前服务器文件后、已把规则插入规范位置的完整内容，复制后可自行加入服务器文件并重载。Nginx 需已将 storage/nginx-custom-rewrite.conf include 到 server 配置并重载。</p>
                </div>
            </section>
            </div>

            <section class="admin-card feature-card" id="settings-gravatar" role="tabpanel" aria-labelledby="feature-tab-avatar" data-tab-panel="avatar" data-gravatar-settings<?= $activeTab === 'avatar' ? '' : ' hidden' ?>>
                <header class="admin-card-head admin-card-head-compact">
                    <div>
                        <p class="admin-eyebrow">Avatar</p>
                        <h2 id="settings-gravatar-title">Gravatar 头像源</h2>
                    </div>
                </header>
                <p class="settings-card-desc">可选择 Gravatar 官方源、Cravatar 国内镜像，或自定义多个源；全部源加载失败时显示名称首字。</p>
                <span class="form-field-label" id="setting-gravatar-source-mode-label">头像源线路</span>
                <div class="calendar-style-picker gravatar-source-picker" role="radiogroup" aria-labelledby="setting-gravatar-source-mode-label">
                    <label class="calendar-style-option">
                        <input id="setting-gravatar-source-official" name="gravatar_source_mode" type="radio" value="official"<?= $gravatarSourceMode === 'official' ? ' checked' : '' ?>>
                        <span class="calendar-style-option-body">
                            <strong>Gravatar 官方源</strong>
                            <small>https://www.gravatar.com/avatar/</small>
                        </span>
                    </label>
                    <label class="calendar-style-option">
                        <input id="setting-gravatar-source-cravatar" name="gravatar_source_mode" type="radio" value="cravatar"<?= $gravatarSourceMode === 'cravatar' ? ' checked' : '' ?>>
                        <span class="calendar-style-option-body">
                            <strong>Cravatar 国内镜像</strong>
                            <small>https://cravatar.cn/avatar/</small>
                        </span>
                    </label>
                    <label class="calendar-style-option">
                        <input id="setting-gravatar-source-custom" name="gravatar_source_mode" type="radio" value="custom"<?= $gravatarSourceMode === 'custom' ? ' checked' : '' ?>>
                        <span class="calendar-style-option-body">
                            <strong>自定义多源</strong>
                            <small>自由组合地址，按列表顺序自动回退</small>
                        </span>
                    </label>
                </div>
                <p class="form-help">官方源适用于海外网络；国内访问可选择 Cravatar 镜像。需要容错时可选择“自定义多源”，将官方源和镜像同时加入列表。</p>
                <div class="form-field form-field-wide gravatar-custom-sources" data-gravatar-custom>
                    <label for="setting-gravatar-sources">自定义头像源地址列表</label>
                    <textarea id="setting-gravatar-sources" name="gravatar_sources" rows="3" spellcheck="false" placeholder="https://www.gravatar.com/avatar/"><?= e($settings['gravatar_sources']) ?></textarea>
                    <small class="form-help">仅选择“自定义多源”时生效。每行一个基础地址，不含查询参数；按从上到下顺序回退，留空时恢复官方源。</small>
                </div>
            </section>

            <section class="friend-links-workspace" id="settings-friend-links" role="tabpanel" aria-labelledby="feature-tab-links" data-tab-panel="links"<?= $activeTab === 'links' ? '' : ' hidden' ?>>
            <section class="admin-card feature-card friend-links-settings-card">
                <header class="admin-card-head admin-card-head-compact">
                    <div>
                        <p class="admin-eyebrow">Links</p>
                        <h2 id="settings-friend-links-title">友情链接</h2>
                    </div>
                </header>
                <p class="settings-card-desc">访客在 <a href="<?= e(url('/links')) ?>" target="_blank" rel="noopener">/links</a> 提交申请；自动检测申请页是否包含本站链接。管理列表在同一页右侧。</p>
                <div class="feature-options">
                    <div class="form-field form-field-wide">
                        <div class="form-check feature-check">
                            <input id="setting-links-auto-review" name="links_auto_review" type="checkbox" value="1"<?= $settings['links_auto_review'] === '1' ? ' checked' : '' ?>>
                            <label for="setting-links-auto-review">
                                <strong>申请时自动审核</strong>
                                <small>检测通过即上线，失败则保持待审核。</small>
                            </label>
                        </div>
                    </div>
                    <div class="form-field form-field-wide">
                        <span class="form-field-label" id="links-recheck-schedule-label">定期检测</span>
                        <div class="lever-control" data-lever-control style="--lever-count: 3; --lever-index: <?= $recheckIndex ?>;" role="radiogroup" aria-labelledby="links-recheck-schedule-label">
                            <label class="lever-option">
                                <input id="setting-links-schedule-three-days" name="links_recheck_schedule" type="radio" value="three_days"<?= $recheckEnabled && $recheckSchedule === 'three_days' ? ' checked' : '' ?>>
                                <span>三天一检</span>
                            </label>
                            <label class="lever-option">
                                <input id="setting-links-schedule-weekly" name="links_recheck_schedule" type="radio" value="weekly"<?= $recheckEnabled && $recheckSchedule === 'weekly' ? ' checked' : '' ?>>
                                <span>周二一检</span>
                            </label>
                            <label class="lever-option">
                                <input id="setting-links-schedule-off" name="links_recheck_schedule" type="radio" value="off"<?= !$recheckEnabled ? ' checked' : '' ?>>
                                <span>不检测</span>
                            </label>
                        </div>
                        <small class="form-help">选择“不检测”即关闭定期自动检测；三天一检、周二一检均在站点时区（Asia/Shanghai）02:00 执行，复查发现回链消失仅提示。</small>
                    </div>
                    <?php if ($nextRecheck !== '' || $lastRecheck !== '') : ?>
                        <div class="form-field form-field-wide">
                            <p class="settings-inline-preview">
                                <?php if ($lastRecheck !== '') : ?>
                                    上次检测：<?= e($lastRecheck) ?>
                                <?php endif; ?>
                                <?php if ($nextRecheck !== '') : ?>
                                    <?= $lastRecheck !== '' ? ' · ' : '' ?>下次检测：<?= e($nextRecheck) ?>
                                <?php endif; ?>
                            </p>
                        </div>
                    <?php endif; ?>
                    <details class="admin-link-add admin-link-page-text">
                        <summary class="admin-button admin-button-ghost"><?= icon('edit') ?>编辑友情链接页面文字</summary>
                        <div class="admin-link-add-body">
                            <p class="admin-link-add-note">以下文字显示在前台 <a href="<?= e(url('/links')) ?>" target="_blank" rel="noopener">/links</a> 页面；申请说明中的 {site_url} 会自动替换为本站地址链接。</p>
                            <div class="form-grid two">
                                <div class="form-field">
                                    <label for="setting-links-page-eyebrow">页面小标题</label>
                                    <input id="setting-links-page-eyebrow" name="links_page_eyebrow" type="text" maxlength="40" value="<?= e($settings['links_page_eyebrow']) ?>">
                                </div>
                                <div class="form-field">
                                    <label for="setting-links-page-title">页面标题</label>
                                    <input id="setting-links-page-title" name="links_page_title" type="text" maxlength="80" value="<?= e($settings['links_page_title']) ?>">
                                </div>
                                <div class="form-field form-field-wide">
                                    <label for="setting-links-page-subtitle">页面副标题</label>
                                    <input id="setting-links-page-subtitle" name="links_page_subtitle" type="text" maxlength="200" value="<?= e($settings['links_page_subtitle']) ?>">
                                </div>
                                <div class="form-field">
                                    <label for="setting-links-list-eyebrow">列表小标题</label>
                                    <input id="setting-links-list-eyebrow" name="links_list_eyebrow" type="text" maxlength="40" value="<?= e($settings['links_list_eyebrow']) ?>">
                                </div>
                                <div class="form-field">
                                    <label for="setting-links-list-title">列表标题</label>
                                    <input id="setting-links-list-title" name="links_list_title" type="text" maxlength="80" value="<?= e($settings['links_list_title']) ?>">
                                </div>
                                <div class="form-field">
                                    <label for="setting-links-apply-eyebrow">申请区小标题</label>
                                    <input id="setting-links-apply-eyebrow" name="links_apply_eyebrow" type="text" maxlength="40" value="<?= e($settings['links_apply_eyebrow']) ?>">
                                </div>
                                <div class="form-field">
                                    <label for="setting-links-apply-title">申请区标题</label>
                                    <input id="setting-links-apply-title" name="links_apply_title" type="text" maxlength="80" value="<?= e($settings['links_apply_title']) ?>">
                                </div>
                                <div class="form-field form-field-wide">
                                    <label for="setting-links-apply-note">申请说明</label>
                                    <textarea id="setting-links-apply-note" name="links_apply_note" rows="3" maxlength="800"><?= e($settings['links_apply_note']) ?></textarea>
                                </div>
                                <div class="form-field form-field-wide">
                                    <label for="setting-links-apply-foot">申请区底部说明</label>
                                    <input id="setting-links-apply-foot" name="links_apply_foot" type="text" maxlength="300" value="<?= e($settings['links_apply_foot']) ?>">
                                </div>
                                <div class="form-field form-field-wide">
                                    <label for="setting-links-empty-text">空列表提示</label>
                                    <input id="setting-links-empty-text" name="links_empty_text" type="text" maxlength="200" value="<?= e($settings['links_empty_text']) ?>">
                                </div>
                            </div>
                        </div>
                    </details>
                </div>
            </section>
            <?php require __DIR__ . '/links.php'; ?>
            </section>

            <div class="features-seo-layout comment-mail-layout" id="settings-comment-safety" role="tabpanel" aria-labelledby="feature-tab-comments" data-tab-panel="comments"<?= $activeTab === 'comments' ? '' : ' hidden' ?>>
            <section class="admin-card feature-card" aria-labelledby="settings-comment-safety-title">
                <header class="admin-card-head admin-card-head-compact">
                    <div>
                        <p class="admin-eyebrow">Comments</p>
                        <h2 id="settings-comment-safety-title">评论安全</h2>
                    </div>
                </header>
                <p class="settings-card-desc">绝对屏蔽词命中后直接拒绝发布；灰度屏蔽词按积分累计，超过阈值后进入待审核。关键词与灰度词均支持正则表达式（可直接填写如 <code>http(推广|广告)</code>，也可写 <code>/广告|推广/i</code>）。</p>
                <div class="feature-options">
                    <div class="form-field form-field-wide">
                        <div class="form-check feature-check">
                            <input id="setting-comment-safety-enabled" name="comment_safety_enabled" type="checkbox" value="1"<?= $settings['comment_safety_enabled'] === '1' ? ' checked' : '' ?>>
                            <label for="setting-comment-safety-enabled">
                                <strong>启用评论内容安全检查</strong>
                                <small>拦截绝对屏蔽词、控制字符、零宽字符与双向控制符等异常内容。</small>
                            </label>
                        </div>
                    </div>
                    <div class="form-field form-field-wide">
                        <label for="setting-comment-blocked-keywords">绝对屏蔽关键词（支持正则）</label>
                        <textarea id="setting-comment-blocked-keywords" name="comment_blocked_keywords" rows="3" maxlength="10000" spellcheck="false" placeholder="例如：关键词一|关键词二&#10;http(推广|广告)"><?= e($settings['comment_blocked_keywords']) ?></textarea>
                        <small class="form-help">普通关键词用“|”或换行分隔，不区分大小写。含 () [] {} * + ? ^ $ \ 等正则符号的规则请单独占一行，可直接填写（默认忽略大小写），也可写成 /表达式/flags，例如 http(推广|广告)、/广告|推广/i；可用 i、m、s、x、u 标志。命中任意一条即拒绝发布，最多 10000 个字符。</small>
                    </div>
                    <div class="form-field form-field-wide">
                        <label for="setting-comment-gray-keywords">灰度屏蔽关键词（支持正则）</label>
                        <textarea id="setting-comment-gray-keywords" name="comment_gray_keywords" rows="3" maxlength="10000" spellcheck="false" placeholder="例如：广告|推广:2|刷单&#10;http(推广|广告):3"><?= e($settings['comment_gray_keywords']) ?></textarea>
                        <small class="form-help">普通关键词每个默认 1 分，可在其后用“:分数”改分，如“广告:2”；含正则符号的规则请单独占一行，可直接填写并在后面加“:分数”，也可写“/表达式/flags:分数”，例如 http(推广|广告):3、/(?:广告|推广){2,}/i:2，按命中次数累计。最多 10000 个字符。</small>
                    </div>
                    <div class="form-field">
                        <label for="setting-comment-gray-threshold">灰度审核阈值（分）</label>
                        <input id="setting-comment-gray-threshold" name="comment_gray_threshold" type="number" min="0" max="100" step="1" value="<?= e($settings['comment_gray_threshold']) ?>">
                        <small class="form-help">累计分数超过该值后进入待审核；默认 3 分。正则命中按匹配次数计分。</small>
                    </div>
                </div>
            </section>
            <?php require __DIR__ . '/settings-mail.php'; ?>
            </div>
            <section class="admin-card feature-card settings-ai-card" id="settings-ai-image" role="tabpanel" aria-labelledby="feature-tab-ai" data-tab-panel="ai"<?= $activeTab === 'ai' ? '' : ' hidden' ?>>
                <?php require __DIR__ . '/settings-ai-image.php'; ?>
            </section>
        </div>

        <div class="settings-submit-row">
            <button class="admin-button admin-button-primary" type="submit"><?= icon('check') ?>保存功能设置</button>
            <?php if ($errors !== []) : ?>
                <ul class="form-actions-error" role="alert">
                    <?php foreach ($errors as $error) : ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if ($settingsFlashes !== []) : ?>
                <div class="form-actions-flashes" role="status" aria-live="polite">
                    <?php foreach ($settingsFlashes as $flash) : ?>
                        <p class="form-actions-flash form-actions-flash-<?= e((string) $flash['type']) ?>"><?= e((string) $flash['message']) ?></p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </form>
    <form id="mail-connection-form" method="post" action="<?= e(url('/admin/settings/features/mail/test')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="active_tab" value="comments">
    </form>
    <form id="friend-link-add-form" class="admin-link-add-form" method="post" action="<?= e(url('/admin/settings/features/links/add')) ?>">
        <?= csrf_field() ?>
    </form>
</div>
