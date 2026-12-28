<?php
/**
 * 后台文章编辑页面（新建与编辑共用）。
 *
 * 功能：标题、Slug、状态、分类、置顶方式、标签、摘要、发布时间、评论开关与 Tiptap 正文；
 * 状态“发布 / 草稿 / 定时发送”使用三段平滑胶囊分段按钮；发布时间选择未来时间时自动转为定时发送，到点自动发布；
 * 标签输入框下方提供最多三排的常用标签快捷选择；
 * 置顶分为不置顶 / 分类置顶 / 全局置顶，未选择分类时分类置顶按钮自动置灰不可选；
 * 正文提交后按白名单净化 HTML 再保存，并在同一事务内保存正文、标签关联。仅管理文章，不再提供独立页面类型。
 * “正文”标签右侧显示 Tiptap 编辑器内核版本号；编辑器工具栏提供图片上传按钮，上传后自动插入正文。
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

$categories = db()->query('SELECT id, name FROM categories ORDER BY sort_order ASC, id ASC')->fetchAll(PDO::FETCH_ASSOC);
// 编辑器内核版本号：与 .build-tiptap/package.json 中的 @tiptap/core 版本保持一致，升级 Tiptap 时同步更新此处。
$editorVersion = '3.35.3';
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$error = '';
$form = [
    'id' => 0,
    'title' => '',
    'slug' => '',
    'status' => 'publish',
    'category_id' => 0,
    'pin_mode' => 'none',
    'excerpt' => '',
    'comment_status' => 1,
    'published_at' => date('Y-m-d H:i:s'),
    'tags' => '',
    'content_html' => '',
    'content_json' => '',
];
$existing = null;

// ---------- 读取待编辑内容（GET） ----------
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' && $id > 0) {
    $stmt = db()->prepare('SELECT * FROM posts WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!is_array($existing)) {
        flash('error', '要编辑的文章不存在或已被删除。');
        redirect(admin_url('posts'));
    }
    $tagStmt = db()->prepare('SELECT t.name FROM tags t INNER JOIN post_tags pt ON pt.tag_id = t.id WHERE pt.post_id = :id ORDER BY t.id ASC');
    $tagStmt->execute([':id' => $id]);
    // 状态归一化：允许 publish / draft / scheduled；历史数据按发布时间与当前时间校正显示状态。
    $existingStatus = (string) $existing['status'];
    if (!in_array($existingStatus, ['publish', 'draft', 'scheduled'], true)) {
        $existingStatus = 'publish';
    }
    $existingPubAt = (string) ($existing['published_at'] ?? $existing['created_at']);
    $existingPubTs = $existingPubAt !== '' ? strtotime($existingPubAt) : false;
    // 定时发送已到时间（或时间无效）时按已发布显示；已发布但发布时间在未来时按定时发送显示，保存后自动落库。
    if ($existingStatus === 'scheduled' && ($existingPubTs === false || $existingPubTs <= time())) {
        $existingStatus = 'publish';
    } elseif ($existingStatus === 'publish' && $existingPubTs !== false && $existingPubTs > time()) {
        $existingStatus = 'scheduled';
    }
    $form = [
        'id' => (int) $existing['id'],
        'title' => (string) $existing['title'],
        'slug' => (string) $existing['slug'],
        'status' => $existingStatus,
        'category_id' => (int) ($existing['category_id'] ?? 0),
        // 读取已保存的置顶方式：仅接受 none / category / global；分类置顶但文章已无分类时自动回退为不置顶。
        'pin_mode' => in_array((string) ($existing['pin_mode'] ?? 'none'), ['none', 'category', 'global'], true)
            ? ((string) ($existing['pin_mode'] ?? 'none') === 'category' && (int) ($existing['category_id'] ?? 0) <= 0 ? 'none' : (string) ($existing['pin_mode'] ?? 'none'))
            : 'none',
        'excerpt' => (string) $existing['excerpt'],
        'comment_status' => (int) $existing['comment_status'],
        'published_at' => $existingPubAt,
        'tags' => implode(', ', array_column($tagStmt->fetchAll(PDO::FETCH_ASSOC), 'name')),
        'content_html' => (string) $existing['content_html'],
        'content_json' => (string) ($existing['content_json'] ?? ''),
    ];
}

// ---------- 保存处理（POST） ----------
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    Csrf::requireValid();
    $id = (int) ($_POST['id'] ?? 0);
    $existing = null;
    if ($id > 0) {
        $stmt = db()->prepare('SELECT * FROM posts WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($existing === null) {
            flash('error', '要编辑的文章不存在或已被删除。');
            redirect(admin_url('posts'));
        }
    }

    $form = [
        'id' => $id,
        'title' => post_str('title'),
        'slug' => post_str('slug'),
        'status' => in_array(post_str('status'), ['publish', 'draft', 'scheduled'], true) ? post_str('status') : 'publish',
        'category_id' => (int) post_str('category_id'),
        'pin_mode' => in_array(post_str('pin_mode'), ['none', 'category', 'global'], true) ? post_str('pin_mode') : 'none',
        'excerpt' => post_str('excerpt'),
        'comment_status' => isset($_POST['comment_status']) ? 1 : 0,
        'published_at' => post_str('published_at'),
        'tags' => post_str('tags'),
        'content_html' => (string) ($_POST['content_html'] ?? ''),
        'content_json' => (string) ($_POST['content_json'] ?? ''),
    ];
    $pubInput = $form['published_at'];
    $form['published_at'] = preg_replace('~^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2})$~', '$1 $2:00', $pubInput) ?? $pubInput;

    // 基础校验。
    $title = $form['title'];
    if ($title === '' || mb_strlen($title, 'UTF-8') > 200) {
        $error = '标题不能为空，且不能超过 200 个字符。';
    }
    $contentHtml = sanitize_html($form['content_html']);
    // 正文至少要有文字或图片之一：仅插入图片而无文字的文章也允许保存，避免编辑器上传图片后无法单独成文。
    if ($error === '' && trim(strip_tags($contentHtml)) === '' && preg_match('~<img\b~i', $contentHtml) !== 1) {
        $error = '正文不能为空，请填写文章内容。';
    }
    $publishedAt = null;
    if ($error === '' && $form['published_at'] !== '') {
        $ts = strtotime($form['published_at']);
        if ($ts === false) {
            $error = '发布时间格式不正确。';
        } else {
            $publishedAt = date('Y-m-d H:i:s', $ts);
        }
    }
    if ($error === '' && $form['status'] !== 'draft' && $publishedAt === null) {
        // 发布或定时发送未填时间时：编辑沿用原发布时间，新建使用当前时间。
        $publishedAt = $existing !== null && !empty($existing['published_at']) ? (string) $existing['published_at'] : date('Y-m-d H:i:s');
    }
    // 定时发送判定：草稿保持草稿；发布 / 定时发送状态下，发布时间在未来自动转为定时发送，否则转为已发布。
    // 这样即使浏览器未启用 JavaScript 或直接提交表单，服务端仍能保证状态与发布时间一致。
    if ($error === '') {
        $publishedTs = $publishedAt !== null ? strtotime($publishedAt) : false;
        if ($form['status'] !== 'draft') {
            $form['status'] = ($publishedTs !== false && $publishedTs > time()) ? 'scheduled' : 'publish';
        }
    }

    if ($error === '') {
        // 净化后的正文与合法 JSON 才写库；无效 JSON 置空，前端仍可从 HTML 恢复内容。
        $contentJson = null;
        if ($form['content_json'] !== '') {
            $decoded = json_decode($form['content_json'], true);
            if (is_array($decoded) && ($decoded['type'] ?? '') === 'doc') {
                $contentJson = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }
        $slugBase = slugify($form['slug'] !== '' ? $form['slug'] : $title);
        $slug = unique_slug($slugBase, 'posts', $id);
        $categoryId = (int) $form['category_id'];
        if ($categoryId > 0) {
            $c = db()->prepare('SELECT id FROM categories WHERE id = :id LIMIT 1');
            $c->execute([':id' => $categoryId]);
            if ($c->fetch() === false) {
                $categoryId = 0;
            }
        }
        // 未选择分类时分类置顶不可用，服务端强制回退为不置顶，避免产生无归属的分类置顶文章。
        $pinMode = $form['pin_mode'];
        if ($pinMode === 'category' && $categoryId <= 0) {
            $pinMode = 'none';
        }
        $form['pin_mode'] = $pinMode;
        $excerpt = $form['excerpt'] !== '' ? mb_substr($form['excerpt'], 0, 500, 'UTF-8') : excerpt($contentHtml, 180);
        if ($excerpt === '') {
            $excerpt = mb_substr($title, 0, 120, 'UTF-8');
        }

        // 解析标签：支持中英文逗号分隔，按名称去重，不存在则自动创建。
        $rawTags = preg_split('/[,，]+/u', $form['tags']) ?: [];
        $tagNames = [];
        foreach ($rawTags as $t) {
            $t = trim($t);
            if ($t !== '' && !in_array($t, $tagNames, true)) {
                $tagNames[] = mb_substr($t, 0, 80, 'UTF-8');
            }
        }

        $pdo = db();
        $now = date('Y-m-d H:i:s');
        $uid = (int) (Auth::user()['id'] ?? 0);
        try {
            $pdo->beginTransaction();
            if ($id > 0) {
                // 更新时不修改 type 字段，新文章统一使用数据库默认的 post 类型。
                $sql = 'UPDATE posts SET user_id = :user_id, title = :title, slug = :slug, excerpt = :excerpt,
                        content_html = :content_html, content_json = :content_json, status = :status,
                        category_id = :category_id, pin_mode = :pin_mode, comment_status = :comment_status, published_at = :published_at,
                        updated_at = :updated_at WHERE id = :id';
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    ':user_id' => $uid, ':title' => $title, ':slug' => $slug, ':excerpt' => $excerpt,
                    ':content_html' => $contentHtml, ':content_json' => $contentJson,
                    ':status' => $form['status'], ':category_id' => $categoryId > 0 ? $categoryId : null,
                    ':pin_mode' => $pinMode,
                    ':comment_status' => $form['comment_status'], ':published_at' => $publishedAt,
                    ':updated_at' => $now, ':id' => $id,
                ]);
            } else {
                // 新建文章固定写入 type = 'post'，后台不再创建独立页面。
                $sql = "INSERT INTO posts (user_id, title, slug, excerpt, content_html, content_json, type, status, category_id, pin_mode, comment_status, views, published_at, created_at, updated_at)
                        VALUES (:user_id, :title, :slug, :excerpt, :content_html, :content_json, 'post', :status, :category_id, :pin_mode, :comment_status, 0, :published_at, :created_at, :updated_at)";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    ':user_id' => $uid, ':title' => $title, ':slug' => $slug, ':excerpt' => $excerpt,
                    ':content_html' => $contentHtml, ':content_json' => $contentJson,
                    ':status' => $form['status'], ':category_id' => $categoryId > 0 ? $categoryId : null,
                    ':pin_mode' => $pinMode,
                    ':comment_status' => $form['comment_status'], ':published_at' => $publishedAt,
                    ':created_at' => $now, ':updated_at' => $now,
                ]);
                $id = (int) $pdo->lastInsertId();
            }

            // 重建标签关联。
            $pdo->prepare('DELETE FROM post_tags WHERE post_id = :id')->execute([':id' => $id]);
            $findTag = $pdo->prepare('SELECT id FROM tags WHERE name = :name LIMIT 1');
            $insertTag = $pdo->prepare('INSERT INTO tags (name, slug, created_at) VALUES (:name, :slug, :created_at)');
            $linkTag = $pdo->prepare('INSERT IGNORE INTO post_tags (post_id, tag_id) VALUES (:post_id, :tag_id)');
            foreach ($tagNames as $tName) {
                $findTag->execute([':name' => $tName]);
                $tid = (int) $findTag->fetchColumn();
                if ($tid <= 0) {
                    $tSlug = unique_slug(slugify($tName) !== '' ? slugify($tName) : 'tag', 'tags');
                    $insertTag->execute([':name' => $tName, ':slug' => $tSlug, ':created_at' => $now]);
                    $tid = (int) $pdo->lastInsertId();
                }
                $linkTag->execute([':post_id' => $id, ':tag_id' => $tid]);
            }
            $pdo->commit();
            // 按规范化后的最终状态输出不同提示：已发布 / 定时发送（附带计划时间）/ 草稿。
            if ($form['status'] === 'publish') {
                $successMessage = '文章已保存并发布。';
            } elseif ($form['status'] === 'scheduled') {
                $successMessage = '定时发送已设置，将于 ' . date('Y-m-d H:i', (int) strtotime((string) $publishedAt)) . ' 自动发布。';
            } else {
                $successMessage = '草稿已保存。';
            }
            flash('success', $successMessage);
            redirect(admin_url('post-edit', ['id' => $id]));
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = '保存失败：' . $e->getMessage();
        }
    }
}

// 常用标签：按已发布文章引用数量从多到少排序，供编辑页标签输入框下方快捷点选。
$commonTags = [];
try {
    $commonTags = db()->query(
        "SELECT t.id, t.name, COUNT(p.id) AS usage_count
         FROM tags t
         LEFT JOIN post_tags pt ON pt.tag_id = t.id
         LEFT JOIN posts p ON p.id = pt.post_id AND p.status = 'publish' AND p.type = 'post'
         GROUP BY t.id, t.name
         ORDER BY usage_count DESC, t.id ASC"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    // 标签表异常时保持空列表，不影响文章编辑主体表单。
    $commonTags = [];
}
// 当前表单已填写的标签（转小写）用于初始化常用标签高亮状态，兼容中英文逗号分隔。
$selectedTagLower = [];
foreach (preg_split('/[,，]+/u', (string) $form['tags']) ?: [] as $selectedTag) {
    $selectedTag = trim($selectedTag);
    if ($selectedTag !== '') {
        $selectedTagLower[] = mb_strtolower($selectedTag, 'UTF-8');
    }
}
// 置顶状态归一化：未选择分类时分类置顶置灰并强制视为不置顶；分类按钮初始禁用状态由服务端直接输出。
$pinMode = in_array((string) $form['pin_mode'], ['none', 'category', 'global'], true) ? (string) $form['pin_mode'] : 'none';
$categorySelected = (int) $form['category_id'] > 0;
if ($pinMode === 'category' && !$categorySelected) {
    $pinMode = 'none';
}
$categoryPinDisabled = !$categorySelected;

$pubValue = $form['published_at'] !== '' ? str_replace(' ', 'T', substr($form['published_at'], 0, 16)) : '';
$previewUrl = '';
if ($id > 0 && $existing !== null && $existing['status'] === 'publish') {
    $previewUrl = post_url($existing);
}
?>
<div class="page-head">
  <div>
    <h1><?php echo $id > 0 ? '编辑文章' : '写文章'; ?></h1>
  </div>
  <div class="page-actions">
    <?php if ($previewUrl !== ''): ?>
      <a class="glass-btn" href="<?php echo e($previewUrl); ?>" target="_blank" rel="noopener">查看前台</a>
    <?php endif; ?>
    <a class="glass-btn" href="<?php echo e(admin_url('posts')); ?>">返回列表</a>
  </div>
</div>

<?php if ($error !== ''): ?>
  <p class="flash-item flash-error" role="alert"><?php echo e($error); ?></p>
<?php endif; ?>

<form class="editor-layout" method="post" action="<?php echo e(admin_url('post-edit')); ?>">
  <?php echo csrf_field(); ?>
  <input type="hidden" name="id" value="<?php echo (int) $form['id']; ?>">
  <input type="hidden" id="content_json" name="content_json" value="<?php echo e($form['content_json']); ?>">

  <div class="editor-main glass-card">
    <div class="form-field">
      <label for="post-title">标题</label>
      <input class="title-input" id="post-title" name="title" type="text" required maxlength="200" value="<?php echo e($form['title']); ?>" placeholder="请输入标题">
    </div>

    <div class="form-field">
      <label for="post-slug">Slug（链接别名，可留空自动生成）</label>
      <input id="post-slug" name="slug" type="text" maxlength="200" value="<?php echo e($form['slug']); ?>" placeholder="例如 hello-world，留空则按标题生成">
    </div>

    <div class="form-field">
      <!-- 正文标题行：左侧为“正文”标签，右侧显示当前 Tiptap 编辑器内核版本号 -->
      <div class="editor-head">
        <span class="field-label">正文</span>
        <span class="editor-version" title="Tiptap 编辑器内核版本">Tiptap v<?php echo e($editorVersion); ?></span>
      </div>
      <!-- 编辑器容器：data-upload-url 指向后台图片上传接口，供工具栏“图片”按钮异步上传使用 -->
      <div class="editor-shell" data-editor-root data-upload-url="<?php echo e(site_base() . '/system/admin/upload-image.php'); ?>">
        <div id="editor-toolbar" class="editor-toolbar" role="toolbar" aria-label="正文编辑工具栏"></div>
        <div id="editor-mount" class="editor-mount"></div>
      </div>
      <textarea class="editor-fallback" id="content_html" name="content_html" rows="18" placeholder="在此输入正文…"><?php echo e($form['content_html']); ?></textarea>
      <p class="field-hint">未启用 JavaScript 时可直接在文本框中填写 HTML；启用后自动切换为 Tiptap 可视化编辑。</p>
    </div>

    <div class="form-field">
      <label for="post-excerpt">摘要（留空自动截取正文前 180 字）</label>
      <textarea id="post-excerpt" name="excerpt" rows="3" maxlength="500"><?php echo e($form['excerpt']); ?></textarea>
    </div>
  </div>

  <aside class="editor-side glass-card" aria-label="发布设置">
    <h2 class="editor-side-title">发布设置</h2>
    <!-- 发布设置：状态：三段胶囊分段按钮（发布 / 草稿 / 定时发送），独立滑块随单选切换平滑移动；发布时间选未来时间时自动切到定时发送 -->
    <div class="editor-pill-field">
      <span class="field-label" id="post-status-label">状态</span>
      <div class="style-segment style-segment-3 editor-status-segment" role="radiogroup" aria-labelledby="post-status-label">
        <input class="style-segment-input" id="post-status-publish" name="status" type="radio" value="publish"<?php echo $form['status'] === 'publish' ? ' checked' : ''; ?>>
        <label class="style-segment-option" for="post-status-publish">发布</label>
        <input class="style-segment-input" id="post-status-draft" name="status" type="radio" value="draft"<?php echo $form['status'] === 'draft' ? ' checked' : ''; ?>>
        <label class="style-segment-option" for="post-status-draft">草稿</label>
        <input class="style-segment-input" id="post-status-scheduled" name="status" type="radio" value="scheduled"<?php echo $form['status'] === 'scheduled' ? ' checked' : ''; ?>>
        <label class="style-segment-option" for="post-status-scheduled">定时发送</label>
        <span class="style-segment-slider" aria-hidden="true"></span>
      </div>
    </div>
    <div class="form-field">
      <label for="post-published-at">发布时间</label>
      <input id="post-published-at" name="published_at" type="datetime-local" value="<?php echo e($pubValue); ?>">
    </div>
    <!-- 分类：选择文章所属分类，同时联动下方置顶方式中的“分类置顶”是否可用 -->
    <div class="form-field">
      <label for="post-category">分类</label>
      <select id="post-category" name="category_id">
        <option value="0">未分类</option>
        <?php foreach ($categories as $cat): ?>
          <option value="<?php echo (int) $cat['id']; ?>"<?php echo (int) $form['category_id'] === (int) $cat['id'] ? ' selected' : ''; ?>><?php echo e((string) $cat['name']); ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <!-- 置顶方式：三段胶囊分段按钮；未选择分类时“分类置顶”按钮置灰不可选，且服务端同步回退为不置顶 -->
    <div class="editor-pill-field">
      <span class="field-label" id="post-pin-label">置顶</span>
      <div class="style-segment style-segment-3 editor-pin-segment" role="radiogroup" aria-labelledby="post-pin-label">
        <input class="style-segment-input" id="post-pin-none" name="pin_mode" type="radio" value="none"<?php echo $pinMode === 'none' ? ' checked' : ''; ?>>
        <label class="style-segment-option" for="post-pin-none">不置顶</label>
        <input class="style-segment-input" id="post-pin-category" name="pin_mode" type="radio" value="category"<?php echo $pinMode === 'category' ? ' checked' : ''; ?><?php echo $categoryPinDisabled ? ' disabled' : ''; ?>>
        <label class="style-segment-option" for="post-pin-category">分类置顶</label>
        <input class="style-segment-input" id="post-pin-global" name="pin_mode" type="radio" value="global"<?php echo $pinMode === 'global' ? ' checked' : ''; ?>>
        <label class="style-segment-option" for="post-pin-global">全局置顶</label>
        <span class="style-segment-slider" aria-hidden="true"></span>
      </div>
    </div>
    <!-- 标签输入与常用标签：在输入框下方提供最多三排可滚动的常用标签，点击即可加入或移出当前标签 -->
    <div class="form-field">
      <label for="post-tags">标签（逗号分隔）</label>
      <input id="post-tags" name="tags" type="text" value="<?php echo e($form['tags']); ?>" placeholder="例如 PHP, 博客, 开发">
      <?php if ($commonTags !== []): ?>
        <div class="editor-common-tags" data-common-tags data-tags-target="post-tags">
          <div class="editor-common-tags-head">
            <span>常用标签</span>
            <span class="editor-common-tags-hint">点击选择 · 最多显示三排</span>
          </div>
          <div class="editor-common-tags-list">
            <?php foreach ($commonTags as $commonTag): ?>
              <?php
              // 计算该常用标签是否已存在于当前输入框，用于输出初始选中态与无障碍按压状态。
              $tagNameLower = mb_strtolower((string) $commonTag['name'], 'UTF-8');
              $tagSelected = in_array($tagNameLower, $selectedTagLower, true);
              ?>
              <button class="editor-tag-chip<?php echo $tagSelected ? ' is-selected' : ''; ?>" type="button" data-tag-name="<?php echo e((string) $commonTag['name']); ?>" aria-pressed="<?php echo $tagSelected ? 'true' : 'false'; ?>" title="已用于 <?php echo (int) $commonTag['usage_count']; ?> 篇已发布文章"><?php echo e((string) $commonTag['name']); ?></button>
            <?php endforeach; ?>
          </div>
        </div>
      <?php else: ?>
        <p class="field-hint">常用标签：暂无已有标签，直接输入即可创建新标签。</p>
      <?php endif; ?>
    </div>
    <label class="check-field" for="post-comment-status">
      <input id="post-comment-status" name="comment_status" type="checkbox" value="1"<?php echo (int) $form['comment_status'] === 1 ? ' checked' : ''; ?>>
      <span>允许读者留言</span>
    </label>
    <!-- 保存按钮：整张文章表单提交，由服务端校验并保存置顶方式、标签与正文等字段 -->
    <button class="glass-btn glass-btn-primary editor-save" type="submit">保存文章</button>
  </aside>
</form>