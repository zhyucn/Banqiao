<?php
/**
 * 404 页面模板（404.php）。
 *
 * 当路由未匹配或内容不存在时由入口控制器以 404 状态码渲染。
 *
 * @package Banqiao\Theme
 */

declare(strict_types=1);
use Banqiao\View;

if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

echo View::theme('header', ['pageTitle' => '页面未找到']);
?>
<div class="layout">
  <main id="main" class="content-column">
    <section class="empty-state glass-card not-found">
      <p class="not-found-code" aria-hidden="true">404</p>
      <h1>页面未找到</h1>
      <p>你访问的页面可能已被删除、改名，或者链接输入有误。</p>
      <p><a class="glass-btn glass-btn-primary" href="<?php echo e(url('')); ?>">返回首页</a></p>
    </section>
  </main>

  <aside class="sidebar-column" aria-label="博客侧边栏">
    <?php View::partial('sidebar'); ?>
  </aside>
</div>
<?php echo View::theme('footer'); ?>