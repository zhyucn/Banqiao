<?php
/**
 * 后台公共页脚模板。
 *
 * 闭合主内容区与布局容器，并引入后台脚本（Tiptap 打包文件与少量原生交互脚本）；
 * 原“Banqiao 轻量博客程序 · 后台管理”页脚文字已按要求移除，不再输出后台页脚元素。
 *
 * @package Banqiao\Admin
 */

declare(strict_types=1);
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}
?>
    </main>
  </div>
</div>
<script src="<?php echo e(admin_asset_url('editor.js')); ?>" defer></script>
<script src="<?php echo e(admin_asset_url('admin.js')); ?>" defer></script>
</body>
</html>