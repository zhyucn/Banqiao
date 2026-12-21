<?php

/**
 * Banqiao 配置示例。安装程序会自动生成 system/config.php，请勿直接提交真实配置。
 */

declare(strict_types=1);

return [
    'app' => [
        'version' => '0.4.27',
        'debug' => false,
        'key' => '请替换为至少 32 字节的随机密钥',
        'timezone' => 'Asia/Shanghai',
        'installed_at' => '2026-01-01 00:00:00',
    ],
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'banqiao',
        'user' => 'banqiao',
        'pass' => '',
        'charset' => 'utf8mb4',
    ],
    'site' => [
        // 示例留空；安装器会按当前访问地址写入。手动配置时请填写实际站点 URL。
        'url' => '',
    ],
];
