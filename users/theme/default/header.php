<?php
/**
 * 主题公共页眉模板（header.php）。
 *
 * 控制页眉的站点标识与右侧工具区（搜索框、管理、归档、RSS）；不输出 h1，
 * h1 由各页面主体提供，保证每页唯一。
 *
 * @package Banqiao\Theme
 */

declare(strict_types=1);
use Banqiao\View;

if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

$siteTitle = setting('site_title', 'Banqiao');
$siteSubtitle = setting('site_subtitle', '');
$currentTitle = isset($pageTitle) ? trim((string) $pageTitle) : '';
// 文档标题：首页使用“站点标题 - 副标题”，内页使用“页面标题 - 站点标题”。
$docTitle = $currentTitle !== '' ? $currentTitle . ' - ' . $siteTitle : ($siteSubtitle !== '' ? $siteTitle . ' - ' . $siteSubtitle : $siteTitle);
// 页面级 body 类名：纯首页传入 page-home；再叠加后台“样式与功能”中的彩色标签与热力图开关类，供 CSS 精准命中。
$bodyClasses = [];
$bodyClass = isset($bodyClass) ? trim((string) $bodyClass) : '';
if ($bodyClass !== '') {
    $bodyClasses[] = $bodyClass;
}
if (setting('tag_colorful', '0') === '1') {
    $bodyClasses[] = 'tag-colorful';
}
if (setting('heat_style', '0') === '1') {
    $bodyClasses[] = 'heat-style';
}
// 自定义网站背景：后台“更改背景图片”上传成功后追加 has-site-bg 类，并通过 CSS 变量把图片 URL 传给样式表。
$siteBgUrl = site_background_url();
if ($siteBgUrl !== '') {
    $bodyClasses[] = 'has-site-bg';
}
// 作者头像框形状：后台“样式与功能 → 作者头像框”选择正方形时追加 avatar-square 类，由主题 CSS 切换为方形裁切。
if (setting('author_avatar_shape', 'circle') === 'square') {
    $bodyClasses[] = 'avatar-square';
}
// 网站 Logo 与展示方式：logo 模式只显示 Logo（未上传时回退默认字母图标），title 模式只显示站点标题，both 模式同时显示。
$siteLogoUrl = site_logo_url();
$siteLogoDisplay = setting('site_logo_display', 'both');
if (!in_array($siteLogoDisplay, ['logo', 'title', 'both'], true)) {
    $siteLogoDisplay = 'both';
}
$brandShowLogo = $siteLogoDisplay !== 'title';
$brandShowText = $siteLogoDisplay !== 'logo';
// SEO 输出控制：读取后台“SEO优化”页各开关（未保存过的开关使用默认开启值，漂亮链接默认关闭）。
$seoAutoDescription = setting('seo_auto_description', '1') === '1';
$seoAutoKeywords = setting('seo_auto_keywords', '1') === '1';
$seoCanonicalOn = setting('seo_canonical', '1') === '1';
$seoOpenGraphOn = setting('seo_open_graph', '1') === '1';
$seoAllowIndex = setting('seo_allow_index', '1') === '1';
// 描述：开启“自动提取描述”且模板传入页面摘要时优先使用页面摘要（文章/独立页面正文摘要）；否则回退站点副标题，再回退站点标题。
$hasPageDescription = isset($metaDescription) && trim((string) $metaDescription) !== '';
$seoDescriptionSource = ($seoAutoDescription && $hasPageDescription)
    ? (string) $metaDescription
    : ($siteSubtitle !== '' ? $siteSubtitle : $siteTitle);
$metaDesc = excerpt($seoDescriptionSource, 150);
// 关键词：手动填写的 SEO 关键词始终作为基础词；开启“自动提取关键词”时再合并页面传入的关键词（文章标签、分类名、标签名、搜索词）。
$seoKeywordList = [];
$seoManualKeywords = (string) setting('seo_keywords', '');
if (trim($seoManualKeywords) !== '') {
    foreach (preg_split('/[,，]+/u', $seoManualKeywords) ?: [] as $seoKeywordItem) {
        $seoKeywordItem = trim($seoKeywordItem);
        if ($seoKeywordItem !== '') {
            $seoKeywordList[] = $seoKeywordItem;
        }
    }
}
if ($seoAutoKeywords && isset($pageKeywords) && is_array($pageKeywords)) {
    foreach ($pageKeywords as $seoKeywordItem) {
        $seoKeywordItem = trim((string) $seoKeywordItem);
        if ($seoKeywordItem !== '') {
            $seoKeywordList[] = $seoKeywordItem;
        }
    }
}
$metaKeywords = implode(', ', array_unique($seoKeywordList));
// 规范链接：由入口控制器为各路由传入标准地址；404 等未传入时为空，不输出 canonical。
$canonicalUrl = isset($canonicalUrl) ? trim((string) $canonicalUrl) : '';
// Open Graph 类型：文章与独立页面传 article，其余默认 website。
$ogType = (isset($ogType) && trim((string) $ogType) !== '') ? trim((string) $ogType) : 'website';
$bodyClass = implode(' ', $bodyClasses);
// 外观拉杆：读取后台“样式与功能”的透明度、背景透明度、磨砂度、圆角大小设置并输出为 body 内联 CSS 变量；与默认值一致时不输出，样式表内置了同样的默认值。
$bodyStyles = [];
if ($siteBgUrl !== '') {
    $bodyStyles[] = "--site-bg-image: url('" . e($siteBgUrl) . "');";
}
// 网站背景透明度：控制珍珠白遮罩的浓度，数值越大背景图片越清晰、越不发灰；默认 90% 对应 10% 遮罩，与样式表默认值一致。
$siteBgOpacity = max(0, min(100, (int) setting('site_bg_opacity', '90')));
if ($siteBgOpacity !== 90) {
    // 遮罩覆盖系数 = (100 - 背景透明度) / 100，例如 100% 清晰度对应 0 遮罩（完全无蒙层），0% 对应 1（完全被珍珠白覆盖）。
    $bodyStyles[] = '--site-bg-overlay: ' . number_format((100 - $siteBgOpacity) / 100, 2, '.', '') . ';';
}
$siteOpacity = max(30, min(100, (int) setting('site_opacity', '100')));
if ($siteOpacity !== 100) {
    // 透明度：100% 表示玻璃保持当前不透明度，数值越小越透明；换算成 0–1 的 opacity 系数。
    $bodyStyles[] = '--site-opacity: ' . number_format($siteOpacity / 100, 2, '.', '') . ';';
}
$siteBlur = max(0, min(40, (int) setting('site_blur', '20')));
if ($siteBlur !== 20) {
    // 磨砂度：覆盖卡片、按钮与页眉共用的背景模糊半径（单位 px）；默认 20px 已写入样式表 --glass-blur。
    $bodyStyles[] = '--site-blur: ' . $siteBlur . 'px;';
}
$siteRadius = max(0, min(40, (int) setting('site_radius', '16')));
if ($siteRadius !== 16) {
    // 圆角大小：以默认 16px 为基准，按原比例同步换算大/中/小圆角，胶囊圆角保持不变。
    $bodyStyles[] = '--radius-lg: ' . $siteRadius . 'px;';
    $bodyStyles[] = '--radius-md: ' . (int) round($siteRadius * 0.73) . 'px;';
    $bodyStyles[] = '--radius-sm: ' . (int) round($siteRadius * 0.45) . 'px;';
}
$bodyStyle = implode(' ', $bodyStyles);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?php echo e($docTitle); ?></title>
  <meta name="description" content="<?php echo e($metaDesc); ?>">
<?php if ($metaKeywords !== ''): ?>
  <meta name="keywords" content="<?php echo e($metaKeywords); ?>">
<?php endif; ?>
  <meta name="robots" content="<?php echo $seoAllowIndex ? 'index, follow' : 'noindex, nofollow'; ?>">
<?php if ($seoCanonicalOn && $canonicalUrl !== ''): ?>
  <link rel="canonical" href="<?php echo e($canonicalUrl); ?>">
<?php endif; ?>
<?php if ($seoOpenGraphOn): ?>
  <?php // Open Graph 标签：标题、描述、规范地址、类型、站点名、语言，有站点背景图时补充 og:image。 ?>
  <meta property="og:site_name" content="<?php echo e($siteTitle); ?>">
  <meta property="og:locale" content="zh_CN">
  <meta property="og:type" content="<?php echo e($ogType); ?>">
  <meta property="og:title" content="<?php echo e($docTitle); ?>">
  <meta property="og:description" content="<?php echo e($metaDesc); ?>">
  <meta property="og:url" content="<?php echo e($canonicalUrl !== '' ? $canonicalUrl : site_base() . '/'); ?>">
<?php if ($siteBgUrl !== ''): ?>
  <meta property="og:image" content="<?php echo e($siteBgUrl); ?>">
<?php endif; ?>
<?php endif; ?>
  <meta name="theme-color" content="#f4f4f4">
  <link rel="icon" type="image/svg+xml" href="<?php echo e(asset_url('favicon.svg')); ?>">
  <link rel="alternate" type="application/rss+xml" title="<?php echo e($siteTitle); ?> RSS" href="<?php echo e(url('rss')); ?>">
  <link rel="stylesheet" href="<?php echo e(asset_url('style.css')); ?>">
</head>
<body<?php echo $bodyClass !== '' ? ' class="' . e($bodyClass) . '"' : ''; ?><?php echo $bodyStyle !== '' ? ' style="' . e($bodyStyle) . '"' : ''; ?>>
<a class="skip-link" href="#main">跳到正文</a>
<div class="site-shell">
  <header class="site-header glass-panel">
    <a class="brand" href="<?php echo e(url('')); ?>" aria-label="返回首页">
<?php if ($brandShowLogo): ?>
<?php if ($siteLogoUrl !== ''): ?>
      <img class="brand-logo" src="<?php echo e($siteLogoUrl); ?>" alt="<?php echo e($siteTitle); ?> Logo" width="42" height="42" decoding="async">
<?php else: ?>
      <span class="brand-mark" aria-hidden="true">B</span>
<?php endif; ?>
<?php endif; ?>
<?php if ($brandShowText): ?>
      <span class="brand-text">
        <strong class="brand-title"><?php echo e($siteTitle); ?></strong>
        <?php if ($siteSubtitle !== ''): ?>
          <span class="brand-subtitle"><?php echo e($siteSubtitle); ?></span>
        <?php endif; ?>
      </span>
<?php endif; ?>
    </a>
    <?php // 搜索、管理、归档、RSS 统一放在页头最右侧的工具区，由 topbar.php 输出。 ?>
    <?php View::partial('topbar', ['searchQuery' => (string) ($searchQuery ?? '')]); ?>
  </header>