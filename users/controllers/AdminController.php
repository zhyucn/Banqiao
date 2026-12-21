<?php

declare(strict_types=1);

namespace Banqiao\Users\Controllers;

use Throwable;
use Banqiao\System\CommentRepository;
use Banqiao\System\Controllers\AdminBaseController;
use Banqiao\System\Database;
use Banqiao\System\PostRepository;
use Banqiao\System\TermRepository;

/**
 * 后台概览。
 */
final class AdminController extends AdminBaseController
{
    public function dashboard(): string
    {
        $published = PostRepository::publishedCount();
        $draft = PostRepository::adminCount('draft', '');
        $commentCounts = CommentRepository::counts();
        $categories = TermRepository::categories();
        $tags = TermRepository::tags();
        $latestPosts = PostRepository::adminPaginate('', '', 5, 0);

        return $this->render('dashboard', [
            'stats' => [
                'published' => $published,
                'draft' => $draft,
                'categories' => count($categories),
                'tags' => count($tags),
                'comments_pending' => $commentCounts['pending'],
                'comments_approved' => $commentCounts['approved'],
            ],
            'latestPosts' => $latestPosts,
            'environment' => $this->runtimeEnvironment(),
        ], '概览');
    }

    /**
     * @return array<string, string>
     */
    private function runtimeEnvironment(): array
    {
        $databaseVersion = '未知';
        try {
            $databaseVersion = (string) Database::pdo()->query('SELECT VERSION()')->fetchColumn();
        } catch (Throwable) {
            // 读取失败时保留“未知”，不影响概览页其他内容。
        }
        $requiredExtensions = ['pdo_mysql', 'mbstring', 'openssl', 'gd', 'fileinfo', 'dom', 'session'];
        $loadedExtensions = 0;
        foreach ($requiredExtensions as $extension) {
            if (extension_loaded($extension)) {
                $loadedExtensions++;
            }
        }
        $memoryLimit = (string) ini_get('memory_limit');
        $uploadLimit = (string) ini_get('upload_max_filesize');
        $postLimit = (string) ini_get('post_max_size');
        $serverSoftware = (string) ($_SERVER['SERVER_SOFTWARE'] ?? '');
        $softwareLower = strtolower($serverSoftware);
        if (str_contains($softwareLower, 'nginx')) {
            $serverType = 'Nginx';
        } elseif (str_contains($softwareLower, 'apache')) {
            $serverType = 'Apache';
        } elseif (str_contains($softwareLower, 'microsoft-iis') || str_contains($softwareLower, 'iis')) {
            $serverType = 'IIS';
        } elseif (PHP_SAPI === 'cli-server' || str_contains($softwareLower, 'development server')) {
            $serverType = 'PHP 内置服务器';
        } elseif ($serverSoftware !== '') {
            $serverType = '其他';
        } else {
            $serverType = '未知';
        }
        $osVersion = trim(php_uname('s') . ' ' . php_uname('r'));
        $architecture = (string) php_uname('m');

        return [
            'php_sapi' => PHP_SAPI,
            'server_type' => $serverType,
            'web_server' => $serverSoftware !== '' ? $serverSoftware : '未知',
            'database' => $databaseVersion !== '' ? $databaseVersion : '未知',
            'os' => $osVersion !== '' ? $osVersion : PHP_OS_FAMILY,
            'architecture' => $architecture !== '' ? $architecture : '未知',
            'timezone' => date_default_timezone_get(),
            'memory_limit' => $memoryLimit === '' ? '未知' : ($memoryLimit === '-1' ? '不限制' : $memoryLimit),
            'upload_limit' => ($uploadLimit !== '' ? $uploadLimit : '未知')
                . ' / ' . ($postLimit !== '' ? $postLimit : '未知'),
            'extensions' => $loadedExtensions . ' / ' . count($requiredExtensions) . ' 已加载',
            'debug' => config('app.debug', false) === true ? '开启' : '关闭',
        ];
    }
}
