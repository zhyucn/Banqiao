<?php

declare(strict_types=1);

namespace Banqiao\System;

/**
 * 生成覆盖首页、文章、分类、标签与归档的标准 XML Sitemap。
 */
final class Sitemap
{
    public static function build(): string
    {
        $pdo = Database::pdo();
        $now = now();
        $entries = [];
        $add = static function (string $loc, ?string $lastmod = null, string $changefreq = '', string $priority = '') use (&$entries): void {
            if ($loc === '') {
                return;
            }
            $entries[$loc] = [
                'loc' => $loc,
                'lastmod' => $lastmod,
                'changefreq' => $changefreq,
                'priority' => $priority,
            ];
        };

        $latestStatement = $pdo->prepare(
            "SELECT MAX(updated_at) FROM posts WHERE status = 'published' AND published_at <= :now"
        );
        $latestStatement->execute(['now' => $now]);
        $latestUpdated = $latestStatement->fetchColumn();
        $add(
            absolute_url('/'),
            is_string($latestUpdated) && $latestUpdated !== '' ? $latestUpdated : null,
            'daily',
            '1.0'
        );

        $postStatement = $pdo->prepare(
            "SELECT id, slug, updated_at, published_at FROM posts
             WHERE status = 'published' AND published_at <= :now
             ORDER BY published_at DESC, id DESC"
        );
        $postStatement->execute(['now' => $now]);
        foreach ($postStatement->fetchAll() as $post) {
            $add(
                post_canonical_url($post),
                (string) ($post['updated_at'] ?: $post['published_at']),
                'monthly',
                '0.8'
            );
        }

        $categoryStatement = $pdo->prepare(
            "SELECT c.slug, MAX(p.updated_at) AS lastmod
             FROM categories c
             INNER JOIN posts p ON p.category_id = c.id AND p.status = 'published' AND p.published_at <= :now
             GROUP BY c.id, c.slug, c.sort_order, c.name
             ORDER BY c.sort_order ASC, c.name ASC"
        );
        $categoryStatement->execute(['now' => $now]);
        foreach ($categoryStatement->fetchAll() as $category) {
            $add(
                absolute_url('/category/' . rawurlencode((string) $category['slug'])),
                (string) ($category['lastmod'] ?? ''),
                'weekly',
                '0.6'
            );
        }

        $tagStatement = $pdo->prepare(
            "SELECT t.slug, MAX(p.updated_at) AS lastmod
             FROM tags t
             INNER JOIN post_tags pt ON pt.tag_id = t.id
             INNER JOIN posts p ON p.id = pt.post_id AND p.status = 'published' AND p.published_at <= :now
             GROUP BY t.id, t.slug, t.name
             ORDER BY t.name ASC"
        );
        $tagStatement->execute(['now' => $now]);
        foreach ($tagStatement->fetchAll() as $tag) {
            $add(
                absolute_url('/tag/' . rawurlencode((string) $tag['slug'])),
                (string) ($tag['lastmod'] ?? ''),
                'weekly',
                '0.5'
            );
        }

        $add(absolute_url('/archive'), null, 'weekly', '0.4');
        foreach (PostRepository::monthlyArchives() as $archive) {
            $add(
                absolute_url(sprintf('/archive/%04d_%02d', $archive['year'], $archive['month'])),
                null,
                'monthly',
                '0.4'
            );
        }
        $add(absolute_url('/links'), null, 'monthly', '0.3');

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($entries as $entry) {
            $xml .= "  <url>\n";
            $xml .= '    <loc>' . self::xml($entry['loc']) . "</loc>\n";
            if ($entry['lastmod'] !== null && $entry['lastmod'] !== '') {
                $timestamp = strtotime($entry['lastmod']);
                if ($timestamp !== false) {
                    $xml .= '    <lastmod>' . date(DATE_ATOM, $timestamp) . "</lastmod>\n";
                }
            }
            if ($entry['changefreq'] !== '') {
                $xml .= '    <changefreq>' . self::xml($entry['changefreq']) . "</changefreq>\n";
            }
            if ($entry['priority'] !== '') {
                $xml .= '    <priority>' . self::xml($entry['priority']) . "</priority>\n";
            }
            $xml .= "  </url>\n";
        }
        $xml .= "</urlset>\n";

        return $xml;
    }

    private static function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
