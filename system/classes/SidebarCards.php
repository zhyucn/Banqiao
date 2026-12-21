<?php

declare(strict_types=1);

namespace Banqiao\System;

/**
 * 前台侧栏卡片注册表与排序。
 */
final class SidebarCards
{
    /**
     * 侧栏卡片定义；以后新增卡片只需在这里登记并补充渲染分支。
     *
     * @return array<string, string>
     */
    public static function definitions(): array
    {
        return [
            'categories' => '分类',
            'tags' => '标签',
            'calendar' => '日历（热力图）',
            'latest_comments' => '最新留言',
        ];
    }

    /**
     * @return list<string>
     */
    public static function defaultOrder(): array
    {
        return array_keys(self::definitions());
    }

    /**
     * 整理排序值：忽略未知值、去重，并把新增但尚未排序的卡片追加到末尾。
     *
     * @return list<string>
     */
    public static function normalize(string $raw): array
    {
        $definitions = self::definitions();
        $order = [];
        foreach (preg_split('/[,，\s]+/u', $raw) ?: [] as $key) {
            $key = trim($key);
            if ($key !== '' && isset($definitions[$key]) && !in_array($key, $order, true)) {
                $order[] = $key;
            }
        }
        foreach (array_keys($definitions) as $key) {
            if (!in_array($key, $order, true)) {
                $order[] = $key;
            }
        }

        return $order;
    }

    /**
     * @return list<string>
     */
    public static function currentOrder(): array
    {
        return self::normalize((string) setting('sidebar_card_order', ''));
    }
}
