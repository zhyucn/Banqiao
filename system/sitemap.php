<?php
/**
 * Banqiao Sitemap 输出（system/sitemap.php）。
 *
 * 由前台入口在路由 r=sitemap（或伪静态 /sitemap.xml）且后台“SEO优化 → 启用 Sitemap”开启时引入。
 * 输出标准 sitemaps.org 0.9 格式 XML：包含首页、已发布文章、独立页面、分类归档与标签归档。
 *
 * @package Banqiao
 */

declare(strict_types=1);

if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

use Banqiao\Blog;

/**
 * XML 文本转义，用于链接地址与日期输出。
 *
 * @param string $text 原始文本
 * @return string 可安全放入 XML 文本节点的内容
 */
function sitemap_escape(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * 将数据库日期时间格式化为 W3C 日期时间（带时区偏移），无法解析时返回空字符串。
 *
 * @param string $datetime 数据库日期时间字符串
 * @return string W3C 日期时间或空字符串
 */
function sitemap_lastmod(string $datetime): string
{
    $datetime = trim($datetime);
    if ($datetime === '') {
        return '';
    }
    $ts = strtotime($datetime);
    return $ts !== false ? date('Y-m-d\TH:i:sP', $ts) : '';
}

// 查询全部已发布内容：文章与独立页面；同时读取分类与标签（标签仅返回有关联文章的项）。
$sitemapPosts = db()->query(
    "SELECT id, slug, type, published_at, created_at, updated_at
     FROM posts
     WHERE status = 'publish' AND type IN ('post', 'page')
     ORDER BY updated_at DESC, id DESC"
)->fetchAll(PDO::FETCH_ASSOC);
$sitemapCategories = Blog::categories();
$sitemapTags = Blog::tags();

// 汇总站点地图条目：每项包含 loc、lastmod、changefreq、priority。
$sitemapEntries = [];
$latestTs = 0;
foreach ($sitemapPosts as $row) {
    $ts = (int) strtotime((string) ($row['updated_at'] ?? $row['published_at'] ?? $row['created_at'] ?? ''));
    if ($ts > $latestTs) {
        $latestTs = $ts;
    }
}
$sitemapEntries[] = [
    'loc' => url(''),
    'lastmod' => $latestTs > 0 ? date('Y-m-d\TH:i:sP', $latestTs) : '',
    'changefreq' => 'daily',
    'priority' => '1.0',
];
foreach ($sitemapPosts as $row) {
    $isPage = (string) $row['type'] === 'page';
    $sitemapEntries[] = [
        'loc' => $isPage ? page_url($row) : post_url($row),
        'lastmod' => sitemap_lastmod((string) ($row['updated_at'] ?? $row['published_at'] ?? $row['created_at'] ?? '')),
        'changefreq' => $isPage ? 'monthly' : 'weekly',
        'priority' => $isPage ? '0.6' : '0.8',
    ];
}
foreach ($sitemapCategories as $category) {
    $sitemapEntries[] = [
        'loc' => url('category/' . (string) $category['slug']),
        'lastmod' => '',
        'changefreq' => 'weekly',
        'priority' => '0.5',
    ];
}
foreach ($sitemapTags as $tag) {
    $sitemapEntries[] = [
        'loc' => url('tag/' . (string) $tag['slug']),
        'lastmod' => '',
        'changefreq' => 'weekly',
        'priority' => '0.4',
    ];
}

header('Content-Type: application/xml; charset=UTF-8');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
<?php foreach ($sitemapEntries as $entry): ?>
  <url>
    <loc><?php echo sitemap_escape((string) $entry['loc']); ?></loc>
<?php if ($entry['lastmod'] !== ''): ?>
    <lastmod><?php echo sitemap_escape((string) $entry['lastmod']); ?></lastmod>
<?php endif; ?>
    <changefreq><?php echo sitemap_escape((string) $entry['changefreq']); ?></changefreq>
    <priority><?php echo sitemap_escape((string) $entry['priority']); ?></priority>
  </url>
<?php endforeach; ?>
</urlset>