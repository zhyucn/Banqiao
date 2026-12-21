<?php

declare(strict_types=1);

namespace Banqiao\System;

/**
 * 评论内容安全检查：屏蔽词与异常 Unicode 字符。
 */
final class CommentSafety
{
    public static function blockReason(string $content): ?string
    {
        if (setting('comment_safety_enabled', '1') !== '1') {
            return null;
        }
        if (!mb_check_encoding($content, 'UTF-8') || self::hasUnsafeCharacters($content)) {
            return '评论内容包含不支持的特殊字符，请删除后再提交。';
        }
        foreach (self::keywords() as $keyword) {
            if (self::matches($keyword, $content)) {
                return '评论内容包含不被允许的词语，请修改后再提交。';
            }
        }

        return null;
    }

    public static function hasUnsafeCharacters(string $content): bool
    {
        if (preg_match('/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}-\x{009F}]/u', $content) === 1) {
            return true;
        }
        $formatPattern = '/[\x{061C}\x{200B}-\x{200F}\x{202A}-\x{202E}'
            . '\x{2060}-\x{206F}\x{FEFF}\x{FFF9}-\x{FFFB}]/u';
        if (preg_match($formatPattern, $content) === 1) {
            return true;
        }

        $privateUsePattern = '/[\x{2028}\x{2029}\x{E000}-\x{F8FF}'
            . '\x{F0000}-\x{FFFFD}\x{100000}-\x{10FFFD}\x{FFFE}\x{FFFF}]/u';

        return preg_match($privateUsePattern, $content) === 1;
    }

    /**
     * @return list<string>
     */
    public static function keywords(): array
    {
        return self::parseRules((string) setting('comment_blocked_keywords', ''));
    }

    /**
     * 灰度屏蔽词及单次命中的分值；未写分数的词默认 1 分。
     *
     * @return array<string, int>
     */
    public static function grayKeywordScores(): array
    {
        return self::parseGrayKeywords((string) setting('comment_gray_keywords', ''));
    }

    /**
     * 灰度屏蔽命中积分：按关键词或正则命中次数 × 该词分数累计。
     */
    public static function grayScore(string $content): int
    {
        if (setting('comment_safety_enabled', '1') !== '1') {
            return 0;
        }

        $haystack = mb_strtolower($content, 'UTF-8');
        $score = 0;
        foreach (self::grayKeywordScores() as $keyword => $points) {
            $compiled = self::compileRegex($keyword);
            if ($compiled !== null) {
                $matches = [];
                $count = @preg_match_all($compiled, $content, $matches);
                if (is_int($count)) {
                    $score += $count * $points;
                }
                continue;
            }
            $needle = mb_strtolower($keyword, 'UTF-8');
            if ($needle === '') {
                continue;
            }
            $score += mb_substr_count($haystack, $needle, 'UTF-8') * $points;
        }

        return $score;
    }

    /**
     * 灰度积分的审核阈值，默认 3 分；累计分数严格超过阈值才进入审核。
     */
    public static function grayThreshold(): int
    {
        $value = trim((string) setting('comment_gray_threshold', '3'));

        return preg_match('/^\d{1,3}$/', $value) === 1 ? min(100, (int) $value) : 3;
    }

    public static function requiresReview(string $content): bool
    {
        return self::grayScore($content) > self::grayThreshold();
    }

    /**
     * 规范化灰度屏蔽词输入：每条规则一行；词后可用 :分数 单独改分。
     */
    public static function normalizeGrayKeywords(string $raw): string
    {
        $parts = [];
        foreach (self::parseGrayKeywords($raw) as $keyword => $points) {
            $parts[] = $points === 1 ? $keyword : $keyword . ':' . $points;
        }

        return implode("\n", $parts);
    }

    /**
     * 规范化屏蔽词输入：每条规则一行，同时兼容旧的 | 分隔数据。
     */
    public static function normalizeKeywords(string $raw): string
    {
        return implode("\n", self::parseRules($raw));
    }

    /**
     * 返回写法无效的正则规则，供后台保存时提示。
     *
     * @return list<string>
     */
    public static function invalidRegexRules(string $raw, bool $gray = false): array
    {
        $rules = $gray ? array_keys(self::parseGrayKeywords($raw)) : self::parseRules($raw);
        $invalid = [];
        foreach ($rules as $rule) {
            if (self::regexSpec($rule) === null && self::bareRegexPattern($rule) === null) {
                continue;
            }
            $compiled = self::compileRegex($rule);
            if ($compiled === null || @preg_match($compiled, '') === false) {
                $invalid[] = $rule;
            }
        }

        return array_values(array_unique($invalid));
    }

    /**
     * @return array<string, int>
     */
    private static function parseGrayKeywords(string $raw): array
    {
        $scores = [];
        foreach (self::splitRules($raw, true) as $entry) {
            [$keyword, $points] = self::splitGrayScore($entry);
            if ($keyword !== '') {
                $scores[$keyword] = $points;
            }
        }

        return $scores;
    }

    /**
     * @return list<string>
     */
    private static function parseRules(string $raw): array
    {
        return array_values(array_unique(self::splitRules($raw, false)));
    }

    /**
     * 普通关键词可用 | 或换行分隔；正则表达式需单独占一行。
     *
     * @return list<string>
     */
    private static function splitRules(string $raw, bool $allowScore): array
    {
        $entries = [];
        foreach (preg_split('/\r\n|\r|\n/u', $raw) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $candidate = $allowScore ? self::splitGrayScore($line)[0] : $line;
            if (
                self::regexSpec($line, $allowScore) !== null
                || self::bareRegexPattern($candidate) !== null
            ) {
                $entries[] = $line;
                continue;
            }
            foreach (explode('|', $line) as $part) {
                $part = trim($part);
                if ($part !== '') {
                    $entries[] = $part;
                }
            }
        }

        return $entries;
    }

    /**
     * @return array{0: string, 1: int}
     */
    private static function splitGrayScore(string $entry): array
    {
        $keyword = $entry;
        $points = 1;
        if (preg_match('/^(.+?)[:：]\s*(\d+)$/u', $entry, $matches) === 1) {
            $keyword = trim($matches[1]);
            $points = max(1, min(100, (int) $matches[2]));
        }

        return [$keyword, $points];
    }

    /**
     * @return array{pattern: string, flags: string}|null
     */
    private static function regexSpec(string $rule, bool $allowScore = false): ?array
    {
        $suffix = $allowScore ? '(?:[:：]\s*\d+)?' : '';
        if (preg_match('~^/(.*)/([A-Za-z]*)' . $suffix . '$~s', $rule, $matches) !== 1) {
            return null;
        }

        return ['pattern' => $matches[1], 'flags' => $matches[2]];
    }

    private static function compileRegex(string $rule): ?string
    {
        $spec = self::regexSpec($rule);
        if ($spec !== null) {
            if (
                $spec['pattern'] === ''
                || preg_match('/[^imsxuU]/', $spec['flags']) === 1
            ) {
                return null;
            }
            $flags = $spec['flags'];
            if (!str_contains($flags, 'u')) {
                $flags .= 'u';
            }

            return '~' . str_replace('~', '\\~', $spec['pattern']) . '~' . $flags;
        }
        $bare = self::bareRegexPattern($rule);
        if ($bare === null) {
            return null;
        }

        return '~' . str_replace('~', '\\~', $bare) . '~iu';
    }

    /**
     * 没有 /.../ 包裹但明显包含正则元字符的规则，按裸正则处理。
     */
    private static function bareRegexPattern(string $rule): ?string
    {
        if ($rule === '' || self::regexSpec($rule) !== null) {
            return null;
        }
        if (strpbrk($rule, '()[]{}*+?^$' . chr(92)) !== false) {
            return $rule;
        }
        if (preg_match('/\.[*+?{]/', $rule) === 1) {
            return $rule;
        }
        if (str_contains($rule, '|') && str_contains($rule, '.')) {
            return $rule;
        }

        return null;
    }

    private static function matches(string $rule, string $content): bool
    {
        $compiled = self::compileRegex($rule);
        if ($compiled !== null) {
            return @preg_match($compiled, $content) === 1;
        }

        return $rule !== '' && mb_stripos($content, $rule, 0, 'UTF-8') !== false;
    }
}
