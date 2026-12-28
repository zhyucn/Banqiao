<?php
/**
 * 后台“评论安全”设置页面（system/admin/pages/comment-guard.php）。
 *
 * 入口：位于“样式与功能”页头胶囊分段按钮第四项“评论安全”，侧栏不单列入口。
 * 功能：
 * 1. 评论安全总开关：开启后对前台提交的评论文字进行违禁词检测（拨动即保存生效）；
 * 2. 绝对违禁词：每行一条正则表达式，命中任意一条直接禁止发布；
 * 3. 灰度违禁词：每行一条正则表达式，每命中一条计 1 分，累计分数超过设定阈值后进入人工审核；
 * 4. 保存规则前逐行校验正则表达式是否合法，阈值限制在 1–50 分；
 * 5. 新留言审核开关：由原“站点设置”移入本页，开启后新留言需审核才显示，关闭后提交即公开（拨动即保存生效）。
 *
 * @package Banqiao\Admin
 */

declare(strict_types=1);
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

use Banqiao\CommentGuard;
use Banqiao\Csrf;

// ---------- 表单提交处理 ----------

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    // 所有写操作必须校验 CSRF，防止跨站伪造修改评论安全开关或规则。
    Csrf::requireValid();
    $action = post_str('action');

    if ($action === 'save_switch') {
        // 评论安全总开关与新留言审核开关位于同一表单：分段开关拨动即自动提交，两项按当前选项一并保存。
        $enabled = post_str('comment_guard_enabled') === '1';
        $moderation = post_str('comment_moderation') === '1';
        set_setting('comment_guard_enabled', $enabled ? '1' : '0');
        set_setting('comment_moderation', $moderation ? '1' : '0');
        flash(
            'success',
            '评论安全检测已' . ($enabled ? '开启' : '关闭') . '；新留言' . ($moderation ? '需要审核后显示' : '提交即公开') . '。'
        );
        redirect(admin_url('comment-guard'));
    }

    if ($action === 'save_rules') {
        // 保存违禁词规则与灰度阈值：先逐行校验正则表达式合法性，非法规则拒绝保存并指出行号。
        $absoluteRaw = str_replace(["\r\n", "\r"], "\n", post_str('comment_guard_absolute'));
        $grayRaw = str_replace(["\r\n", "\r"], "\n", post_str('comment_guard_gray'));
        $thresholdRaw = post_str('comment_guard_gray_threshold');
        $errors = [];
        if (preg_match('~^\d+$~', $thresholdRaw) !== 1) {
            $errors[] = '灰度阈值需填写 ' . CommentGuard::MIN_THRESHOLD . '–' . CommentGuard::MAX_THRESHOLD . ' 之间的整数。';
        } else {
            $threshold = (int) $thresholdRaw;
            if ($threshold < CommentGuard::MIN_THRESHOLD || $threshold > CommentGuard::MAX_THRESHOLD) {
                $errors[] = '灰度阈值需在 ' . CommentGuard::MIN_THRESHOLD . '–' . CommentGuard::MAX_THRESHOLD . ' 分之间。';
            }
        }
        $errors = array_merge(
            $errors,
            CommentGuard::validateExpressions($absoluteRaw, '绝对违禁词'),
            CommentGuard::validateExpressions($grayRaw, '灰度违禁词')
        );
        if ($errors !== []) {
            flash('error', implode(' ', $errors));
            redirect(admin_url('comment-guard'));
        }
        set_setting('comment_guard_absolute', trim($absoluteRaw));
        set_setting('comment_guard_gray', trim($grayRaw));
        set_setting('comment_guard_gray_threshold', (string) (int) $thresholdRaw);
        flash(
            'success',
            '评论安全规则已保存：绝对违禁词 ' . CommentGuard::countExpressions($absoluteRaw)
            . ' 条，灰度违禁词 ' . CommentGuard::countExpressions($grayRaw)
            . ' 条，灰度阈值 ' . (int) $thresholdRaw . ' 分。'
        );
        redirect(admin_url('comment-guard'));
    }

    redirect(admin_url('comment-guard'));
}

// ---------- 页面数据读取 ----------

$guardEnabled = setting('comment_guard_enabled', '0') === '1';
// 新留言审核开关由原“站点设置”移入本页，默认开启（提交后需审核才在前台显示）。
$moderationEnabled = setting('comment_moderation', '1') === '1';
$absoluteRaw = (string) setting('comment_guard_absolute', '');
$grayRaw = (string) setting('comment_guard_gray', '');
$grayThreshold = CommentGuard::threshold();
$absoluteCount = CommentGuard::countExpressions($absoluteRaw);
$grayCount = CommentGuard::countExpressions($grayRaw);
?>
<?php // 页面唯一 h1 供读屏识别当前页；视觉上与其余六项共用同一组七段胶囊切换，当前页滑块停在第四项。 ?>
<h1 class="sr-only">评论安全</h1>
<div class="page-head">
  <div>
    <?php echo admin_settings_nav('comment-guard'); ?>
    <p>当前状态：<?php echo $guardEnabled ? '已开启' : '未开启'; ?>，绝对违禁词 <?php echo $absoluteCount; ?> 条、灰度违禁词 <?php echo $grayCount; ?> 条，灰度阈值 <?php echo $grayThreshold; ?> 分；命中绝对违禁词直接禁止发布，灰度违禁词累计超过阈值后进入人工审核。新留言审核：<?php echo $moderationEnabled ? '开启（需审核后显示）' : '关闭（提交即公开）'; ?>。</p>
  </div>
</div>

<?php // 评论安全主卡片：上方为总开关（独立表单，拨动即自动提交），下方为两类违禁词规则与灰度阈值（统一保存）。 ?>
<section class="panel glass-card settings-card guard-card" aria-labelledby="guard-title">
  <h2 class="panel-title" id="guard-title">评论安全检测与留言审核</h2>
  <p class="panel-desc">开启评论安全检测后对访客提交的评论文字进行检测：绝对违禁词命中任意一条直接禁止发布；灰度违禁词每命中一条计 1 分，累计分数超过阈值则进入人工审核。新留言审核控制未被拦截的新留言是否需要管理员审核后显示。</p>

  <form method="post" action="<?php echo e(admin_url('comment-guard')); ?>" data-autosubmit>
    <?php echo csrf_field(); ?>
    <input type="hidden" name="action" value="save_switch">
    <div class="style-switch-list">
      <div class="style-switch-item">
        <div class="style-switch-text">
          <h3 class="style-switch-title" id="guard-enable-label">启用评论安全检测</h3>
          <p class="style-switch-desc" id="guard-enable-desc">关闭时所有评论按原审核设置处理；开启后提交评论前先检测两类违禁词，命中绝对违禁词直接拦截，灰度超分进入审核。</p>
        </div>
        <div class="style-segment" role="radiogroup" aria-labelledby="guard-enable-label" aria-describedby="guard-enable-desc">
          <input class="style-segment-input" id="guard-enable-off" name="comment_guard_enabled" type="radio" value="0"<?php echo !$guardEnabled ? ' checked' : ''; ?>>
          <label class="style-segment-option" for="guard-enable-off">关闭</label>
          <input class="style-segment-input" id="guard-enable-on" name="comment_guard_enabled" type="radio" value="1"<?php echo $guardEnabled ? ' checked' : ''; ?>>
          <label class="style-segment-option" for="guard-enable-on">开启</label>
          <span class="style-segment-slider" aria-hidden="true"></span>
        </div>
      </div>
      <div class="style-switch-item">
        <div class="style-switch-text">
          <h3 class="style-switch-title" id="guard-moderation-label">新留言需要审核后显示（关闭后提交即公开）</h3>
          <p class="style-switch-desc" id="guard-moderation-desc">开启后新提交的留言需经管理员审核通过才会在前台显示；关闭后只要通过评论安全检测即直接公开显示。已登录管理员回复不受此限制。</p>
        </div>
        <div class="style-segment" role="radiogroup" aria-labelledby="guard-moderation-label" aria-describedby="guard-moderation-desc">
          <input class="style-segment-input" id="guard-moderation-off" name="comment_moderation" type="radio" value="0"<?php echo !$moderationEnabled ? ' checked' : ''; ?>>
          <label class="style-segment-option" for="guard-moderation-off">关闭</label>
          <input class="style-segment-input" id="guard-moderation-on" name="comment_moderation" type="radio" value="1"<?php echo $moderationEnabled ? ' checked' : ''; ?>>
          <label class="style-segment-option" for="guard-moderation-on">开启</label>
          <span class="style-segment-slider" aria-hidden="true"></span>
        </div>
      </div>
    </div>
  </form>

  <form class="guard-rules-form" method="post" action="<?php echo e(admin_url('comment-guard')); ?>">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="action" value="save_rules">
    <div class="form-grid guard-rules-grid">
      <div class="form-field">
        <label for="guard-absolute">绝对违禁词（每行一条正则表达式）</label>
        <textarea id="guard-absolute" name="comment_guard_absolute" rows="8" spellcheck="false" placeholder="每行一条，无需写两侧斜杠，例如：&#10;(代开|代办).{0,4}发票&#10;加微信.{0,6}返利"><?php echo e($absoluteRaw); ?></textarea>
        <p class="field-hint">命中任意一条即直接禁止发布评论，不区分大小写，支持正则语法。</p>
      </div>
      <div class="form-field">
        <label for="guard-gray">灰度违禁词（每行一条正则表达式）</label>
        <textarea id="guard-gray" name="comment_guard_gray" rows="8" spellcheck="false" placeholder="每行一条，无需写两侧斜杠，例如：&#10;广告|推广&#10;刷单|兼职"><?php echo e($grayRaw); ?></textarea>
        <p class="field-hint">每命中一条计 1 分，同一条规则在一段评论中只计 1 分；累计分数超过阈值时评论进入人工审核。</p>
        <div class="guard-threshold-row">
          <label for="guard-threshold">灰度阈值（分）</label>
          <input id="guard-threshold" name="comment_guard_gray_threshold" type="number" min="<?php echo CommentGuard::MIN_THRESHOLD; ?>" max="<?php echo CommentGuard::MAX_THRESHOLD; ?>" step="1" required value="<?php echo $grayThreshold; ?>">
          <p class="guard-threshold-hint">例如设为 3 分：命中 1–3 个灰度词正常放行，超过 3 分（第 4 个起）进入审核。</p>
        </div>
      </div>
    </div>
    <div class="style-form-actions">
      <button class="glass-btn glass-btn-primary" type="submit">保存规则</button>
    </div>
  </form>
</section>