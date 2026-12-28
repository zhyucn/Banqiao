<?php
/**
 * 主题公共页脚模板（footer.php）。
 *
 * 页脚分为左、中、右三个可自定义文本区域：左侧靠左顶格、中间居中、右侧靠右顶格；
 * 每个区域支持换行与超链接；右栏自上而下显示“Banqiao v版本号”，下方一行自左向右依次为右栏自定义文字、“柴草”站点超链接（https://knmo.cn/）与最右端 Sitemap 链接。
 *
 * @package Banqiao\Theme
 */

declare(strict_types=1);
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

// 三个页脚区域文本：左侧未保存过新设置时回退读取旧 footer_text（默认版权文字），平滑兼容旧版本数据。
$footerLeft = setting('footer_left_text', setting('footer_text', '© ' . date('Y') . ' ' . setting('site_title', 'Banqiao')));
$footerCenter = setting('footer_center_text', '');
$footerRight = setting('footer_right_text', '');
$footerLeftHtml = footer_text_html($footerLeft);
$footerCenterHtml = footer_text_html($footerCenter);
$footerRightHtml = footer_text_html($footerRight);
// Sitemap 入口：后台“SEO优化 → 启用 Sitemap”开启时显示在页脚最右侧，字号比正文小两号。
$showSitemap = setting('seo_sitemap', '1') === '1';
// 程序版本号：读取根目录 VERSION 文件，显示在右栏 Sitemap 上方并与 Sitemap 右边缘对齐。
$appVersion = app_version();
?>
  <footer class="site-footer glass-panel">
    <?php // 左侧区域：文字靠页脚内容区最左侧顶格对齐，支持多行与超链接。 ?>
    <div class="footer-region footer-region-left"><?php echo $footerLeftHtml; ?></div>
    <?php // 中间区域：位于页脚正中，文字居中显示，支持多行与超链接。 ?>
    <div class="footer-region footer-region-center"><?php echo $footerCenterHtml; ?></div>
    <?php // 右侧区域：上方显示程序版本号，下方一行包含右栏自定义文字、“柴草”站点超链接与最右端 Sitemap 链接，整体靠右对齐。 ?>
    <div class="footer-region footer-region-right">
      <?php if ($appVersion !== ''): ?>
        <span class="footer-version">Banqiao v<?php echo e($appVersion); ?></span>
      <?php endif; ?>
      <div class="footer-right-row">
        <div class="footer-region-text"><?php echo $footerRightHtml; ?></div>
        <?php // 站点品牌超链接：位于底部横排中 Sitemap 正前方（左侧），点击进入柴草首页 https://knmo.cn/。 ?>
        <a class="footer-brand-link" href="https://knmo.cn/">柴草</a>
        <?php if ($showSitemap): ?>
          <a class="footer-sitemap" href="<?php echo e(url('sitemap')); ?>">Sitemap</a>
        <?php endif; ?>
      </div>
    </div>
  </footer>
</div>
</body>
</html>