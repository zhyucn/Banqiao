<?php

declare(strict_types=1);

namespace Banqiao\System;

use Throwable;

/**
 * 原生 PHP 模板渲染器。
 */
final class View
{
    /**
     * 渲染前台主题模板。
     *
     * @param array<string, mixed> $data
     */
    public static function render(string $template, array $data = []): string
    {
        if (!array_key_exists('latestComments', $data)) {
            try {
                $data['latestComments'] = CommentRepository::latestApproved(5, true);
            } catch (Throwable $exception) {
                $data['latestComments'] = [];
            }
        }

        return self::partial(BANQIAO_SYSTEM . '/themes/glass/' . $template . '.php', $data);
    }

    /**
     * 渲染后台模板并套用后台布局。
     *
     * @param array<string, mixed> $data
     */
    public static function admin(string $template, array $data = [], string $title = ''): string
    {
        $data['pageTitle'] = $title;
        $content = self::partial(BANQIAO_ROOT . '/users/views/admin/' . $template . '.php', $data);

        return self::partial(BANQIAO_ROOT . '/users/views/admin/layout.php', array_merge($data, [
            'content' => $content,
            'pageTitle' => $title,
        ]));
    }

    /**
     * 渲染错误页；数据库不可用时退回最小静态页面。
     */
    public static function error(int $status, string $message = ''): string
    {
        if ($message === '') {
            $message = HttpException::defaultMessage($status);
        }

        try {
            return self::render('error', [
                'status' => $status,
                'message' => $message,
                'pageTitle' => $status . ' · ' . HttpException::defaultMessage($status),
                'metaDescription' => $message,
            ]);
        } catch (Throwable $exception) {
            banqiao_log('Fallback error page: ' . $exception->getMessage());

            return '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8">'
                . '<meta name="viewport" content="width=device-width,initial-scale=1">'
                . '<title>' . e((string) $status) . ' · Banqiao</title>'
                . '<style>body{margin:0;display:grid;place-items:center;min-height:100vh;background:#eef4f1;'
                . 'font-family:system-ui,sans-serif;color:#20342e}.box{max-width:32rem;padding:2rem;text-align:center}'
                . 'h1{font-size:4rem;margin:0;color:#497767}p{line-height:1.8}</style></head><body><div class="box">'
                . '<h1>' . e((string) $status) . '</h1><p>' . e($message) . '</p>'
                . '<p><a href="' . e(url('/')) . '">返回首页</a></p></div></body></html>';
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function partial(string $file, array $data = []): string
    {
        if (!is_file($file)) {
            throw new \RuntimeException('模板不存在：' . $file);
        }

        extract($data, EXTR_SKIP);
        ob_start();
        try {
            require $file;

            return (string) ob_get_clean();
        } catch (Throwable $exception) {
            ob_end_clean();
            throw $exception;
        }
    }
}
