<?php
/**
 * 后台“样式与功能”页面。
 *
 * 位置：侧栏导航位于“站点设置”上方，用于集中放置前台展示样式选项与网站背景设置；
 * 页头以胶囊分段按钮“样式与功能 / Gravatar 头像 / 友情链接 / 评论安全 / 邮件自动回复 / 网站安全 / SEO优化”切换七个设置页，当前页滑块平滑高亮；
 * 点击其它选项可进入头像设置、友情链接设置或评论安全设置页（侧栏不单列这些入口）。
 * 左侧上方卡片“前台样式”：两组二选一分段选择开关——标签样式（默认标签 / 彩色标签）、
 * 热力样式（默认日历 / 热力图日历）；四个外观拉杆——网站透明度、网站背景透明度、磨砂度、圆角大小；
 * 调整后点击卡片内小号“保存”按钮统一提交生效，“恢复默认”按钮一键还原默认样式（不删除背景图片与网站 Logo）。
 * 左侧下方卡片“作者头像框”：左右两半布局——左半保留 150×150 头像预览与“圆形头像框 / 正方形头像框”平滑分段选择按钮（拨动即自动保存生效）；右半为可自由拖动的“首页侧栏卡片排序”列表（分类 / 标签 / 日历 / 最新留言），拖放或按上下方向键调整顺序后自动保存生效。
 * 右侧上方卡片“更改背景图片”：上传整站背景图片（JPG/PNG/WebP/GIF，≤5 MB），提供上传按钮与移除按钮。
 * 右侧下方卡片“网站 Logo”：上传网站 Logo（JPG/PNG/WebP/GIF，≤5 MB）、移除 Logo，并提供“仅展示 Logo / 仅展示标题 / 两者都展示”平滑分段选择按钮，拨动即自动保存生效。
 *
 * @package Banqiao\Admin
 */

declare(strict_types=1);
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

use Banqiao\Csrf;
use Banqiao\ImageUpload;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    // 所有写操作必须校验 CSRF，防止跨站伪造样式选项或图片上传/移除请求。
    Csrf::requireValid();
    $section = post_str('section');

    if ($section === 'style') {
        // 操作类型：恢复默认按钮提交 action=reset，保存按钮提交 action=save；未携带时按保存处理，兼容旧表单。
        $action = post_str('action', 'save');
        if ($action === 'reset') {
            // 恢复默认：标签与日历回到默认样式，作者头像框回到圆形，首页侧栏卡片顺序恢复默认（分类 → 标签 → 日历 → 最新留言），四个外观拉杆回到最新默认值（网站透明度 100%、背景透明度 90%、磨砂度 20px、圆角 16px）；不改动背景图片与网站 Logo 本身。
            set_setting('tag_colorful', '0');
            set_setting('heat_style', '0');
            set_setting('author_avatar_shape', 'circle');
            set_setting('sidebar_order', implode(',', array_keys(sidebar_widget_labels())));
            set_setting('site_opacity', '100');
            set_setting('site_blur', '20');
            set_setting('site_radius', '16');
            set_setting('site_bg_opacity', '90');
            flash('success', '已恢复默认样式设置，前台已立即生效。');
            redirect(admin_url('style'));
        }
        // 两个单选组只接受 '1' 开启；其余值（包括 '0' 或缺失）统一按 '0' 关闭处理，避免非法值写入设置。
        $tagColorful = post_str('tag_colorful') === '1' ? '1' : '0';
        $heatStyle = post_str('heat_style') === '1' ? '1' : '0';
        // 四个外观拉杆：分别限制在页面标注的取值范围内，越界值自动夹紧后保存为整数字符串。
        $siteOpacity = max(30, min(100, (int) post_str('site_opacity', '100')));
        $siteBgOpacity = max(0, min(100, (int) post_str('site_bg_opacity', '90')));
        $siteBlur = max(0, min(40, (int) post_str('site_blur', '20')));
        $siteRadius = max(0, min(40, (int) post_str('site_radius', '16')));
        set_setting('tag_colorful', $tagColorful);
        set_setting('heat_style', $heatStyle);
        set_setting('site_opacity', (string) $siteOpacity);
        set_setting('site_bg_opacity', (string) $siteBgOpacity);
        set_setting('site_blur', (string) $siteBlur);
        set_setting('site_radius', (string) $siteRadius);
        flash('success', '样式设置已保存，前台已立即生效。');
        redirect(admin_url('style'));
    }

    if ($section === 'avatar_shape') {
        // 作者头像框形状：分段按钮只接受 circle 与 square，其余非法值一律回退圆形；拨动即通过 data-autosubmit 自动提交。
        $avatarShape = post_str('author_avatar_shape') === 'square' ? 'square' : 'circle';
        set_setting('author_avatar_shape', $avatarShape);
        flash('success', $avatarShape === 'square' ? '作者头像框已切换为正方形，前台已立即生效。' : '作者头像框已切换为圆形，前台已立即生效。');
        redirect(admin_url('style'));
    }

    if ($section === 'sidebar_order') {
        // 首页侧栏卡片排序：解析拖拽后提交的逗号分隔键名，只保留合法且不重复的卡片，缺失项按默认顺序补齐，防止提交不完整顺序导致卡片丢失。
        $allowedWidgets = array_keys(sidebar_widget_labels());
        $orderInput = post_str('sidebar_order');
        $widgetOrder = [];
        foreach (explode(',', $orderInput) as $widgetKey) {
            $widgetKey = trim($widgetKey);
            if (in_array($widgetKey, $allowedWidgets, true) && !in_array($widgetKey, $widgetOrder, true)) {
                $widgetOrder[] = $widgetKey;
            }
        }
        foreach ($allowedWidgets as $widgetKey) {
            if (!in_array($widgetKey, $widgetOrder, true)) {
                $widgetOrder[] = $widgetKey;
            }
        }
        set_setting('sidebar_order', implode(',', $widgetOrder));
        flash('success', '首页侧栏卡片顺序已保存，前台已立即生效。');
        redirect(admin_url('style'));
    }

    if ($section === 'background') {
        $action = post_str('action');
        // 背景图片统一存放在 users/uploads/background/ 下，设置项只保存文件名，避免路径穿越。
        $bgDir = BANQIAO_ROOT . '/users/uploads/background';
        $oldFile = basename(setting('site_background', ''));

        if ($action === 'remove') {
            // 移除：删除当前背景文件（仅限上传目录内的安全文件名），并清空设置项使前台回退默认背景。
            if ($oldFile !== '' && is_file($bgDir . '/' . $oldFile)) {
                @unlink($bgDir . '/' . $oldFile);
            }
            set_setting('site_background', '');
            flash('success', '背景图片已移除，前台已恢复默认珍珠白背景。');
            redirect(admin_url('style'));
        }

        if ($action === 'upload') {
            // 统一调用图片上传工具类完成大小、真实类型、目录权限与随机命名校验。
            $upload = ImageUpload::store('background_image', 'background', 'bg', '背景图片');
            if (!$upload['ok']) {
                flash('error', $upload['error']);
                redirect(admin_url('style'));
            }
            $newFile = $upload['filename'];
            // 上传新图后删除旧图，避免残留占用空间。
            if ($oldFile !== '' && $oldFile !== $newFile && is_file($bgDir . '/' . $oldFile)) {
                @unlink($bgDir . '/' . $oldFile);
            }
            set_setting('site_background', $newFile);
            flash('success', '背景图片已上传，前台已立即生效。');
            redirect(admin_url('style'));
        }
    }

    if ($section === 'logo') {
        $action = post_str('action');
        // 网站 Logo 统一存放在 users/uploads/logo/ 下，设置项 site_logo 只保存文件名，避免路径穿越。
        $logoDir = BANQIAO_ROOT . '/users/uploads/logo';
        $oldFile = basename(setting('site_logo', ''));

        if ($action === 'remove') {
            // 移除：删除当前 Logo 文件（仅限上传目录内的安全文件名），并清空设置项使前台页眉回退默认字母图标。
            if ($oldFile !== '' && is_file($logoDir . '/' . $oldFile)) {
                @unlink($logoDir . '/' . $oldFile);
            }
            set_setting('site_logo', '');
            flash('success', '网站 Logo 已移除，前台页眉已恢复默认字母图标。');
            redirect(admin_url('style'));
        }

        if ($action === 'upload') {
            // 统一调用图片上传工具类完成大小、真实类型、目录权限与随机命名校验。
            $upload = ImageUpload::store('logo_image', 'logo', 'logo', '网站 Logo');
            if (!$upload['ok']) {
                flash('error', $upload['error']);
                redirect(admin_url('style'));
            }
            $newFile = $upload['filename'];
            // 上传新 Logo 后删除旧 Logo，避免残留占用空间。
            if ($oldFile !== '' && $oldFile !== $newFile && is_file($logoDir . '/' . $oldFile)) {
                @unlink($logoDir . '/' . $oldFile);
            }
            set_setting('site_logo', $newFile);
            flash('success', '网站 Logo 已上传，前台页眉已立即生效。');
            redirect(admin_url('style'));
        }
    }

    if ($section === 'logo_display') {
        // Logo 展示方式：三选一（仅展示 Logo / 仅展示标题 / 两者都展示），非法值回退两者都展示；拨动即自动提交。
        $displayLabels = ['logo' => '仅展示 Logo', 'title' => '仅展示标题', 'both' => '两者都展示'];
        $logoDisplay = post_str('site_logo_display');
        if (!isset($displayLabels[$logoDisplay])) {
            $logoDisplay = 'both';
        }
        set_setting('site_logo_display', $logoDisplay);
        flash('success', 'Logo 展示方式已设置为“' . $displayLabels[$logoDisplay] . '”，前台已立即生效。');
        redirect(admin_url('style'));
    }

    // 未识别的分组直接回页面，避免静默写入任何设置。
    redirect(admin_url('style'));
}

// 读取当前选项状态：未保存过时默认关闭，保持升级后的前台样式与原版本一致。
$tagColorfulOn = setting('tag_colorful', '0') === '1';
$heatStyleOn = setting('heat_style', '0') === '1';
// 读取四个外观拉杆当前值：未保存过时使用默认 100% 透明度、90% 背景透明度、20px 磨砂度、16px 圆角，并夹紧到合法范围。
$siteOpacity = max(30, min(100, (int) setting('site_opacity', '100')));
$siteBgOpacity = max(0, min(100, (int) setting('site_bg_opacity', '90')));
$siteBlur = max(0, min(40, (int) setting('site_blur', '20')));
$siteRadius = max(0, min(40, (int) setting('site_radius', '16')));
// 读取当前背景图片 URL 与文件名（文件缺失时 URL 为空，后台显示“尚未上传”）。
$bgUrl = site_background_url();
$bgName = $bgUrl !== '' ? basename(setting('site_background', '')) : '';
// 读取作者头像框形状：未保存过时默认圆形；读取当前作者头像用于后台 150×150 实时预览。
$avatarShape = setting('author_avatar_shape', 'circle') === 'square' ? 'square' : 'circle';
$avatarSquareOn = $avatarShape === 'square';
$avatarPreviewName = (string) setting('author_name', (string) setting('site_title', 'Banqiao'));
$avatarPreviewFallback = trim(setting('author_avatar', ''));
$avatarPreviewGravatar = gravatar_enabled() ? gravatar_url(gravatar_author_email(), 176) : '';
$avatarPreviewUrl = $avatarPreviewGravatar !== '' ? $avatarPreviewGravatar : $avatarPreviewFallback;
$avatarPreviewChar = initial_char($avatarPreviewName);
// 首页侧栏卡片当前排序与中文名称映射：用于后台作者头像框右半部分的拖动排序列表。
$sidebarOrder = sidebar_widget_order();
$sidebarLabels = sidebar_widget_labels();
// 读取网站 Logo URL、文件名与展示方式：未上传时页面显示占位提示，展示方式未保存过时默认两者都展示。
$logoUrl = site_logo_url();
$logoName = $logoUrl !== '' ? basename(setting('site_logo', '')) : '';
$logoDisplay = setting('site_logo_display', 'both');
if (!in_array($logoDisplay, ['logo', 'title', 'both'], true)) {
    $logoDisplay = 'both';
}
?>
<?php // 页面唯一 h1 供读屏识别当前页；视觉上用胶囊分段按钮在七个设置页之间切换，当前页滑块停在左侧第一项。 ?>
<h1 class="sr-only">样式与功能</h1>
<div class="page-head">
  <div>
    <?php echo admin_settings_nav('style'); ?>
    <p>切换前台展示样式、作者头像框与侧栏卡片顺序、网站背景图片与网站 Logo，保存或拖动后立即生效。</p>
  </div>
</div>

<?php // 两栏布局：左侧“前台样式”卡片，右侧“更改背景图片”卡片；窄屏自动改为上下单列。 ?>
<div class="style-layout">
  <?php // 左侧：样式选项表单，包含标签样式与热力样式两组分段选择开关和外观拉杆；调整后由底部“保存”按钮统一提交，“恢复默认”按钮可一键还原。 ?>
  <form class="panel glass-card settings-form style-options-card settings-card" method="post" action="<?php echo e(admin_url('style')); ?>">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="section" value="style">
    <h2 class="panel-title">前台样式</h2>
    <p class="panel-desc">调整后点击底部“保存”生效；“恢复默认”仅还原样式、作者头像框、侧栏卡片顺序与拉杆，不删除背景图片与网站 Logo。</p>

    <div class="style-switch-list">
      <?php // 标签样式：在“默认标签”与“彩色标签”之间二选一，两组控件互不影响。 ?>
      <div class="style-switch-item">
        <div class="style-switch-text">
          <h3 class="style-switch-title" id="style-tag-label">标签样式</h3>
          <p class="style-switch-desc" id="style-tag-desc">“默认标签”为素色玻璃胶囊；“彩色标签”为暖色系彩色标签，侧边栏与文章页同步生效。</p>
        </div>
        <div class="style-segment" role="radiogroup" aria-labelledby="style-tag-label" aria-describedby="style-tag-desc">
          <?php // 选项一：默认标签（值为 0）；单选与紧随其后的 label 相邻，供 CSS 直接高亮选中文字。 ?>
          <input class="style-segment-input" id="style-tag-default" name="tag_colorful" type="radio" value="0"<?php echo !$tagColorfulOn ? ' checked' : ''; ?>>
          <label class="style-segment-option" for="style-tag-default">默认标签</label>
          <?php // 选项二：彩色标签（值为 1）。 ?>
          <input class="style-segment-input" id="style-tag-colorful" name="tag_colorful" type="radio" value="1"<?php echo $tagColorfulOn ? ' checked' : ''; ?>>
          <label class="style-segment-option" for="style-tag-colorful">彩色标签</label>
          <?php // 滑动选中底板：由 CSS 根据 value=1 是否选中平移 100%，实现平滑滑动而非瞬间变色。 ?>
          <span class="style-segment-slider" aria-hidden="true"></span>
        </div>
      </div>

      <?php // 热力样式：在“默认日历”与“热力图日历”之间二选一。 ?>
      <div class="style-switch-item">
        <div class="style-switch-text">
          <h3 class="style-switch-title" id="style-heat-label">热力样式</h3>
          <p class="style-switch-desc" id="style-heat-desc">“默认日历”按月切换；“热力图日历”显示类似 GitHub 的近 26 周暖色方格发文热力图。</p>
        </div>
        <div class="style-segment" role="radiogroup" aria-labelledby="style-heat-label" aria-describedby="style-heat-desc">
          <?php // 选项一：默认日历（值为 0）。 ?>
          <input class="style-segment-input" id="style-heat-calendar" name="heat_style" type="radio" value="0"<?php echo !$heatStyleOn ? ' checked' : ''; ?>>
          <label class="style-segment-option" for="style-heat-calendar">默认日历</label>
          <?php // 选项二：热力图日历（值为 1）。 ?>
          <input class="style-segment-input" id="style-heat-map" name="heat_style" type="radio" value="1"<?php echo $heatStyleOn ? ' checked' : ''; ?>>
          <label class="style-segment-option" for="style-heat-map">热力图日历</label>
          <span class="style-segment-slider" aria-hidden="true"></span>
        </div>
      </div>
    </div>

    <?php // 外观拉杆：四个原生 range 输入分别控制网站透明度、网站背景透明度、磨砂度与圆角大小；拖动时 JS 实时更新右侧数值，点击底部保存按钮后统一提交。 ?>
    <div class="style-range-list">
      <?php // 网站透明度拉杆：30%–100%，默认 100%，数值越小玻璃卡片越透明。 ?>
      <div class="style-range-item">
        <div class="style-range-head">
          <label class="style-range-label" for="style-site-opacity">网站透明度</label>
          <output class="style-range-value" id="style-opacity-output" for="style-site-opacity"><?php echo $siteOpacity; ?>%</output>
        </div>
        <input class="style-range-input" id="style-site-opacity" name="site_opacity" type="range" min="30" max="100" step="5" value="<?php echo $siteOpacity; ?>" data-output="style-opacity-output" data-unit="%" aria-describedby="style-opacity-hint">
        <p class="style-range-hint" id="style-opacity-hint">控制玻璃卡片的通透程度，数值越小越透明（默认 100%）。</p>
      </div>

      <?php // 网站背景透明度拉杆：0%–100%，默认 90%，数值越大背景图片越清晰、珍珠白遮罩越淡，0% 时背景完全被遮罩覆盖。 ?>
      <div class="style-range-item">
        <div class="style-range-head">
          <label class="style-range-label" for="style-site-bg-opacity">网站背景透明度</label>
          <output class="style-range-value" id="style-bg-opacity-output" for="style-site-bg-opacity"><?php echo $siteBgOpacity; ?>%</output>
        </div>
        <input class="style-range-input" id="style-site-bg-opacity" name="site_bg_opacity" type="range" min="0" max="100" step="1" value="<?php echo $siteBgOpacity; ?>" data-output="style-bg-opacity-output" data-unit="%" aria-describedby="style-bg-opacity-hint">
        <p class="style-range-hint" id="style-bg-opacity-hint">数值越大背景越清晰、越不发灰；0% 时仅显示珍珠白底色（默认 90%）。</p>
      </div>

      <?php // 磨砂度拉杆：0px–40px，默认 20px，数值越大背景模糊越强。 ?>
      <div class="style-range-item">
        <div class="style-range-head">
          <label class="style-range-label" for="style-site-blur">磨砂度</label>
          <output class="style-range-value" id="style-blur-output" for="style-site-blur"><?php echo $siteBlur; ?>px</output>
        </div>
        <input class="style-range-input" id="style-site-blur" name="site_blur" type="range" min="0" max="40" step="1" value="<?php echo $siteBlur; ?>" data-output="style-blur-output" data-unit="px" aria-describedby="style-blur-hint">
        <p class="style-range-hint" id="style-blur-hint">控制玻璃卡片与页眉的背景模糊半径（默认 20px）。</p>
      </div>

      <?php // 圆角大小拉杆：0px–40px，默认 16px，按比例联动大/中/小圆角，胶囊按钮保持圆润。 ?>
      <div class="style-range-item">
        <div class="style-range-head">
          <label class="style-range-label" for="style-site-radius">圆角大小</label>
          <output class="style-range-value" id="style-radius-output" for="style-site-radius"><?php echo $siteRadius; ?>px</output>
        </div>
        <input class="style-range-input" id="style-site-radius" name="site_radius" type="range" min="0" max="40" step="1" value="<?php echo $siteRadius; ?>" data-output="style-radius-output" data-unit="px" aria-describedby="style-radius-hint">
        <p class="style-range-hint" id="style-radius-hint">控制玻璃卡片、页眉与面板的圆角大小（默认 16px）。</p>
      </div>
    </div>

    <?php // 卡片内底部操作区：小号“保存”与“恢复默认”两个胶囊按钮靠右排列并允许换行，始终限制在前台样式卡片内部不溢出。 ?>
    <div class="style-form-actions">
      <button class="style-mini-btn style-mini-btn-primary" type="submit" name="action" value="save">保存</button>
      <button class="style-mini-btn" type="submit" name="action" value="reset">恢复默认</button>
    </div>
  </form>

  <?php // 左侧下方：作者头像框与首页侧栏卡片排序卡片，位于“前台样式”卡片正下方；左右两半布局，左半保留头像预览与形状分段按钮，右半提供可自由拖动的侧栏卡片排序列表。 ?>
  <section class="panel glass-card style-avatar-card settings-card" aria-labelledby="style-avatar-card-title">
    <h2 class="panel-title" id="style-avatar-card-title">作者头像框</h2>
    <p class="panel-desc">左侧设置作者头像框形状，右侧自由拖动调整首页“分类、标签、日历、最新留言”卡片顺序；更改后自动保存并立即生效。</p>

    <div class="style-avatar-split">
      <?php // 左半：保留作者头像框原有功能——150×150 实时预览与圆形/正方形平滑分段选择按钮（拨动即自动提交保存）。 ?>
      <form class="style-avatar-half settings-form" method="post" action="<?php echo e(admin_url('style')); ?>" data-autosubmit>
        <?php echo csrf_field(); ?>
        <input type="hidden" name="section" value="avatar_shape">
        <div class="style-subhead">
          <h3 class="style-switch-title" id="style-avatar-label">头像框形状</h3>
          <p class="style-switch-desc" id="style-avatar-desc">“圆形头像框”为经典圆形裁切；“正方形头像框”为等宽等高方形裁切，圆角随站点圆角设置联动；拨动即自动保存。</p>
        </div>

        <?php // 头像预览：与前台作者卡一致，按当前选择显示圆形或正方形 150×150 头像；真实头像加载失败时仍保留外框。 ?>
        <div class="style-avatar-preview-wrap">
          <div class="style-avatar-preview<?php echo $avatarSquareOn ? ' is-square' : ''; ?>">
            <?php if ($avatarPreviewUrl !== ''): ?>
              <img src="<?php echo e($avatarPreviewUrl); ?>" alt="<?php echo e($avatarPreviewName); ?>的头像预览" referrerpolicy="no-referrer">
            <?php else: ?>
              <span class="style-avatar-preview-text" aria-hidden="true"><?php echo e($avatarPreviewChar); ?></span>
            <?php endif; ?>
          </div>
          <p class="style-avatar-preview-hint">当前头像框效果预览（150×150）</p>
        </div>

        <?php // 头像框形状：圆形与正方形二选一，独立滑块根据 value=square 是否选中平滑右移，文字颜色同步渐变。 ?>
        <div class="style-segment style-avatar-segment" role="radiogroup" aria-labelledby="style-avatar-label" aria-describedby="style-avatar-desc">
          <?php // 选项一：圆形头像框（值为 circle，默认选中）。 ?>
          <input class="style-segment-input" id="style-avatar-circle" name="author_avatar_shape" type="radio" value="circle"<?php echo !$avatarSquareOn ? ' checked' : ''; ?>>
          <label class="style-segment-option" for="style-avatar-circle">圆形头像框</label>
          <?php // 选项二：正方形头像框（值为 square）。 ?>
          <input class="style-segment-input" id="style-avatar-square" name="author_avatar_shape" type="radio" value="square"<?php echo $avatarSquareOn ? ' checked' : ''; ?>>
          <label class="style-segment-option" for="style-avatar-square">正方形头像框</label>
          <span class="style-segment-slider" aria-hidden="true"></span>
        </div>
      </form>

      <?php // 右半：首页侧栏卡片自由拖动排序表单；隐藏字段保存顺序，拖放完成或按上下方向键后由 admin.js 自动提交保存。 ?>
      <form class="style-sidebar-sort-form settings-form" method="post" action="<?php echo e(admin_url('style')); ?>" data-sidebar-order>
        <?php echo csrf_field(); ?>
        <input type="hidden" name="section" value="sidebar_order">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="sidebar_order" value="<?php echo e(implode(',', $sidebarOrder)); ?>">
        <div class="style-subhead">
          <h3 class="style-switch-title" id="style-sidebar-sort-title">首页侧栏卡片排序</h3>
          <p class="style-switch-desc" id="style-sidebar-sort-desc">按住下方卡片上下拖动调整顺序，松手自动保存；也可聚焦卡片后按 ↑ ↓ 键移动。</p>
        </div>
        <ol class="style-sidebar-sort-list" data-sidebar-sort-list aria-labelledby="style-sidebar-sort-title" aria-describedby="style-sidebar-sort-desc">
          <?php foreach ($sidebarOrder as $widgetKey): ?>
            <?php // 单张卡片：整行可拖动并支持键盘聚焦，左侧点阵手柄提示可拖动，右侧显示卡片名称与“拖动”提示。 ?>
            <li class="style-sidebar-sort-item" draggable="true" tabindex="0" data-widget-key="<?php echo e($widgetKey); ?>" aria-label="<?php echo e($sidebarLabels[$widgetKey]); ?>卡片，按上下方向键调整顺序">
              <span class="style-sidebar-sort-handle" aria-hidden="true"></span>
              <span class="style-sidebar-sort-name"><?php echo e($sidebarLabels[$widgetKey]); ?></span>
              <span class="style-sidebar-sort-tip" aria-hidden="true">拖动</span>
            </li>
          <?php endforeach; ?>
        </ol>
      </form>
    </div>
  </section>

  <?php // 右侧：更改背景图片卡片，包含当前图片预览、上传表单与移除按钮。 ?>
  <section class="panel glass-card style-bg-card settings-card" id="style-background" aria-labelledby="style-bg-title">
    <h2 class="panel-title" id="style-bg-title">更改背景图片</h2>
    <p class="panel-desc">上传图片作为整站页面背景，磨砂玻璃卡片会自动模糊并透出背景；不传时保持珍珠白默认背景。</p>

    <?php if ($bgUrl !== ''): ?>
      <?php // 已有背景：展示 16:9 裁切预览与当前文件名，方便确认上传结果。 ?>
      <div class="style-bg-preview">
        <img src="<?php echo e($bgUrl); ?>" alt="当前网站背景图片预览">
      </div>
      <p class="style-bg-name">当前文件：<?php echo e($bgName); ?></p>
    <?php else: ?>
      <?php // 未上传背景：显示虚线占位提示。 ?>
      <div class="style-bg-empty">尚未上传背景图片，当前使用珍珠白默认背景。</div>
    <?php endif; ?>

    <?php // 上传表单：multipart/form-data 提交文件字段 background_image；“移除背景图片”按钮通过 form 属性关联到下方独立移除表单，两者并排显示在同一行。 ?>
    <form id="style-bg-form" class="style-bg-form" method="post" action="<?php echo e(admin_url('style')); ?>" enctype="multipart/form-data">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="section" value="background">
      <input type="hidden" name="action" value="upload">
      <div class="form-field">
        <label for="style-bg-file">选择背景图片</label>
        <input id="style-bg-file" name="background_image" type="file" accept="image/jpeg,image/png,image/webp,image/gif" required>
        <p class="field-hint">支持 JPG、PNG、WebP、GIF，单张不超过 5 MB；再次上传会自动替换旧图片。</p>
      </div>
      <div class="style-bg-actions">
        <button class="glass-btn glass-btn-primary" type="submit">上传背景图片</button>
        <?php if ($bgUrl !== ''): ?>
          <?php // 移除按钮：紧邻上传按钮，通过 form 属性提交到下方独立的移除表单，不占用卡片底部空间。 ?>
          <button class="glass-btn style-btn-danger" type="submit" form="style-bg-remove-form">移除背景图片</button>
        <?php endif; ?>
      </div>
    </form>

    <?php if ($bgUrl !== ''): ?>
      <?php // 移除表单：空表单仅承载 CSRF 与操作字段，由上方 form="style-bg-remove-form" 的按钮触发，继续沿用 data-confirm 二次确认。 ?>
      <form id="style-bg-remove-form" class="style-bg-remove-form" method="post" action="<?php echo e(admin_url('style')); ?>" data-confirm="确定移除当前网站背景图片吗？">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="section" value="background">
        <input type="hidden" name="action" value="remove">
      </form>
    <?php endif; ?>
  </section>

  <?php // 右侧下方：网站 Logo 卡片，位于“更改背景图片”卡片正下方；包含 Logo 预览、上传/移除表单及三选一展示方式自动保存表单。 ?>
  <section class="panel glass-card style-logo-card settings-card" id="style-logo" aria-labelledby="style-logo-title">
    <h2 class="panel-title" id="style-logo-title">网站 Logo</h2>
    <p class="panel-desc">上传网站 Logo 替换页眉默认字母图标，并选择展示方式；未上传时默认显示站点标题与字母图标。</p>

    <?php if ($logoUrl !== ''): ?>
      <?php // 已有 Logo：在固定高度的透明预览框内按比例完整展示，避免宽 Logo 或竖 Logo 撑破卡片。 ?>
      <div class="style-logo-preview-box">
        <img src="<?php echo e($logoUrl); ?>" alt="当前网站 Logo 预览">
      </div>
      <p class="style-bg-name">当前文件：<?php echo e($logoName); ?></p>
    <?php else: ?>
      <?php // 未上传 Logo：显示虚线占位提示。 ?>
      <div class="style-logo-empty">尚未上传网站 Logo，页眉当前显示默认字母图标。</div>
    <?php endif; ?>

    <?php // Logo 上传表单：multipart/form-data 提交 logo_image；“移除 Logo”按钮通过 form 属性关联到下方独立移除表单，两者并排显示。 ?>
    <form id="style-logo-form" class="style-logo-form" method="post" action="<?php echo e(admin_url('style')); ?>" enctype="multipart/form-data">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="section" value="logo">
      <input type="hidden" name="action" value="upload">
      <div class="form-field">
        <label for="style-logo-file">选择 Logo 图片</label>
        <input id="style-logo-file" name="logo_image" type="file" accept="image/jpeg,image/png,image/webp,image/gif" required>
        <p class="field-hint">支持 JPG、PNG、WebP、GIF，单张不超过 5 MB；建议使用透明底 PNG，再次上传会自动替换旧 Logo。</p>
      </div>
      <div class="style-bg-actions">
        <button class="glass-btn glass-btn-primary" type="submit">上传 Logo</button>
        <?php if ($logoUrl !== ''): ?>
          <?php // 移除按钮：紧邻上传按钮，通过 form 属性提交到下方独立移除表单，不额外占用卡片空间。 ?>
          <button class="glass-btn style-btn-danger" type="submit" form="style-logo-remove-form">移除 Logo</button>
        <?php endif; ?>
      </div>
    </form>

    <?php if ($logoUrl !== ''): ?>
      <?php // 移除表单：空表单仅承载 CSRF 与操作字段，由上方 form="style-logo-remove-form" 的按钮触发，沿用二次确认。 ?>
      <form id="style-logo-remove-form" class="style-logo-remove-form" method="post" action="<?php echo e(admin_url('style')); ?>" data-confirm="确定移除当前网站 Logo 吗？">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="section" value="logo">
        <input type="hidden" name="action" value="remove">
      </form>
    <?php endif; ?>

    <?php // Logo 展示方式表单：三个互斥选项，data-autosubmit 监听单选 change 自动提交保存；独立滑块按 value 平滑移动到对应选项。 ?>
    <form class="style-logo-display-form" method="post" action="<?php echo e(admin_url('style')); ?>" data-autosubmit>
      <?php echo csrf_field(); ?>
      <input type="hidden" name="section" value="logo_display">
      <div class="style-switch-item">
        <div class="style-switch-text">
          <h3 class="style-switch-title" id="style-logo-mode-label">Logo 展示方式</h3>
          <p class="style-switch-desc" id="style-logo-mode-desc">“仅展示 Logo”隐藏站点标题文字；“仅展示标题”隐藏 Logo 与默认字母图标；“两者都展示”同时显示 Logo 与标题。</p>
        </div>
        <div class="style-segment style-segment-3" role="radiogroup" aria-labelledby="style-logo-mode-label" aria-describedby="style-logo-mode-desc">
          <?php // 选项一：仅展示 Logo（值为 logo，滑块停在最左侧）。 ?>
          <input class="style-segment-input" id="style-logo-mode-logo" name="site_logo_display" type="radio" value="logo"<?php echo $logoDisplay === 'logo' ? ' checked' : ''; ?>>
          <label class="style-segment-option" for="style-logo-mode-logo">仅展示 Logo</label>
          <?php // 选项二：仅展示标题（值为 title，滑块平滑右移一项）。 ?>
          <input class="style-segment-input" id="style-logo-mode-title" name="site_logo_display" type="radio" value="title"<?php echo $logoDisplay === 'title' ? ' checked' : ''; ?>>
          <label class="style-segment-option" for="style-logo-mode-title">仅展示标题</label>
          <?php // 选项三：两者都展示（值为 both，滑块平滑右移两项）。 ?>
          <input class="style-segment-input" id="style-logo-mode-both" name="site_logo_display" type="radio" value="both"<?php echo $logoDisplay === 'both' ? ' checked' : ''; ?>>
          <label class="style-segment-option" for="style-logo-mode-both">两者都展示</label>
          <span class="style-segment-slider" aria-hidden="true"></span>
        </div>
      </div>
    </form>
  </section>
</div>