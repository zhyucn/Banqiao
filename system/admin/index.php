<?php
/**
 * Banqiao 后台统一入口控制器。
 *
 * 职责：按 ?p=页面标识 加载对应后台页面；未登录时仅允许访问登录页，其余页面强制跳转登录。
 *
 * @package Banqiao
 */

declare(strict_types=1);

define('BANQIAO_ROOT', dirname(__DIR__, 2));
require_once BANQIAO_ROOT . '/system/bootstrap.php';

// 若后台开启“每周自动检测”，注册收尾任务：每周三 02:00 后首次访问后台或前台时自动检测全部友情链接。
\Banqiao\FriendLinks::registerAutoCheck();

use Banqiao\Auth;
use Banqiao\Security;
use Banqiao\View;

$p = get_str('p', 'dashboard');

// 后台 IP 地区限制：开启限制且当前 IP 不属于允许地区时，退出已登录会话；
// 登录页展示拒绝原因并禁止提交，其余后台页面携带提示跳回登录页。
$securityRegion = Security::adminRegionStatus();
if (!$securityRegion['allowed']) {
    if (Auth::check()) {
        Auth::logout();
    }
    if ($p !== 'login' && $p !== 'logout') {
        flash('error', (string) $securityRegion['message']);
        redirect(admin_url('login'));
    }
}

// 登录与退出页面自行处理完整响应（登录页不套用后台框架）。
if ($p === 'login') {
    if (Auth::check()) {
        redirect(admin_url('dashboard'));
    }
    require BANQIAO_ROOT . '/system/admin/pages/login.php';
    exit;
}
if ($p === 'logout') {
    require BANQIAO_ROOT . '/system/admin/pages/logout.php';
    exit;
}

// 其余后台页面必须登录后访问。
require_admin();

// 页面标识白名单，防止任意文件包含。
$pages = [
    'dashboard' => '仪表盘',
    'posts' => '文章管理',
    'post-edit' => '编辑文章',
    'taxonomy' => '分类与标签',
    'comments' => '留言管理',
    'style' => '样式与功能',
    'avatar' => 'Gravatar 头像',
    'links' => '友情链接',
    'comment-guard' => '评论安全',
    'mail-reply' => '邮件自动回复',
    'security' => '网站安全',
    'seo' => 'SEO优化',
    'settings' => '站点设置',
];
if (!array_key_exists($p, $pages)) {
    $p = 'dashboard';
}

// 文章编辑页在新建时使用“写文章”作为标题。
$pageTitle = $pages[$p];
if ($p === 'post-edit' && (int) ($_GET['id'] ?? 0) <= 0) {
    $pageTitle = '写文章';
}

View::adminHeader(['title' => $pageTitle, 'active' => $p]);
View::adminPage($p);
View::adminFooter();