<?php

/**
 * 页眉与整体页面框架：80px 通栏页头、作者卡片与侧栏。
 */

declare(strict_types=1);

use Banqiao\System\Auth;
use Banqiao\System\Appearance;
use Banqiao\System\PostRepository;
use Banqiao\System\SidebarCards;
use Banqiao\System\TermRepository;
use Banqiao\System\UserRepository;

$siteTitle = setting('site_title', 'Banqiao');
$logoUrl = Appearance::logoUrl();
$logoMode = Appearance::logoMode();
$siteTagline = setting('site_tagline', '记录思考、生活与代码。');
$seoKeywords = trim(setting('seo_keywords', ''));
$seoAutoDescription = setting('seo_auto_description', '1') === '1';
$seoAutoKeywords = setting('seo_auto_keywords', '1') === '1';
$seoCanonical = setting('seo_canonical', '1') === '1';
$seoOpenGraph = setting('seo_open_graph', '1') === '1';
$seoIndex = setting('seo_index', '1') === '1';
$sitemapEnabled = setting('sitemap_enabled', '0') === '1';
$pageTitle = trim((string) ($pageTitle ?? ''));
$isHomeTitle = $pageTitle === '';
if ($isHomeTitle) {
    $pageTitle = $siteTitle;
}
$documentTitle = $isHomeTitle
    ? $siteTitle . ($siteTagline !== '' ? ' - ' . $siteTagline : '')
    : $siteTitle . ' - ' . $pageTitle;
$bodyClass = $bodyClass ?? '';
$metaDescription = trim((string) ($metaDescription ?? ''));
if ($isHomeTitle) {
    $metaDescription = $seoAutoDescription ? setting('site_description', '') : '';
} elseif ($metaDescription === '' && $seoAutoDescription) {
    $metaDescription = setting('site_description', '');
}
$defaultRobots = $seoIndex ? 'index, follow' : 'noindex, nofollow';
$canonical = $canonical ?? absolute_url(ltrim(banqiao_request_path(), '/'));
$headerCategories = TermRepository::categories();
$headerTags = TermRepository::tags();
$headerPublishedCount = PostRepository::publishedCount();
$authorName = setting('author_name', 'Banqiao 作者');
$avatarShape = setting('avatar_shape', 'circle') === 'square' ? 'square' : 'circle';
$showAuthorBio = setting('show_author_bio', '1') === '1';
$headerAdminUser = UserRepository::findAdmin();
$metaKeywords = '';
if ($seoKeywords !== '') {
    $metaKeywords = $seoKeywords;
} elseif ($seoAutoKeywords) {
    if ($bodyClass === 'page-article') {
        $keywordParts = [];
        if (isset($tags) && is_array($tags)) {
            foreach ($tags as $keywordTag) {
                if (isset($keywordTag['name']) && trim((string) $keywordTag['name']) !== '') {
                    $keywordParts[] = trim((string) $keywordTag['name']);
                }
            }
        }
        if ($keywordParts === [] && isset($post['category_name'])) {
            $keywordParts[] = trim((string) $post['category_name']);
        }
        $metaKeywords = implode(', ', $keywordParts);
    } elseif ($isHomeTitle) {
        $metaKeywords = implode(', ', array_slice(array_column($headerCategories, 'name'), 0, 5));
    } elseif ($bodyClass === 'page-category' || $bodyClass === 'page-tag') {
        $metaKeywords = trim($pageTitle, '# ');
    } elseif ($bodyClass === 'page-archives' || $bodyClass === 'page-archive-month') {
        $metaKeywords = '文章归档';
    } elseif ($bodyClass === 'page-search') {
        $metaKeywords = $pageTitle;
    }
}
$metaKeywords = mb_substr(trim($metaKeywords), 0, 200);
$calendarYear = (int) date('Y');
$calendarMonth = (int) date('n');
$calendarInput = query_str('cal');
if (preg_match('/^([0-9]{4})-(0[1-9]|1[0-2])$/', $calendarInput, $calendarMatch) === 1) {
    $calendarYear = (int) $calendarMatch[1];
    $calendarMonth = (int) $calendarMatch[2];
}
if ($calendarYear < 1970 || $calendarYear > 2100) {
    $calendarYear = (int) date('Y');
    $calendarMonth = (int) date('n');
}
$calendarStyle = setting('calendar_style', 'month') === 'heatmap' ? 'heatmap' : 'month';
$colorfulTags = setting('tag_style', 'colorful') !== 'default';
if ($calendarStyle === 'heatmap') {
    $calendarHeatmapCounts = PostRepository::dailyCountsForYear($calendarYear);
} else {
    $calendarCounts = PostRepository::dailyCounts($calendarYear, $calendarMonth);
}
$flashes = take_flashes();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($documentTitle) ?></title>
    <?php if ($metaDescription !== '') : ?>
        <meta name="description" content="<?= e($metaDescription) ?>">
    <?php endif; ?>
    <meta name="robots" content="<?= e($robots ?? $defaultRobots) ?>">
    <?php if ($metaKeywords !== '') : ?>
        <meta name="keywords" content="<?= e($metaKeywords) ?>">
    <?php endif; ?>
    <meta name="theme-color" content="#edf3ef">
    <?php if ($seoCanonical) : ?>
        <link rel="canonical" href="<?= e($canonical) ?>">
    <?php endif; ?>
    <link rel="alternate" type="application/rss+xml" title="<?= e($siteTitle) ?> RSS" href="<?= e(url('/feed')) ?>">
    <?php if ($sitemapEnabled) : ?>
        <link rel="sitemap" type="application/xml" title="Sitemap" href="<?= e(absolute_url('/sitemap.xml')) ?>">
    <?php endif; ?>
    <link rel="icon" type="image/svg+xml" href="<?= e(asset('system/assets/images/favicon.svg')) ?>">
    <link rel="stylesheet" href="<?= e(asset('system/assets/css/theme.css')) ?>">
    <?= Appearance::styleTag() ?>
    <?php if ($seoOpenGraph) : ?>
        <meta property="og:site_name" content="<?= e($siteTitle) ?>">
        <meta property="og:title" content="<?= e($documentTitle) ?>">
        <?php if ($metaDescription !== '') : ?>
            <meta property="og:description" content="<?= e($metaDescription) ?>">
        <?php endif; ?>
        <meta property="og:type" content="<?= $bodyClass === 'page-article' ? 'article' : 'website' ?>">
        <meta property="og:url" content="<?= e($canonical) ?>">
    <?php endif; ?>
</head>
<body class="<?= e(trim($bodyClass . (Appearance::hasBackgroundImage() ? ' has-theme-background' : '') . ($colorfulTags ? ' has-colorful-tags' : ''))) ?>">
<a class="skip-link" href="#main-content">跳到正文</a>
<header class="site-header" aria-label="站点页头">
    <div class="site-header-bar glass-panel">
        <a class="header-brand header-brand--<?= e($logoMode) ?>" href="<?= e(url('/')) ?>" aria-label="<?= e($siteTitle) ?> 首页">
            <?php if ($logoUrl !== '' && $logoMode !== 'title') : ?>
                <img class="site-logo" src="<?= e($logoUrl) ?>" alt="<?= e($siteTitle) ?>">
            <?php elseif ($logoUrl === '' && $logoMode !== 'title') : ?>
                <span class="brand-mark" aria-hidden="true">B</span>
            <?php endif; ?>
            <?php if ($logoMode !== 'logo' || $logoUrl === '') : ?>
                <span class="header-brand-text">
                    <strong><?= e($siteTitle) ?></strong>
                </span>
            <?php endif; ?>
        </a>
        <div class="header-tools">
            <?php require __DIR__ . '/search.php'; ?>
            <nav class="top-actions" aria-label="快捷操作">
                <a class="top-action" href="<?= e(url('/archive')) ?>" aria-label="文章归档" title="文章归档">
                    <?= icon('calendar') ?><span>归档</span>
                </a>
                <?php if (Auth::check()) : ?>
                    <a class="top-action top-action-primary" href="<?= e(url('/admin')) ?>" aria-label="管理后台" title="管理后台">
                        <?= icon('edit') ?><span>管理</span>
                    </a>
                <?php else : ?>
                    <a class="top-action top-action-primary" href="<?= e(url('/login')) ?>" aria-label="管理员登录" title="管理员登录">
                        <?= icon('lock') ?><span>管理</span>
                    </a>
                <?php endif; ?>
                <a class="top-action top-action-rss" href="<?= e(url('/feed')) ?>" aria-label="RSS 订阅" title="RSS 订阅">
                    <?= icon('rss') ?><span>RSS</span>
                </a>
            </nav>
        </div>
    </div>
</header>

<div class="site-shell">
    <aside class="sidebar" aria-label="博客侧栏">
        <section class="author-card glass-panel" aria-labelledby="author-name">
            <div class="author-profile">
                <?= avatar_html(
                    (string) ($headerAdminUser['email'] ?? ''),
                    $authorName,
                    'author-avatar author-avatar--' . $avatarShape,
                    150,
                    300
                ) ?>
                <div class="author-name-row">
                    <p class="author-name" id="author-name"><?= e($authorName) ?></p>
                    <span class="author-status" title="正在认真生活">在线</span>
                </div>
            </div>
            <?php if ($showAuthorBio) : ?>
                <p class="author-bio"><?= e(setting('author_bio', '写代码，也写生活。')) ?></p>
            <?php endif; ?>
            <dl class="author-stats">
                <div>
                    <dt>文章</dt>
                    <dd><?= $headerPublishedCount ?></dd>
                </div>
                <div>
                    <dt>分类</dt>
                    <dd><?= count($headerCategories) ?></dd>
                </div>
                <div>
                    <dt>标签</dt>
                    <dd><?= count($headerTags) ?></dd>
                </div>
            </dl>
            <div class="author-actions">
                <a class="button button-primary button-compact" href="<?= e(url('/')) ?>"><?= icon('home') ?>主页</a>
                <a class="button button-ghost button-compact" href="<?= e(url('/links')) ?>"><?= icon('link') ?>友情链接</a>
            </div>
        </section>

        <?php foreach (SidebarCards::currentOrder() as $sidebarCard) : ?>
            <?php if ($sidebarCard === 'categories') : ?>
                <?php require __DIR__ . '/classify.php'; ?>
            <?php elseif ($sidebarCard === 'tags') : ?>
                <?php require __DIR__ . '/tags.php'; ?>
            <?php elseif ($sidebarCard === 'calendar') : ?>
                <?php if ($calendarStyle === 'heatmap') : ?>
                    <?php require __DIR__ . '/calendar-heatmap.php'; ?>
                <?php else : ?>
                    <?php require __DIR__ . '/calendar.php'; ?>
                <?php endif; ?>
            <?php elseif ($sidebarCard === 'latest_comments') : ?>
                <?php require __DIR__ . '/latest-comments.php'; ?>
            <?php endif; ?>
        <?php endforeach; ?>
    </aside>

    <div class="main-column">
<?php if ($flashes !== []) : ?>
            <div class="flash-stack" role="status" aria-live="polite">
                <?php foreach ($flashes as $flash) : ?>
                    <div class="flash flash-<?= e((string) $flash['type']) ?>">
                        <span class="flash-dot" aria-hidden="true"></span>
                        <p><?= e((string) $flash['message']) ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
<?php endif; ?>

        <main id="main-content" class="page-content" tabindex="-1">
