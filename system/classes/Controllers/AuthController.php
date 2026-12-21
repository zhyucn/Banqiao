<?php

declare(strict_types=1);

namespace Banqiao\System\Controllers;

use Banqiao\System\Auth;
use Banqiao\System\Captcha;
use Banqiao\System\Client;
use Banqiao\System\Csrf;
use Banqiao\System\IpRegion;
use Banqiao\System\LoginThrottle;
use Banqiao\System\RateLimiter;
use Banqiao\System\Session;
use Banqiao\System\UserRepository;
use Banqiao\System\View;

/**
 * 登录与注销。
 */
final class AuthController
{
    public function showLogin(): string
    {
        if (Auth::check()) {
            redirect('/admin');
        }

        return View::render('login', [
            'pageTitle' => '登录 · ' . setting('site_title', 'Banqiao'),
            'metaDescription' => '登录 Banqiao 管理后台。',
            'canonical' => absolute_url('login'),
            'robots' => 'noindex, nofollow',
            'bodyClass' => 'page-login',
            'loginCaptchaEnabled' => Captcha::enabled('login'),
        ]);
    }

    public function login(): never
    {
        Csrf::requireValid();
        $username = post_str('username');
        $password = post_raw('password');

        if ($username === '' || $password === '' || mb_strlen($username) > 60 || strlen($password) > 200) {
            form_error('login', '用户名或密码不正确。');
            redirect('/login');
        }

        $ipLimit = RateLimiter::hit('login-ip', Client::ipHash(), 20, 900);
        if (!$ipLimit['allowed']) {
            form_error('login', '登录尝试过于频繁，请稍后再试。');
            redirect('/login');
        }

        $throttleKey = Auth::loginAttemptKey($username);
        if (LoginThrottle::isLocked($throttleKey)) {
            form_error('login', '登录失败次数过多，请 15 分钟后再试。');
            redirect('/login');
        }
        if (Captcha::enabled('login') && !Captcha::verify('login', post_str('captcha_code'))) {
            form_error('login', '验证码不正确或已过期，请重新输入。');
            redirect('/login');
        }

        $user = UserRepository::findByUsername($username);
        if ($user === null) {
            // 对不存在的账号也执行一次密码哈希，降低通过响应耗时枚举账号的可能。
            Auth::hashPassword($password);
            LoginThrottle::fail($throttleKey);
            form_error('login', '用户名或密码不正确。');
            redirect('/login');
        }

        if (!Auth::verifyPassword($password, (string) $user['password_hash'])) {
            LoginThrottle::fail($throttleKey);
            form_error('login', '用户名或密码不正确。');
            redirect('/login');
        }
        if (setting('security_admin_region_enabled', '0') === '1') {
            $access = IpRegion::authorize(Client::ip(), setting('security_admin_allowed_regions', ''));
            if (!$access['allowed']) {
                form_error('login', $access['message'] !== '' ? $access['message'] : '当前 IP 所在地区不允许登录后台。');
                redirect('/login');
            }
        }

        if (Auth::needsRehash((string) $user['password_hash'])) {
            UserRepository::updatePassword((int) $user['id'], Auth::hashPassword($password));
        }
        LoginThrottle::clear($throttleKey);
        Auth::login($user);
        flash('success', '欢迎回来，' . (string) $user['username'] . '。');
        redirect('/admin');
    }

    public function logout(): never
    {
        Csrf::requireValid();
        Auth::logout();
        Session::start();
        flash('success', '已安全退出。');
        redirect('/');
    }
}
