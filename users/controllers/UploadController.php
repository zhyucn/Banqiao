<?php

declare(strict_types=1);

namespace Banqiao\Users\Controllers;

use Throwable;
use Banqiao\System\Auth;
use Banqiao\System\Csrf;
use Banqiao\System\HttpException;
use Banqiao\System\RateLimiter;
use Banqiao\System\Uploader;

/**
 * TinyEditor 图片上传接口（仅登录管理员可用）。
 */
final class UploadController
{
    public function upload(): never
    {
        $user = Auth::user();
        if ($user === null) {
            json_response(['ok' => false, 'message' => '请先登录后再上传图片。'], 401);
        }
        if (!Auth::isAdminRole($user)) {
            json_response(['ok' => false, 'message' => '当前账号没有上传权限。'], 403);
        }
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
            json_response(['ok' => false, 'message' => '仅支持 POST 请求。'], 405);
        }
        if (!Csrf::verify(query_str('csrf'))) {
            json_response(['ok' => false, 'message' => '安全令牌无效或已过期，请刷新页面后重试。'], 419);
        }
        if (!$this->sameOriginWhenPresent()) {
            json_response(['ok' => false, 'message' => '请求来源不被允许。'], 403);
        }

        $limit = RateLimiter::hit('upload', (string) $user['id'], 30, 600);
        if (!$limit['allowed']) {
            json_response([
                'ok' => false,
                'message' => '上传过于频繁，请稍后再试。',
                'retry_after' => $limit['retry_after'],
            ], 429);
        }

        try {
            $file = $_FILES['file'] ?? null;
            if (!is_array($file)) {
                throw new HttpException(422, '没有收到图片文件。');
            }
            $stored = Uploader::storeImage($file);
            json_response([
                'ok' => true,
                'url' => $stored['url'],
                'path' => $stored['path'],
                'filename' => basename($stored['path']),
            ]);
        } catch (HttpException $exception) {
            json_response(['ok' => false, 'message' => $exception->getMessage()], $exception->getStatusCode());
        } catch (Throwable $exception) {
            banqiao_log('Upload failed: ' . $exception->getMessage());
            json_response(['ok' => false, 'message' => '图片处理失败，请稍后重试。'], 500);
        }
    }

    /**
     * 如果浏览器发送了 Origin/Referer，则其主机必须与当前站点一致。
     */
    private function sameOriginWhenPresent(): bool
    {
        $source = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        if ($source === '') {
            $source = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        }
        if ($source === '') {
            return true;
        }

        $parts = parse_url($source);
        if (!is_array($parts) || empty($parts['host'])) {
            return false;
        }
        $sourceHost = strtolower((string) $parts['host']);
        $sourcePort = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
        $httpHost = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));

        return $httpHost !== '' && hash_equals($httpHost, $sourceHost . $sourcePort);
    }
}
