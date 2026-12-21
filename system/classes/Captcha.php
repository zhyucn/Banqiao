<?php

declare(strict_types=1);

namespace Banqiao\System;

/**
 * 会话验证码：登录页与评论表单共用，按用途分别保存和校验。
 */
final class Captcha
{
    private const SCOPES = ['login', 'comment'];
    private const LIFETIME = 300;
    private const LENGTH = 4;
    private const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    public static function enabled(string $scope): bool
    {
        return in_array($scope, self::SCOPES, true)
            && setting('security_' . $scope . '_captcha', '0') === '1';
    }

    public static function imageUrl(string $scope): string
    {
        return url('/captcha/' . rawurlencode($scope));
    }

    /**
     * 生成并记录一枚新验证码，返回明文供绘制图片。
     */
    public static function issue(string $scope): string
    {
        if (!is_array($_SESSION)) {
            $_SESSION = [];
        }
        $code = '';
        $max = strlen(self::ALPHABET) - 1;
        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, $max)];
        }
        $_SESSION['_captcha'][$scope] = [
            'hash' => self::hash($scope, $code),
            'expires' => time() + self::LIFETIME,
        ];

        return $code;
    }

    public static function verify(string $scope, string $input): bool
    {
        if (!self::enabled($scope)) {
            return true;
        }
        $state = is_array($_SESSION) ? ($_SESSION['_captcha'][$scope] ?? null) : null;
        if (is_array($_SESSION)) {
            unset($_SESSION['_captcha'][$scope]);
        }
        if (!is_array($state) || (int) ($state['expires'] ?? 0) < time()) {
            return false;
        }
        $answer = strtoupper((string) preg_replace('/\s+/', '', $input));
        if ($answer === '' || strlen($answer) > 8) {
            return false;
        }

        return hash_equals((string) ($state['hash'] ?? ''), self::hash($scope, $answer));
    }

    public static function renderImage(string $scope): string
    {
        if (!in_array($scope, self::SCOPES, true) || !function_exists('imagecreatetruecolor')) {
            return '';
        }
        $code = self::issue($scope);
        $width = 150;
        $height = 48;
        $image = imagecreatetruecolor($width, $height);
        if ($image === false) {
            return '';
        }
        $background = imagecolorallocate($image, 242, 248, 245);
        imagefilledrectangle($image, 0, 0, $width, $height, $background);
        for ($i = 0; $i < 180; $i++) {
            $noise = imagecolorallocate($image, random_int(185, 228), random_int(200, 236), random_int(198, 231));
            imagesetpixel($image, random_int(0, $width - 1), random_int(0, $height - 1), $noise);
        }
        for ($i = 0; $i < 5; $i++) {
            $line = imagecolorallocate($image, random_int(130, 190), random_int(155, 205), random_int(150, 200));
            imageline(
                $image,
                random_int(0, 35),
                random_int(5, $height - 6),
                random_int($width - 35, $width - 1),
                random_int(5, $height - 6),
                $line
            );
        }
        $x = 22;
        for ($i = 0; $i < strlen($code); $i++) {
            $color = imagecolorallocate($image, random_int(30, 95), random_int(55, 120), random_int(50, 105));
            imagestring($image, 5, $x, random_int(11, 18), $code[$i], $color);
            $x += 32;
        }
        ob_start();
        imagepng($image, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($image);

        return $png;
    }

    private static function hash(string $scope, string $code): string
    {
        return hash('sha256', $scope . '|' . strtoupper($code) . '|' . BANQIAO_ROOT);
    }
}
