<?php
/**
 * Banqiao 后台文章编辑器图片上传接口。
 *
 * 职责：校验管理员登录状态与 CSRF 令牌，将编辑器中选定的图片保存到
 * users/uploads/editor/ 目录，并以 JSON 返回可供正文引用的图片地址。
 * 安全策略：仅接受不超过 5 MB 的 JPG、PNG、WebP、GIF 真实图片，拒绝 SVG 与脚本文件；
 * 文件名由程序随机生成，扩展名依据 getimagesize() 检测到的真实类型决定，不信任客户端文件名。
 *
 * @package Banqiao\Admin
 */

declare(strict_types=1);

// 本文件为后台接口入口：定义根目录常量后加载统一引导文件。
define('BANQIAO_ROOT', dirname(__DIR__, 2));
require_once BANQIAO_ROOT . '/system/bootstrap.php';

use Banqiao\Auth;
use Banqiao\Csrf;
use Banqiao\ImageUpload;
use Banqiao\Security;

/**
 * 输出 JSON 响应并终止脚本执行。
 *
 * @param array<string,mixed> $payload 响应数据
 * @param int $status HTTP 状态码
 * @return never
 */
function editor_upload_json(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// 后台 IP 地区限制与后台统一入口保持一致：被拦截时只提示“禁止登录。”，不泄露地区或 IP 信息，并退出已登录会话。
$regionStatus = Security::adminRegionStatus();
if (!$regionStatus['allowed']) {
    if (Auth::check()) {
        Auth::logout();
    }
    editor_upload_json(['ok' => false, 'message' => '禁止登录。'], 403);
}

// 仅允许 POST 请求，避免通过地址栏直接触发上传逻辑。
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    editor_upload_json(['ok' => false, 'message' => '仅支持 POST 上传请求。'], 405);
}

// 后台接口必须处于管理员登录状态：未登录返回 JSON 401，方便编辑器前端展示明确提示。
if (!Auth::check()) {
    editor_upload_json(['ok' => false, 'message' => '登录状态已失效，请重新登录后台后再上传图片。'], 401);
}

// 校验会话 CSRF 令牌；令牌无效时拒绝继续处理上传文件。
$csrfToken = $_POST['_csrf'] ?? null;
if (!is_string($csrfToken) || !Csrf::verify($csrfToken)) {
    editor_upload_json(['ok' => false, 'message' => '页面校验已过期，请刷新后台页面后重试。'], 400);
}

// 统一调用图片上传工具类：完成大小/真实类型校验、随机命名与保存，映射为编辑器 JSON 响应。
$upload = ImageUpload::store('image', 'editor', 'img', '图片');
if (!$upload['ok']) {
    editor_upload_json(['ok' => false, 'message' => $upload['error']], (int) $upload['status']);
}

editor_upload_json([
    'ok' => true,
    'url' => $upload['url'],
    'filename' => $upload['filename'],
    'width' => $upload['width'],
    'height' => $upload['height'],
]);