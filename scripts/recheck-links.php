<?php

/**
 * 手动触发到期的友情链接自动检测，可供系统计划任务调用。
 *
 * 运行：php scripts/recheck-links.php
 */

declare(strict_types=1);

use Banqiao\System\FriendLinkService;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

require dirname(__DIR__) . '/system/bootstrap.php';

$checked = FriendLinkService::runScheduledIfDue();
if ($checked === null) {
    echo "当前没有到期的友情链接自动检测。\n";
} else {
    echo '已完成友情链接自动检测：' . $checked . " 条。\n";
}
