<?php
/**
 * 后台“SEO优化”设置页面（system/admin/pages/seo.php）。
 *
 * 入口：位于“样式与功能”页头胶囊分段按钮第七项“SEO优化”，侧栏不单列入口。
 * 功能：
 * 1. SEO 关键词输入框：全站基础关键词；
 * 2. 自动提取描述、自动提取关键词开关：控制前台 meta description 与文章标签关键词输出；
 * 3. 输出 canonical、输出 Open Graph、允许搜索引擎索引、启用 Sitemap（页脚最右侧链接与 /sitemap.xml）；
 * 4. 原“站点设置”中的“启用漂亮链接”开关移入本页，拨动即保存生效。
 *
 * @package Banqiao\Admin
 */

declare(strict_types=1);
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

use Banqiao\Csrf;

// ---------- 表单提交处理 ----------

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    // 所有写操作必须校验 CSRF，防止跨站伪造修改 SEO 开关或关键词。
    Csrf::requireValid();
    $action = post_str('action');

    if ($action === 'save_keywords') {
        // SEO 关键词：单行文本，限制 500 字符，拒绝控制字符与尖括号，保存前统一压缩空白。
        $keywordsRaw = post_str('seo_keywords');
        $keywords = (string) preg_replace('/\s+/u', ' ', trim($keywordsRaw));
        $errors = [];
        if (mb_strlen($keywords, 'UTF-8') > 500) {
            $errors[] = 'SEO 关键词不能超过 500 个字符。';
        }
        if (preg_match('/[\x00-\x1F\x7F<>]/u', $keywords) === 1) {
            $errors[] = 'SEO 关键词包含不支持的字符。';
        }
        if ($errors !== []) {
            flash('error', implode(' ', $errors));
            redirect(admin_url('seo'));
        }
        set_setting('seo_keywords', $keywords);
        flash('success', 'SEO 关键词已保存。');
        redirect(admin_url('seo'));
    }

    if ($action === 'save_switch') {
        $switch = post_str('switch');
        // 白名单映射：switch 标识 => [设置项键名, 中文名称]；只允许修改这些已定义设置。
        $map = [
            'auto_description' => ['seo_auto_description', '自动提取描述'],
            'auto_keywords' => ['seo_auto_keywords', '自动提取关键词'],
            'canonical' => ['seo_canonical', '输出 canonical'],
            'open_graph' => ['seo_open_graph', '输出 Open Graph'],
            'allow_index' => ['seo_allow_index', '允许搜索引擎索引'],
            'sitemap' => ['seo_sitemap', '启用 Sitemap'],
            'pretty_urls' => ['pretty_urls', '启用漂亮链接'],
        ];
        if (!array_key_exists($switch, $map)) {
            redirect(admin_url('seo'));
        }
        [$key, $label] = $map[$switch];
        // 各开关字段名与设置项键名一致：读取对应单选值，'1' 为开启，其余按关闭处理。
        $value = post_str($key) === '1' ? '1' : '0';
        set_setting($key, $value);
        if ($switch === 'pretty_urls') {
            flash('success', $value === '1' ? '漂亮链接已开启，请确认服务器已配置伪静态规则。' : '漂亮链接已关闭。');
        } elseif ($switch === 'sitemap') {
            flash('success', $value === '1' ? 'Sitemap 已开启，前台页脚最右侧将显示 Sitemap 链接，并输出 /sitemap.xml。' : 'Sitemap 已关闭。');
        } else {
            flash('success', $label . '：' . ($value === '1' ? '已开启。' : '已关闭。'));
        }
        redirect(admin_url('seo'));
    }

    redirect(admin_url('seo'));
}

// ---------- 页面数据读取 ----------

$keywords = setting('seo_keywords', '');
$autoDescription = setting('seo_auto_description', '1') === '1';
$autoKeywords = setting('seo_auto_keywords', '1') === '1';
$canonicalOn = setting('seo_canonical', '1') === '1';
$openGraphOn = setting('seo_open_graph', '1') === '1';
$allowIndexOn = setting('seo_allow_index', '1') === '1';
$sitemapOn = setting('seo_sitemap', '1') === '1';
$prettyOn = setting('pretty_urls', '0') === '1';
$statusSummary = '自动提取描述：' . ($autoDescription ? '开启' : '关闭')
    . ' · 自动提取关键词：' . ($autoKeywords ? '开启' : '关闭')
    . ' · canonical：' . ($canonicalOn ? '开启' : '关闭')
    . ' · Open Graph：' . ($openGraphOn ? '开启' : '关闭')
    . ' · 允许索引：' . ($allowIndexOn ? '开启' : '关闭')
    . ' · Sitemap：' . ($sitemapOn ? '开启' : '关闭')
    . ' · 漂亮链接：' . ($prettyOn ? '开启' : '关闭');

/**
 * 输出一行 SEO 分段开关（独立表单，拨动即自动提交保存）。
 *
 * @param string $switch 开关标识（用于隐藏域与元素 id 前缀）
 * @param string $settingKey 设置项键名，同时作为单选字段名
 * @param string $title 选项标题
 * @param string $desc 选项说明
 * @param bool $on 当前是否开启
 * @return void
 */
function banqiao_admin_seo_switch(string $switch, string $settingKey, string $title, string $desc, bool $on): void
{
    $idBase = 'seo-' . str_replace('_', '-', $switch);
    ?>
    <form class="seo-switch-form" method="post" action="<?php echo e(admin_url('seo')); ?>" data-autosubmit>
      <?php echo csrf_field(); ?>
      <input type="hidden" name="action" value="save_switch">
      <input type="hidden" name="switch" value="<?php echo e($switch); ?>">
      <div class="style-switch-item">
        <div class="style-switch-text">
          <h3 class="style-switch-title" id="<?php echo e($idBase); ?>-label"><?php echo e($title); ?></h3>
          <p class="style-switch-desc" id="<?php echo e($idBase); ?>-desc"><?php echo e($desc); ?></p>
        </div>
        <div class="style-segment" role="radiogroup" aria-labelledby="<?php echo e($idBase); ?>-label" aria-describedby="<?php echo e($idBase); ?>-desc">
          <input class="style-segment-input" id="<?php echo e($idBase); ?>-off" name="<?php echo e($settingKey); ?>" type="radio" value="0"<?php echo !$on ? ' checked' : ''; ?>>
          <label class="style-segment-option" for="<?php echo e($idBase); ?>-off">关闭</label>
          <input class="style-segment-input" id="<?php echo e($idBase); ?>-on" name="<?php echo e($settingKey); ?>" type="radio" value="1"<?php echo $on ? ' checked' : ''; ?>>
          <label class="style-segment-option" for="<?php echo e($idBase); ?>-on">开启</label>
          <span class="style-segment-slider" aria-hidden="true"></span>
        </div>
      </div>
    </form>
    <?php
}
?>
<?php // 页面唯一 h1 供读屏识别当前页；视觉上与其余六项共用七段胶囊切换，当前页滑块停在第七项。 ?>
<h1 class="sr-only">SEO优化</h1>
<div class="page-head">
  <div>
    <?php echo admin_settings_nav('seo'); ?>
    <p>当前状态：<?php echo e($statusSummary); ?>。所有开关拨动即自动保存生效。</p>
  </div>
</div>

<?php // 两栏布局：左侧 SEO 内容（关键词、自动提取与 Sitemap），右侧收录与输出（canonical、OG、索引与漂亮链接）；左右卡片项数接近以保持底边对齐无大片留白。 ?>
<div class="seo-grid">
  <section class="panel glass-card settings-card seo-card" aria-labelledby="seo-content-title">
    <h2 class="panel-title" id="seo-content-title">SEO 内容</h2>
    <p class="panel-desc">填写全站基础关键词、控制描述与关键词的自动提取规则，并管理 Sitemap 站点地图；保存后前台页面头部立即生效。</p>

    <?php // SEO 关键词表单：单行输入，保存后用于前台 meta keywords 的基础关键词。 ?>
    <form class="seo-keywords-form" method="post" action="<?php echo e(admin_url('seo')); ?>">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="action" value="save_keywords">
      <div class="form-field">
        <label for="seo-keywords">SEO 关键词</label>
        <input id="seo-keywords" name="seo_keywords" type="text" maxlength="500" value="<?php echo e($keywords); ?>" placeholder="多个关键词用英文逗号分隔，例如：PHP, 博客, Banqiao">
        <p class="field-hint">用于全站 meta keywords 的基础关键词；开启“自动提取关键词”后，文章页会自动补充该文章标签作为关键词。</p>
      </div>
      <div class="style-form-actions">
        <button class="glass-btn glass-btn-primary" type="submit">保存关键词</button>
      </div>
    </form>

    <div class="style-switch-list seo-switch-list">
      <?php // 自动提取描述：开启后文章页/独立页面从正文自动提取 150 字摘要；关闭后统一使用站点副标题或站点标题。 ?>
      <?php banqiao_admin_seo_switch('auto_description', 'seo_auto_description', '自动提取描述', '开启后文章页与独立页面自动从正文提取摘要作为 meta description；关闭后统一使用站点副标题（未填写则使用站点标题）。', $autoDescription); ?>
      <?php // 自动提取关键词：开启后文章页自动把文章标签加入关键词；关闭后只输出上方手动填写的 SEO 关键词。 ?>
      <?php banqiao_admin_seo_switch('auto_keywords', 'seo_auto_keywords', '自动提取关键词', '开启后文章页自动把该文章的标签作为关键词补充到 meta keywords；关闭后只输出上方手动填写的 SEO 关键词。', $autoKeywords); ?>
      <?php // 启用 Sitemap：开启后前台页脚最右侧显示 Sitemap 链接，并提供 /sitemap.xml；放在左栏使两栏高度更均衡。 ?>
      <?php banqiao_admin_seo_switch('sitemap', 'seo_sitemap', '启用 Sitemap', '开启后前台页脚最右侧显示 Sitemap 链接，并提供 /sitemap.xml 站点地图（含首页、文章、独立页面、分类与标签）。', $sitemapOn); ?>
    </div>
  </section>

  <section class="panel glass-card settings-card seo-card" aria-labelledby="seo-output-title">
    <h2 class="panel-title" id="seo-output-title">收录与输出</h2>
    <p class="panel-desc">控制前台页面头部的 canonical、Open Graph、搜索引擎索引指令以及漂亮链接规则。</p>

    <div class="style-switch-list seo-switch-list">
      <?php // 输出 canonical：开启后每页输出规范链接，避免重复内容分散权重。 ?>
      <?php banqiao_admin_seo_switch('canonical', 'seo_canonical', '输出 canonical', '开启后前台页面输出 rel="canonical" 规范链接，统一指向当前页面的标准地址。', $canonicalOn); ?>
      <?php // 输出 Open Graph：开启后输出 og:title、og:description、og:url、og:type 等社交分享标签。 ?>
      <?php banqiao_admin_seo_switch('open_graph', 'seo_open_graph', '输出 Open Graph', '开启后前台页面输出 Open Graph 标签（og:title、og:description、og:url、og:type 等），便于社交平台分享展示。', $openGraphOn); ?>
      <?php // 允许搜索引擎索引：关闭后前台所有页面输出 noindex, nofollow。 ?>
      <?php banqiao_admin_seo_switch('allow_index', 'seo_allow_index', '允许搜索引擎索引', '开启后前台输出 index, follow 允许搜索引擎收录；关闭后输出 noindex, nofollow 禁止收录前台页面。', $allowIndexOn); ?>
      <?php // 启用漂亮链接：由原“站点设置”移入本页，开启需服务器已配置伪静态规则。 ?>
      <?php banqiao_admin_seo_switch('pretty_urls', 'pretty_urls', '启用漂亮链接', '启用文章 /post/1.html、分类 /category/别名、日历 /archive/年-月-日、标签 /tag/别名，需服务器已配置伪静态规则；默认不开启。', $prettyOn); ?>
    </div>

    <p class="field-hint seo-pretty-hint">漂亮链接规则：文章 <code>/post/文章ID.html</code>（ID 从 1 开始），分类 <code>/category/分类别名</code>，日历日期归档 <code>/archive/年-月-日</code>，标签 <code>/tag/标签别名</code>；服务器伪静态规则见项目根目录 <code>nginx.conf.example</code>、<code>.htaccess</code> 与 <code>web.config</code>。</p>
  </section>
</div>