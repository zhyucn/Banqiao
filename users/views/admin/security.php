<?php

/**
 * 安全中心：验证码、后台地区限制、调试模式与修改密码。
 *
 * @var array<string, string> $settings
 * @var list<string> $errors
 * @var list<string> $passwordErrors
 * @var array<string, mixed> $currentRegion
 * @var list<array{type: string, message: string, placement?: string}> $flashes
 */

declare(strict_types=1);

?>
<div class="admin-columns admin-columns-aside">
    <div class="admin-side-stack">
        <section class="admin-card admin-form-card security-settings-card" id="security-settings">
            <header class="admin-card-head admin-card-head-compact">
                <div>
                    <p class="admin-eyebrow">Access protection</p>
                    <h2>访问保护</h2>
                </div>
            </header>
            <form class="admin-form" method="post" action="<?= e(url('/admin/security')) ?>">
                <?= csrf_field() ?>
                <div class="feature-options security-options">
                    <div class="form-field">
                        <div class="form-check feature-check">
                            <input id="setting-security-login-captcha" name="security_login_captcha" type="checkbox" value="1"<?= $settings['security_login_captcha'] === '1' ? ' checked' : '' ?>>
                            <label for="setting-security-login-captcha">
                                <strong>登录验证码</strong>
                                <small>开启后，后台登录页要求填写图形验证码。</small>
                            </label>
                        </div>
                    </div>
                    <div class="form-field">
                        <div class="form-check feature-check">
                            <input id="setting-security-comment-captcha" name="security_comment_captcha" type="checkbox" value="1"<?= $settings['security_comment_captcha'] === '1' ? ' checked' : '' ?>>
                            <label for="setting-security-comment-captcha">
                                <strong>评论验证码</strong>
                                <small>开启后，未登录访客提交评论前需要填写图形验证码；管理员登录后免验证码。</small>
                            </label>
                        </div>
                    </div>
                    <div class="form-field">
                        <div class="form-check feature-check">
                            <input id="setting-security-debug" name="debug_mode" type="checkbox" value="1"<?= ($settings['debug_mode'] ?? '0') === '1' ? ' checked' : '' ?>>
                            <label for="setting-security-debug">
                                <strong>调试模式</strong>
                                <small>开启后显示 PHP 错误与警告，可能暴露路径，排障后请及时关闭。</small>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="security-region-block">
                    <div class="feature-options security-options">
                        <div class="form-field">
                            <div class="form-check feature-check">
                                <input id="setting-security-region-enabled" name="security_admin_region_enabled" type="checkbox" value="1"<?= $settings['security_admin_region_enabled'] === '1' ? ' checked' : '' ?>>
                                <label for="setting-security-region-enabled">
                                    <strong>后台 IP 地区限制</strong>
                                    <small>开启后，只有允许地区的 IP 才能登录并访问后台。</small>
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="form-field">
                        <label for="setting-security-allowed-regions">允许登录的地区</label>
                        <textarea id="setting-security-allowed-regions" name="security_admin_allowed_regions" rows="3" maxlength="1000" placeholder="中国&#10;广东&#10;深圳"><?= e($settings['security_admin_allowed_regions']) ?></textarea>
                        <small class="form-help">每行或逗号分隔一个关键词，匹配 IP 所在的国家、省份或城市。例如填写“中国”允许中国大陆，填写“广东”允许广东省；符合任意一个关键词即允许，关键词可写“中国大陆”“国内”或“CN”。</small>
                    </div>
                    <div class="security-current-region" role="status">
                        <span>当前登录 IP 所在地区</span>
                        <strong><?= e((string) ($currentRegion['label'] ?? '未知地区')) ?></strong>
                        <?php if (($currentRegion['local'] ?? false) === true) : ?>
                            <small>本机与内网 IP 不受地区限制影响，始终允许访问后台。</small>
                        <?php elseif (($currentRegion['ok'] ?? false) !== true) : ?>
                            <small><?= e((string) ($currentRegion['message'] ?? '暂时无法识别当前 IP 所在地。')) ?></small>
                        <?php else : ?>
                            <small>地区由 IP 查询结果判断；填写更宽泛的国家或省份关键词可减少误差影响。站点若使用 CDN 或反向代理，请先在服务器层正确恢复访客 IP。</small>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="form-actions">
                    <button class="admin-button admin-button-primary" type="submit"><?= icon('check') ?>保存安全设置</button>
                    <?php if ($errors !== []) : ?>
                        <ul class="form-actions-error" role="alert">
                            <?php foreach ($errors as $error) : ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <?php if ($flashes !== []) : ?>
                        <div class="form-actions-flashes" role="status" aria-live="polite">
                            <?php foreach ($flashes as $flash) : ?>
                                <p class="form-actions-flash form-actions-flash-<?= e((string) $flash['type']) ?>"><?= e((string) $flash['message']) ?></p>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </form>
        </section>
    </div>

    <div class="admin-side-stack">
        <section class="admin-card admin-form-card" id="security-password">
            <header class="admin-card-head admin-card-head-compact">
                <div>
                    <p class="admin-eyebrow">Security</p>
                    <h2>修改密码</h2>
                </div>
            </header>
            <form class="admin-form" method="post" action="<?= e(url('/admin/security/password')) ?>">
                <?= csrf_field() ?>
                <div class="form-field">
                    <label for="security-current-password">当前密码 <span class="required-mark" aria-hidden="true">*</span></label>
                    <input id="security-current-password" name="current_password" type="password" maxlength="200" required autocomplete="current-password">
                </div>
                <div class="form-grid two">
                    <div class="form-field">
                        <label for="security-new-password">新密码 <span class="required-mark" aria-hidden="true">*</span></label>
                        <input id="security-new-password" name="new_password" type="password" minlength="10" maxlength="200" required autocomplete="new-password" aria-describedby="security-password-help">
                    </div>
                    <div class="form-field">
                        <label for="security-confirm-password">确认新密码 <span class="required-mark" aria-hidden="true">*</span></label>
                        <input id="security-confirm-password" name="new_password_confirmation" type="password" minlength="10" maxlength="200" required autocomplete="new-password">
                    </div>
                </div>
                <small class="form-help" id="security-password-help">新密码至少 10 位，需同时包含字母和数字，且不能与当前密码相同。</small>
                <div class="form-actions">
                    <button class="admin-button admin-button-primary" type="submit"><?= icon('lock') ?>更新密码并重新登录</button>
                    <?php if ($passwordErrors !== []) : ?>
                        <ul class="form-actions-error" role="alert">
                            <?php foreach ($passwordErrors as $error) : ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </form>
        </section>

        <section class="admin-card admin-help-card">
            <span class="admin-help-icon"><?= icon('lock') ?></span>
            <h2>账号安全</h2>
            <p>密码更新后，当前会话会立即退出，需要使用新密码重新登录。连续 5 次输错密码会临时锁定登录 15 分钟。</p>
            <p>请勿在公开渠道分享后台地址以外的登录凭据，也不要将 <code>system/config.php</code> 提交到代码仓库。</p>
        </section>
    </div>
</div>
