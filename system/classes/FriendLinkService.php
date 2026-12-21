<?php

declare(strict_types=1);

namespace Banqiao\System;

use DateTimeImmutable;

/**
 * 友情链接申请、自动审核与定期复查。
 */
final class FriendLinkService
{
    /**
     * 前台友情链接页可编辑文字及其默认值。
     *
     * @var array<string, string>
     */
    public const PAGE_DEFAULTS = [
        'links_page_eyebrow' => 'Friends',
        'links_page_title' => '友情链接',
        'links_page_subtitle' => '在这里遇见同路人，也欢迎交换一个通往彼此的链接。',
        'links_list_eyebrow' => 'Blogroll',
        'links_list_title' => '友链列表',
        'links_apply_eyebrow' => 'Apply',
        'links_apply_title' => '申请友情链接',
        'links_apply_note' => '请先在您的网站上添加本站链接：{site_url}，然后填写下方信息。审核通过后会显示在本页。',
        'links_apply_foot' => '提交后会按功能设置自动审核；未通过时仍可由管理员手动审核。',
        'links_empty_text' => '还没有通过审核的友情链接，欢迎成为第一个。',
    ];

    /**
     * @return array<string, string>
     */
    public static function pageContent(): array
    {
        $content = [];
        foreach (self::PAGE_DEFAULTS as $key => $default) {
            $content[$key] = trim((string) setting($key, $default));
        }
        if ($content['links_page_title'] === '') {
            $content['links_page_title'] = self::PAGE_DEFAULTS['links_page_title'];
        }

        return $content;
    }

    /**
     * @param array{
     *     site_name: string,
     *     site_url: string,
     *     avatar_url: string,
     *     description: string,
     *     backlink_url: string
     * } $data
     * @return array{id: int, status: string, message: string}
     */
    public static function submit(array $data): array
    {
        $status = 'pending';
        $checkResult = 'unchecked';
        $checkMessage = '等待管理员审核。';
        $lastCheckedAt = null;
        $approvedAt = null;

        if (setting('links_auto_review', '1') === '1') {
            $check = RemoteLinkChecker::checkBacklink($data['backlink_url'], self::siteUrl());
            $lastCheckedAt = now();
            $checkResult = $check['result'];
            $checkMessage = $check['message'];
            if ($check['ok']) {
                $status = 'approved';
                $approvedAt = $lastCheckedAt;
                $checkMessage = '自动审核通过：' . $check['message'];
            } else {
                $checkMessage = '自动审核未通过：' . $check['message'] . ' 等待管理员手动审核。';
            }
        }

        $id = FriendLinkRepository::create([
            'site_name' => $data['site_name'],
            'site_url' => $data['site_url'],
            'avatar_url' => $data['avatar_url'],
            'description' => $data['description'],
            'backlink_url' => $data['backlink_url'],
            'status' => $status,
            'check_result' => $checkResult,
            'check_message' => mb_substr($checkMessage, 0, 255),
            'last_checked_at' => $lastCheckedAt,
            'approved_at' => $approvedAt,
        ]);

        return ['id' => $id, 'status' => $status, 'message' => $checkMessage];
    }

    /**
     * @return array{ok: bool, result: string, message: string, status: string}|null
     */
    public static function recheck(int $id, string $source = 'manual'): ?array
    {
        $link = FriendLinkRepository::find($id);
        if ($link === null) {
            return null;
        }

        $currentStatus = (string) $link['status'];
        if (trim((string) ($link['backlink_url'] ?? '')) === '') {
            $message = '未填写回链页面，已跳过检测。';
            FriendLinkRepository::recordCheck($id, 'unchecked', $message);

            return [
                'ok' => true,
                'result' => 'unchecked',
                'message' => $message,
                'status' => $currentStatus,
            ];
        }

        $check = RemoteLinkChecker::checkBacklink((string) $link['backlink_url'], self::siteUrl());
        $newStatus = $currentStatus;
        if ($check['ok']) {
            if (
                $currentStatus === 'pending'
                && $source === 'scheduled'
                && setting('links_auto_review', '1') === '1'
            ) {
                $newStatus = 'approved';
            }
        }

        $message = $check['message'];
        if (!$check['ok'] && $currentStatus === 'approved') {
            $prefix = $source === 'scheduled' ? '定期复查未通过' : '复查未通过';
            $message = $prefix . '，链接保持已通过状态，请检查：' . $check['message'];
        } elseif ($check['ok'] && $newStatus === 'approved' && $currentStatus === 'pending') {
            $message = '自动审核通过：' . $check['message'];
        }

        FriendLinkRepository::recordCheck(
            $id,
            $check['result'],
            $message,
            $newStatus !== $currentStatus ? $newStatus : null
        );

        return [
            'ok' => $check['ok'],
            'result' => $check['result'],
            'message' => $message,
            'status' => $newStatus,
        ];
    }

    public static function runScheduledIfDue(): ?int
    {
        if (setting('links_auto_recheck', '0') !== '1') {
            return null;
        }
        $nextValue = setting('links_next_recheck_at', '');
        if ($nextValue === '') {
            SettingRepository::updateMany([
                'links_next_recheck_at' => self::nextRecheckValue(
                    true,
                    setting('links_recheck_schedule', 'three_days')
                ),
            ]);

            return null;
        }
        $next = strtotime($nextValue);
        if ($next === false || $next > time()) {
            return null;
        }

        $lockDirectory = BANQIAO_STORAGE . '/locks';
        if (!is_dir($lockDirectory) && !@mkdir($lockDirectory, 0755, true) && !is_dir($lockDirectory)) {
            return null;
        }
        $lock = @fopen($lockDirectory . '/friend-link-recheck.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            if ($lock !== false) {
                fclose($lock);
            }

            return null;
        }

        $checked = 0;
        try {
            $autoReview = setting('links_auto_review', '1') === '1';
            foreach (FriendLinkRepository::all() as $link) {
                if (
                    $link['status'] === 'approved'
                    || ($link['status'] === 'pending' && $autoReview)
                ) {
                    $result = self::recheck((int) $link['id'], 'scheduled');
                    if ($result !== null) {
                        $checked++;
                    }
                }
            }
            $now = new DateTimeImmutable('now');
            SettingRepository::updateMany([
                'links_last_recheck_at' => now(),
                'links_next_recheck_at' => self::nextRecheckAt(
                    $now,
                    setting('links_recheck_schedule', 'three_days')
                )->format('Y-m-d H:i:s'),
            ]);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        return $checked;
    }

    /**
     * 立即检测全部已通过链接，以及开启自动审核时的待审核链接。
     */
    public static function runNow(): ?int
    {
        $lockDirectory = BANQIAO_STORAGE . '/locks';
        if (!is_dir($lockDirectory) && !@mkdir($lockDirectory, 0755, true) && !is_dir($lockDirectory)) {
            return null;
        }
        $lock = @fopen($lockDirectory . '/friend-link-recheck.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            if ($lock !== false) {
                fclose($lock);
            }

            return null;
        }

        $checked = 0;
        try {
            $autoReview = setting('links_auto_review', '1') === '1';
            foreach (FriendLinkRepository::all() as $link) {
                if (
                    $link['status'] === 'approved'
                    || ($link['status'] === 'pending' && $autoReview)
                ) {
                    $result = self::recheck((int) $link['id'], 'scheduled');
                    if ($result !== null) {
                        $checked++;
                    }
                }
            }
            $now = new DateTimeImmutable('now');
            SettingRepository::updateMany([
                'links_last_recheck_at' => now(),
                'links_next_recheck_at' => setting('links_auto_recheck', '0') === '1'
                    ? self::nextRecheckAt(
                        $now,
                        setting('links_recheck_schedule', 'three_days')
                    )->format('Y-m-d H:i:s')
                    : '',
            ]);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        return $checked;
    }

    public static function normalizeSchedule(string $schedule): string
    {
        return $schedule === 'weekly' ? 'weekly' : 'three_days';
    }

    public static function nextRecheckAt(DateTimeImmutable $now, string $schedule): DateTimeImmutable
    {
        $schedule = self::normalizeSchedule($schedule);
        if ($schedule === 'weekly') {
            $candidate = $now->setTime(2, 0, 0);
            $daysUntilTuesday = (2 - (int) $candidate->format('N') + 7) % 7;
            $candidate = $candidate->modify('+' . $daysUntilTuesday . ' days');
            if ($candidate <= $now) {
                $candidate = $candidate->modify('+7 days');
            }

            return $candidate;
        }

        return $now->modify('+3 days')->setTime(2, 0, 0);
    }

    public static function nextRecheckValue(bool $enabled, string $schedule, ?DateTimeImmutable $now = null): string
    {
        if (!$enabled) {
            return '';
        }
        $schedule = self::normalizeSchedule($schedule);

        return self::nextRecheckAt($now ?? new DateTimeImmutable('now'), $schedule)->format('Y-m-d H:i:s');
    }

    public static function resultLabel(string $result): string
    {
        return match ($result) {
            'ok' => '检测通过',
            'missing' => '未找到本站链接',
            'unreachable' => '无法访问',
            'invalid' => '地址无效',
            default => '尚未检测',
        };
    }

    private static function siteUrl(): string
    {
        return rtrim(absolute_url('/'), '/');
    }
}
