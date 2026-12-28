<?php
/**
 * 评论安全检测工具类（system/lib/CommentGuard.php）。
 *
 * 功能：
 * 1. 后台开启“评论安全检测”后，对前台提交的评论文字按正则表达式逐条检测；
 * 2. 绝对违禁词：命中任意一条即直接禁止发布（拦截本次评论提交）；
 * 3. 灰度违禁词：每命中一条计 1 分，累计分数超过后台设定阈值后改为进入人工审核（pending）；
 * 4. 后台可填写每行一条正则表达式（无需两侧斜杠），保存前逐行校验表达式是否合法。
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

final class CommentGuard
{
    /** 每类规则最多允许的行数，避免规则过多拖慢每次评论检测。 */
    private const MAX_RULES = 200;

    /** 单条表达式最大字符数。 */
    private const MAX_EXPR_LENGTH = 200;

    /** 灰度阈值最小值（分）。 */
    public const MIN_THRESHOLD = 1;

    /** 灰度阈值最大值（分）。 */
    public const MAX_THRESHOLD = 50;

    /**
     * 禁止实例化工具类。
     */
    private function __construct()
    {
    }

    /**
     * 把后台文本域内容拆分为规则行（去除空白行、去重）。
     *
     * @param string $raw 后台文本域原始内容
     * @return list<string> 规则表达式列表
     */
    public static function splitLines(string $raw): array
    {
        $lines = preg_split('/\R/u', $raw) ?: [];
        $out = [];
        foreach ($lines as $line) {
            $line = trim((string) $line);
            if ($line === '' || in_array($line, $out, true)) {
                continue;
            }
            $out[] = $line;
        }
        return $out;
    }

    /**
     * 将单条正则表达式片段编译为完整 PCRE 模式（统一不区分大小写、UTF-8）。
     *
     * 后台只需填写表达式本体，例如“赌博|博彩”，无需两侧斜杠；
     * 表达式非法或超过长度限制时返回 null。
     *
     * @param string $line 单条表达式
     * @return string|null 编译后的模式，非法时返回 null
     */
    public static function compileLine(string $line): ?string
    {
        $line = trim($line);
        if ($line === '' || mb_strlen($line, 'UTF-8') > self::MAX_EXPR_LENGTH) {
            return null;
        }
        // 使用 ~ 作为分隔符并转义表达式内出现的 ~，避免分隔符冲突；包裹非捕获组便于整条表达式独立匹配。
        $pattern = '~(?:' . str_replace('~', '\\~', $line) . ')~iu';
        return @preg_match($pattern, '') === false ? null : $pattern;
    }

    /**
     * 校验后台提交的规则文本，返回逐行错误提示列表。
     *
     * @param string $raw 规则文本
     * @param string $label 规则类型名称（用于错误提示）
     * @return list<string> 错误提示列表，空数组表示全部合法
     */
    public static function validateExpressions(string $raw, string $label): array
    {
        $errors = [];
        $seen = [];
        $count = 0;
        $lines = preg_split('/\R/u', $raw) ?: [];
        foreach ($lines as $idx => $line) {
            $line = trim((string) $line);
            if ($line === '' || isset($seen[$line])) {
                continue;
            }
            $seen[$line] = true;
            $count++;
            $lineNo = $idx + 1;
            if (mb_strlen($line, 'UTF-8') > self::MAX_EXPR_LENGTH) {
                $errors[] = $label . '第 ' . $lineNo . ' 行超过 ' . self::MAX_EXPR_LENGTH . ' 个字符。';
                continue;
            }
            if (self::compileLine($line) === null) {
                $errors[] = $label . '第 ' . $lineNo . ' 行正则表达式写法有误：' . $line;
            }
        }
        if ($count > self::MAX_RULES) {
            $errors[] = $label . '最多填写 ' . self::MAX_RULES . ' 条规则。';
        }
        return $errors;
    }

    /**
     * 统计规则文本中有效且去重后的表达式条数。
     *
     * @param string $raw 规则文本
     * @return int 有效表达式条数
     */
    public static function countExpressions(string $raw): int
    {
        $count = 0;
        foreach (self::splitLines($raw) as $line) {
            if (self::compileLine($line) !== null) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * 读取灰度阈值（分），范围夹紧到 1–50，未设置时默认 3 分。
     *
     * @return int 灰度阈值
     */
    public static function threshold(): int
    {
        $raw = (int) setting('comment_guard_gray_threshold', '3');
        if ($raw < self::MIN_THRESHOLD) {
            $raw = self::MIN_THRESHOLD;
        }
        if ($raw > self::MAX_THRESHOLD) {
            $raw = self::MAX_THRESHOLD;
        }
        return $raw;
    }

    /**
     * 读取并编译后台配置的绝对违禁词与灰度违禁词规则。
     *
     * @return array{absolute:list<array{expr:string,pattern:string}>,gray:list<array{expr:string,pattern:string}>}
     */
    private static function compiledRules(): array
    {
        $result = ['absolute' => [], 'gray' => []];
        $maps = [
            'absolute' => (string) setting('comment_guard_absolute', ''),
            'gray' => (string) setting('comment_guard_gray', ''),
        ];
        foreach ($maps as $key => $raw) {
            foreach (self::splitLines($raw) as $line) {
                $pattern = self::compileLine($line);
                if ($pattern !== null) {
                    $result[$key][] = ['expr' => $line, 'pattern' => $pattern];
                }
            }
        }
        return $result;
    }

    /**
     * 检测评论文字并返回处理动作。
     *
     * - action=allow：放行，按原有评论审核设置处理；
     * - action=block：命中绝对违禁词，直接禁止发布；
     * - action=pending：命中灰度违禁词累计分数超过阈值，强制进入人工审核（pending）。
     *
     * @param string $content 评论正文
     * @return array{action:string,score:int,threshold:int,hits:list<string>,reason:string} 检测结果
     */
    public static function evaluate(string $content): array
    {
        $threshold = self::threshold();
        $result = ['action' => 'allow', 'score' => 0, 'threshold' => $threshold, 'hits' => [], 'reason' => ''];
        if (setting('comment_guard_enabled', '0') !== '1' || trim($content) === '') {
            return $result;
        }
        $rules = self::compiledRules();
        // 第一层：绝对违禁词，任意一条命中立即拦截。
        foreach ($rules['absolute'] as $rule) {
            if (preg_match($rule['pattern'], $content) === 1) {
                $result['action'] = 'block';
                $result['hits'][] = $rule['expr'];
                $result['reason'] = '命中绝对违禁词';
                return $result;
            }
        }
        // 第二层：灰度违禁词，每命中一条计 1 分，累计超过阈值进入人工审核。
        foreach ($rules['gray'] as $rule) {
            if (preg_match($rule['pattern'], $content) === 1) {
                $result['hits'][] = $rule['expr'];
                $result['score']++;
            }
        }
        if ($result['score'] > $threshold) {
            $result['action'] = 'pending';
            $result['reason'] = '灰度违禁词累计 ' . $result['score'] . ' 分，超过阈值 ' . $threshold . ' 分';
        }
        return $result;
    }
}