<?php

declare(strict_types=1);

namespace Banqiao\System\Controllers;

use Banqiao\System\Client;
use Banqiao\System\Csrf;
use Banqiao\System\FriendLinkRepository;
use Banqiao\System\FriendLinkService;
use Banqiao\System\RateLimiter;
use Banqiao\System\RemoteLinkChecker;
use Banqiao\System\View;

/**
 * 前台友情链接展示与申请。
 */
final class FriendLinkController
{
    public function index(): string
    {
        $old = $_SESSION['_friend_link_old'] ?? [];
        unset($_SESSION['_friend_link_old']);
        $pageText = FriendLinkService::pageContent();

        return View::render('links', [
            'links' => FriendLinkRepository::approved(),
            'friendLinkOld' => is_array($old) ? $old : [],
            'pageText' => $pageText,
            'pageTitle' => $pageText['links_page_title'],
            'metaDescription' => $pageText['links_page_subtitle'] !== ''
                ? $pageText['links_page_subtitle']
                : '友情链接与友情链接申请说明。',
            'canonical' => absolute_url('links'),
            'bodyClass' => 'page-links',
        ]);
    }

    public function apply(): never
    {
        Csrf::requireValid();
        $data = [
            'site_name' => post_str('site_name'),
            'site_url' => post_str('site_url'),
            'avatar_url' => post_str('avatar_url'),
            'description' => post_str('description'),
            'backlink_url' => post_str('backlink_url'),
        ];
        $_SESSION['_friend_link_old'] = $data;

        if (post_str('website_confirm') !== '') {
            unset($_SESSION['_friend_link_old']);
            flash('success', '申请已提交，审核通过后会显示。');
            redirect('/links#apply');
        }

        $limit = RateLimiter::hit('friend-link', Client::ipHash(), 5, 3600);
        if (!$limit['allowed']) {
            flash('error', '申请过于频繁，请稍后再试。');
            redirect('/links#apply');
        }

        $data['site_name'] = trim((string) preg_replace('/\s+/u', ' ', $data['site_name']));
        $data['description'] = trim((string) preg_replace('/\s+/u', ' ', $data['description']));
        foreach (['site_url', 'avatar_url', 'backlink_url'] as $urlKey) {
            $data[$urlKey] = trim($data[$urlKey]);
        }

        $errors = [];
        if (mb_strlen($data['site_name']) < 1 || mb_strlen($data['site_name']) > 80) {
            $errors[] = '网站名称长度需为 1–80 个字符。';
        }
        if (mb_strlen($data['description']) > 255) {
            $errors[] = '网站简介不能超过 255 个字符。';
        }
        $urlLabels = [
            'site_url' => '网站地址',
            'avatar_url' => '头像地址',
            'backlink_url' => '包含本站链接的页面地址',
        ];
        foreach ($urlLabels as $urlKey => $urlLabel) {
            if ($urlKey === 'avatar_url' && $data[$urlKey] === '') {
                continue;
            }
            if (!RemoteLinkChecker::isHttpUrl($data[$urlKey])) {
                $errors[] = $urlLabel . '只能填写以 http:// 或 https:// 开头的标准网址，不能包含空格、引号或其他特殊字符。';
            }
        }
        if ($errors !== []) {
            flash('error', implode(' ', $errors));
            redirect('/links#apply');
        }
        if (FriendLinkRepository::findActiveBySiteUrl($data['site_url']) !== null) {
            flash('error', '该网站已提交申请或已通过审核，请勿重复提交。');
            redirect('/links#apply');
        }

        $result = FriendLinkService::submit($data);
        unset($_SESSION['_friend_link_old']);
        if ($result['status'] === 'approved') {
            flash('success', '自动审核通过，友情链接已展示在“友情链接”页面。');
        } else {
            flash('success', '申请已提交，等待管理员审核。');
        }
        redirect('/links');
    }
}
