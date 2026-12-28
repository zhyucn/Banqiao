<?php
/**
 * Banqiao 视图渲染类。
 *
 * 职责：隔离主题模板与后台模板的路径解析，提供主题模板、局部模板与后台模板的统一渲染入口。
 *
 * @package Banqiao
 */

declare(strict_types=1);

namespace Banqiao;

// 防止绕过入口直接请求类文件：必须由已定义根目录的入口脚本加载。
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

use RuntimeException;

/**
 * 轻量模板渲染器（原生 PHP 模板）。
 */
final class View
{
    /**
     * 禁止实例化工具类。
     */
    private function __construct()
    {
    }

    /**
     * 获取当前启用主题的目录绝对路径。
     *
     * @return string 主题目录
     */
    public static function themeDir(): string
    {
        // 主题目录名只允许小写字母、数字与连字符，避免路径穿越。
        $theme = (string) setting('theme', 'default');
        if (!preg_match('/^[a-z0-9\-]+$/', $theme)) {
            $theme = 'default';
        }
        $dir = BANQIAO_ROOT . '/users/theme/' . $theme;
        return is_dir($dir) ? $dir : BANQIAO_ROOT . '/users/theme/default';
    }

    /**
     * 渲染主题模板并输出到缓冲区。
     *
     * @param string $template 模板文件名（不含 .php）
     * @param array<string,mixed> $vars 模板变量
     * @return string 渲染后的 HTML
     */
    public static function theme(string $template, array $vars = []): string
    {
        return self::capture(self::themeDir() . '/' . self::safeName($template) . '.php', $vars);
    }

    /**
     * 直接输出主题模板。
     *
     * @param string $template 模板文件名（不含 .php）
     * @param array<string,mixed> $vars 模板变量
     * @return void
     */
    public static function themeRender(string $template, array $vars = []): void
    {
        echo self::theme($template, $vars);
    }

    /**
     * 渲染主题局部模板（用于搜索框、侧边栏、评论等可复用组件）。
     *
     * @param string $partial 局部模板名（不含 .php）
     * @param array<string,mixed> $vars 模板变量
     * @return void
     */
    public static function partial(string $partial, array $vars = []): void
    {
        echo self::theme($partial, $vars);
    }

    /**
     * 渲染后台页面模板。
     *
     * @param string $page 后台页面名（对应 system/admin/pages/{page}.php）
     * @param array<string,mixed> $vars 模板变量
     * @return void
     */
    public static function adminPage(string $page, array $vars = []): void
    {
        $file = BANQIAO_ROOT . '/system/admin/pages/' . self::safeName($page) . '.php';
        if (!is_file($file)) {
            throw new RuntimeException('后台页面不存在：' . $page);
        }
        extract($vars, EXTR_SKIP);
        require $file;
    }

    /**
     * 渲染后台公共头部。
     *
     * @param array<string,mixed> $vars 模板变量（title、active 等）
     * @return void
     */
    public static function adminHeader(array $vars = []): void
    {
        $file = BANQIAO_ROOT . '/system/admin/layout/header.php';
        extract($vars, EXTR_SKIP);
        require $file;
    }

    /**
     * 渲染后台公共底部。
     *
     * @return void
     */
    public static function adminFooter(): void
    {
        require BANQIAO_ROOT . '/system/admin/layout/footer.php';
    }

    /**
     * 捕获模板输出。
     *
     * @param string $file 模板绝对路径
     * @param array<string,mixed> $vars 模板变量
     * @return string 渲染结果
     * @throws RuntimeException 模板文件缺失时抛出
     */
    private static function capture(string $file, array $vars): string
    {
        if (!is_file($file)) {
            throw new RuntimeException('模板文件不存在：' . basename($file));
        }
        extract($vars, EXTR_SKIP);
        ob_start();
        require $file;
        return (string) ob_get_clean();
    }

    /**
     * 清理模板名，仅允许字母、数字、下划线与连字符。
     *
     * @param string $name 原始名称
     * @return string 安全名称
     */
    private static function safeName(string $name): string
    {
        $clean = preg_replace('/[^a-zA-Z0-9_\-]/', '', $name);
        return $clean !== null && $clean !== '' ? $clean : '404';
    }
}