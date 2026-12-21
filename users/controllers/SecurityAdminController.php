<?php

declare(strict_types=1);

namespace Banqiao\Users\Controllers;

use Banqiao\System\Auth;
use Banqiao\System\Client;
use Banqiao\System\Controllers\AdminBaseController;
use Banqiao\System\Csrf;
use Banqiao\System\IpRegion;
use Banqiao\System\Session;
use Banqiao\System\SettingRepository;
use Banqiao\System\UserRepository;

/**
 * 安全中心：登录/评论验证码、后台 IP 地区限制、调试模式与修改密码。
 */
final class SecurityAdminController extends AdminBaseController
{
    private const SETTING_KEYS = [
        'security_login_captcha',
        'security_comment_captcha',
        'security_admin_region_enabled',
        'security_admin_allowed_regions',
    ];

    private const DEFAULTS = [
        'security_login_captcha' => '0',
        'security_comment_captcha' => '0',
        'security_admin_region_enabled' => '0',
        'security_admin_allowed_regions' => '中国',
    ];

    public function index(): string
    {
        return $this->renderSecurity($this->currentSettings(), [], [], 200);
    }

    public function update(): string
    {
        Csrf::requireValid();
        $input = [];
        foreach (self::SETTING_KEYS as $key) {
            $input[$key] = post_str($key);
        }
        $debugMode = post_str('debug_mode') === '1';
        foreach (['security_login_captcha', 'security_comment_captcha', 'security_admin_region_enabled'] as $flagKey) {
            $input[$flagKey] = $input[$flagKey] === '1' ? '1' : '0';
        }
        $input['security_admin_allowed_regions'] = trim(
            str_replace(["\r\n", "\r"], "\n", $input['security_admin_allowed_regions'])
        );
        $errors = [];
        if (mb_strlen($input['security_admin_allowed_regions']) > 1000) {
            $errors[] = '允许登录的地区不能超过 1000 个字符。';
        }
        if (
            $input['security_admin_region_enabled'] === '1'
            && IpRegion::keywords($input['security_admin_allowed_regions']) === []
        ) {
            $errors[] = '启用后台地区限制时，请至少填写一个允许登录的地区关键词。';
        }
        if ($errors === [] && $input['security_admin_region_enabled'] === '1') {
            $access = IpRegion::authorize(Client::ip(), $input['security_admin_allowed_regions']);
            if (!$access['allowed']) {
                $errors[] = $access['message'] !== ''
                    ? $access['message']
                    : '当前 IP 所在地区不在允许列表内，无法启用后台地区限制。';
            }
        }
        if ($errors !== []) {
            $input['debug_mode'] = $debugMode ? '1' : '0';
            return $this->renderSecurity($input, $errors, [], 422);
        }
        if (!$this->persistDebugMode($debugMode)) {
            $input['debug_mode'] = config('app.debug', false) === true ? '1' : '0';
            return $this->renderSecurity($input, ['调试模式设置保存失败，请确认 system/config.php 存在且 PHP 进程可写后重试。'], [], 422);
        }

        SettingRepository::updateMany($input);
        flash('success', '安全设置已保存。');
        redirect('/admin/security');
    }

    public function password(): string
    {
        Csrf::requireValid();
        $user = UserRepository::findById((int) $this->adminUser['id']);
        if ($user === null) {
            abort(404);
        }
        $current = post_raw('current_password');
        $new = post_raw('new_password');
        $confirm = post_raw('new_password_confirmation');
        $errors = [];

        if (!Auth::verifyPassword($current, (string) $user['password_hash'])) {
            $errors[] = '当前密码不正确。';
        }
        if (strlen($new) < 10 || strlen($new) > 200) {
            $errors[] = '新密码长度需为 10–200 个字符。';
        } elseif (preg_match('/[A-Za-z]/', $new) !== 1 || preg_match('/[0-9]/', $new) !== 1) {
            $errors[] = '新密码需同时包含字母和数字。';
        }
        if (!hash_equals($new, $confirm)) {
            $errors[] = '两次输入的新密码不一致。';
        }
        if ($new !== '' && $new === $current) {
            $errors[] = '新密码不能与当前密码相同。';
        }
        if ($errors !== []) {
            return $this->renderSecurity($this->currentSettings(), [], $errors, 422);
        }

        UserRepository::updatePassword((int) $user['id'], Auth::hashPassword($new));
        Auth::logout();
        Session::start();
        flash('success', '密码已更新，请使用新密码重新登录。');
        redirect('/login');
    }

    /**
     * @return array<string, string>
     */
    private function currentSettings(): array
    {
        $settings = [];
        foreach (self::SETTING_KEYS as $key) {
            $settings[$key] = setting($key, self::DEFAULTS[$key]);
        }
        $settings['debug_mode'] = config('app.debug', false) === true ? '1' : '0';

        return $settings;
    }

    /**
     * 将调试开关写回 system/config.php 的 app.debug；保留其余配置项并使用临时文件原子替换。
     */
    private function persistDebugMode(bool $enabled): bool
    {
        if (!is_file(BANQIAO_CONFIG) || !is_readable(BANQIAO_CONFIG)) {
            return false;
        }
        $currentConfig = @include BANQIAO_CONFIG;
        if (!is_array($currentConfig)) {
            return false;
        }
        if (($currentConfig['app']['debug'] ?? false) === $enabled) {
            return true;
        }
        if (!isset($currentConfig['app']) || !is_array($currentConfig['app'])) {
            $currentConfig['app'] = [];
        }
        $currentConfig['app']['debug'] = $enabled;
        $contents = "<?php\n\n// 此文件包含敏感信息，请勿提交到版本库。\n"
            . "// 调试模式可在后台“安全中心”切换。\n\n"
            . "declare(strict_types=1);\n\nreturn " . var_export($currentConfig, true) . ";\n";
        $temporary = @tempnam(BANQIAO_SYSTEM, 'bqcfg_');
        if ($temporary === false) {
            return false;
        }
        $written = @file_put_contents($temporary, $contents, LOCK_EX);
        if ($written === false) {
            @unlink($temporary);
            return false;
        }
        $permissions = @fileperms(BANQIAO_CONFIG);
        if ($permissions !== false) {
            @chmod($temporary, $permissions & 0777);
        }
        if (!@rename($temporary, BANQIAO_CONFIG)) {
            @unlink($temporary);
            return false;
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate(BANQIAO_CONFIG, true);
        }
        clearstatcache(true, BANQIAO_CONFIG);

        return true;
    }

    /**
     * @param array<string, string> $settings
     * @param list<string> $errors
     * @param list<string> $passwordErrors
     */
    private function renderSecurity(array $settings, array $errors, array $passwordErrors, int $status): string
    {
        if ($status === 422) {
            http_response_code(422);
        }

        return $this->render('security', [
            'settings' => $settings,
            'errors' => $errors,
            'passwordErrors' => $passwordErrors,
            'currentRegion' => IpRegion::lookup(Client::ip()),
            'flashes' => take_flashes(),
        ], '安全中心');
    }
}
