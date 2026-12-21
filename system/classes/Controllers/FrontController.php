<?php

declare(strict_types=1);

namespace Banqiao\System\Controllers;

use Banqiao\System\CommentRepository;
use Banqiao\System\HtmlSanitizer;
use Banqiao\System\PostRepository;
use Banqiao\System\Sitemap;
use Banqiao\System\TermRepository;
use Banqiao\System\View;

/**
 * 前台页面控制器。
 */
final class FrontController
{
    public function home(int $pageInput = 0): string
    {
        $page = $pageInput > 0 ? $pageInput : query_int('page', 1);
        $perPage = $this->perPage();
        $total = PostRepository::countPublished();
        $pagination = pagination($total, $perPage, $page);
        $posts = PostRepository::paginatePublished($pagination['perPage'], $pagination['offset']);

        return View::render('listing', [
            'posts' => $posts,
            'pagination' => $pagination,
            'basePath' => '',
            'pageQuery' => [],
            'kicker' => 'Journal',
            'heading' => '最近文章',
            'description' => '',
            'latestComments' => CommentRepository::latestApproved(5, true),
            'emptyTitle' => '还没有文章',
            'emptyText' => '第一篇文章正在路上，稍后再来看看吧。',
            'pageTitle' => '',
            'metaDescription' => setting('site_description', ''),
            'canonical' => $pagination['page'] > 1
                ? absolute_url('page/' . $pagination['page'])
                : absolute_url('/'),
            'bodyClass' => 'page-home',
        ]);
    }

    public function showPost(string $slug): string
    {
        $post = PostRepository::findPublishedBySlug($slug);
        if ($post === null) {
            abort(404);
        }

        PostRepository::incrementViews((int) $post['id']);
        $post['content'] = HtmlSanitizer::clean((string) $post['content']);
        $post['views'] = (int) $post['views'] + 1;

        $tags = TermRepository::tagsForPost((int) $post['id']);
        $comments = CommentRepository::approvedForPost((int) $post['id']);
        $neighbors = PostRepository::neighbors($post);
        $related = PostRepository::related(
            (int) $post['id'],
            $post['category_id'] !== null ? (int) $post['category_id'] : null,
            3
        );
        $metaDescription = trim((string) $post['excerpt']);
        if ($metaDescription === '' && setting('seo_auto_description', '1') === '1') {
            $metaDescription = make_excerpt(HtmlSanitizer::plainText((string) $post['content']), 160);
        }

        return View::render('article', [
            'post' => $post,
            'tags' => $tags,
            'comments' => $comments,
            'neighbors' => $neighbors,
            'related' => $related,
            'latestComments' => CommentRepository::latestApproved(5, true),
            'pageTitle' => (string) $post['title'],
            'metaDescription' => $metaDescription,
            'canonical' => post_canonical_url($post),
            'bodyClass' => 'page-article',
        ]);
    }

    public function category(string $slug, ?int $page = null): string
    {
        $category = TermRepository::categoryBySlug($slug);
        if ($category === null) {
            abort(404);
        }
        $page = $page ?? 1;
        $perPage = $this->perPage();
        $total = PostRepository::countPublished((int) $category['id']);
        $pagination = pagination($total, $perPage, $page);
        $posts = PostRepository::paginatePublished(
            $pagination['perPage'],
            $pagination['offset'],
            (int) $category['id']
        );
        $basePath = '/category/' . rawurlencode((string) $category['slug']);
        $description = trim((string) $category['description']);

        return View::render('listing', [
            'posts' => $posts,
            'pagination' => $pagination,
            'basePath' => $basePath,
            'pageQuery' => [],
            'kicker' => '分类',
            'heading' => (string) $category['name'],
            'description' => $description !== '' ? $description : '该分类下的全部文章。',
            'emptyTitle' => '这个分类暂时空着',
            'emptyText' => '还没有文章归入这里，去看看其他内容吧。',
            'pageTitle' => (string) $category['name'],
            'metaDescription' => $description !== '' ? $description : '分类：' . (string) $category['name'],
            'canonical' => $pagination['page'] > 1
                ? absolute_url(ltrim($basePath, '/') . '/page/' . $pagination['page'])
                : absolute_url(ltrim($basePath, '/')),
            'bodyClass' => 'page-category',
        ]);
    }

    public function tag(string $slug, ?int $page = null): string
    {
        $tag = TermRepository::tagBySlug($slug);
        if ($tag === null) {
            abort(404);
        }
        $page = $page ?? 1;
        $perPage = $this->perPage();
        $total = PostRepository::countPublished(null, (int) $tag['id']);
        $pagination = pagination($total, $perPage, $page);
        $posts = PostRepository::paginatePublished(
            $pagination['perPage'],
            $pagination['offset'],
            null,
            (int) $tag['id']
        );
        $basePath = '/tag/' . rawurlencode((string) $tag['slug']);

        return View::render('listing', [
            'posts' => $posts,
            'pagination' => $pagination,
            'basePath' => $basePath,
            'pageQuery' => [],
            'kicker' => '标签',
            'heading' => '#' . (string) $tag['name'],
            'description' => '带有这个标签的全部文章。',
            'emptyTitle' => '这个标签下还没有文章',
            'emptyText' => '换个标签看看，或许会有新的发现。',
            'pageTitle' => '#' . (string) $tag['name'],
            'metaDescription' => '标签 #' . (string) $tag['name'] . ' 下的文章归档。',
            'canonical' => $pagination['page'] > 1
                ? absolute_url(ltrim($basePath, '/') . '/page/' . $pagination['page'])
                : absolute_url(ltrim($basePath, '/')),
            'bodyClass' => 'page-tag',
        ]);
    }

    public function archive(?int $year = null, ?int $month = null, ?int $page = null): string
    {
        $archives = PostRepository::monthlyArchives();
        if ($year === null) {
            return View::render('archives', [
                'archives' => $archives,
                'pageTitle' => '文章归档',
                'metaDescription' => '按月份浏览全部文章。',
                'canonical' => absolute_url('archive'),
                'bodyClass' => 'page-archives',
            ]);
        }
        if ($year < 1900 || $year > 2200 || $month === null || $month < 1 || $month > 12) {
            abort(404);
        }

        $page = $page ?? 1;
        $perPage = $this->perPage();
        $total = PostRepository::countPublished(null, null, $year, $month);
        $pagination = pagination($total, $perPage, $page);
        $posts = PostRepository::paginatePublished(
            $pagination['perPage'],
            $pagination['offset'],
            null,
            null,
            $year,
            $month
        );
        $basePath = sprintf('/archive/%04d_%02d', $year, $month);
        $label = sprintf('%d年%d月', $year, $month);

        return View::render('listing', [
            'posts' => $posts,
            'pagination' => $pagination,
            'basePath' => $basePath,
            'pageQuery' => [],
            'kicker' => '归档',
            'heading' => $label,
            'description' => $label . '发布的全部文章。',
            'emptyTitle' => '这个月没有文章',
            'emptyText' => '换一个月份看看，或回到归档总览。',
            'archives' => $archives,
            'pageTitle' => $label,
            'metaDescription' => $label . '文章归档。',
            'canonical' => $pagination['page'] > 1
                ? absolute_url(ltrim($basePath, '/') . '/page/' . $pagination['page'])
                : absolute_url(ltrim($basePath, '/')),
            'bodyClass' => 'page-archive-month',
        ]);
    }

    public function archiveBySlug(string $archive, ?int $page = null): string
    {
        if (preg_match('~^([0-9]{4})_(0[1-9]|1[0-2])$~', $archive, $matches) !== 1) {
            abort(404);
        }

        return $this->archive((int) $matches[1], (int) $matches[2], $page);
    }

    public function archiveLegacy(int $year, int $month, ?int $page = null): never
    {
        $target = sprintf('/archive/%04d_%02d', $year, $month);
        if ($page !== null && $page > 1) {
            $target .= '/page/' . $page;
        }
        redirect($target, 301);
    }

    public function search(): string
    {
        $keyword = query_str('q');
        if (mb_strlen($keyword) > 80) {
            $keyword = mb_substr($keyword, 0, 80);
        }
        $page = query_int('page', 1);
        $perPage = $this->perPage();
        $total = $keyword === '' ? 0 : PostRepository::countPublished(null, null, null, null, $keyword);
        $pagination = pagination($total, $perPage, $page);
        $posts = $keyword === ''
            ? []
            : PostRepository::paginatePublished(
                $pagination['perPage'],
                $pagination['offset'],
                null,
                null,
                null,
                null,
                $keyword
            );

        $description = $keyword === ''
            ? '输入关键词，搜索标题、摘要与正文。'
            : sprintf('找到 %d 篇与“%s”相关的文章。', $total, $keyword);

        return View::render('listing', [
            'posts' => $posts,
            'pagination' => $pagination,
            'basePath' => '/search',
            'pageQuery' => ['q' => $keyword],
            'kicker' => '搜索',
            'heading' => $keyword === '' ? '寻找一篇文章' : '“' . $keyword . '”',
            'description' => $description,
            'searchKeyword' => $keyword,
            'emptyTitle' => $keyword === '' ? '输入关键词开始搜索' : '没有找到相关文章',
            'emptyText' => $keyword === '' ? '可以搜索标题、摘要或正文中的词语。' : '试试更短的关键词，或从分类、标签中浏览。',
            'pageTitle' => $keyword === '' ? '搜索' : '搜索：' . $keyword,
            'metaDescription' => $description,
            'canonical' => absolute_url('search'),
            'robots' => 'noindex, follow',
            'bodyClass' => 'page-search',
        ]);
    }

    public function feed(): string
    {
        $posts = PostRepository::paginatePublished(20, 0, null, null, null, null, '', false);
        $latestTimestamp = $posts !== [] ? strtotime((string) $posts[0]['published_at']) : time();
        $lastBuild = date(DATE_RSS, $latestTimestamp !== false ? $latestTimestamp : time());

        header('Content-Type: application/rss+xml; charset=UTF-8');
        header('Cache-Control: public, max-age=300');

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" '
            . 'xmlns:content="http://purl.org/rss/1.0/modules/content/" '
            . 'xmlns:dc="http://purl.org/dc/elements/1.1/">' . "\n";
        $xml .= "<channel>\n";
        $xml .= '  <title>' . $this->xml((string) setting('site_title', 'Banqiao')) . "</title>\n";
        $xml .= '  <link>' . $this->xml(absolute_url('/')) . "</link>\n";
        $xml .= '  <description>' . $this->xml((string) setting('site_description', '')) . "</description>\n";
        $xml .= "  <language>zh-CN</language>\n";
        $xml .= '  <lastBuildDate>' . $this->xml($lastBuild) . "</lastBuildDate>\n";
        $xml .= '  <atom:link href="' . $this->xml(absolute_url('feed'))
            . '" rel="self" type="application/rss+xml"/>' . "\n";

        foreach ($posts as $post) {
            $link = post_canonical_url($post);
            $content = HtmlSanitizer::clean((string) $post['content']);
            $content = (string) preg_replace(
                '~(href|src)="/(?!/)~i',
                '$1="' . rtrim(BANQIAO_SITE_URL, '/') . '/',
                $content
            );
            $timestamp = strtotime((string) $post['published_at']);
            $xml .= "  <item>\n";
            $xml .= '    <title>' . $this->xml((string) $post['title']) . "</title>\n";
            $xml .= '    <link>' . $this->xml($link) . "</link>\n";
            $xml .= '    <guid isPermaLink="true">' . $this->xml($link) . "</guid>\n";
            $pubDate = date(DATE_RSS, $timestamp !== false ? $timestamp : time());
            $xml .= '    <pubDate>' . $this->xml($pubDate) . "</pubDate>\n";
            $xml .= '    <dc:creator>' . $this->xml(setting('author_name', 'Banqiao 作者')) . "</dc:creator>\n";
            $xml .= '    <description>' . $this->xml((string) $post['excerpt']) . "</description>\n";
            $encodedContent = str_replace(']]>', ']]]]><![CDATA[>', $content);
            $xml .= '    <content:encoded><![CDATA[' . $encodedContent . "]]></content:encoded>\n";
            $xml .= "  </item>\n";
        }
        $xml .= "</channel>\n</rss>\n";

        return $xml;
    }

    public function sitemap(): string
    {
        if (setting('sitemap_enabled', '0') !== '1') {
            abort(404);
        }
        header('Content-Type: application/xml; charset=UTF-8');
        header('Cache-Control: public, max-age=3600');

        return Sitemap::build();
    }

    private function perPage(): int
    {
        return max(1, min(20, (int) setting('posts_per_page', '6')));
    }

    private function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
