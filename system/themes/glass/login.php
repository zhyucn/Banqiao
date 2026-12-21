<?php

/**
 * 后台登录页。
 */

declare(strict_types=1);

$loginError = take_form_error('login');
$loginFlashes = take_flashes();
require __DIR__ . '/header.php';
?>
<section class="login-panel glass-panel">
    <div class="login-decoration" aria-hidden="true">
        <span class="login-decoration-mark">B</span>
        <p>写作者入口</p>
    </div>
    <div class="login-main">
        <p class="eyebrow">Welcome back</p>
        <h1>登录后台</h1>
        <p class="login-lead">继续写作、整理文章与回应读者。这里是只属于你的工作台。</p>
        <form class="login-form" method="post" action="<?= e(url('/login')) ?>">
            <?= csrf_field() ?>
            <div class="field">
                <label for="login-username">用户名</label>
                <input id="login-username" name="username" type="text" maxlength="60" required autocomplete="username" autofocus placeholder="你的用户名">
                <?php if ($loginError !== '') : ?>
                    <p class="field-error" role="alert"><?= e($loginError) ?></p>
                <?php endif; ?>
            </div>
            <div class="field">
                <label for="login-password">密码</label>
                <input id="login-password" name="password" type="password" maxlength="200" required autocomplete="current-password" placeholder="输入密码">
            </div>
            <?php if (!empty($loginCaptchaEnabled)) : ?>
                <div class="field captcha-field">
                    <label for="login-captcha">验证码</label>
                    <div class="captcha-row">
                        <input id="login-captcha" name="captcha_code" type="text" maxlength="8" required autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="输入右侧字符">
                        <img class="captcha-image" src="<?= e(\Banqiao\System\Captcha::imageUrl('login')) ?>" data-captcha-image data-captcha-scope="login" data-captcha-src="<?= e(\Banqiao\System\Captcha::imageUrl('login')) ?>" width="150" height="48" alt="登录验证码">
                        <button class="captcha-refresh" type="button" data-captcha-refresh="login">换一张</button>
                    </div>
                </div>
            <?php endif; ?>
            <button class="button button-primary button-block" type="submit"><?= icon('lock') ?>安全登录</button>
            <?php if ($loginFlashes !== []) : ?>
                <div class="login-flashes" role="status" aria-live="polite">
                    <?php foreach ($loginFlashes as $loginFlash) : ?>
                        <p class="login-flash login-flash-<?= e((string) $loginFlash['type']) ?>"><?= e((string) $loginFlash['message']) ?></p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </form>
        <p class="login-note"><?= icon('spark') ?>连续 5 次输入错误将暂时锁定登录 15 分钟，以保护账号安全。</p>
        <a class="text-link" href="<?= e(url('/')) ?>"><?= icon('arrow-left') ?>返回博客首页</a>
    </div>
</section>
<?php require __DIR__ . '/footer.php'; ?>
