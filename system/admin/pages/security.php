<?php
/**
 * 后台“网站安全”设置页面（system/admin/pages/security.php）。
 *
 * 入口：位于“样式与功能”页头胶囊分段按钮第六项“网站安全”，侧栏不单列入口。
 * 功能：
 * 1. 登录验证码：开启后后台登录页必须输入图形验证码；
 * 2. 评论验证码：开启后未登录访客在前台提交评论必须输入图形验证码（已登录管理员回复时跳过）；
 * 3. 调试模式：开启后在页面直接显示 PHP 错误与警告，方便排查问题；
 * 4. 后台 IP 地区限制：开启后只有填写的地区（如“四川”“中国”）的 IP 才能访问后台并登录；
 *    通过公网 IP 归属地接口判断，无法查询归属地或不在范围内一律拒绝。
 *
 * @package Banqiao\Admin
 */

declare(strict_types=1);
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

use Banqiao\Csrf;
use Banqiao\Security;

// ---------- 表单提交处理 ----------

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    // 所有写操作必须校验 CSRF，防止跨站伪造修改安全开关或地区限制。
    Csrf::requireValid();
    $action = post_str('action');

    if ($action === 'save_switch') {
        $switch = post_str('switch');
        // 三个开关的无线电字段名均为 security_{switch}：读取对应字段值，'1' 为开启，其余统一按关闭处理。
        $value = post_str('security_' . $switch) === '1' ? '1' : '0';
        // 白名单映射：只允许修改三个已定义的安全开关，避免任意设置键被写入。
        $map = [
            'login_captcha' => ['security_login_captcha', '登录验证码'],
            'comment_captcha' => ['security_comment_captcha', '评论验证码'],
            'debug_mode' => ['security_debug_mode', '调试模式'],
        ];
        if (!array_key_exists($switch, $map)) {
            redirect(admin_url('security'));
        }
        [$key, $label] = $map[$switch];
        set_setting($key, $value);
        if ($switch === 'debug_mode') {
            flash('success', $value === '1' ? '调试模式已开启：页面将直接显示 PHP 错误信息，排查完成后请及时关闭。' : '调试模式已关闭。');
        } else {
            flash('success', $label . ($value === '1' ? '已开启。' : '已关闭。'));
        }
        redirect(admin_url('security'));
    }

    if ($action === 'save_region_switch') {
        $enable = post_str('security_admin_region_enabled') === '1';
        if (!$enable) {
            set_setting('security_admin_region_enabled', '0');
            flash('success', '后台 IP 地区限制已关闭。');
            redirect(admin_url('security'));
        }
        $keywords = Security::regionKeywords(setting('security_admin_region', ''));
        if ($keywords === []) {
            set_setting('security_admin_region_enabled', '0');
            flash('error', '请先在下方填写允许的地区（例如：四川 或 中国）并保存，再开启后台 IP 地区限制。');
            redirect(admin_url('security'));
        }
        // 开启前校验当前管理员 IP 是否在允许地区内，避免开启后把自己锁在后台之外。
        $check = Security::evaluateCurrentIp($keywords);
        if ($check['allowed'] !== true) {
            set_setting('security_admin_region_enabled', '0');
            flash('error', $check['message'] . ' 为避免你无法再登录后台，地区限制未开启。');
            redirect(admin_url('security'));
        }
        set_setting('security_admin_region_enabled', '1');
        flash('success', '后台 IP 地区限制已开启。' . $check['message']);
        redirect(admin_url('security'));
    }

    if ($action === 'save_region') {
        $rawInput = post_str('security_admin_region');
        // 检测当前 IP：直接使用输入框中的地区进行判断，不保存设置，方便开启前先确认。
        if (post_str('submit_action') === 'test_region') {
            $keywords = Security::regionKeywords($rawInput);
            if ($keywords === []) {
                flash('error', '请先填写允许的地区（例如：四川 或 中国），再检测当前 IP。');
                redirect(admin_url('security'));
            }
            $check = Security::evaluateCurrentIp($keywords);
            flash($check['allowed'] ? 'success' : 'error', '地区检测结果：' . $check['message']);
            redirect(admin_url('security'));
        }

        $region = (string) preg_replace('/\s+/u', ' ', trim($rawInput));
        $errors = [];
        if (mb_strlen($region, 'UTF-8') > 120) {
            $errors[] = '允许的地区不能超过 120 个字符。';
        }
        if (preg_match('/[\x00-\x1F\x7F<>]/u', $region) === 1) {
            $errors[] = '地区内容包含不支持的字符。';
        }
        $keywords = Security::regionKeywords($region);
        if (count($keywords) > 10) {
            $errors[] = '最多可填写 10 个地区关键词。';
        }
        $enabled = setting('security_admin_region_enabled', '0') === '1';
        if ($enabled && $keywords === []) {
            $errors[] = '地区限制已开启，允许的地区不能为空；如需清空请先关闭地区限制。';
        }
        if ($errors !== []) {
            flash('error', implode(' ', $errors));
            redirect(admin_url('security'));
        }
        // 地区限制已开启时：修改地区也要确保当前管理员 IP 仍在新地区内，防止保存后立即被拒绝访问。
        if ($enabled) {
            $check = Security::evaluateCurrentIp($keywords);
            if ($check['allowed'] !== true) {
                flash('error', $check['message'] . ' 新地区未保存，避免你无法登录后台。');
                redirect(admin_url('security'));
            }
        }
        set_setting('security_admin_region', $region);
        flash('success', $enabled ? '允许的地区已更新并立即生效。' : '允许的地区已保存（地区限制当前未开启）。');
        redirect(admin_url('security'));
    }

    redirect(admin_url('security'));
}

// ---------- 页面数据读取 ----------

$loginCaptchaOn = Security::isLoginCaptchaEnabled();
$commentCaptchaOn = Security::isCommentCaptchaEnabled();
$debugModeOn = Security::isDebugMode();
$regionStatus = Security::adminRegionStatus();
$regionRaw = setting('security_admin_region', '');
$currentIp = $regionStatus['ip'] !== '' ? (string) $regionStatus['ip'] : Security::clientIp();
$statusSummary = '登录验证码：' . ($loginCaptchaOn ? '开启' : '关闭')
    . ' · 评论验证码：' . ($commentCaptchaOn ? '开启' : '关闭')
    . ' · 调试模式：' . ($debugModeOn ? '开启' : '关闭')
    . ' · 后台地区限制：' . ($regionStatus['restricted'] ? '仅允许 ' . implode('、', $regionStatus['keywords']) : '未开启');
?>
<?php // 页面唯一 h1 供读屏识别当前页；视觉上与其余六项共用七段胶囊切换，当前页滑块停在第六项。 ?>
<h1 class="sr-only">网站安全</h1>
<div class="page-head">
  <div>
    <?php echo admin_settings_nav('security'); ?>
    <p>当前状态：<?php echo e($statusSummary); ?>。所有开关拨动即自动保存生效。</p>
  </div>
</div>

<?php // 两栏布局：左侧为验证码与调试开关卡片，右侧为后台 IP 地区限制卡片；窄屏自动改为上下单列。 ?>
<div class="security-grid">
  <section class="panel glass-card settings-card" aria-labelledby="security-switch-title">
    <h2 class="panel-title" id="security-switch-title">验证码与调试</h2>
    <p class="panel-desc">登录验证码与评论验证码使用内联 SVG 图形验证码，不依赖服务器 GD 扩展；调试模式仅用于排查问题，请在排查完成后关闭。</p>

    <?php // 登录验证码：独立表单拨动即保存，开启后后台登录页增加图形验证码输入。 ?>
    <form class="security-switch-form" method="post" action="<?php echo e(admin_url('security')); ?>" data-autosubmit>
      <?php echo csrf_field(); ?>
      <input type="hidden" name="action" value="save_switch">
      <input type="hidden" name="switch" value="login_captcha">
      <div class="style-switch-item">
        <div class="style-switch-text">
          <h3 class="style-switch-title" id="sec-login-captcha-label">登录验证码</h3>
          <p class="style-switch-desc" id="sec-login-captcha-desc">开启后，后台登录页必须填写图形验证码，验证码 5 分钟内有效且提交一次后立即失效。</p>
        </div>
        <div class="style-segment" role="radiogroup" aria-labelledby="sec-login-captcha-label" aria-describedby="sec-login-captcha-desc">
          <input class="style-segment-input" id="sec-login-captcha-off" name="security_login_captcha" type="radio" value="0"<?php echo !$loginCaptchaOn ? ' checked' : ''; ?>>
          <label class="style-segment-option" for="sec-login-captcha-off">关闭</label>
          <input class="style-segment-input" id="sec-login-captcha-on" name="security_login_captcha" type="radio" value="1"<?php echo $loginCaptchaOn ? ' checked' : ''; ?>>
          <label class="style-segment-option" for="sec-login-captcha-on">开启</label>
          <span class="style-segment-slider" aria-hidden="true"></span>
        </div>
      </div>
    </form>

    <?php // 评论验证码：开启后未登录访客在前台提交评论必须填写图形验证码，已登录管理员回复时跳过。 ?>
    <form class="security-switch-form" method="post" action="<?php echo e(admin_url('security')); ?>" data-autosubmit>
      <?php echo csrf_field(); ?>
      <input type="hidden" name="action" value="save_switch">
      <input type="hidden" name="switch" value="comment_captcha">
      <div class="style-switch-item">
        <div class="style-switch-text">
          <h3 class="style-switch-title" id="sec-comment-captcha-label">评论验证码</h3>
          <p class="style-switch-desc" id="sec-comment-captcha-desc">开启后，未登录访客在前台文章页提交留言或回复时必须填写图形验证码；已登录管理员回复留言时自动跳过。</p>
        </div>
        <div class="style-segment" role="radiogroup" aria-labelledby="sec-comment-captcha-label" aria-describedby="sec-comment-captcha-desc">
          <input class="style-segment-input" id="sec-comment-captcha-off" name="security_comment_captcha" type="radio" value="0"<?php echo !$commentCaptchaOn ? ' checked' : ''; ?>>
          <label class="style-segment-option" for="sec-comment-captcha-off">关闭</label>
          <input class="style-segment-input" id="sec-comment-captcha-on" name="security_comment_captcha" type="radio" value="1"<?php echo $commentCaptchaOn ? ' checked' : ''; ?>>
          <label class="style-segment-option" for="sec-comment-captcha-on">开启</label>
          <span class="style-segment-slider" aria-hidden="true"></span>
        </div>
      </div>
    </form>

    <?php // 调试模式：开启后在引导阶段显示 PHP 全部错误与警告。 ?>
    <form class="security-switch-form" method="post" action="<?php echo e(admin_url('security')); ?>" data-autosubmit>
      <?php echo csrf_field(); ?>
      <input type="hidden" name="action" value="save_switch">
      <input type="hidden" name="switch" value="debug_mode">
      <div class="style-switch-item">
        <div class="style-switch-text">
          <h3 class="style-switch-title" id="sec-debug-label">调试模式</h3>
          <p class="style-switch-desc" id="sec-debug-desc">开启后前台与后台页面直接显示 PHP 错误与警告信息，方便定位问题；网站正常运行时请保持关闭。</p>
        </div>
        <div class="style-segment" role="radiogroup" aria-labelledby="sec-debug-label" aria-describedby="sec-debug-desc">
          <input class="style-segment-input" id="sec-debug-off" name="security_debug_mode" type="radio" value="0"<?php echo !$debugModeOn ? ' checked' : ''; ?>>
          <label class="style-segment-option" for="sec-debug-off">关闭</label>
          <input class="style-segment-input" id="sec-debug-on" name="security_debug_mode" type="radio" value="1"<?php echo $debugModeOn ? ' checked' : ''; ?>>
          <label class="style-segment-option" for="sec-debug-on">开启</label>
          <span class="style-segment-slider" aria-hidden="true"></span>
        </div>
      </div>
    </form>
  </section>

  <section class="panel glass-card settings-card" aria-labelledby="security-region-title">
    <h2 class="panel-title" id="security-region-title">后台 IP 地区限制</h2>
    <p class="panel-desc">开启后，只有填入地区的 IP 才能打开并登录后台。例如填入“四川”，只有四川 IP 能登录；填入“中国”，只有中国 IP 能登录。归属地通过公网 IP 接口查询，无法获取归属地时默认拒绝访问。</p>

    <?php // 地区限制总开关：开启前要求已保存地区且当前管理员 IP 在允许范围内，避免把自己锁在后台之外。 ?>
    <form class="security-switch-form" method="post" action="<?php echo e(admin_url('security')); ?>" data-autosubmit>
      <?php echo csrf_field(); ?>
      <input type="hidden" name="action" value="save_region_switch">
      <div class="style-switch-item">
        <div class="style-switch-text">
          <h3 class="style-switch-title" id="sec-region-switch-label">启用后台 IP 地区限制</h3>
          <p class="style-switch-desc" id="sec-region-switch-desc">开启后，不在允许地区的 IP 打开后台将看到拒绝提示，已登录会话也会立即退出；关闭后所有地区均可正常访问后台。</p>
        </div>
        <div class="style-segment" role="radiogroup" aria-labelledby="sec-region-switch-label" aria-describedby="sec-region-switch-desc">
          <input class="style-segment-input" id="sec-region-off" name="security_admin_region_enabled" type="radio" value="0"<?php echo !$regionStatus['restricted'] ? ' checked' : ''; ?>>
          <label class="style-segment-option" for="sec-region-off">关闭</label>
          <input class="style-segment-input" id="sec-region-on" name="security_admin_region_enabled" type="radio" value="1"<?php echo $regionStatus['restricted'] ? ' checked' : ''; ?>>
          <label class="style-segment-option" for="sec-region-on">开启</label>
          <span class="style-segment-slider" aria-hidden="true"></span>
        </div>
      </div>
    </form>

    <?php // 允许地区表单：保存地区关键词，并可检测当前访问 IP 的归属地是否符合填写的地区。 ?>
    <form class="security-region-form" method="post" action="<?php echo e(admin_url('security')); ?>">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="action" value="save_region">
      <div class="form-field">
        <label for="security-admin-region">允许的地区</label>
        <input id="security-admin-region" name="security_admin_region" type="text" maxlength="120" value="<?php echo e($regionRaw); ?>" placeholder="例如：四川 或 中国，多个地区用逗号分隔">
        <p class="field-hint">支持填写国家、省份或城市，例如“四川”“成都”“中国”；多个地区用逗号、顿号或空格分隔（最多 10 个）。保存后点击“检测当前 IP”可确认当前 IP 归属地是否在允许范围内。</p>
      </div>
      <?php if ($regionStatus['restricted']): ?>
        <p class="security-ip-status <?php echo $regionStatus['allowed'] ? 'is-ok' : 'is-error'; ?>"><?php echo e((string) $regionStatus['message']); ?></p>
      <?php else: ?>
        <p class="security-ip-status">当前访问 IP：<?php echo e($currentIp !== '' ? $currentIp : '未识别'); ?>；归属地查询将在开启地区限制或点击“检测当前 IP”时进行。</p>
      <?php endif; ?>
      <div class="style-form-actions">
        <button class="glass-btn" type="submit" name="submit_action" value="test_region">检测当前 IP</button>
        <button class="glass-btn glass-btn-primary" type="submit">保存地区设置</button>
      </div>
    </form>
  </section>
</div>