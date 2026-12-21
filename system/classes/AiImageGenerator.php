<?php

declare(strict_types=1);

namespace Banqiao\System;

use RuntimeException;

/**
 * 文章 AI 配图：根据标题、摘要与正文调用图片生成接口，并保存为 800×400 图片。
 */
final class AiImageGenerator
{
    public const WIDTH = 800;
    public const HEIGHT = 400;

    public const PROTOCOLS = [
        'openai' => 'OpenAI 兼容（Images API）',
        'gemini' => 'Google Gemini（generateContent）',
    ];

    public const DEFAULT_URLS = [
        'openai' => 'https://api.openai.com/v1',
        'gemini' => 'https://generativelanguage.googleapis.com/v1beta',
    ];

    public const DEFAULT_MODELS = [
        'openai' => 'gpt-image-1',
        'gemini' => 'gemini-2.5-flash-image',
    ];

    public const DEFAULTS = [
        'ai_image_enabled' => '0',
        'ai_image_protocol' => 'openai',
        'ai_image_api_url' => self::DEFAULT_URLS['openai'],
        'ai_image_api_key' => '',
        'ai_image_model' => self::DEFAULT_MODELS['openai'],
    ];

    private const MAX_RESPONSE_BYTES = 25 * 1024 * 1024;

    public static function isEnabled(): bool
    {
        return setting('ai_image_enabled', '0') === '1';
    }

    public static function normalizeProtocol(string $protocol): string
    {
        return isset(self::PROTOCOLS[$protocol]) ? $protocol : 'openai';
    }

    public static function defaultApiUrl(string $protocol): string
    {
        return self::DEFAULT_URLS[self::normalizeProtocol($protocol)];
    }

    public static function defaultModel(string $protocol): string
    {
        return self::DEFAULT_MODELS[self::normalizeProtocol($protocol)];
    }

    public static function isValidApiUrl(string $url): bool
    {
        if (!self::isHttpUrl($url)) {
            return false;
        }
        $parts = parse_url(trim($url));
        if (!is_array($parts)) {
            return false;
        }

        return !isset($parts['query']) && !isset($parts['fragment']);
    }

    private static function isHttpUrl(string $url): bool
    {
        $url = trim($url);
        if ($url === '' || mb_strlen($url) > 500 || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $parts = parse_url($url);
        if (!is_array($parts)) {
            return false;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));

        return in_array($scheme, ['http', 'https'], true)
            && !empty($parts['host'])
            && !isset($parts['user'])
            && !isset($parts['pass']);
    }

    /**
     * 根据文章内容生成一张 800×400 图片，并返回保存后的路径与 URL。
     *
     * @param array<string, mixed> $post
     * @return array{path: string, url: string, width: int, height: int, mime: string}
     */
    public static function generateForPost(array $post): array
    {
        if (!self::isEnabled()) {
            throw new RuntimeException('请先在后台启用 AI 配图。');
        }
        $protocol = self::normalizeProtocol((string) setting('ai_image_protocol', 'openai'));
        $apiUrl = trim((string) setting('ai_image_api_url', self::defaultApiUrl($protocol)));
        $apiKey = (string) setting('ai_image_api_key', '');
        $model = trim((string) setting('ai_image_model', self::defaultModel($protocol)));
        if (!self::isValidApiUrl($apiUrl)) {
            throw new RuntimeException('AI 配图的 API 地址无效，请检查后台配置。');
        }
        if ($model === '') {
            throw new RuntimeException('AI 配图未配置模型名称，请检查后台配置。');
        }
        $prompt = self::promptFromPost($post);
        $bytes = $protocol === 'gemini'
            ? self::generateGemini($apiUrl, $apiKey, $model, $prompt)
            : self::generateOpenAi($apiUrl, $apiKey, $model, $prompt);
        if ($bytes === '') {
            throw new RuntimeException('AI 图片接口没有返回图片内容。');
        }

        return Uploader::storeGeneratedImage($bytes, self::WIDTH, self::HEIGHT);
    }

    /**
     * @param array<string, mixed> $post
     */
    private static function promptFromPost(array $post): string
    {
        $title = trim((string) ($post['title'] ?? ''));
        $excerpt = trim((string) ($post['excerpt'] ?? ''));
        $content = HtmlSanitizer::plainText((string) ($post['content'] ?? ''));
        $content = trim((string) preg_replace('/\s+/u', ' ', $content));
        $parts = [];
        if ($title !== '') {
            $parts[] = '文章标题：' . $title;
        }
        if ($excerpt !== '') {
            $parts[] = '文章摘要：' . $excerpt;
        }
        if ($content !== '') {
            $parts[] = '文章正文：' . mb_substr($content, 0, 2200);
        }
        if ($parts === []) {
            throw new RuntimeException('请先填写文章标题或正文，再生成 AI 配图。');
        }

        return '请根据下面的文章内容创作一张横向 2:1 的原创编辑配图，适合作为博客文章插图。'
            . '画面要主体明确、构图简洁、有设计感，并使用现代、干净、协调的色彩。'
            . '不要出现任何文字、字母、数字、水印、标志、边框或网页界面元素。'
            . "\n\n" . implode("\n", $parts);
    }

    private static function generateOpenAi(string $apiUrl, string $apiKey, string $model, string $prompt): string
    {
        $url = rtrim($apiUrl, '/');
        if (preg_match('~/images/generations$~i', $url) !== 1) {
            $url .= '/images/generations';
        }
        $headers = ['Content-Type: application/json', 'Accept: application/json'];
        if ($apiKey !== '') {
            $headers[] = 'Authorization: Bearer ' . $apiKey;
        }
        $payload = [
            'model' => $model,
            'prompt' => $prompt,
            'n' => 1,
            'size' => '1536x1024',
        ];
        $response = self::httpRequest('POST', $url, $headers, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        if (in_array($response['status'], [400, 422], true) && stripos($response['body'], 'size') !== false) {
            unset($payload['size']);
            $response = self::httpRequest('POST', $url, $headers, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        }
        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw new RuntimeException('AI 图片接口请求失败：' . self::responseError($response['body'], $response['status']));
        }
        if (str_starts_with(strtolower($response['content_type']), 'image/')) {
            return $response['body'];
        }
        $data = json_decode($response['body'], true);
        if (!is_array($data)) {
            throw new RuntimeException('AI 图片接口返回了无法解析的响应。');
        }
        $items = $data['data'] ?? $data['images'] ?? [];
        if (!is_array($items)) {
            $items = [];
        }
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $base64 = $item['b64_json'] ?? $item['b64'] ?? '';
            if (is_string($base64) && $base64 !== '') {
                $bytes = base64_decode($base64, true);
                if (is_string($bytes) && $bytes !== '') {
                    return $bytes;
                }
            }
            $imageUrl = (string) ($item['url'] ?? '');
            if ($imageUrl !== '') {
                if (str_starts_with($imageUrl, 'data:image/')) {
                    $comma = strpos($imageUrl, ',');
                    if ($comma !== false) {
                        $bytes = base64_decode(substr($imageUrl, $comma + 1), true);
                        if (is_string($bytes) && $bytes !== '') {
                            return $bytes;
                        }
                    }
                    continue;
                }
                if (!self::isHttpUrl($imageUrl)) {
                    continue;
                }
                $imageResponse = self::httpRequest('GET', $imageUrl, ['Accept: image/*'], null, true);
                if ($imageResponse['status'] >= 200 && $imageResponse['status'] < 300 && $imageResponse['body'] !== '') {
                    return $imageResponse['body'];
                }
            }
        }

        throw new RuntimeException('AI 图片接口没有返回可用的图片。');
    }

    private static function generateGemini(string $apiUrl, string $apiKey, string $model, string $prompt): string
    {
        $url = rtrim($apiUrl, '/');
        if (!str_contains($url, ':generateContent')) {
            $modelName = (string) preg_replace('~^models/~i', '', trim($model));
            $url .= '/models/' . rawurlencode($modelName) . ':generateContent';
        }
        $headers = ['Content-Type: application/json', 'Accept: application/json'];
        if ($apiKey !== '') {
            $headers[] = 'x-goog-api-key: ' . $apiKey;
        }
        $payload = [
            'contents' => [[
                'role' => 'user',
                'parts' => [['text' => $prompt]],
            ]],
            'generationConfig' => [
                'responseModalities' => ['TEXT', 'IMAGE'],
                'imageConfig' => ['aspectRatio' => '16:9'],
            ],
        ];
        $response = self::httpRequest('POST', $url, $headers, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        if (
            in_array($response['status'], [400, 422], true)
            && (stripos($response['body'], 'imageConfig') !== false || stripos($response['body'], 'aspectRatio') !== false)
        ) {
            unset($payload['generationConfig']['imageConfig']);
            $response = self::httpRequest('POST', $url, $headers, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        }
        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw new RuntimeException('Gemini 图片接口请求失败：' . self::responseError($response['body'], $response['status']));
        }
        $data = json_decode($response['body'], true);
        if (!is_array($data)) {
            throw new RuntimeException('Gemini 图片接口返回了无法解析的响应。');
        }
        $candidates = $data['candidates'] ?? [];
        if (!is_array($candidates)) {
            $candidates = [];
        }
        foreach ($candidates as $candidate) {
            if (!is_array($candidate)) {
                continue;
            }
            $parts = $candidate['content']['parts'] ?? [];
            if (!is_array($parts)) {
                continue;
            }
            foreach ($parts as $part) {
                if (!is_array($part)) {
                    continue;
                }
                $inline = $part['inlineData'] ?? $part['inline_data'] ?? null;
                if (!is_array($inline)) {
                    continue;
                }
                $mime = strtolower((string) ($inline['mimeType'] ?? $inline['mime_type'] ?? ''));
                $base64 = $inline['data'] ?? '';
                if (str_starts_with($mime, 'image/') && is_string($base64) && $base64 !== '') {
                    $bytes = base64_decode($base64, true);
                    if (is_string($bytes) && $bytes !== '') {
                        return $bytes;
                    }
                }
            }
        }
        $reason = (string) ($data['promptFeedback']['blockReason'] ?? '');
        if ($reason === '' && isset($candidates[0]['finishReason'])) {
            $reason = (string) $candidates[0]['finishReason'];
        }

        throw new RuntimeException(
            'Gemini 图片接口没有返回可用的图片' . ($reason !== '' ? '（' . $reason . '）' : '') . '。'
        );
    }

    /**
     * @param list<string> $headers
     * @return array{status: int, body: string, content_type: string}
     */
    private static function httpRequest(
        string $method,
        string $url,
        array $headers,
        ?string $body,
        bool $followRedirects = false
    ): array {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('服务器未启用 cURL 扩展，无法请求 AI 图片接口。');
        }
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('无法初始化 AI 图片接口请求。');
        }
        $responseBody = '';
        $tooLarge = false;
        $headers[] = 'Expect:';
        $options = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_HEADER => false,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 110,
            CURLOPT_FOLLOWLOCATION => $followRedirects,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'Banqiao AI Image/1.0',
            CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$responseBody, &$tooLarge): int {
                if (strlen($responseBody) + strlen($chunk) > self::MAX_RESPONSE_BYTES) {
                    $tooLarge = true;

                    return 0;
                }
                $responseBody .= $chunk;

                return strlen($chunk);
            },
        ];
        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
        }
        if (defined('CURLOPT_PROTOCOLS_STR')) {
            $options[CURLOPT_PROTOCOLS_STR] = 'http,https';
        } elseif (defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        }
        if (defined('CURLOPT_REDIR_PROTOCOLS_STR')) {
            $options[CURLOPT_REDIR_PROTOCOLS_STR] = 'http,https';
        } elseif (defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
            $options[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        }
        curl_setopt_array($ch, $options);
        $executed = curl_exec($ch);
        $curlError = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);
        if ($executed === false) {
            if ($tooLarge) {
                throw new RuntimeException('AI 图片接口响应过大。');
            }
            throw new RuntimeException('请求 AI 图片接口失败：' . ($curlError !== '' ? $curlError : '网络错误'));
        }

        return ['status' => $status, 'body' => $responseBody, 'content_type' => $contentType];
    }

    private static function responseError(string $body, int $status): string
    {
        $data = json_decode($body, true);
        $message = '';
        if (is_array($data)) {
            $error = $data['error'] ?? null;
            if (is_array($error)) {
                $message = (string) ($error['message'] ?? $error['msg'] ?? '');
            } elseif (is_string($error)) {
                $message = $error;
            }
            if ($message === '') {
                $message = (string) ($data['message'] ?? $data['msg'] ?? '');
            }
        }
        if ($message === '') {
            $message = trim((string) preg_replace('/\s+/', ' ', strip_tags($body)));
        }
        if (mb_strlen($message) > 320) {
            $message = mb_substr($message, 0, 320) . '…';
        }

        return $message !== '' ? $message : 'HTTP ' . $status;
    }
}
