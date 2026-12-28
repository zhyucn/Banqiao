<?php
/**
 * 后台“邮件自动回复”设置页面（system/admin/pages/mail-reply.php）。
 *
 * 入口：位于“样式与功能”页头胶囊分段按钮第五项“邮件自动回复”，侧栏不单列入口。
 * 功能：
 * 1. 邮件自动回复总开关：开启后，游客留言被博主回复时向其填写的邮箱发送回复提醒邮件（拨动即保存）；
 * 2. SMTP 发信配置：服务器、端口、加密方式、账号、授权码、发件人邮箱与名称，支持保存与连接测试；
 * 3. POP3 / IMAP 收信配置：协议、服务器、端口、加密方式、账号与密码，支持保存与连接测试；
 * 4. 回复邮件预览与模板编辑：修改邮件主题与 HTML 模板（支持占位符），右侧实时预览渲染效果并可恢复默认模板。
 *
 * @package Banqiao\Admin
 */

declare(strict_types=1);
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

use Banqiao\Csrf;
use Banqiao\Mailer;

// ---------- 表单提交处理 ----------

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    // 所有写操作必须校验 CSRF，防止跨站伪造修改邮件配置、模板或开关。
    Csrf::requireValid();
    $action = post_str('action');

    if ($action === 'save_switch') {
        $enable = post_str('mail_reply_enabled') === '1';
        // 开启前要求 SMTP 发信配置完整，避免开启后回复提醒无法发出。
        if ($enable && !Mailer::isConfigured()) {
            set_setting('mail_reply_enabled', '0');
            flash('error', '请先填写并保存完整的 SMTP 发信配置（服务器、发件人邮箱、账号与授权码）后再开启邮件自动回复。');
            redirect(admin_url('mail-reply'));
        }
        set_setting('mail_reply_enabled', $enable ? '1' : '0');
        flash('success', $enable ? '邮件自动回复已开启。' : '邮件自动回复已关闭。');
        redirect(admin_url('mail-reply'));
    }

    if ($action === 'save_mail') {
        $submitAction = post_str('submit_action');
        // 测试按钮仅按“已保存”配置执行连接测试，不保存当前未提交的表单修改。
        if ($submitAction === 'test_smtp' || $submitAction === 'test_incoming') {
            $res = $submitAction === 'test_smtp' ? Mailer::testSmtp() : Mailer::testIncoming();
            flash($res['ok'] ? 'success' : 'error', ($submitAction === 'test_smtp' ? 'SMTP 发信测试：' : '收信服务器测试：') . $res['error']);
            redirect(admin_url('mail-reply'));
        }

        $cfg = Mailer::config();
        $smtpHost = trim(post_str('mail_smtp_host'));
        $smtpPortRaw = post_str('mail_smtp_port');
        $smtpSecure = post_str('mail_smtp_secure');
        $smtpUser = trim(post_str('mail_smtp_user'));
        $smtpPassInput = trim(post_str('mail_smtp_pass'));
        $fromEmail = trim(post_str('mail_from_email'));
        $fromName = trim(post_str('mail_from_name'));
        $inProtocol = post_str('mail_in_protocol');
        $inHost = trim(post_str('mail_in_host'));
        $inPortRaw = post_str('mail_in_port');
        $inSecure = post_str('mail_in_secure');
        $inUser = trim(post_str('mail_in_user'));
        $inPassInput = trim(post_str('mail_in_pass'));
        $errors = [];
        $hostPattern = '~^[A-Za-z0-9]([A-Za-z0-9.\-]*[A-Za-z0-9])?$~';

        if ($smtpHost === '' || preg_match($hostPattern, $smtpHost) !== 1) {
            $errors[] = 'SMTP 服务器地址格式不正确（例如 smtp.qq.com）。';
        }
        if (preg_match('~^\d+$~', $smtpPortRaw) !== 1 || (int) $smtpPortRaw < 1 || (int) $smtpPortRaw > 65535) {
            $errors[] = 'SMTP 端口需为 1–65535 之间的数字。';
        }
        if (!in_array($smtpSecure, ['ssl', 'tls', 'none'], true)) {
            $errors[] = 'SMTP 加密方式无效。';
        }
        if (mb_strlen($smtpUser, 'UTF-8') > 120) {
            $errors[] = 'SMTP 账号过长。';
        }
        if ($fromEmail === '' && $smtpUser !== '' && filter_var($smtpUser, FILTER_VALIDATE_EMAIL) !== false) {
            $fromEmail = $smtpUser;
        }
        if ($fromEmail === '' || filter_var($fromEmail, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = '发件人邮箱格式不正确。';
        }
        if (mb_strlen($fromName, 'UTF-8') > 60) {
            $errors[] = '发件人名称不能超过 60 个字符。';
        }
        $smtpPass = $smtpPassInput !== '' ? $smtpPassInput : (string) $cfg['smtp_pass'];
        if ($smtpUser !== '' && $smtpPass === '') {
            $errors[] = 'SMTP 账号已填写，请同时填写密码或邮箱授权码。';
        }
        if (!in_array($inProtocol, ['imap', 'pop3'], true)) {
            $errors[] = '收信协议无效。';
        }
        if ($inHost !== '' && preg_match($hostPattern, $inHost) !== 1) {
            $errors[] = '收信服务器地址格式不正确（例如 imap.qq.com）。';
        }
        if (preg_match('~^\d+$~', $inPortRaw) !== 1 || (int) $inPortRaw < 1 || (int) $inPortRaw > 65535) {
            $errors[] = '收信端口需为 1–65535 之间的数字。';
        }
        if (!in_array($inSecure, ['ssl', 'tls', 'none'], true)) {
            $errors[] = '收信加密方式无效。';
        }
        if (mb_strlen($inUser, 'UTF-8') > 120) {
            $errors[] = '收信账号过长。';
        }
        if ($errors !== []) {
            flash('error', implode(' ', $errors));
            redirect(admin_url('mail-reply'));
        }
        $inPass = $inPassInput !== '' ? $inPassInput : (string) $cfg['in_pass'];
        set_setting('mail_smtp_host', $smtpHost);
        set_setting('mail_smtp_port', (string) (int) $smtpPortRaw);
        set_setting('mail_smtp_secure', $smtpSecure);
        set_setting('mail_smtp_user', $smtpUser);
        set_setting('mail_smtp_pass', $smtpPass);
        set_setting('mail_from_email', $fromEmail);
        set_setting('mail_from_name', $fromName);
        set_setting('mail_in_protocol', $inProtocol);
        set_setting('mail_in_host', $inHost);
        set_setting('mail_in_port', (string) (int) $inPortRaw);
        set_setting('mail_in_secure', $inSecure);
        set_setting('mail_in_user', $inUser);
        set_setting('mail_in_pass', $inPass);
        flash('success', '邮件服务器配置已保存。');
        redirect(admin_url('mail-reply'));
    }

    if ($action === 'save_template') {
        // 恢复默认模板：点击“恢复默认模板”时直接写入默认主题与默认 HTML 模板。
        if (post_str('reset_template') === '1') {
            set_setting('mail_reply_subject', Mailer::defaultSubject());
            set_setting('mail_reply_template', Mailer::defaultTemplate());
            flash('success', '已恢复默认邮件主题与模板。');
            redirect(admin_url('mail-reply'));
        }
        $subject = post_str('mail_reply_subject');
        $template = str_replace(["\r\n", "\r"], "\n", (string) ($_POST['mail_reply_template'] ?? ''));
        $template = trim($template);
        $errors = [];
        if (mb_strlen($subject, 'UTF-8') < 1 || mb_strlen($subject, 'UTF-8') > 120) {
            $errors[] = '邮件主题需为 1–120 个字符。';
        }
        if ($template === '' || strlen($template) > 30000) {
            $errors[] = '邮件 HTML 模板不能为空，且不能超过 30000 个字符。';
        }
        if ($errors !== []) {
            flash('error', implode(' ', $errors));
            redirect(admin_url('mail-reply'));
        }
        set_setting('mail_reply_subject', $subject);
        set_setting('mail_reply_template', $template);
        flash('success', '邮件主题与模板已保存。');
        redirect(admin_url('mail-reply'));
    }

    redirect(admin_url('mail-reply'));
}

// ---------- 页面数据读取 ----------

$enabled = setting('mail_reply_enabled', '0') === '1';
$cfg = Mailer::config();
$smtpPassSaved = (string) $cfg['smtp_pass'] !== '';
$inPassSaved = (string) $cfg['in_pass'] !== '';
$subjectTpl = trim(setting('mail_reply_subject', ''));
if ($subjectTpl === '') {
    $subjectTpl = Mailer::defaultSubject();
}
$bodyTpl = (string) setting('mail_reply_template', '');
if (trim($bodyTpl) === '') {
    $bodyTpl = Mailer::defaultTemplate();
}
$lastAt = setting('mail_reply_last_at', '');
$lastStatus = setting('mail_reply_last_status', '');
$lastMessage = setting('mail_reply_last_message', '');

// 预览使用示例数据，不暴露真实留言邮箱；HTML 与纯文本两套占位符值通过 data 属性交给预览脚本。
$sampleVars = Mailer::buildVars(
    ['author_name' => '小明', 'content' => '这篇文章写得很清楚，感谢分享！'],
    ['author_name' => '博主', 'content' => '谢谢你的留言，欢迎常来交流。'],
    ['id' => 1, 'slug' => 'hello-banqiao', 'title' => '欢迎使用 Banqiao'],
    1
);
$previewSubject = Mailer::renderSubject($subjectTpl, $sampleVars['plain']);
$previewHtml = strtr($bodyTpl, $sampleVars['html']);
$sampleHtmlJson = (string) json_encode($sampleVars['html'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$sampleTextJson = (string) json_encode($sampleVars['plain'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
?>
<?php // 页面唯一 h1 供读屏识别当前页；视觉上与其余六项共用同一组七段胶囊切换，当前页滑块停在第五项。 ?>
<h1 class="sr-only">邮件自动回复</h1>
<div class="page-head">
  <div>
    <?php echo admin_settings_nav('mail-reply'); ?>
    <p>当前状态：<?php echo $enabled ? '已开启' : '未开启'; ?>，SMTP 发信配置<?php echo Mailer::isConfigured() ? '已完整' : '未完整'; ?>；开启后游客填写邮箱且留言被博主回复时，将自动发送回复提醒邮件。</p>
  </div>
</div>

<?php // 总开关卡片：独立表单拨动即保存，开启前要求 SMTP 配置完整。 ?>
<section class="panel glass-card settings-card mail-switch-card" aria-labelledby="mail-switch-title">
  <h2 class="panel-title" id="mail-switch-title">邮件自动回复</h2>
  <p class="panel-desc">当游客留言填写了电子邮箱，并且该留言被博主回复时，系统会向游客邮箱发送一封回复提醒邮件；邮件主题、模板与样式可在下方自行修改并实时预览。</p>
  <form method="post" action="<?php echo e(admin_url('mail-reply')); ?>" data-autosubmit>
    <?php echo csrf_field(); ?>
    <input type="hidden" name="action" value="save_switch">
    <div class="style-switch-list">
      <div class="style-switch-item">
        <div class="style-switch-text">
          <h3 class="style-switch-title" id="mail-enable-label">启用回复邮件提醒</h3>
          <p class="style-switch-desc" id="mail-enable-desc">仅在博主回复（后台登录状态或博主邮箱回复）且被回复留言留有有效邮箱时发送；不填写邮箱的游客不会收到邮件。</p>
        </div>
        <div class="style-segment" role="radiogroup" aria-labelledby="mail-enable-label" aria-describedby="mail-enable-desc">
          <input class="style-segment-input" id="mail-enable-off" name="mail_reply_enabled" type="radio" value="0"<?php echo !$enabled ? ' checked' : ''; ?>>
          <label class="style-segment-option" for="mail-enable-off">关闭</label>
          <input class="style-segment-input" id="mail-enable-on" name="mail_reply_enabled" type="radio" value="1"<?php echo $enabled ? ' checked' : ''; ?>>
          <label class="style-segment-option" for="mail-enable-on">开启</label>
          <span class="style-segment-slider" aria-hidden="true"></span>
        </div>
      </div>
    </div>
  </form>
  <?php if ($lastAt !== ''): ?>
    <p class="mail-last-status <?php echo $lastStatus === 'success' ? 'is-ok' : 'is-error'; ?>">最近一次邮件发送（<?php echo e(format_date($lastAt, 'Y-m-d H:i')); ?>）：<?php echo e($lastMessage); ?></p>
  <?php endif; ?>
</section>

<?php // 收发信配置表单：左侧 SMTP 发信服务器，右侧 POP3 / IMAP 收信服务器；两卡片等高对齐。 ?>
<form method="post" action="<?php echo e(admin_url('mail-reply')); ?>">
  <?php echo csrf_field(); ?>
  <input type="hidden" name="action" value="save_mail">
  <div class="two-col mail-config-grid">
    <section class="panel glass-card settings-card mail-smtp-card" aria-labelledby="mail-smtp-title">
      <h2 class="panel-title" id="mail-smtp-title">SMTP 发信设置</h2>
      <p class="panel-desc">用于发送博主回复提醒邮件。QQ / 163 等邮箱请在邮箱设置中开启 SMTP 服务并填写“授权码”，不要填写登录密码。</p>
      <div class="form-grid">
        <div class="form-field">
          <label for="mail-smtp-host">SMTP 服务器 <span class="required">*</span></label>
          <input id="mail-smtp-host" name="mail_smtp_host" type="text" maxlength="120" required value="<?php echo e((string) $cfg['smtp_host']); ?>" placeholder="例如：smtp.qq.com">
        </div>
        <div class="form-field">
          <label for="mail-smtp-port">SMTP 端口 <span class="required">*</span></label>
          <input id="mail-smtp-port" name="mail_smtp_port" type="number" min="1" max="65535" required value="<?php echo (int) $cfg['smtp_port']; ?>">
        </div>
        <div class="form-field">
          <label for="mail-smtp-secure">加密方式</label>
          <select id="mail-smtp-secure" name="mail_smtp_secure">
            <option value="ssl"<?php echo $cfg['smtp_secure'] === 'ssl' ? ' selected' : ''; ?>>SSL（通常端口 465）</option>
            <option value="tls"<?php echo $cfg['smtp_secure'] === 'tls' ? ' selected' : ''; ?>>STARTTLS（通常端口 587）</option>
            <option value="none"<?php echo $cfg['smtp_secure'] === 'none' ? ' selected' : ''; ?>>不加密（通常端口 25）</option>
          </select>
        </div>
        <div class="form-field">
          <label for="mail-smtp-user">SMTP 账号</label>
          <input id="mail-smtp-user" name="mail_smtp_user" type="text" maxlength="120" value="<?php echo e((string) $cfg['smtp_user']); ?>" autocomplete="off" placeholder="例如：your@qq.com">
        </div>
        <div class="form-field form-field-full">
          <label for="mail-smtp-pass">SMTP 密码 / 授权码</label>
          <input id="mail-smtp-pass" name="mail_smtp_pass" type="password" maxlength="200" value="" autocomplete="new-password" placeholder="<?php echo $smtpPassSaved ? '已保存，留空保持原密码不变' : '请输入邮箱授权码或密码'; ?>">
          <p class="field-hint"><?php echo $smtpPassSaved ? '已保存密码/授权码，留空保存不会覆盖原值；填写新值则替换。' : 'QQ / 163 邮箱请填写授权码，不是邮箱登录密码。'; ?></p>
        </div>
        <div class="form-field">
          <label for="mail-from-email">发件人邮箱</label>
          <input id="mail-from-email" name="mail_from_email" type="email" maxlength="120" value="<?php echo e((string) $cfg['from_email']); ?>" placeholder="留空默认使用 SMTP 账号">
        </div>
        <div class="form-field">
          <label for="mail-from-name">发件人名称</label>
          <input id="mail-from-name" name="mail_from_name" type="text" maxlength="60" value="<?php echo e((string) $cfg['from_name']); ?>" placeholder="留空使用站点名称">
        </div>
      </div>
      <div class="style-form-actions">
        <button class="glass-btn" type="submit" name="submit_action" value="test_smtp">测试发信连接</button>
        <button class="glass-btn glass-btn-primary" type="submit" name="submit_action" value="save_mail">保存邮件配置</button>
      </div>
    </section>

    <section class="panel glass-card settings-card mail-in-card" aria-labelledby="mail-in-title">
      <h2 class="panel-title" id="mail-in-title">POP3 / IMAP 收信设置</h2>
      <p class="panel-desc">记录邮箱收信服务器与账号规则，用于与发信配置统一管理及测试收信连接；回复提醒只使用左侧 SMTP 配置发信。</p>
      <div class="form-grid">
        <div class="form-field">
          <label for="mail-in-protocol">收信协议</label>
          <select id="mail-in-protocol" name="mail_in_protocol">
            <option value="imap"<?php echo $cfg['in_protocol'] === 'imap' ? ' selected' : ''; ?>>IMAP</option>
            <option value="pop3"<?php echo $cfg['in_protocol'] === 'pop3' ? ' selected' : ''; ?>>POP3</option>
          </select>
        </div>
        <div class="form-field">
          <label for="mail-in-host">收信服务器</label>
          <input id="mail-in-host" name="mail_in_host" type="text" maxlength="120" value="<?php echo e((string) $cfg['in_host']); ?>" placeholder="例如：imap.qq.com">
        </div>
        <div class="form-field">
          <label for="mail-in-port">收信端口</label>
          <input id="mail-in-port" name="mail_in_port" type="number" min="1" max="65535" required value="<?php echo (int) $cfg['in_port']; ?>">
        </div>
        <div class="form-field">
          <label for="mail-in-secure">加密方式</label>
          <select id="mail-in-secure" name="mail_in_secure">
            <option value="ssl"<?php echo $cfg['in_secure'] === 'ssl' ? ' selected' : ''; ?>>SSL（IMAP 993 / POP3 995）</option>
            <option value="tls"<?php echo $cfg['in_secure'] === 'tls' ? ' selected' : ''; ?>>STARTTLS（IMAP 143 / POP3 110）</option>
            <option value="none"<?php echo $cfg['in_secure'] === 'none' ? ' selected' : ''; ?>>不加密</option>
          </select>
        </div>
        <div class="form-field">
          <label for="mail-in-user">收信账号</label>
          <input id="mail-in-user" name="mail_in_user" type="text" maxlength="120" value="<?php echo e((string) $cfg['in_user']); ?>" autocomplete="off" placeholder="例如：your@qq.com">
        </div>
        <div class="form-field">
          <label for="mail-in-pass">收信密码 / 授权码</label>
          <input id="mail-in-pass" name="mail_in_pass" type="password" maxlength="200" value="" autocomplete="new-password" placeholder="<?php echo $inPassSaved ? '已保存，留空保持原密码不变' : '请输入邮箱授权码或密码'; ?>">
        </div>
      </div>
      <p class="field-hint">常用参考：QQ 邮箱 IMAP `imap.qq.com:993` / POP3 `pop.qq.com:995`；163 邮箱 `imap.163.com:993` / `pop.163.com:995`，具体以邮箱服务商说明为准。</p>
      <div class="style-form-actions">
        <button class="glass-btn" type="submit" name="submit_action" value="test_incoming">测试收信连接</button>
        <button class="glass-btn glass-btn-primary" type="submit" name="submit_action" value="save_mail">保存邮件配置</button>
      </div>
    </section>
  </div>
</form>

<?php // 邮件主题、HTML 模板与实时预览：左侧编辑主题与模板，右侧 iframe 实时渲染，可恢复默认模板。 ?>
<section class="panel glass-card settings-card mail-template-card" aria-labelledby="mail-template-title">
  <h2 class="panel-title" id="mail-template-title">回复邮件预览与样式</h2>
  <p class="panel-desc">可自行编辑邮件主题与 HTML 模板（含内联样式）；右侧实时预览渲染效果。模板中可使用以下占位符：<code>{guest_name}</code>、<code>{post_title}</code>、<code>{original_comment}</code>、<code>{reply_content}</code>、<code>{reply_author}</code>、<code>{reply_time}</code>、<code>{site_name}</code>、<code>{site_url}</code>、<code>{post_url}</code>。</p>
  <form class="mail-template-form" id="mail-template-form" method="post" action="<?php echo e(admin_url('mail-reply')); ?>" data-mail-preview-form data-sample-html="<?php echo e($sampleHtmlJson); ?>" data-sample-text="<?php echo e($sampleTextJson); ?>">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="action" value="save_template">
    <div class="mail-template-grid">
      <div class="mail-template-editor">
        <div class="form-field">
          <label for="mail-reply-subject">邮件主题</label>
          <input id="mail-reply-subject" name="mail_reply_subject" type="text" maxlength="120" required value="<?php echo e($subjectTpl); ?>" placeholder="例如：你在《{post_title}》的留言有新回复">
        </div>
        <div class="form-field">
          <label for="mail-reply-template">邮件 HTML 模板</label>
          <textarea id="mail-reply-template" name="mail_reply_template" rows="14" required spellcheck="false"><?php echo e($bodyTpl); ?></textarea>
        </div>
      </div>
      <div class="mail-template-preview" aria-live="off">
        <div class="mail-preview-head">
          <span class="mail-preview-label">邮件预览</span>
          <span class="mail-preview-subject" id="mail-preview-subject"><?php echo e($previewSubject); ?></span>
        </div>
        <iframe class="mail-preview-frame" id="mail-preview-frame" title="回复邮件预览" sandbox="" srcdoc="<?php echo e($previewHtml); ?>"></iframe>
        <p class="mail-preview-hint">预览使用示例留言数据，保存后实际邮件将按访客真实留言渲染。</p>
      </div>
    </div>
    <div class="style-form-actions">
      <button class="glass-btn" type="submit" name="reset_template" value="1" formnovalidate>恢复默认模板</button>
      <button class="glass-btn glass-btn-primary" type="submit">保存模板与样式</button>
    </div>
  </form>
</section>