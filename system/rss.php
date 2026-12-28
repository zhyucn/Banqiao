<?php
/**
 * Banqiao RSS 2.0 输出。
 *
 * 由前台入口在路由 r=rss（或伪静态 /rss.xml）时引入，输出最近 20 篇已发布文章的摘要。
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
 * XML 文本转义，用于标题、链接与摘要输出。
 *
 * @param string $text 原始文本
 * @return string 可安全放入 XML 文本节点的内容
 */
function rss_escape(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
}

$feedResult = Blog::listPosts([], 1, 20);
$feedPosts = $feedResult['posts'];
$channelLink = site_base() . '/';
$lastBuild = date(DATE_RSS);

header('Content-Type: application/rss+xml; charset=UTF-8');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
  <channel>
    <title><?php echo rss_escape(setting('site_title', 'Banqiao')); ?></title>
    <link><?php echo rss_escape($channelLink); ?></link>
    <atom:link href="<?php echo rss_escape(url('rss')); ?>" rel="self" type="application/rss+xml"/>
    <description><?php echo rss_escape(setting('site_subtitle', '')); ?></description>
    <language>zh-CN</language>
    <lastBuildDate><?php echo rss_escape($lastBuild); ?></lastBuildDate>
    <generator>Banqiao</generator>
<?php foreach ($feedPosts as $item): ?>
    <item>
      <title><?php echo rss_escape((string) $item['title']); ?></title>
      <link><?php echo rss_escape(post_url($item)); ?></link>
      <guid isPermaLink="true"><?php echo rss_escape(post_url($item)); ?></guid>
      <pubDate><?php echo rss_escape((string) date(DATE_RSS, (int) strtotime((string) ($item['published_at'] ?? $item['created_at'])))); ?></pubDate>
      <description><?php echo rss_escape($item['excerpt'] !== '' ? (string) $item['excerpt'] : excerpt((string) $item['content_html'], 180)); ?></description>
    </item>
<?php endforeach; ?>
  </channel>
</rss>