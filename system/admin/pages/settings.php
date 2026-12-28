<?php
/**
 * 后台站点设置页面。
 *
 * 包含两部分：站点信息（站点标题、作者卡片、页脚左中右三栏文字、每页文章数），
 * 以及管理员密码修改。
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

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    Csrf::requireValid();
    $section = post_str('section');

    if ($section === 'site') {
        $errors = [];
        $siteTitle = post_str('site_title');
        $siteUrl = rtrim(post_str('site_url'), '/');
        $perPage = (int) post_str('posts_per_page', '8');
        $avatar = post_str('author_avatar');

        if ($siteTitle === '' || mb_strlen($siteTitle, 'UTF-8') > 80) {
            $errors[] = '站点标题不能为空，且不能超过 80 个字符。';
        }
        if (filter_var($siteUrl, FILTER_VALIDATE_URL) === false) {
            $errors[] = '站点地址必须是完整 URL，例如 https://knmo.cn。';
        }
        if ($perPage < 1 || $perPage > 30) {
            $errors[] = '每页文章数需在 1–30 之间。';
        }
        if ($avatar !== '') {
            $isHttp = filter_var($avatar, FILTER_VALIDATE_URL) !== false && preg_match('~^https?://~i', $avatar) === 1;
            $isLocal = str_starts_with($avatar, '/') && !str_starts_with($avatar, '//');
            if (!$isHttp && !$isLocal) {
                $errors[] = '作者头像需填写 http(s) 图片地址，或以 / 开头的站内路径（留空则显示字符头像）。';
            }
        }
        if ($errors !== []) {
            flash('error', implode(' ', $errors));
            redirect(admin_url('settings'));
        }

        $values = [
            'site_title' => $siteTitle,
            'site_subtitle' => mb_substr(post_str('site_subtitle'), 0, 120, 'UTF-8'),
            'site_url' => $siteUrl,
            'author_name' => mb_substr(post_str('author_name'), 0, 60, 'UTF-8'),
            'author_bio' => mb_substr(post_str('author_bio'), 0, 300, 'UTF-8'),
            'author_avatar' => $avatar,
            'footer_left_text' => mb_substr(str_replace(["\r\n", "\r"], "\n", post_str('footer_left_text')), 0, 500, 'UTF-8'),
            'footer_center_text' => mb_substr(str_replace(["\r\n", "\r"], "\n", post_str('footer_center_text')), 0, 500, 'UTF-8'),
            'footer_right_text' => mb_substr(str_replace(["\r\n", "\r"], "\n", post_str('footer_right_text')), 0, 500, 'UTF-8'),
            'posts_per_page' => (string) $perPage,
        ];
        foreach ($values as $k => $v) {
            set_setting($k, $v);
        }
        flash('success', '站点设置已保存。');
        redirect(admin_url('settings'));
    }

    if ($section === 'password') {
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['new_password2'] ?? '');
        $uid = (int) (Auth::user()['id'] ?? 0);
        $stmt = db()->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $uid]);
        $hash = (string) $stmt->fetchColumn();

        if (!password_verify($current, $hash)) {
            flash('error', '当前密码不正确，未修改密码。');
        } elseif (strlen($new) < 8) {
            flash('error', '新密码至少需要 8 位。');
        } elseif ($new !== $confirm) {
            flash('error', '两次输入的新密码不一致。');
        } else {
            $up = db()->prepare('UPDATE users SET password_hash = :h WHERE id = :id');
            $up->execute([':h' => password_hash($new, PASSWORD_DEFAULT), ':id' => $uid]);
            flash('success', '管理员密码已更新，下次登录请使用新密码。');
        }
        redirect(admin_url('settings'));
    }
    redirect(admin_url('settings'));
}

$v = static fn(string $key, string $default = ''): string => setting($key, $default);
// 左侧页脚回显：优先读取新设置 footer_left_text，未保存过时回退旧 footer_text（默认版权文字），避免升级后内容丢失。
$footerLeftValue = setting('footer_left_text', setting('footer_text', '© ' . date('Y') . ' ' . setting('site_title', 'Banqiao')));
$user = Auth::user();
?>
<div class="page-head">
  <div>
    <h1>站点设置</h1>
    <p>完善站点与作者信息，修改后前台立即生效。</p>
  </div>
</div>

<form class="panel glass-card settings-form" method="post" action="<?php echo e(admin_url('settings')); ?>">
  <?php echo csrf_field(); ?>
  <input type="hidden" name="section" value="site">
  <h2 class="panel-title">基础信息</h2>
  <div class="form-grid">
    <div class="form-field">
      <label for="set-site-title">站点标题</label>
      <input id="set-site-title" name="site_title" type="text" required maxlength="80" value="<?php echo e($v('site_title', 'Banqiao')); ?>">
    </div>
    <div class="form-field">
      <label for="set-site-subtitle">站点副标题</label>
      <input id="set-site-subtitle" name="site_subtitle" type="text" maxlength="120" value="<?php echo e($v('site_subtitle')); ?>">
    </div>
    <div class="form-field">
      <label for="set-site-url">站点地址</label>
      <input id="set-site-url" name="site_url" type="url" required value="<?php echo e($v('site_url')); ?>">
      <p class="field-hint">用于生成文章链接与 RSS，末尾不要带斜杠。</p>
    </div>
    <div class="form-field">
      <label for="set-posts-per-page">每页文章数（1–30）</label>
      <input id="set-posts-per-page" name="posts_per_page" type="number" min="1" max="30" required value="<?php echo e($v('posts_per_page', '8')); ?>">
    </div>
  </div>

  <h2 class="panel-title">作者卡片</h2>
  <div class="form-grid">
    <div class="form-field">
      <label for="set-author-name">作者显示名</label>
      <input id="set-author-name" name="author_name" type="text" maxlength="60" value="<?php echo e($v('author_name')); ?>">
    </div>
    <div class="form-field">
      <label for="set-author-avatar">头像地址（可选）</label>
      <input id="set-author-avatar" name="author_avatar" type="text" maxlength="300" value="<?php echo e($v('author_avatar')); ?>" placeholder="https://… 或 /users/uploads/avatar.jpg">
    </div>
    <div class="form-field form-field-full">
      <label for="set-author-bio">作者简介</label>
      <textarea id="set-author-bio" name="author_bio" rows="3" maxlength="300"><?php echo e($v('author_bio')); ?></textarea>
    </div>
  </div>

  <h2 class="panel-title">页脚与功能</h2>
  <?php // 页脚三栏自定义文字：左侧靠左顶格、中间居中、右侧靠右顶格，均支持换行与超链接。 ?>
  <div class="form-grid">
    <div class="form-field form-field-full">
      <label for="set-footer-left">页脚左侧区域（靠左对齐）</label>
      <textarea id="set-footer-left" name="footer_left_text" rows="2" maxlength="500" placeholder="例如：© 2026 Banqiao"><?php echo e($footerLeftValue); ?></textarea>
    </div>
    <div class="form-field form-field-full">
      <label for="set-footer-center">页脚中间区域（居中对齐）</label>
      <textarea id="set-footer-center" name="footer_center_text" rows="2" maxlength="500" placeholder="可留空，例如：保持好奇，持续记录"><?php echo e($v('footer_center_text')); ?></textarea>
    </div>
    <div class="form-field form-field-full">
      <label for="set-footer-right">页脚右侧区域（靠右对齐）</label>
      <textarea id="set-footer-right" name="footer_right_text" rows="2" maxlength="500" placeholder="可留空，例如：联系我"><?php echo e($v('footer_right_text')); ?></textarea>
    </div>
  </div>
  <p class="field-hint">三个区域分别位于页脚左侧、正中与右侧，均可自定义文字并支持换行；超链接可直接输入网址，或使用 <code>[文字](https://地址)</code>、<code>&lt;a href="https://地址"&gt;文字&lt;/a&gt;</code>，链接在新窗口打开。右侧区域文字靠右对齐，Sitemap 链接固定在页脚最右端不受影响。</p>
  <p class="field-hint">留言审核开关已移至“评论安全”，漂亮链接与 SEO 相关开关已移至“SEO优化”，可在“样式与功能”页头胶囊按钮中进入对应设置页。</p>

  <div class="form-actions">
    <button class="glass-btn glass-btn-primary" type="submit">保存站点设置</button>
  </div>
</form>

<form class="panel glass-card settings-form" method="post" action="<?php echo e(admin_url('settings')); ?>">
  <?php echo csrf_field(); ?>
  <input type="hidden" name="section" value="password">
  <h2 class="panel-title">修改管理员密码</h2>
  <p class="panel-desc">当前登录账号：<?php echo e((string) ($user['username'] ?? '')); ?>。修改后不会退出当前登录。</p>
  <div class="form-grid">
    <div class="form-field">
      <label for="set-current-password">当前密码</label>
      <input id="set-current-password" name="current_password" type="password" required autocomplete="current-password">
    </div>
    <div class="form-field">
      <label for="set-new-password">新密码（至少 8 位）</label>
      <input id="set-new-password" name="new_password" type="password" required minlength="8" autocomplete="new-password">
    </div>
    <div class="form-field">
      <label for="set-new-password2">确认新密码</label>
      <input id="set-new-password2" name="new_password2" type="password" required minlength="8" autocomplete="new-password">
    </div>
  </div>
  <div class="form-actions">
    <button class="glass-btn" type="submit">更新密码</button>
  </div>
</form>