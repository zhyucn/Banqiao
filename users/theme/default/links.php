<?php
/**
 * 友情链接页面模板（links.php）。
 *
 * 用于友情链接展示与申请：上方展示审核通过的友情链接卡片列表，
 * 下方提供申请表单，访客填写网站名称与网站地址即可提交，网站简介、头像地址与包含本站链接的页面地址均为可选。
 * 当后台开启“申请自动检测”且填写了回链页面时，检测到回链页面包含本站链接会自动通过，否则进入后台人工审核。
 *
 * @package Banqiao\Theme
 */

declare(strict_types=1);
use Banqiao\View;

if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

$flashes = take_flashes();
$linkList = is_array($links ?? null) ? $links : [];
$autoCheckEnabled = (bool) ($autoCheckEnabled ?? true);
// 页面标题与介绍文字可由后台修改；介绍中的 {count} 占位符替换为当前已收录站点数量。
$linksPageTitle = trim((string) ($pageTitle ?? ''));
if ($linksPageTitle === '') {
    $linksPageTitle = '友情链接';
}
$linksPageDesc = trim((string) ($pageDesc ?? ''));
if ($linksPageDesc === '') {
    $linksPageDesc = '欢迎与本站交换友情链接。目前已收录 {count} 个站点，填写下方申请表即可提交申请。';
}
$linksPageDesc = str_replace('{count}', (string) count($linkList), $linksPageDesc);
echo View::theme('header', [
    'pageTitle' => $linksPageTitle,
    'metaDescription' => $linksPageTitle . '：' . $linksPageDesc,
    'searchQuery' => (string) ($searchQuery ?? ''),
    'canonicalUrl' => (string) ($canonicalUrl ?? ''),
    'pageKeywords' => is_array($pageKeywords ?? null) ? $pageKeywords : [],
    'ogType' => 'website',
]);
?>
<div class="layout">
  <main id="main" class="content-column">
    <?php // 申请结果提示不再显示在页面顶部，改为显示在表单“提交申请”按钮旁边（见下方 .links-form-feedback），避免提交后页面顶部插入提示造成整页跳动。 ?>

    <?php // 页面标题卡片：说明友情链接页面用途与当前已收录数量。 ?>
    <header class="section-head glass-card">
      <h1><?php echo e($linksPageTitle); ?></h1>
      <p><?php echo e($linksPageDesc); ?></p>
    </header>

    <?php // 已通过审核的友情链接列表：一排 4 个，头像（无头像时显示网站首字）+ 网站名称（新窗口打开）+ 简介。 ?>
    <section class="glass-card links-panel" id="friend-link-list" aria-labelledby="friend-links-title">
      <div class="links-panel-head">
        <h2 id="friend-links-title">已收录站点</h2>
        <span class="links-count"><?php echo count($linkList); ?> 个</span>
      </div>
      <?php if ($linkList === []): ?>
        <p class="links-empty">还没有已通过的友情链接，欢迎成为第一个交换链接的站点。</p>
      <?php else: ?>
        <ul class="friend-links-grid">
          <?php foreach ($linkList as $link): ?>
            <li class="friend-link-item">
              <?php // 整张卡片使用一个链接包裹，点击卡片任意区域均可在新窗口打开对方网站。 ?>
              <a class="friend-link-card" href="<?php echo e((string) $link['url']); ?>" target="_blank" rel="noopener noreferrer">
                <?php if ((string) $link['avatar_url'] !== ''): ?>
                  <img class="friend-link-avatar" src="<?php echo e((string) $link['avatar_url']); ?>" alt="<?php echo e((string) $link['name']); ?>的头像" width="44" height="44" loading="lazy" referrerpolicy="no-referrer">
                <?php else: ?>
                  <span class="friend-link-avatar friend-link-avatar-text" aria-hidden="true"><?php echo e(initial_char((string) $link['name'])); ?></span>
                <?php endif; ?>
                <span class="friend-link-body">
                  <span class="friend-link-name"><?php echo e((string) $link['name']); ?></span>
                  <span class="friend-link-desc"><?php echo e((string) $link['description']); ?></span>
                </span>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>

    <?php // 友情链接申请表：网站名称与网站地址必填，网站简介、头像地址与回链页面地址可选；提交后按后台设置自动检测或人工审核。 ?>
    <section class="glass-card links-apply-card" id="friend-link-form" aria-labelledby="friend-link-apply-title">
      <h2 id="friend-link-apply-title">申请友情链接</h2>
      <p class="links-apply-desc">
        填写以下信息即可申请，网站简介与包含本站链接的页面地址可选。<?php echo $autoCheckEnabled ? '填写了回链页面时系统会自动检测，检测到本站链接将自动审核通过，否则转入人工审核。' : '提交后将由站长人工审核。'; ?>
      </p>
      <form class="links-form" method="post" action="<?php echo e(url('links')); ?>">
        <?php echo csrf_field(); ?>
        <div class="form-grid">
          <div class="form-field">
            <label for="friend-link-name">网站名称 <span class="required" aria-hidden="true">*</span></label>
            <input id="friend-link-name" name="name" type="text" maxlength="60" required placeholder="例如：小明博客">
          </div>
          <div class="form-field">
            <label for="friend-link-url">网站地址 <span class="required" aria-hidden="true">*</span></label>
            <input id="friend-link-url" name="url" type="url" maxlength="255" required placeholder="https://example.com">
          </div>
          <div class="form-field form-field-full">
            <label for="friend-link-description">网站简介（可选）</label>
            <textarea id="friend-link-description" name="description" maxlength="200" rows="3" placeholder="可选，用一两句话介绍你的网站"></textarea>
          </div>
          <div class="form-field">
            <label for="friend-link-avatar">头像地址</label>
            <input id="friend-link-avatar" name="avatar_url" type="url" maxlength="255" placeholder="可选，不填则显示网站名称首字">
          </div>
          <div class="form-field">
            <label for="friend-link-backlink">包含本站链接的页面地址（可选）</label>
            <input id="friend-link-backlink" name="backlink_url" type="url" maxlength="255" placeholder="https://example.com/links">
          </div>
          <p class="field-hint form-field-full">网站地址与回链页面地址不能填写本站链接，填写回链页面时两者主域名必须一致（如均为 example.com）；回链页面中需包含指向本站 <code><?php echo e(site_base()); ?></code> 的链接，留空则转人工审核。</p>
        </div>
        <div class="hp-field" aria-hidden="true">
          <label for="friend-link-hp">请勿填写此栏</label>
          <input id="friend-link-hp" name="hp" type="text" tabindex="-1" autocomplete="off">
        </div>
        <div class="form-actions">
          <button class="glass-btn glass-btn-primary" type="submit">提交申请</button>
          <?php if ($flashes !== []): ?>
            <!-- 申请结果提示：紧邻“提交申请”按钮显示成功、失败、审核或自动检测提示，复用 flash-item 配色并按类型区分。 -->
            <div class="links-form-feedback" role="status" aria-live="polite">
              <?php foreach ($flashes as $fl): ?>
                <p class="flash-item flash-<?php echo e((string) $fl['type']); ?>"><?php echo e((string) $fl['msg']); ?></p>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
          <span class="links-form-note">提交后如未自动通过，请等待站长人工审核。</span>
        </div>
      </form>
    </section>
  </main>

  <aside class="sidebar-column" aria-label="博客侧边栏">
    <?php View::partial('sidebar'); ?>
  </aside>
</div>
<?php echo View::theme('footer'); ?>