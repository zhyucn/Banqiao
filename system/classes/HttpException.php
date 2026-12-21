<?php

declare(strict_types=1);

namespace Banqiao\System;

use RuntimeException;

/**
 * 带 HTTP 状态码的预期异常。
 */
final class HttpException extends RuntimeException
{
    public function __construct(private readonly int $statusCode, string $message = '')
    {
        parent::__construct($message !== '' ? $message : self::defaultMessage($statusCode));
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public static function defaultMessage(int $status): string
    {
        return match ($status) {
            400 => '请求参数有误。',
            401 => '请先登录后再继续。',
            403 => '你没有权限访问该页面。',
            404 => '页面不存在，或文章已被移除。',
            405 => '不支持该请求方法。',
            409 => '当前状态不允许执行该操作。',
            419 => '页面已过期，请刷新后重试。',
            422 => '提交的内容未通过校验。',
            429 => '操作过于频繁，请稍后再试。',
            503 => '服务暂时不可用，请稍后再试。',
            default => '请求未能完成，请稍后再试。',
        };
    }
}
