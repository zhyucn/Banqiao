<?php
/**
 * 后台分类与标签管理页面。
 *
 * 功能：新增分类/标签（自动生成唯一 Slug）、删除分类（文章转为未分类）、删除标签（清理关联）。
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
    Csrf::requireValid();
    $action = post_str('action');
    $pdo = db();
    $now = date('Y-m-d H:i:s');

    if ($action === 'add_category') {
        $name = post_str('name');
        $desc = post_str('description');
        $sortOrder = (int) post_str('sort_order');
        if ($name === '' || mb_strlen($name, 'UTF-8') > 80) {
            flash('error', '分类名称不能为空，且不能超过 80 个字符。');
        } else {
            $slugInput = post_str('slug');
            $slug = unique_slug(slugify($slugInput !== '' ? $slugInput : $name), 'categories');
            $stmt = $pdo->prepare('INSERT INTO categories (name, slug, description, sort_order, created_at) VALUES (:n, :s, :d, :o, :c)');
            $stmt->execute([':n' => $name, ':s' => $slug, ':d' => mb_substr($desc, 0, 255, 'UTF-8'), ':o' => $sortOrder, ':c' => $now]);
            flash('success', '分类“' . $name . '”已创建。');
        }
    } elseif ($action === 'delete_category') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            // 分类删除后，原分类下的文章自动转为“未分类”，避免内容丢失归属查询。
            $pdo->prepare('UPDATE posts SET category_id = NULL WHERE category_id = :id')->execute([':id' => $id]);
            $pdo->prepare('DELETE FROM categories WHERE id = :id')->execute([':id' => $id]);
            flash('success', '分类已删除，原文章已转为未分类。');
        }
    } elseif ($action === 'add_tag') {
        $name = post_str('name');
        if ($name === '' || mb_strlen($name, 'UTF-8') > 80) {
            flash('error', '标签名称不能为空，且不能超过 80 个字符。');
        } else {
            $chk = $pdo->prepare('SELECT id FROM tags WHERE name = :n LIMIT 1');
            $chk->execute([':n' => $name]);
            if ($chk->fetch() !== false) {
                flash('error', '同名标签已存在。');
            } else {
                $slugInput = post_str('slug');
                $slug = unique_slug(slugify($slugInput !== '' ? $slugInput : $name), 'tags');
                $stmt = $pdo->prepare('INSERT INTO tags (name, slug, created_at) VALUES (:n, :s, :c)');
                $stmt->execute([':n' => $name, ':s' => $slug, ':c' => $now]);
                flash('success', '标签“' . $name . '”已创建。');
            }
        }
    } elseif ($action === 'delete_tag') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->beginTransaction();
            try {
                $pdo->prepare('DELETE FROM post_tags WHERE tag_id = :id')->execute([':id' => $id]);
                $pdo->prepare('DELETE FROM tags WHERE id = :id')->execute([':id' => $id]);
                $pdo->commit();
                flash('success', '标签已删除。');
            } catch (Throwable $e) {
                $pdo->rollBack();
                flash('error', '删除标签失败：' . $e->getMessage());
            }
        }
    }
    redirect(admin_url('taxonomy'));
}

$categories = db()->query(
    'SELECT c.id, c.name, c.slug, c.description, c.sort_order, COUNT(p.id) AS post_count
     FROM categories c LEFT JOIN posts p ON p.category_id = c.id
     GROUP BY c.id, c.name, c.slug, c.description, c.sort_order
     ORDER BY c.sort_order ASC, c.id ASC'
)->fetchAll(PDO::FETCH_ASSOC);

$tags = db()->query(
    'SELECT t.id, t.name, t.slug, COUNT(pt.post_id) AS post_count
     FROM tags t LEFT JOIN post_tags pt ON pt.tag_id = t.id
     GROUP BY t.id, t.name, t.slug
     ORDER BY post_count DESC, t.id ASC'
)->fetchAll(PDO::FETCH_ASSOC);
?>
<div class="page-head">
  <div>
    <h1>分类与标签</h1>
    <p>分类用于栏目归档，标签用于跨分类串联主题。</p>
  </div>
</div>

<div class="two-col">
  <section class="panel glass-card" aria-labelledby="tax-cat-title">
    <div class="panel-head">
      <h2 id="tax-cat-title">分类（<?php echo count($categories); ?>）</h2>
    </div>
    <form class="inline-add-form" method="post" action="<?php echo e(admin_url('taxonomy')); ?>">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="action" value="add_category">
      <div class="form-field">
        <label for="cat-name">分类名称</label>
        <input id="cat-name" name="name" type="text" required maxlength="80" placeholder="例如 技术笔记">
      </div>
      <div class="form-field">
        <label for="cat-slug">Slug（可选）</label>
        <input id="cat-slug" name="slug" type="text" maxlength="100" placeholder="留空自动生成">
      </div>
      <div class="form-field">
        <label for="cat-desc">描述（可选）</label>
        <input id="cat-desc" name="description" type="text" maxlength="255" placeholder="显示在分类页标题下方">
      </div>
      <div class="form-field form-field-small">
        <label for="cat-order">排序</label>
        <input id="cat-order" name="sort_order" type="number" value="0" min="-999" max="999">
      </div>
      <button class="glass-btn glass-btn-primary" type="submit">添加分类</button>
    </form>
    <?php if ($categories === []): ?>
      <p class="panel-empty">还没有分类。</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="admin-table">
          <thead>
            <tr><th scope="col">名称</th><th scope="col">Slug</th><th scope="col">文章</th><th scope="col">排序</th><th scope="col">操作</th></tr>
          </thead>
          <tbody>
            <?php foreach ($categories as $cat): ?>
              <tr>
                <td class="cell-title"><?php echo e((string) $cat['name']); ?></td>
                <td><code><?php echo e((string) $cat['slug']); ?></code></td>
                <td><?php echo (int) $cat['post_count']; ?></td>
                <td><?php echo (int) $cat['sort_order']; ?></td>
                <td class="cell-actions">
                  <form class="inline-form" method="post" action="<?php echo e(admin_url('taxonomy')); ?>" data-confirm="确定删除分类“<?php echo e((string) $cat['name']); ?>”吗？该分类下的文章会转为未分类。">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="delete_category">
                    <input type="hidden" name="id" value="<?php echo (int) $cat['id']; ?>">
                    <button class="text-danger" type="submit">删除</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <section class="panel glass-card" aria-labelledby="tax-tag-title">
    <div class="panel-head">
      <h2 id="tax-tag-title">标签（<?php echo count($tags); ?>）</h2>
    </div>
    <form class="inline-add-form" method="post" action="<?php echo e(admin_url('taxonomy')); ?>">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="action" value="add_tag">
      <div class="form-field">
        <label for="tag-name">标签名称</label>
        <input id="tag-name" name="name" type="text" required maxlength="80" placeholder="例如 PHP">
      </div>
      <div class="form-field">
        <label for="tag-slug">Slug（可选）</label>
        <input id="tag-slug" name="slug" type="text" maxlength="100" placeholder="留空自动生成">
      </div>
      <button class="glass-btn glass-btn-primary" type="submit">添加标签</button>
    </form>
    <?php if ($tags === []): ?>
      <p class="panel-empty">还没有标签，写文章时填写“标签”也会自动创建。</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="admin-table">
          <thead>
            <tr><th scope="col">名称</th><th scope="col">Slug</th><th scope="col">文章</th><th scope="col">操作</th></tr>
          </thead>
          <tbody>
            <?php foreach ($tags as $tag): ?>
              <tr>
                <td class="cell-title"><?php echo e((string) $tag['name']); ?></td>
                <td><code><?php echo e((string) $tag['slug']); ?></code></td>
                <td><?php echo (int) $tag['post_count']; ?></td>
                <td class="cell-actions">
                  <form class="inline-form" method="post" action="<?php echo e(admin_url('taxonomy')); ?>" data-confirm="确定删除标签“<?php echo e((string) $tag['name']); ?>”吗？">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="delete_tag">
                    <input type="hidden" name="id" value="<?php echo (int) $tag['id']; ?>">
                    <button class="text-danger" type="submit">删除</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>