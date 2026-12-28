<?php
/**
 * 后台登录页面。
 *
 * 处理登录表单提交：校验 CSRF、连续失败限流、密码哈希验证；成功后跳转仪表盘。
 *
 * @package Banqiao\Admin
 */

declare(strict_types=1);
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

use Banqiao\Auth;
use Banqiao\Csrf;
use Banqiao\Security;

$error = '';
$username = '';
$flashes = take_flashes();
$now = time();
$lockUntil = (int) ($_SESSION['_banqiao_login_lock_until'] ?? 0);
$failCount = (int) ($_SESSION['_banqiao_login_fail'] ?? 0);
// 后台 IP 地区限制状态：被限制时禁止提交登录，页面只展示拒绝原因。
$regionStatus = Security::adminRegionStatus();
$regionBlocked = !$regionStatus['allowed'];
$loginCaptchaEnabled = Security::isLoginCaptchaEnabled() && !$regionBlocked;
$captchaImage = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $username = post_str('username');
    $password = (string) ($_POST['password'] ?? '');
    $token = $_POST['_csrf'] ?? null;

    if (!Csrf::verify(is_string($token) ? $token : null)) {
        $error = '页面已过期，请刷新后重新登录。';
    } elseif ($lockUntil > $now) {
        // 连续失败达到上限后进入短暂锁定，减缓暴力尝试。
        $error = '尝试次数过多，请在 ' . max(1, $lockUntil - $now) . ' 秒后重试。';
    } elseif ($regionBlocked) {
        $error = (string) $regionStatus['message'];
    } elseif ($username === '' || $password === '') {
        $error = '请输入账号与密码。';
    } elseif ($loginCaptchaEnabled && !Security::verifyCaptcha('login', post_str('captcha'))) {
        // 开启登录验证码后：先校验并消费验证码，失败时下方会重新生成一张新验证码。
        $error = '验证码不正确，请重新输入。';
    } elseif (Auth::attempt($username, $password)) {
        unset($_SESSION['_banqiao_login_fail'], $_SESSION['_banqiao_login_lock_until']);
        redirect(admin_url('dashboard'));
    } else {
        $failCount++;
        $_SESSION['_banqiao_login_fail'] = $failCount;
        if ($failCount >= 5) {
            // 连续失败 5 次锁定 60 秒并清零计数。
            $_SESSION['_banqiao_login_lock_until'] = $now + 60;
            $_SESSION['_banqiao_login_fail'] = 0;
            $error = '账号或密码不正确，已连续失败 5 次，请 60 秒后重试。';
        } else {
            $error = '账号或密码不正确（还可尝试 ' . (5 - $failCount) . ' 次）。';
        }
    }
}

// 每次渲染登录页都生成新验证码（登录成功后直接跳转，不会残留旧码）。
if ($loginCaptchaEnabled) {
    $captchaImage = Security::newCaptcha('login');
}
if ($regionBlocked) {
    $error = (string) $regionStatus['message'];
    // 从后台其他页面被拦截跳转时，flash 与页面错误提示内容相同；过滤 flash 中的重复提示，页面只显示一次“禁止登录。”。
    $flashes = array_values(array_filter($flashes, static fn (array $fl): bool => (string) $fl['msg'] !== $error));
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>登录 - Banqiao 后台</title>
  <link rel="icon" type="image/svg+xml" href="<?php echo e(admin_asset_url('favicon.svg')); ?>">
  <link rel="stylesheet" href="<?php echo e(admin_asset_url('admin.css')); ?>">
</head>
<body class="admin-body admin-login-body">
<main class="login-shell">
  <section class="login-card glass-card">
    <div class="login-brand">
      <span class="admin-brand-mark" aria-hidden="true">B</span>
      <span>Banqiao 管理后台</span>
    </div>
    <h1>登录后台</h1>
    <p class="login-sub">输入安装时设置的管理员账号与密码。</p>

    <?php if ($flashes !== []): ?>
      <div class="flash-list" role="status">
        <?php foreach ($flashes as $fl): ?>
          <p class="flash-item flash-<?php echo e($fl['type']); ?>"><?php echo e($fl['msg']); ?></p>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
      <p class="flash-item flash-error" role="alert"><?php echo e($error); ?></p>
    <?php endif; ?>

    <?php if ($regionBlocked): ?>
      <?php // 当前 IP 不在允许的后台访问地区内：不渲染登录表单，只保留返回首页入口。 ?>
      <p class="login-back"><a href="<?php echo e(url('')); ?>">← 返回站点首页</a></p>
    <?php else: ?>
      <form class="login-form" method="post" action="<?php echo e(admin_url('login')); ?>">
        <?php echo csrf_field(); ?>
        <div class="form-field">
          <label for="login-username">管理员账号</label>
          <input id="login-username" name="username" type="text" required autocomplete="username" value="<?php echo e($username); ?>" autofocus>
        </div>
        <div class="form-field">
          <label for="login-password">密码</label>
          <input id="login-password" name="password" type="password" required autocomplete="current-password">
        </div>
        <?php if ($loginCaptchaEnabled): ?>
          <?php // 登录验证码：输入框与内联 SVG 图形验证码左右排列，刷新页面自动换新图。 ?>
          <div class="form-field">
            <label for="login-captcha">验证码</label>
            <div class="captcha-field">
              <input id="login-captcha" name="captcha" type="text" required maxlength="4" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="请输入右侧验证码">
              <img class="captcha-image" src="<?php echo e($captchaImage); ?>" alt="登录验证码" width="120" height="40">
            </div>
          </div>
        <?php endif; ?>
        <button class="glass-btn glass-btn-primary login-submit" type="submit">登录</button>
      </form>
      <p class="login-back"><a href="<?php echo e(url('')); ?>">← 返回站点首页</a></p>
    <?php endif; ?>
  </section>
</main>
</body>
</html>