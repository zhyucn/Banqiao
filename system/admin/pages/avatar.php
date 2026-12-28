<?php
/**
 * 后台“Gravatar 头像”页面。
 *
 * 入口：通过“样式与功能”页头的胶囊分段按钮“样式与功能 / Gravatar 头像 / 友情链接 / 评论安全 / 邮件自动回复 / 网站安全”切换进入，侧栏不单列入口；访问本页时侧栏高亮“样式与功能”。
 * 功能：开启/关闭全站 Gravatar 头像、设置作者头像使用的邮箱、在默认源与自定义源之间切换当前头像源，
 * 并可新增或删除自定义头像源地址（默认源 https://cravatar.cn/avatar/ 固定保留不可删除）。
 * 开启后前台作者卡片与填写邮箱的游客评论头像自动使用所选头像源，未填写邮箱的评论仍显示昵称首字符。
 *
 * @package Banqiao\Admin
 */

declare(strict_types=1);
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

use Banqiao\Csrf;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    // 所有写操作必须校验 CSRF，防止跨站伪造头像开关或头像源地址。
    Csrf::requireValid();
    $section = post_str('section');

    if ($section === 'gravatar') {
        $action = post_str('action', 'save');

        // 添加自定义头像源：校验 URL 合法性、去重与数量上限，保存后自动设为当前使用源。
        if ($action === 'add') {
            $newSource = gravatar_normalize_source(post_str('new_source'));
            if ($newSource === null) {
                flash('error', '头像源地址无效，请输入不含查询串的 http:// 或 https:// 地址。');
                redirect(admin_url('avatar'));
            }
            $custom = gravatar_custom_sources();
            if ($newSource === gravatar_default_source() || in_array($newSource, $custom, true)) {
                flash('error', '这个头像源地址已经存在，无需重复添加。');
                redirect(admin_url('avatar'));
            }
            if (count($custom) >= 10) {
                flash('error', '自定义头像源最多添加 10 个，请先删除不再使用的地址。');
                redirect(admin_url('avatar'));
            }
            $custom[] = $newSource;
            set_setting('gravatar_custom_sources', (string) json_encode($custom, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            set_setting('gravatar_source', $newSource);
            flash('success', '已添加头像源地址并设为当前使用。');
            redirect(admin_url('avatar'));
        }

        // 删除自定义头像源：默认源不可删除；若删除的是当前源，则自动回退到默认源。
        if ($action === 'delete') {
            $target = gravatar_normalize_source(post_str('source'));
            $custom = gravatar_custom_sources();
            if ($target === null || $target === gravatar_default_source() || !in_array($target, $custom, true)) {
                flash('error', '只能删除已添加的自定义头像源地址。');
                redirect(admin_url('avatar'));
            }
            $custom = array_values(array_filter($custom, static fn (string $item): bool => $item !== $target));
            set_setting('gravatar_custom_sources', (string) json_encode($custom, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            if (gravatar_active_source() === $target) {
                set_setting('gravatar_source', gravatar_default_source());
            }
            flash('success', '自定义头像源已删除。');
            redirect(admin_url('avatar'));
        }

        // 保存设置：功能开关只接受 '1' 开启；作者邮箱留空时回退到首个管理员邮箱；当前源必须属于可用源列表。
        $enabled = post_str('gravatar_enabled') === '1' ? '1' : '0';
        $authorEmail = trim(post_str('gravatar_author_email'));
        if ($authorEmail !== '' && filter_var($authorEmail, FILTER_VALIDATE_EMAIL) === false) {
            flash('error', '作者头像邮箱格式不正确，请填写有效邮箱或留空使用管理员邮箱。');
            redirect(admin_url('avatar'));
        }
        $selected = gravatar_normalize_source(post_str('gravatar_source'));
        if ($selected === null || !in_array($selected, gravatar_sources(), true)) {
            $selected = gravatar_default_source();
        }
        set_setting('gravatar_enabled', $enabled);
        set_setting('gravatar_author_email', $authorEmail);
        set_setting('gravatar_source', $selected);
        flash('success', 'Gravatar 头像设置已保存，前台已立即生效。');
        redirect(admin_url('avatar'));
    }

    // 未识别的分组直接回页面，避免静默写入任何设置。
    redirect(admin_url('avatar'));
}

// 读取当前设置并准备页面展示数据。
$enabledOn = gravatar_enabled();
$authorEmail = gravatar_author_email();
$sources = gravatar_sources();
$activeSource = gravatar_active_source();
$defaultSource = gravatar_default_source();
// 预览图使用当前作者邮箱与当前选中头像源拼接；邮箱无效时为空字符串，页面仅显示提示文字。
$previewUrl = gravatar_url($authorEmail, 128);
?>
<?php // 页面唯一 h1 供读屏识别当前页；视觉上与其余六项共用同一组七段胶囊切换，当前页滑块停在第二项。 ?>
<h1 class="sr-only">Gravatar 头像</h1>
<div class="page-head">
  <div>
    <?php echo admin_settings_nav('avatar'); ?>
    <p>开启后全站头像自动连接 Gravatar 头像源，游客评论填写邮箱时同样显示对应头像。</p>
  </div>
</div>

<?php // 两栏布局：左侧为头像功能开关、作者邮箱与头像源选择；右侧为添加自定义源与使用说明；窄屏改为单列。 ?>
<div class="avatar-layout">
  <?php // 主设置表单：统一保存开启状态、作者邮箱与当前使用头像源。 ?>
  <form class="panel glass-card settings-form avatar-main-card settings-card" method="post" action="<?php echo e(admin_url('avatar')); ?>">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="section" value="gravatar">
    <input type="hidden" name="action" value="save">
    <h2 class="panel-title">头像功能</h2>
    <p class="panel-desc">开启后使用所选头像源替换作者卡片头像，并为填写了邮箱的游客评论显示 Gravatar 头像。</p>

    <?php // 功能开关：复用样式页的分段滑块（关闭 / 开启），CSS 根据 value=1 是否选中平移滑块。 ?>
    <div class="style-switch-list">
      <div class="style-switch-item">
        <div class="style-switch-text">
          <h3 class="style-switch-title" id="avatar-enabled-label">Gravatar 头像</h3>
          <p class="style-switch-desc" id="avatar-enabled-desc">关闭时保持原有作者头像（或字符头像）与评论字符头像；开启后全站头像自动连接下方选中的头像源。</p>
        </div>
        <div class="style-segment" role="radiogroup" aria-labelledby="avatar-enabled-label" aria-describedby="avatar-enabled-desc">
          <?php // 选项一：关闭（值为 0）。 ?>
          <input class="style-segment-input" id="avatar-enabled-off" name="gravatar_enabled" type="radio" value="0"<?php echo !$enabledOn ? ' checked' : ''; ?>>
          <label class="style-segment-option" for="avatar-enabled-off">关闭</label>
          <?php // 选项二：开启（值为 1）。 ?>
          <input class="style-segment-input" id="avatar-enabled-on" name="gravatar_enabled" type="radio" value="1"<?php echo $enabledOn ? ' checked' : ''; ?>>
          <label class="style-segment-option" for="avatar-enabled-on">开启</label>
          <span class="style-segment-slider" aria-hidden="true"></span>
        </div>
      </div>
    </div>

    <?php // 作者邮箱与头像预览：邮箱用于拼接头像地址，右侧展示当前源按该邮箱生成的头像预览。 ?>
    <div class="avatar-email-row">
      <div class="form-field avatar-email-field">
        <label for="avatar-author-email">作者头像邮箱</label>
        <input id="avatar-author-email" name="gravatar_author_email" type="email" maxlength="120" value="<?php echo e($authorEmail); ?>" placeholder="留空则使用管理员邮箱">
        <p class="field-hint">用于作者卡片头像；留空时自动使用首个管理员账号邮箱。</p>
      </div>
      <div class="avatar-preview" aria-hidden="true">
        <?php if ($previewUrl !== ''): ?>
          <img src="<?php echo e($previewUrl); ?>" alt="" width="56" height="56" loading="lazy" referrerpolicy="no-referrer">
        <?php else: ?>
          <span class="avatar-preview-empty">无邮箱</span>
        <?php endif; ?>
      </div>
    </div>

    <?php // 头像源列表：默认源固定首位且不可删除，自定义源附带删除按钮（通过 form 属性提交到页面底部独立删除表单）。 ?>
    <fieldset class="avatar-sources">
      <legend>当前使用的头像源</legend>
      <?php foreach ($sources as $index => $source): ?>
        <?php $isCustom = $source !== $defaultSource; ?>
        <div class="avatar-source-row">
          <label class="avatar-source-option">
            <input name="gravatar_source" type="radio" value="<?php echo e($source); ?>"<?php echo $source === $activeSource ? ' checked' : ''; ?>>
            <span class="avatar-source-url"><?php echo e($source); ?></span>
            <span class="avatar-source-badge"><?php echo $isCustom ? '自定义' : '默认'; ?></span>
          </label>
          <?php if ($isCustom): ?>
            <?php // 删除按钮：不放在标签内，使用 form 属性关联到主表单外部的删除表单，避免表单嵌套。 ?>
            <button class="style-mini-btn avatar-source-del" type="submit" form="avatar-source-delete-<?php echo $index; ?>">删除</button>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
      <p class="field-hint">默认源为 <code><?php echo e($defaultSource); ?></code>；可自行添加其他兼容 Gravatar 协议的源地址（如 WeAvatar、官方 Gravatar），并在此选择当前使用的一个。</p>
    </fieldset>

    <?php // 主表单保存按钮：固定靠右，置于卡片内部。 ?>
    <div class="style-form-actions">
      <button class="style-mini-btn style-mini-btn-primary" type="submit">保存设置</button>
    </div>
  </form>

  <?php // 右侧栏：添加自定义源地址表单与使用说明卡片。 ?>
  <div class="avatar-side">
    <form class="panel glass-card avatar-add-card settings-card" method="post" action="<?php echo e(admin_url('avatar')); ?>">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="section" value="gravatar">
      <input type="hidden" name="action" value="add">
      <h2 class="panel-title">添加自定义头像源</h2>
      <p class="panel-desc">填入兼容 Gravatar 协议的源地址，添加后自动设为当前源。</p>
      <div class="form-field">
        <label for="avatar-new-source">新的源地址</label>
        <input id="avatar-new-source" name="new_source" type="url" maxlength="300" required placeholder="https://example.com/avatar/">
        <p class="field-hint">支持 http/https，自动补全末尾斜杠，最多 10 个。</p>
      </div>
      <div class="style-form-actions">
        <button class="style-mini-btn style-mini-btn-primary" type="submit">添加源地址</button>
      </div>
    </form>

    <section class="panel glass-card avatar-tip-card settings-card" aria-labelledby="avatar-tip-title">
      <h2 class="panel-title" id="avatar-tip-title">使用说明</h2>
      <ul class="avatar-tip-list">
        <li>开启后，作者卡片头像使用上方“作者头像邮箱”生成 Gravatar 头像，并优先于站点设置里的自定义头像地址。</li>
        <li>游客评论填写了邮箱且邮箱有效时，评论头像自动替换为 Gravatar 头像；未填写邮箱或关闭功能时仍显示昵称首字符头像。</li>
        <li>默认头像源为 <code>https://cravatar.cn/avatar/</code>，无需额外配置；自定义源可随时添加、切换或删除，删除当前源会自动回退默认源。</li>
      </ul>
    </section>
  </div>
</div>

<?php // 独立删除表单：承载 CSRF 与目标源地址，由主表单内对应自定义源的“删除”按钮通过 form 属性触发，并做二次确认。 ?>
<?php foreach ($sources as $index => $source): ?>
  <?php if ($source !== $defaultSource): ?>
    <form id="avatar-source-delete-<?php echo $index; ?>" class="avatar-inline-form" method="post" action="<?php echo e(admin_url('avatar')); ?>" data-confirm="确定删除这个自定义头像源地址吗？">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="section" value="gravatar">
      <input type="hidden" name="action" value="delete">
      <input type="hidden" name="source" value="<?php echo e($source); ?>">
    </form>
  <?php endif; ?>
<?php endforeach; ?>