<?php

declare(strict_types=1);

namespace Banqiao\System;

/**
 * 访客网络信息。仅信任 REMOTE_ADDR，不信任可伪造的转发头。
 */
final class Client
{
    public static function ip(): string
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

        return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '0.0.0.0';
    }

    public static function ipHash(): string
    {
        return hash_hmac('sha256', self::ip(), BANQIAO_KEY);
    }
}
