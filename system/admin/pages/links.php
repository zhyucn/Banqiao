<?php
/**
 * 后台“友情链接”设置页面（system/admin/pages/links.php）。
 *
 * 入口：位于“样式与功能”页头的胶囊分段按钮第三项“友情链接”，侧栏不单列入口。
 * 功能：
 * 1. 申请自动检测开关：开启后访客提交申请时自动抓取回链页面，检测到本站链接自动通过，否则转人工审核；
 * 2. 每周自动检测开关：开启后每周三凌晨 02:00 自动检测全部友情链接（访问触发计划任务）；
 * 3. 手动检测：点击后逐条检测所有未拒绝的友情链接，对方下掉本站链接或检测异常时在列表中仅将网站名称标红，不自动撤下；
 * 4. 前台页面文案：可修改前台友情链接页面的标题与介绍文字（介绍支持 {count} 占位符显示已收录站点数）；
 * 5. 人工添加友情链接与审核待处理申请（通过 / 拒绝 / 删除）。
 *
 * @package Banqiao\Admin
 */

declare(strict_types=1);
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

use Banqiao\Csrf;
use Banqiao\FriendLinks;

/**
 * 校验并规范化后台新增/修改友情链接的表单输入。
 *
 * 后台人工添加与编辑共用同一套校验规则：名称与网站地址必填，简介、头像地址、回链页面地址可选，
 * 并对规范化后的网站地址做重复检查；供两个操作分支复用，避免同一套规则维护两份。
 *
 * @param int $ignoreId 修改时排除当前记录 ID；新增时传 0
 * @return array{errors:array<int,string>,name:string,url:string,description:string,avatar_url:string,backlink_url:string,discover_avatar:bool}
 *         校验结果与规范化后的字段值
 */
$validateLinkInput = static function (int $ignoreId = 0): array {
    $name = post_str('name');
    $siteUrl = FriendLinks::normalizeUrl(post_str('url'));
    $description = post_str('description');
    $avatarRaw = post_str('avatar_url');
    $backlinkRaw = post_str('backlink_url');
    $avatarUrl = $avatarRaw === '' ? '' : FriendLinks::normalizeUrl($avatarRaw);
    $backlinkUrl = $backlinkRaw === '' ? '' : FriendLinks::normalizeUrl($backlinkRaw);
    $errors = [];
    if (mb_strlen($name, 'UTF-8') < 1 || mb_strlen($name, 'UTF-8') > 60) {
        $errors[] = '网站名称需为 1–60 个字符。';
    }
    if ($siteUrl === null) {
        $errors[] = '网站地址格式不正确，请输入以 http:// 或 https:// 开头的有效地址。';
    }
    if (mb_strlen($description, 'UTF-8') > 200) {
        $errors[] = '网站简介不能超过 200 个字符。';
    }
    if ($avatarRaw !== '' && $avatarUrl === null) {
        $errors[] = '头像地址格式不正确（填写的头像地址需以 http:// 或 https:// 开头）。';
    }
    if ($backlinkRaw !== '' && $backlinkUrl === null) {
        $errors[] = '回链页面地址格式不正确（填写的回链页面需以 http:// 或 https:// 开头）。';
    }
    if ($errors === [] && $siteUrl !== null) {
        // 同一网站地址已存在时提示，避免重复录入；修改时排除当前记录本身。
        if ($ignoreId > 0) {
            $dup = db()->prepare('SELECT id FROM friend_links WHERE url = :url AND id <> :id LIMIT 1');
            $dup->execute([':url' => $siteUrl, ':id' => $ignoreId]);
        } else {
            $dup = db()->prepare('SELECT id FROM friend_links WHERE url = :url LIMIT 1');
            $dup->execute([':url' => $siteUrl]);
        }
        if ($dup->fetch() !== false) {
            $errors[] = $ignoreId > 0 ? '该网站地址已被其他友情链接使用，请更换网站地址。' : '该网站地址已存在，无需重复添加。';
        }
    }
    return [
        'errors' => $errors,
        'name' => $name,
        'url' => $siteUrl ?? '',
        'description' => $description,
        'avatar_url' => $avatarUrl ?? '',
        'backlink_url' => $backlinkUrl ?? '',
        'discover_avatar' => $avatarRaw === '',
    ];
};

// ---------- 表单提交处理 ----------

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    // 所有写操作必须校验 CSRF，防止跨站伪造审核、添加、删除或检测请求。
    Csrf::requireValid();
    $action = post_str('action');

    if ($action === 'save_settings') {
        // 申请自动检测默认开启；每周自动检测默认关闭，由管理员手动选择开启。
        set_setting('friend_link_auto_check', post_str('friend_link_auto_check') === '1' ? '1' : '0');
        set_setting('friend_link_weekly_check', post_str('friend_link_weekly_check') === '1' ? '1' : '0');
        flash('success', '友情链接检测设置已保存。');
        redirect(admin_url('links'));
    }

    if ($action === 'save_copy') {
        // 保存前台友情链接页面文案：标题 1–30 字，介绍 1–200 字，介绍可含 {count} 占位符动态显示已收录站点数。
        $copyTitle = post_str('page_title');
        $copyDesc = post_str('page_desc');
        $errors = [];
        if (mb_strlen($copyTitle, 'UTF-8') < 1 || mb_strlen($copyTitle, 'UTF-8') > 30) {
            $errors[] = '前台页面标题需为 1–30 个字符。';
        }
        if (mb_strlen($copyDesc, 'UTF-8') < 1 || mb_strlen($copyDesc, 'UTF-8') > 200) {
            $errors[] = '前台页面介绍需为 1–200 个字符。';
        }
        if ($errors !== []) {
            flash('error', implode(' ', $errors));
            redirect(admin_url('links'));
        }
        set_setting('friend_link_page_title', $copyTitle);
        set_setting('friend_link_page_desc', $copyDesc);
        flash('success', '前台页面标题与介绍已保存。');
        redirect(admin_url('links'));
    }

    if ($action === 'add') {
        // 后台人工添加：名称与网站地址必填，简介、头像地址、回链页面地址可选；新增后直接为已通过状态。
        $input = $validateLinkInput();
        if ($input['errors'] !== []) {
            flash('error', implode(' ', $input['errors']));
            redirect(admin_url('links'));
        }
        // 未填写头像地址时自动获取对方网站头像（首页 icon 声明或 /favicon.ico），获取不到则保持为空由前台显示首字。
        $avatarUrl = $input['discover_avatar'] ? FriendLinks::discoverAvatar($input['url']) : $input['avatar_url'];
        $insert = db()->prepare(
            'INSERT INTO friend_links (name, url, description, avatar_url, backlink_url, status, check_state, check_message, checked_at, created_at)
             VALUES (:name, :url, :description, :avatar_url, :backlink_url, :status, :check_state, :check_message, :checked_at, :created_at)'
        );
        $insert->execute([
            ':name' => $input['name'],
            ':url' => $input['url'],
            ':description' => $input['description'],
            ':avatar_url' => $avatarUrl,
            ':backlink_url' => $input['backlink_url'],
            ':status' => 'approved',
            ':check_state' => 'unchecked',
            ':check_message' => '',
            ':checked_at' => null,
            ':created_at' => date('Y-m-d H:i:s'),
        ]);
        flash('success', '友情链接已添加，可在列表中点击“手动检测”检测回链。');
        redirect(admin_url('links'));
    }

    if ($action === 'update') {
        // 修改已审核（已通过）的友情链接：校验规则与人工添加一致，保存后保持原审核状态；头像留空时自动重新获取对方网站头像。
        $id = (int) ($_POST['id'] ?? 0);
        $current = null;
        if ($id > 0) {
            $find = db()->prepare('SELECT id, status FROM friend_links WHERE id = :id LIMIT 1');
            $find->execute([':id' => $id]);
            $current = $find->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        if ($current === null || (string) $current['status'] !== 'approved') {
            flash('error', '只能修改已通过审核的友情链接。');
            redirect(admin_url('links'));
        }
        $input = $validateLinkInput($id);
        if ($input['errors'] !== []) {
            flash('error', implode(' ', $input['errors']));
            redirect(admin_url('links', ['edit' => $id]));
        }
        $avatarUrl = $input['discover_avatar'] ? FriendLinks::discoverAvatar($input['url']) : $input['avatar_url'];
        $upd = db()->prepare('UPDATE friend_links SET name = :name, url = :url, description = :description, avatar_url = :avatar_url, backlink_url = :backlink_url WHERE id = :id');
        $upd->execute([
            ':name' => $input['name'],
            ':url' => $input['url'],
            ':description' => $input['description'],
            ':avatar_url' => $avatarUrl,
            ':backlink_url' => $input['backlink_url'],
            ':id' => $id,
        ]);
        flash('success', '友情链接已修改。');
        redirect(admin_url('links'));
    }

    if ($action === 'set_status') {
        $id = (int) ($_POST['id'] ?? 0);
        $target = post_str('target');
        if ($id > 0 && in_array($target, ['pending', 'approved', 'rejected'], true)) {
            $stmt = db()->prepare('UPDATE friend_links SET status = :status WHERE id = :id');
            $stmt->execute([':status' => $target, ':id' => $id]);
            $labels = ['pending' => '待审核', 'approved' => '已通过', 'rejected' => '已拒绝'];
            flash('success', '友情链接状态已更新为“' . $labels[$target] . '”。');
        }
        redirect(admin_url('links'));
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            db()->prepare('DELETE FROM friend_links WHERE id = :id')->execute([':id' => $id]);
            flash('success', '友情链接已删除。');
        }
        redirect(admin_url('links'));
    }

    if ($action === 'check_all') {
        // 手动检测：逐条检测全部未拒绝链接；只更新检测结果与时间，不修改审核状态、不自动撤下。
        $counts = FriendLinks::checkAll();
        flash(
            'success',
            '手动检测完成：共检测 ' . $counts['checked'] . ' 条，通过 ' . $counts['ok'] . ' 条，未找到本站链接 ' . $counts['missing'] . ' 条，检测异常 ' . $counts['error'] . ' 条。'
        );
        redirect(admin_url('links'));
    }

    redirect(admin_url('links'));
}

// ---------- 列表筛选与数据读取 ----------

$statusFilter = get_str('status');
$statusMap = ['pending' => '待审核', 'approved' => '已通过', 'rejected' => '已拒绝'];
if (!array_key_exists($statusFilter, $statusMap)) {
    $statusFilter = '';
}
$page = get_page('page', 1);
$perPage = 15;
$where = '1 = 1';
$params = [];
if ($statusFilter !== '') {
    $where = 'fl.status = :status';
    $params[':status'] = $statusFilter;
}
$countStmt = db()->prepare('SELECT COUNT(*) FROM friend_links fl WHERE ' . $where);
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();
$pages = max(1, (int) ceil($total / $perPage));
$page = max(1, min($page, $pages));

$sql = 'SELECT fl.* FROM friend_links fl WHERE ' . $where
    . " ORDER BY CASE fl.status WHEN 'pending' THEN 0 WHEN 'approved' THEN 1 ELSE 2 END, fl.created_at DESC, fl.id DESC"
    . ' LIMIT :limit OFFSET :offset';
$stmt = db()->prepare($sql);
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v);
}
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 编辑已审核友情链接：GET ?edit=ID 读取记录并回填到右上方表单；仅允许编辑已通过状态，其他状态忽略。
$editId = (int) get_str('edit');
$editRow = null;
if ($editId > 0) {
    $editStmt = db()->prepare("SELECT * FROM friend_links WHERE id = :id AND status = 'approved' LIMIT 1");
    $editStmt->execute([':id' => $editId]);
    $editRow = $editStmt->fetch(PDO::FETCH_ASSOC) ?: null;
}
$isEditing = $editRow !== null;
$formAction = $isEditing ? 'update' : 'add';
$formName = $isEditing ? (string) $editRow['name'] : '';
$formUrl = $isEditing ? (string) $editRow['url'] : '';
$formDesc = $isEditing ? (string) $editRow['description'] : '';
$formAvatar = $isEditing ? (string) $editRow['avatar_url'] : '';
$formBacklink = $isEditing ? (string) $editRow['backlink_url'] : '';

$pendingTotal = (int) db()->query("SELECT COUNT(*) FROM friend_links WHERE status = 'pending'")->fetchColumn();
$allTotal = (int) db()->query('SELECT COUNT(*) FROM friend_links')->fetchColumn();
$lastCheckedAt = (string) (db()->query('SELECT MAX(checked_at) FROM friend_links')->fetchColumn() ?: '');
$autoCheckOn = setting('friend_link_auto_check', '1') === '1';
$weeklyCheckOn = setting('friend_link_weekly_check', '0') === '1';
$pageTitleSetting = trim(setting('friend_link_page_title', ''));
if ($pageTitleSetting === '') {
    $pageTitleSetting = '友情链接';
}
$pageDescSetting = trim(setting('friend_link_page_desc', ''));
if ($pageDescSetting === '') {
    $pageDescSetting = '欢迎与本站交换友情链接。目前已收录 {count} 个站点，填写下方申请表即可提交申请。';
}
$lastAutoCheck = setting('friend_link_last_auto_check', '');
$lastAutoResult = setting('friend_link_last_auto_result', '');
$nextDue = date('Y-m-d H:i', FriendLinks::nextDueTimestamp());
$checkLabels = [
    'unchecked' => '未检测',
    'ok' => '检测通过',
    'missing' => '未找到本站链接',
    'error' => '检测异常',
];
?>
<?php // 页面唯一 h1 供读屏识别当前页；视觉上与其余六项共用同一组七段胶囊切换，当前页滑块停在第三项。 ?>
<h1 class="sr-only">友情链接</h1>
<div class="page-head">
  <div>
    <?php echo admin_settings_nav('links'); ?>
    <p>共 <?php echo $allTotal; ?> 条友情链接，其中待审核 <?php echo $pendingTotal; ?> 条；可管理申请、人工添加并检测回链状态。</p>
  </div>
</div>

<?php // 顶部两栏：左侧检测设置（申请自动检测、每周自动检测与手动检测），右侧人工添加友情链接。 ?>
<div class="two-col links-admin-grid">
  <section class="panel glass-card settings-card links-settings-card" aria-labelledby="links-settings-title">
    <h2 class="panel-title" id="links-settings-title">检测设置</h2>
    <p class="panel-desc">“申请自动检测”决定访客申请时是否自动审核；“每周自动检测”开启后每周三凌晨 2:00 自动检测全部友情链接。</p>
    <form method="post" action="<?php echo e(admin_url('links')); ?>" data-autosubmit>
      <?php echo csrf_field(); ?>
      <input type="hidden" name="action" value="save_settings">
      <div class="style-switch-list">
        <div class="style-switch-item">
          <div class="style-switch-text">
            <h3 class="style-switch-title" id="links-auto-apply-label">申请自动检测</h3>
            <p class="style-switch-desc" id="links-auto-apply-desc">申请时检测回链页面，检测到本站链接则自动通过；未检测到或异常则进入人工审核。</p>
          </div>
          <div class="style-segment" role="radiogroup" aria-labelledby="links-auto-apply-label" aria-describedby="links-auto-apply-desc">
            <input class="style-segment-input" id="links-auto-apply-off" name="friend_link_auto_check" type="radio" value="0"<?php echo !$autoCheckOn ? ' checked' : ''; ?>>
            <label class="style-segment-option" for="links-auto-apply-off">关闭</label>
            <input class="style-segment-input" id="links-auto-apply-on" name="friend_link_auto_check" type="radio" value="1"<?php echo $autoCheckOn ? ' checked' : ''; ?>>
            <label class="style-segment-option" for="links-auto-apply-on">开启</label>
            <span class="style-segment-slider" aria-hidden="true"></span>
          </div>
        </div>
        <div class="style-switch-item">
          <div class="style-switch-text">
            <h3 class="style-switch-title" id="links-weekly-label">每周自动检测</h3>
            <p class="style-switch-desc" id="links-weekly-desc">开启后每周三凌晨 02:00 自动检测全部友情链接，检测异常或对方下掉链接时在列表中仅将网站名称标红、不撤下。</p>
          </div>
          <div class="style-segment" role="radiogroup" aria-labelledby="links-weekly-label" aria-describedby="links-weekly-desc">
            <input class="style-segment-input" id="links-weekly-off" name="friend_link_weekly_check" type="radio" value="0"<?php echo !$weeklyCheckOn ? ' checked' : ''; ?>>
            <label class="style-segment-option" for="links-weekly-off">关闭</label>
            <input class="style-segment-input" id="links-weekly-on" name="friend_link_weekly_check" type="radio" value="1"<?php echo $weeklyCheckOn ? ' checked' : ''; ?>>
            <label class="style-segment-option" for="links-weekly-on">开启</label>
            <span class="style-segment-slider" aria-hidden="true"></span>
          </div>
        </div>
      </div>
    </form>
    <?php // 手动检测与计划任务状态：独立表单，避免嵌套在设置表单内。 ?>
    <div class="links-check-bar">
      <form class="inline-form" method="post" action="<?php echo e(admin_url('links')); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="check_all">
        <button class="glass-btn glass-btn-primary" type="submit">手动检测</button>
      </form>
      <div class="links-check-meta">
        <?php if ($lastCheckedAt !== ''): ?><span>最近检测：<?php echo e(format_date($lastCheckedAt, 'Y-m-d H:i')); ?></span><?php endif; ?>
        <?php if ($weeklyCheckOn): ?><span>下次计划：<?php echo e($nextDue); ?></span><?php endif; ?>
        <?php if ($lastAutoCheck !== ''): ?><span>上次自动：<?php echo e($lastAutoCheck); ?><?php echo $lastAutoResult !== '' ? '（' . e($lastAutoResult) . '）' : ''; ?></span><?php endif; ?>
      </div>
    </div>
  </section>

  <?php // 右上卡片：默认“人工添加友情链接”；点击列表中已通过链接的“编辑”后切换为“编辑友情链接”并回填原数据。 ?>
  <section class="panel glass-card settings-card links-add-card" id="links-add-card" aria-labelledby="links-add-title">
    <h2 class="panel-title" id="links-add-title"><?php echo $isEditing ? '编辑友情链接' : '人工添加友情链接'; ?></h2>
    <p class="panel-desc">
      <?php if ($isEditing): ?>
        修改已通过审核的友情链接信息，保存后保持“已通过”状态；头像地址留空时将自动尝试获取对方网站头像。
      <?php else: ?>
        新增后直接为“已通过”状态；简介、头像与回链页面可选，头像留空时自动尝试获取对方网站头像。
      <?php endif; ?>
    </p>
    <form method="post" action="<?php echo e(admin_url('links')); ?>">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="action" value="<?php echo e($formAction); ?>">
      <?php if ($isEditing): ?><input type="hidden" name="id" value="<?php echo (int) $editRow['id']; ?>"><?php endif; ?>
      <div class="form-grid">
        <div class="form-field">
          <label for="links-add-name">网站名称 <span class="required">*</span></label>
          <input id="links-add-name" name="name" type="text" maxlength="60" required value="<?php echo e($formName); ?>" placeholder="例如：示例博客">
        </div>
        <div class="form-field">
          <label for="links-add-url">网站地址 <span class="required">*</span></label>
          <input id="links-add-url" name="url" type="url" maxlength="255" required value="<?php echo e($formUrl); ?>" placeholder="https://example.com">
        </div>
        <div class="form-field form-field-full">
          <label for="links-add-desc">网站简介</label>
          <input id="links-add-desc" name="description" type="text" maxlength="200" value="<?php echo e($formDesc); ?>" placeholder="可选，简短介绍网站内容">
        </div>
        <div class="form-field">
          <label for="links-add-avatar">头像地址</label>
          <input id="links-add-avatar" name="avatar_url" type="url" maxlength="255" value="<?php echo e($formAvatar); ?>" placeholder="留空自动获取对方网站头像">
        </div>
        <div class="form-field">
          <label for="links-add-backlink">回链页面地址</label>
          <input id="links-add-backlink" name="backlink_url" type="url" maxlength="255" value="<?php echo e($formBacklink); ?>" placeholder="可选，包含本站链接的页面">
        </div>
      </div>
      <div class="style-form-actions">
        <?php if ($isEditing): ?><a class="glass-btn" href="<?php echo e(admin_url('links')); ?>">取消编辑</a><?php endif; ?>
        <button class="glass-btn glass-btn-primary" type="submit"><?php echo $isEditing ? '保存修改' : '添加友情链接'; ?></button>
      </div>
    </form>
  </section>
</div>

<?php // 前台页面文案卡片：可修改前台友情链接页面的标题与介绍文字；{count} 占位符会动态替换为已收录站点数量。 ?>
<section class="panel glass-card settings-card links-copy-card" aria-labelledby="links-copy-title">
  <h2 class="panel-title" id="links-copy-title">前台页面文案</h2>
  <p class="panel-desc">修改前台“友情链接”页的标题与介绍文字；介绍中可使用 <code>{count}</code> 占位符自动显示已收录站点数量。</p>
  <form method="post" action="<?php echo e(admin_url('links')); ?>">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="action" value="save_copy">
    <div class="form-grid">
      <div class="form-field form-field-full">
        <label for="links-copy-title-input">页面标题 <span class="required">*</span></label>
        <input id="links-copy-title-input" name="page_title" type="text" maxlength="30" required value="<?php echo e($pageTitleSetting); ?>" placeholder="友情链接">
      </div>
      <div class="form-field form-field-full">
        <label for="links-copy-desc-input">页面介绍 <span class="required">*</span></label>
        <textarea id="links-copy-desc-input" name="page_desc" maxlength="200" rows="2" required placeholder="欢迎与本站交换友情链接。目前已收录 {count} 个站点，填写下方申请表即可提交申请。"><?php echo e($pageDescSetting); ?></textarea>
      </div>
    </div>
    <div class="style-form-actions">
      <button class="glass-btn glass-btn-primary" type="submit">保存文案</button>
    </div>
  </form>
</section>

<?php // 状态筛选与列表统计：按审核状态筛选，显示当前筛选条数。 ?>
<div class="filter-bar glass-card links-filter-bar">
  <nav class="filter-group" aria-label="按友情链接审核状态筛选">
    <a class="filter-pill<?php echo $statusFilter === '' ? ' is-active' : ''; ?>" href="<?php echo e(admin_url('links')); ?>">全部（<?php echo $allTotal; ?>）</a>
    <?php foreach ($statusMap as $key => $label): ?>
      <a class="filter-pill<?php echo $statusFilter === $key ? ' is-active' : ''; ?>" href="<?php echo e(admin_url('links', ['status' => $key])); ?>"><?php echo e($label); ?></a>
    <?php endforeach; ?>
  </nav>
  <span class="links-list-summary">当前筛选共 <?php echo $total; ?> 条</span>
</div>

<section class="panel glass-card links-list-panel" aria-labelledby="links-list-title">
  <h2 class="panel-title" id="links-list-title">友情链接列表</h2>
  <?php if ($rows === []): ?>
    <p class="panel-empty">当前筛选条件下没有友情链接。可以在上方人工添加，或等待访客在前台提交申请。</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="admin-table links-table">
        <thead>
          <tr>
            <th scope="col">网站</th>
            <th scope="col">简介</th>
            <th scope="col">审核状态</th>
            <th scope="col">检测结果</th>
            <th scope="col">操作</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <?php
            $rowStatus = (string) $row['status'];
            $rowCheck = (string) $row['check_state'];
            $isBroken = $rowStatus === 'approved' && in_array($rowCheck, ['missing', 'error'], true);
            ?>
            <tr class="<?php echo $isBroken ? 'is-link-broken' : ''; ?>">
              <td class="links-site-cell">
                <?php if ((string) $row['avatar_url'] !== ''): ?>
                  <img class="links-site-avatar" src="<?php echo e((string) $row['avatar_url']); ?>" alt="" width="36" height="36" loading="lazy" referrerpolicy="no-referrer">
                <?php else: ?>
                  <span class="links-site-avatar links-site-avatar-text" aria-hidden="true"><?php echo e(initial_char((string) $row['name'])); ?></span>
                <?php endif; ?>
                <div class="links-site-info">
                  <a class="links-site-name" href="<?php echo e((string) $row['url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo e((string) $row['name']); ?></a>
                  <span class="links-site-url"><?php echo e((string) $row['url']); ?></span>
                  <?php if ((string) $row['backlink_url'] !== ''): ?>
                    <span class="links-site-backlink">回链：<a href="<?php echo e((string) $row['backlink_url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo e((string) $row['backlink_url']); ?></a></span>
                  <?php endif; ?>
                </div>
              </td>
              <td><p class="links-desc-cell"><?php echo (string) $row['description'] !== '' ? e((string) $row['description']) : '—'; ?></p></td>
              <td><span class="badge badge-<?php echo e($rowStatus === 'rejected' ? 'rejected' : $rowStatus); ?>"><?php echo e($statusMap[$rowStatus] ?? '未知'); ?></span></td>
              <td>
                <span class="badge link-check-badge link-check-<?php echo e($rowCheck); ?>"><?php echo e($checkLabels[$rowCheck] ?? '未检测'); ?></span>
                <?php if ((string) $row['check_message'] !== ''): ?><span class="links-check-msg"><?php echo e((string) $row['check_message']); ?></span><?php endif; ?>
                <?php if ((string) ($row['checked_at'] ?? '') !== ''): ?><time class="links-check-time"><?php echo e(format_date((string) $row['checked_at'], 'Y-m-d H:i')); ?></time><?php endif; ?>
              </td>
              <td>
                <div class="links-row-actions">
                  <?php if ($rowStatus === 'approved'): ?>
                    <?php // 已通过审核的友情链接可再次修改：带上当前筛选条件进入编辑态并定位到右上卡片。 ?>
                    <a class="glass-btn" href="<?php echo e(admin_url('links', array_merge($statusFilter !== '' ? ['status' => $statusFilter] : [], ['edit' => (int) $row['id']]))); ?>#links-add-card">编辑</a>
                  <?php endif; ?>
                  <?php if ($rowStatus !== 'approved'): ?>
                    <form class="inline-form" method="post" action="<?php echo e(admin_url('links')); ?>">
                      <?php echo csrf_field(); ?>
                      <input type="hidden" name="action" value="set_status"><input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>"><input type="hidden" name="target" value="approved">
                      <button class="glass-btn glass-btn-primary" type="submit">通过审核</button>
                    </form>
                  <?php endif; ?>
                  <?php if ($rowStatus !== 'rejected'): ?>
                    <form class="inline-form" method="post" action="<?php echo e(admin_url('links')); ?>">
                      <?php echo csrf_field(); ?>
                      <input type="hidden" name="action" value="set_status"><input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>"><input type="hidden" name="target" value="rejected">
                      <button class="glass-btn" type="submit">拒绝</button>
                    </form>
                  <?php endif; ?>
                  <form class="inline-form" method="post" action="<?php echo e(admin_url('links')); ?>" data-confirm="确定删除《<?php echo e((string) $row['name']); ?>》这条友情链接吗？">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
                    <button class="text-danger" type="submit">删除</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php if ($pages > 1): ?>
  <nav class="admin-pagination" aria-label="友情链接分页">
    <?php $fp = $statusFilter !== '' ? ['status' => $statusFilter] : []; ?>
    <?php if ($page > 1): ?><a class="glass-btn" href="<?php echo e(admin_url('links', $fp + ['page' => $page - 1])); ?>">上一页</a><?php endif; ?>
    <span class="admin-pagination-info">第 <?php echo $page; ?> / <?php echo $pages; ?> 页</span>
    <?php if ($page < $pages): ?><a class="glass-btn" href="<?php echo e(admin_url('links', $fp + ['page' => $page + 1])); ?>">下一页</a><?php endif; ?>
  </nav>
<?php endif; ?>