<?php

declare(strict_types=1);

namespace Banqiao\System;

/**
 * 前台外观设置：Logo、背景、整体配色与玻璃卡片效果。
 */
final class Appearance
{
    /** @var array<string, string> */
    public const DEFAULTS = [
        'site_logo' => '',
        'site_logo_mode' => 'both',
        'sidebar_card_order' => 'categories,tags,calendar,latest_comments',
        'theme_bg_color' => '#ffffff',
        'theme_bg_image' => '',
        'theme_color_text' => '#1e322c',
        'theme_color_muted' => '#687d75',
        'theme_color_primary' => '#4e7e6c',
        'theme_color_primary_dark' => '#315e50',
        'theme_color_accent' => '#b97550',
        'theme_card_opacity' => '0.58',
        'theme_glass_blur' => '26',
        'theme_card_radius' => '28',
    ];

    /**
     * @return array<string, string>
     */
    public static function values(): array
    {
        $values = [];
        foreach (self::DEFAULTS as $key => $default) {
            $values[$key] = (string) setting($key, $default);
        }

        return $values;
    }

    public static function logoUrl(): string
    {
        return self::safeImageUrl((string) setting('site_logo', ''));
    }

    public static function logoMode(): string
    {
        $mode = (string) setting('site_logo_mode', 'both');

        return in_array($mode, ['logo', 'title', 'both'], true) ? $mode : 'both';
    }

    public static function hasBackgroundImage(): bool
    {
        return self::safeImageUrl((string) setting('theme_bg_image', '')) !== '';
    }

    public static function styleTag(): string
    {
        $values = self::values();
        $bg = self::normalizeColor($values['theme_bg_color'], self::DEFAULTS['theme_bg_color']);
        $text = self::normalizeColor($values['theme_color_text'], self::DEFAULTS['theme_color_text']);
        $muted = self::normalizeColor($values['theme_color_muted'], self::DEFAULTS['theme_color_muted']);
        $primary = self::normalizeColor($values['theme_color_primary'], self::DEFAULTS['theme_color_primary']);
        $primaryDark = self::normalizeColor(
            $values['theme_color_primary_dark'],
            self::DEFAULTS['theme_color_primary_dark']
        );
        $accent = self::normalizeColor($values['theme_color_accent'], self::DEFAULTS['theme_color_accent']);
        $opacity = self::floatValue($values['theme_card_opacity'], 0.58, 0.2, 0.95);
        $blur = (int) self::floatValue($values['theme_glass_blur'], 26, 0, 60);
        $radius = (int) self::floatValue($values['theme_card_radius'], 28, 0, 48);
        $bgImage = self::safeImageUrl($values['theme_bg_image']);

        $css = ':root{'
            . '--bg:' . $bg . ';'
            . '--ink:' . $text . ';'
            . '--ink-soft:' . self::mix($text, 0.12) . ';'
            . '--muted:' . $muted . ';'
            . '--faint:' . self::mix($muted, 0.2) . ';'
            . '--sage:' . $primary . ';'
            . '--sage-deep:' . $primaryDark . ';'
            . '--sage-soft:' . self::mix($primary, 0.8) . ';'
            . '--sage-pale:' . self::mix($primary, 0.92) . ';'
            . '--peach:' . $accent . ';'
            . '--peach-soft:' . self::mix($accent, 0.85) . ';'
            . '--line:' . self::rgba($primaryDark, 0.11) . ';'
            . '--line-strong:' . self::rgba($primaryDark, 0.18) . ';'
            . '--glass:rgba(255,255,255,' . self::number($opacity) . ');'
            . '--glass-strong:rgba(255,255,255,' . self::number(min(0.96, $opacity + 0.12)) . ');'
            . '--radius-xl:' . $radius . 'px;'
            . '--radius-lg:' . max(0, $radius - 6) . 'px;'
            . '--radius-md:' . max(0, $radius - 12) . 'px;'
            . '--radius-sm:' . max(0, $radius - 16) . 'px;'
            . '--theme-card-radius:' . $radius . 'px;'
            . '--theme-card-blur:' . $blur . 'px;'
            . '--theme-bg-image:' . ($bgImage !== '' ? 'url("' . $bgImage . '")' : 'none') . ';'
            . '}';

        return '<style id="banqiao-appearance">' . $css . '</style>';
    }

    public static function normalizeColor(string $value, string $default): string
    {
        $value = strtolower(trim($value));

        return preg_match('/^#[0-9a-f]{6}$/', $value) === 1 ? $value : $default;
    }

    private static function safeImageUrl(string $value): string
    {
        $prefix = (BANQIAO_BASE === '' ? '' : BANQIAO_BASE) . '/content/uploads/';
        $pattern = '~^' . preg_quote($prefix, '~')
            . '\d{4}/(?:0[1-9]|1[0-2])/[a-f0-9]{32}\.(?:jpg|png|webp|gif)$~D';

        return preg_match($pattern, $value) === 1 ? $value : '';
    }

    private static function floatValue(string $value, float $default, float $min, float $max): float
    {
        if (!is_numeric($value)) {
            return $default;
        }

        return max($min, min($max, (float) $value));
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }

    private static function mix(string $hex, float $whiteRatio): string
    {
        $rgb = self::rgb($hex);
        $white = max(0.0, min(1.0, $whiteRatio));
        $channels = [];
        foreach ($rgb as $channel) {
            $channels[] = (int) round($channel + (255 - $channel) * $white);
        }

        return sprintf('#%02x%02x%02x', $channels[0], $channels[1], $channels[2]);
    }

    private static function rgba(string $hex, float $alpha): string
    {
        $rgb = self::rgb($hex);

        return sprintf('rgba(%d,%d,%d,%s)', $rgb[0], $rgb[1], $rgb[2], self::number($alpha));
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [
            (int) hexdec(substr($hex, 0, 2)),
            (int) hexdec(substr($hex, 2, 2)),
            (int) hexdec(substr($hex, 4, 2)),
        ];
    }
}
