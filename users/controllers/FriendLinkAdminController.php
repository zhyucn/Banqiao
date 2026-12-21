<?php

declare(strict_types=1);

namespace Banqiao\Users\Controllers;

use Banqiao\System\Controllers\AdminBaseController;
use Banqiao\System\Csrf;
use Banqiao\System\FriendLinkRepository;
use Banqiao\System\FriendLinkService;
use Banqiao\System\RemoteLinkChecker;

/**
 * 后台友情链接审核与管理；管理列表嵌入“功能 → 友情链接”同一页面。
 */
final class FriendLinkAdminController extends AdminBaseController
{
    public function index(): never
    {
        redirect('/admin/settings/features?tab=links#friend-links-manage');
    }

    public function add(): never
    {
        Csrf::requireValid();
        $siteName = trim((string) preg_replace('/\s+/u', ' ', post_str('manual_site_name')));
        $siteUrl = trim(post_str('manual_site_url'));
        $description = trim((string) preg_replace('/\s+/u', ' ', post_str('manual_link_description')));
        $avatarUrl = trim(post_str('manual_link_avatar_url'));
        $backlinkUrl = trim(post_str('manual_link_backlink_url'));

        $errors = [];
        if (mb_strlen($siteName) < 1 || mb_strlen($siteName) > 80) {
            $errors[] = '网站名称长度需为 1–80 个字符。';
        }
        if (mb_strlen($description) > 255) {
            $errors[] = '网站简介不能超过 255 个字符。';
        }
        foreach (
            [
                '网站地址' => [$siteUrl, true],
                '头像地址' => [$avatarUrl, false],
                '回链页面' => [$backlinkUrl, false],
            ] as $label => [$url, $required]
        ) {
            if (!$required && $url === '') {
                continue;
            }
            if (!RemoteLinkChecker::isHttpUrl($url)) {
                $errors[] = $label . '需为以 http:// 或 https:// 开头的标准网址。';
            }
        }
        if ($errors === [] && FriendLinkRepository::findActiveBySiteUrl($siteUrl) !== null) {
            $errors[] = '该网站已在友情链接列表或待审核列表中。';
        }
        if ($errors !== []) {
            flash('error', implode(' ', $errors), 'friend-links');
            redirect('/admin/settings/features?tab=links#friend-links-manage');
        }

        FriendLinkRepository::create([
            'site_name' => $siteName,
            'site_url' => $siteUrl,
            'avatar_url' => $avatarUrl,
            'description' => $description,
            'backlink_url' => $backlinkUrl,
            'status' => 'approved',
            'check_result' => 'unchecked',
            'check_message' => '手动添加，尚未检测。',
            'approved_at' => now(),
        ]);
        flash('success', '友情链接已手动添加。', 'friend-links');
        redirect('/admin/settings/features?tab=links#friend-links-manage');
    }

    public function approve(int $id): never
    {
        Csrf::requireValid();
        if (FriendLinkRepository::find($id) === null) {
            abort(404);
        }
        FriendLinkRepository::approve($id);
        flash('success', '友情链接已通过审核。', 'friend-links');
        redirect('/admin/settings/features?tab=links#friend-links-manage');
    }

    public function reject(int $id): never
    {
        Csrf::requireValid();
        if (FriendLinkRepository::find($id) === null) {
            abort(404);
        }
        FriendLinkRepository::reject($id);
        flash('success', '友情链接已拒绝。', 'friend-links');
        redirect('/admin/settings/features?tab=links#friend-links-manage');
    }

    public function check(int $id): never
    {
        Csrf::requireValid();
        $result = FriendLinkService::recheck($id, 'manual');
        if ($result === null) {
            abort(404);
        }
        redirect('/admin/settings/features?tab=links#friend-links-manage');
    }

    public function checkAll(): never
    {
        Csrf::requireValid();
        $checked = FriendLinkService::runNow();
        $target = '/admin/settings/features?tab=links#friend-links-manage';
        if ($checked === null) {
            flash('error', '已有友情链接检测正在进行，请稍后再试。', 'friend-links');
            redirect($target);
        }
        redirect($target);
    }

    public function destroy(int $id): never
    {
        Csrf::requireValid();
        if (!FriendLinkRepository::delete($id)) {
            abort(404);
        }
        flash('success', '友情链接已删除。', 'friend-links');
        redirect('/admin/settings/features?tab=links#friend-links-manage');
    }
}
