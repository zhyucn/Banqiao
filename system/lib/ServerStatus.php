<?php
/**
 * 服务器状态采集工具类（system/lib/ServerStatus.php）。
 *
 * 职责：为后台仪表盘“服务器状态”卡片采集常用运行环境与资源指标：
 * 1. 系统负载（1 / 5 / 15 分钟平均负载）；
 * 2. 站点目录所在分区磁盘使用情况；
 * 3. PHP 当前内存占用、峰值与内存上限；
 * 4. 服务器当前时间与时区；
 * 5. Web 服务器软件、操作系统、PHP 版本与 MySQL 版本。
 *
 * 说明：共享虚拟主机常禁用 exec 系列函数并通过 open_basedir 限制读取 /proc，
 * 因此全部指标优先使用 PHP 内置函数或按需静默回退，采集失败的指标返回“不可用”，
 * 不会输出警告信息，也不影响仪表盘其他内容加载。
 *
 * @package Banqiao
 */

declare(strict_types=1);

namespace Banqiao;

// 防止绕过入口直接请求类文件：必须由已定义根目录的入口脚本加载。
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

final class ServerStatus
{
    /**
     * 禁止实例化工具类。
     */
    private function __construct()
    {
    }

    /**
     * 采集仪表盘服务器状态指标列表。
     *
     * 每一项包含：
     * - label：指标名称；
     * - value：主要展示值（已格式化）；
     * - hint：辅助说明文字；
     * - meter：0–100 的使用率百分比（用于原生 progress 进度条），不适用时为 null。
     *
     * @return array<int,array{label:string,value:string,hint:string,meter:int|null}>
     */
    public static function collect(): array
    {
        $items = [];

        // 指标一：系统负载。优先使用 sys_getloadavg（Linux 共享主机通常可用），失败时尝试读取 /proc/loadavg。
        $load = self::loadAverage();
        if ($load !== null) {
            $items[] = [
                'label' => '系统负载',
                'value' => sprintf('%.2f / %.2f / %.2f', $load[0], $load[1], $load[2]),
                'hint' => '1 / 5 / 15 分钟平均负载',
                'meter' => null,
            ];
        } else {
            $items[] = [
                'label' => '系统负载',
                'value' => '不可用',
                'hint' => '当前主机未开放负载读取',
                'meter' => null,
            ];
        }

        // 指标二：站点目录所在分区磁盘使用率与容量。使用原生 progress 展示百分比进度条。
        $disk = self::diskUsage();
        if ($disk !== null) {
            $items[] = [
                'label' => '磁盘空间',
                'value' => number_format($disk['percent'], 2) . '%',
                'hint' => '已用 ' . self::formatBytes($disk['used']) . ' / 共 ' . self::formatBytes($disk['total']) . '（站点所在分区）',
                'meter' => max(0, min(100, (int) round($disk['percent']))),
            ];
        } else {
            $items[] = [
                'label' => '磁盘空间',
                'value' => '不可用',
                'hint' => '当前主机未开放磁盘容量读取',
                'meter' => null,
            ];
        }

        // 指标三：PHP 进程内存。展示当前占用，辅助说明同时给出峰值与配置上限，进度条按峰值占上限比例计算。
        $memoryLimit = self::parseIniBytes((string) ini_get('memory_limit'));
        $memoryCurrent = memory_get_usage(true);
        $memoryPeak = memory_get_peak_usage(true);
        $memoryMeter = null;
        if ($memoryLimit > 0) {
            $memoryMeter = max(0, min(100, (int) round($memoryPeak / $memoryLimit * 100)));
        }
        $memoryHint = '峰值 ' . self::formatBytes($memoryPeak) . ($memoryLimit > 0 ? ' / 上限 ' . self::formatBytes($memoryLimit) : ' / 不限制');
        $items[] = [
            'label' => 'PHP 内存',
            'value' => self::formatBytes($memoryCurrent),
            'hint' => $memoryHint,
            'meter' => $memoryMeter,
        ];

        // 指标四：服务器当前时间与时区，便于确认定时发送与发布时间使用的站点时间基准。
        $items[] = [
            'label' => '服务器时间',
            'value' => date('Y-m-d H:i'),
            'hint' => '时区 ' . date_default_timezone_get(),
            'meter' => null,
        ];

        // 指标五：Web 服务器软件及版本（如 Nginx、Apache）。
        $webServer = trim((string) ($_SERVER['SERVER_SOFTWARE'] ?? ''));
        $items[] = [
            'label' => 'Web 服务器',
            'value' => $webServer !== '' ? $webServer : '未知',
            'hint' => '当前 Web 服务软件',
            'meter' => null,
        ];

        // 指标六：操作系统内核与架构，php_uname 在受限环境下仍可安全调用。
        $osName = function_exists('php_uname') ? (string) php_uname('s') : PHP_OS_FAMILY;
        $osRelease = function_exists('php_uname') ? (string) php_uname('r') : '';
        $osArch = function_exists('php_uname') ? (string) php_uname('m') : '';
        $osValue = trim($osName . ' ' . $osRelease);
        $items[] = [
            'label' => '操作系统',
            'value' => $osValue !== '' ? $osValue : PHP_OS_FAMILY,
            'hint' => '架构 ' . ($osArch !== '' ? $osArch : '未知'),
            'meter' => null,
        ];

        // 指标七：PHP 版本与运行模式（如 fpm-fcgi、apache2handler）。
        $items[] = [
            'label' => 'PHP 版本',
            'value' => PHP_VERSION,
            'hint' => '运行模式 ' . PHP_SAPI,
            'meter' => null,
        ];

        // 指标八：MySQL / MariaDB 版本。数据库查询异常时显示“不可用”，不影响页面其余卡片。
        $mysqlVersion = '未知';
        try {
            $version = db()->query('SELECT VERSION()')->fetchColumn();
            if (is_string($version) && trim($version) !== '') {
                $mysqlVersion = trim($version);
            }
        } catch (\Throwable $e) {
            $mysqlVersion = '不可用';
        }
        $items[] = [
            'label' => 'MySQL 版本',
            'value' => $mysqlVersion,
            'hint' => '当前数据库服务器版本',
            'meter' => null,
        ];

        return $items;
    }

    /**
     * 读取系统 1 / 5 / 15 分钟平均负载。
     *
     * @return array{0:float,1:float,2:float}|null 成功返回三个浮点数，失败返回 null
     */
    private static function loadAverage(): ?array
    {
        // 优先使用 PHP 内置 sys_getloadavg；共享主机若禁用该函数再尝试读取 /proc/loadavg。
        if (function_exists('sys_getloadavg')) {
            $load = @sys_getloadavg();
            if (is_array($load) && count($load) >= 3) {
                return [(float) $load[0], (float) $load[1], (float) $load[2]];
            }
        }

        // 使用 @ 静默处理 open_basedir 或权限限制；失败时返回 false，不输出任何警告。
        $raw = @file_get_contents('/proc/loadavg');
        if (is_string($raw) && trim($raw) !== '') {
            $parts = preg_split('/\s+/', trim($raw)) ?: [];
            if (count($parts) >= 3) {
                return [(float) $parts[0], (float) $parts[1], (float) $parts[2]];
            }
        }

        return null;
    }

    /**
     * 计算站点根目录所在磁盘分区的容量、已用空间与使用率。
     *
     * @return array{total:float,used:float,free:float,percent:float}|null 失败返回 null
     */
    private static function diskUsage(): ?array
    {
        $total = @disk_total_space(BANQIAO_ROOT);
        $free = @disk_free_space(BANQIAO_ROOT);
        if (!is_numeric($total) || !is_numeric($free) || (float) $total <= 0) {
            return null;
        }
        $totalFloat = (float) $total;
        $freeFloat = max(0.0, min($totalFloat, (float) $free));
        $used = max(0.0, $totalFloat - $freeFloat);
        $percent = $used / $totalFloat * 100;

        return [
            'total' => $totalFloat,
            'used' => $used,
            'free' => $freeFloat,
            'percent' => $percent,
        ];
    }

    /**
     * 将 PHP 配置的内存上限字符串（如 256M、1G、-1）转换为字节数。
     *
     * @param string $value php.ini 格式的容量字符串
     * @return int 字节数；-1 表示不限制，无法解析时返回 -1
     */
    private static function parseIniBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return -1;
        }
        $unit = strtolower(substr($value, -1));
        $number = (int) $value;
        if ($number <= 0) {
            return -1;
        }
        return match ($unit) {
            'g' => $number * 1024 * 1024 * 1024,
            'm' => $number * 1024 * 1024,
            'k' => $number * 1024,
            default => $number,
        };
    }

    /**
     * 将字节数格式化为易读的容量文本（B / KB / MB / GB / TB）。
     *
     * @param float|int $bytes 字节数
     * @return string 格式化后的容量文本
     */
    private static function formatBytes(float|int $bytes): string
    {
        $value = (float) max(0, $bytes);
        if ($value < 1024) {
            return (string) (int) round($value) . ' B';
        }
        $units = ['KB', 'MB', 'GB', 'TB', 'PB'];
        $index = -1;
        do {
            $value /= 1024;
            $index++;
        } while ($value >= 1024 && $index < count($units) - 1);
        // 大于等于 100 时取整，10–99 保留一位小数，小于 10 保留两位小数，避免卡片数字过长。
        $decimals = $value >= 100 ? 0 : ($value >= 10 ? 1 : 2);
        return number_format($value, $decimals) . ' ' . $units[$index];
    }
}