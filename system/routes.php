<?php

/**
 * Banqiao 路由表。
 */

declare(strict_types=1);

use Banqiao\System\Controllers\AuthController;
use Banqiao\System\Controllers\CaptchaController;
use Banqiao\System\Controllers\CommentController;
use Banqiao\System\Controllers\FrontController;
use Banqiao\System\Controllers\FriendLinkController;
use Banqiao\System\Router;
use Banqiao\Users\Controllers\AdminController;
use Banqiao\Users\Controllers\AiImageController;
use Banqiao\Users\Controllers\CommentAdminController;
use Banqiao\Users\Controllers\FriendLinkAdminController;
use Banqiao\Users\Controllers\PostAdminController;
use Banqiao\Users\Controllers\SecurityAdminController;
use Banqiao\Users\Controllers\SettingAdminController;
use Banqiao\Users\Controllers\TermAdminController;
use Banqiao\Users\Controllers\UploadController;

$router = new Router();

// 前台
$router->get('/', [FrontController::class, 'home']);
$router->get('/page/{page}', [FrontController::class, 'home']);
$router->get('/post/{slug}', [FrontController::class, 'showPost']);
$router->get('/category/{slug}', [FrontController::class, 'category']);
$router->get('/category/{slug}/page/{page}', [FrontController::class, 'category']);
$router->get('/tag/{slug}', [FrontController::class, 'tag']);
$router->get('/tag/{slug}/page/{page}', [FrontController::class, 'tag']);
$router->get('/archive', [FrontController::class, 'archive']);
$router->get('/archive/{archive}', [FrontController::class, 'archiveBySlug']);
$router->get('/archive/{archive}/page/{page}', [FrontController::class, 'archiveBySlug']);
$router->get('/archive/{year}/{month}', [FrontController::class, 'archiveLegacy']);
$router->get('/archive/{year}/{month}/page/{page}', [FrontController::class, 'archiveLegacy']);
$router->get('/search', [FrontController::class, 'search']);
$router->get('/feed', [FrontController::class, 'feed']);
$router->get('/sitemap.xml', [FrontController::class, 'sitemap']);
$router->get('/links', [FriendLinkController::class, 'index']);
$router->post('/links/apply', [FriendLinkController::class, 'apply']);
$router->post('/post/{slug}/comment', [CommentController::class, 'store']);
$router->get('/captcha/{scope}', [CaptchaController::class, 'show']);

// 登录与注销
$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->post('/logout', [AuthController::class, 'logout']);

// 后台：概览与文章
$router->get('/admin', [AdminController::class, 'dashboard']);
$router->get('/admin/posts', [PostAdminController::class, 'index']);
$router->get('/admin/posts/new', [PostAdminController::class, 'create']);
$router->post('/admin/posts', [PostAdminController::class, 'store']);
$router->get('/admin/posts/{id}/edit', [PostAdminController::class, 'edit']);
$router->post('/admin/posts/{id}', [PostAdminController::class, 'update']);
$router->post('/admin/posts/{id}/delete', [PostAdminController::class, 'destroy']);

// 后台：分类与标签
$router->get('/admin/categories', [TermAdminController::class, 'categories']);
$router->get('/admin/categories/{id}/edit', [TermAdminController::class, 'categories']);
$router->post('/admin/categories', [TermAdminController::class, 'storeCategory']);
$router->post('/admin/categories/{id}', [TermAdminController::class, 'updateCategory']);
$router->post('/admin/categories/{id}/delete', [TermAdminController::class, 'destroyCategory']);
$router->get('/admin/tags', [TermAdminController::class, 'tags']);
$router->get('/admin/tags/{id}/edit', [TermAdminController::class, 'tags']);
$router->post('/admin/tags', [TermAdminController::class, 'storeTag']);
$router->post('/admin/tags/{id}', [TermAdminController::class, 'updateTag']);
$router->post('/admin/tags/{id}/delete', [TermAdminController::class, 'destroyTag']);

// 后台：评论、设置、资料、上传
$router->get('/admin/comments', [CommentAdminController::class, 'index']);
$router->post('/admin/comments/{id}/status', [CommentAdminController::class, 'updateStatus']);
$router->post('/admin/comments/{id}/delete', [CommentAdminController::class, 'destroy']);
$router->get('/admin/settings', [SettingAdminController::class, 'edit']);
$router->post('/admin/settings', [SettingAdminController::class, 'update']);
$router->get('/admin/settings/features', [SettingAdminController::class, 'features']);
$router->post('/admin/settings/features', [SettingAdminController::class, 'updateFeatures']);
$router->post('/admin/settings/features/mail/test', [SettingAdminController::class, 'testMailConnection']);
$router->get('/admin/settings/features/links', [FriendLinkAdminController::class, 'index']);
$router->post('/admin/settings/features/links/add', [FriendLinkAdminController::class, 'add']);
$router->post('/admin/settings/features/links/check-all', [FriendLinkAdminController::class, 'checkAll']);
$router->post('/admin/settings/features/links/{id}/approve', [FriendLinkAdminController::class, 'approve']);
$router->post('/admin/settings/features/links/{id}/reject', [FriendLinkAdminController::class, 'reject']);
$router->post('/admin/settings/features/links/{id}/check', [FriendLinkAdminController::class, 'check']);
$router->post('/admin/settings/features/links/{id}/delete', [FriendLinkAdminController::class, 'destroy']);
$router->get('/admin/settings/style', [SettingAdminController::class, 'style']);
$router->post('/admin/settings/style', [SettingAdminController::class, 'updateStyle']);
$router->get('/admin/security', [SecurityAdminController::class, 'index']);
$router->post('/admin/security', [SecurityAdminController::class, 'update']);
$router->post('/admin/security/password', [SecurityAdminController::class, 'password']);
$router->post('/admin/upload', [UploadController::class, 'upload']);
$router->post('/admin/ai-image', [AiImageController::class, 'generate']);

return $router;
