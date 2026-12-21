<?php

declare(strict_types=1);

namespace Banqiao\Users\Controllers;

use Throwable;
use Banqiao\System\AiImageGenerator;
use Banqiao\System\Csrf;
use Banqiao\System\Controllers\AdminBaseController;
use Banqiao\System\HtmlSanitizer;
use Banqiao\System\HttpException;
use Banqiao\System\RateLimiter;

/**
 * 后台文章编辑器的 AI 配图接口（仅登录管理员可用）。
 */
final class AiImageController extends AdminBaseController
{
    public function generate(): never
    {
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
            json_response(['ok' => false, 'message' => '仅支持 POST 请求。'], 405);
        }
        if (!Csrf::verify(query_str('csrf'))) {
            json_response(['ok' => false, 'message' => '安全令牌无效或已过期，请刷新页面后重试。'], 419);
        }
        if (!$this->sameOriginWhenPresent()) {
            json_response(['ok' => false, 'message' => '请求来源不被允许。'], 403);
        }
        if (!AiImageGenerator::isEnabled()) {
            json_response(['ok' => false, 'message' => '请先在站点设置 → 功能 → AI配图 中启用并保存配置。'], 422);
        }

        $limit = RateLimiter::hit('ai-image', (string) $this->adminUser['id'], 10, 600);
        if (!$limit['allowed']) {
            json_response([
                'ok' => false,
                'message' => 'AI 配图请求过于频繁，请稍后再试。',
                'retry_after' => $limit['retry_after'],
            ], 429);
        }

        $raw = file_get_contents('php://input');
        if (!is_string($raw) || strlen($raw) > 2 * 1024 * 1024) {
            json_response(['ok' => false, 'message' => '文章内容过大，无法生成 AI 配图。'], 413);
        }
        $payload = json_decode($raw, true);
        if (!is_array($payload)) {
            json_response(['ok' => false, 'message' => '请求内容无效。'], 400);
        }
        $title = trim((string) (is_string($payload['title'] ?? null) ? $payload['title'] : ''));
        $excerpt = trim((string) (is_string($payload['excerpt'] ?? null) ? $payload['excerpt'] : ''));
        $content = is_string($payload['content'] ?? null) ? $payload['content'] : '';
        if ($title === '' && trim(HtmlSanitizer::plainText($content)) === '') {
            json_response(['ok' => false, 'message' => '请先填写文章标题或正文，再生成 AI 配图。'], 422);
        }

        @set_time_limit(120);
        try {
            $image = AiImageGenerator::generateForPost([
                'title' => $title,
                'excerpt' => $excerpt,
                'content' => $content,
            ]);
            json_response([
                'ok' => true,
                'url' => $image['url'],
                'path' => $image['path'],
                'width' => $image['width'],
                'height' => $image['height'],
                'alt' => $title !== '' ? mb_substr($title, 0, 120) : 'AI 配图',
            ]);
        } catch (HttpException $exception) {
            json_response(['ok' => false, 'message' => $exception->getMessage()], $exception->getStatusCode());
        } catch (Throwable $exception) {
            banqiao_log('AI image generation failed: ' . $exception->getMessage());
            json_response([
                'ok' => false,
                'message' => 'AI 配图生成失败：' . $exception->getMessage(),
            ], 502);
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
