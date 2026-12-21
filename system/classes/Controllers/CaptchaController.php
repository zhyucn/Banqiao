<?php

declare(strict_types=1);

namespace Banqiao\System\Controllers;

use Banqiao\System\Captcha;

/**
 * 输出会话图形验证码。
 */
final class CaptchaController
{
    public function show(string $scope): never
    {
        if (!in_array($scope, ['login', 'comment'], true)) {
            abort(404);
        }
        header('Content-Type: image/png');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('X-Content-Type-Options: nosniff');
        echo Captcha::renderImage($scope);
        exit;
    }
}
