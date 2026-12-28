<?php
/**
 * 后台退出登录处理。
 *
 * 仅接受 POST 请求并校验 CSRF，成功后清理会话并跳转登录页。
 *
 * @package Banqiao\Admin
 */

declare(strict_types=1);
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

use Banqiao\Auth;
use Banqiao\Csrf;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    redirect(admin_url('dashboard'));
}
Csrf::requireValid();
Auth::logout();
flash('success', '已安全退出登录。');
redirect(admin_url('login'));