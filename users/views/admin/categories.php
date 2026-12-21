<?php

/**
 * 分类管理。
 *
 * @var list<array<string, mixed>> $categories
 * @var array<string, mixed>|null $editing
 * @var array<string, mixed> $form
 * @var list<string> $errors
 * @var list<array{type: string, message: string}> $flashes
 */

declare(strict_types=1);

$isEditing = $editing !== null;
$categoryFormAction = $isEditing
    ? url('/admin/categories/' . (int) $editing['id'])
    : url('/admin/categories');
?>
<div class="admin-columns admin-columns-aside">
    <section class="admin-card admin-card-flush" aria-labelledby="categories-list-title">
        <header class="admin-card-head admin-card-head-padded">
            <div>
                <p class="admin-eyebrow">Categories</p>
                <h2 id="categories-list-title">全部分类</h2>
            </div>
            <span class="admin-count-badge"><?= count($categories) ?> 个</span>
        </header>
        <?php if ($categories === []) : ?>
            <div class="admin-empty">
                <span><?= icon('folder') ?></span>
                <h3>还没有分类</h3>
                <p>在右侧创建第一个分类，让文章更有秩序。</p>
            </div>
        <?php else : ?>
            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th scope="col">分类</th>
                            <th scope="col">URL 别名</th>
                            <th scope="col">文章数</th>
                            <th scope="col">排序</th>
                            <th scope="col"><span class="sr-only">操作</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categories as $category) : ?>
                            <tr<?= $isEditing && (int) $editing['id'] === (int) $category['id'] ? ' class="is-editing-row"' : '' ?>>
                                <td>
                                    <strong class="admin-table-strong"><?= e((string) $category['name']) ?></strong>
                                    <?php if ((string) $category['description'] !== '') : ?>
                                        <small class="admin-table-subtitle"><?= e((string) $category['description']) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><code class="admin-code"><?= e((string) $category['slug']) ?></code></td>
                                <td><span class="admin-count-pill"><?= (int) $category['all_post_count'] ?></span></td>
                                <td><?= (int) $category['sort_order'] ?></td>
                                <td class="admin-table-actions">
                                    <a class="admin-icon-button" href="<?= e(url('/admin/categories/' . (int) $category['id'] . '/edit')) ?>" aria-label="编辑分类<?= e((string) $category['name']) ?>" title="编辑"><?= icon('edit') ?></a>
                                    <form class="admin-inline-form" method="post" action="<?= e(url('/admin/categories/' . (int) $category['id'] . '/delete')) ?>" data-confirm="确定删除分类“<?= e((string) $category['name']) ?>”吗？分类下仍有文章时系统会阻止删除。">
                                        <?= csrf_field() ?>
                                        <button class="admin-icon-button admin-icon-button-danger" type="submit" aria-label="删除分类<?= e((string) $category['name']) ?>" title="删除"><?= icon('trash') ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="admin-card admin-form-card" aria-labelledby="category-form-title">
        <header class="admin-card-head admin-card-head-compact">
            <div>
                <p class="admin-eyebrow"><?= $isEditing ? 'Edit' : 'New' ?></p>
                <h2 id="category-form-title"><?= $isEditing ? '编辑分类' : '新建分类' ?></h2>
            </div>
        </header>
        <form class="admin-form" method="post" action="<?= e($categoryFormAction) ?>">
            <?= csrf_field() ?>
            <div class="form-field">
                <label for="category-name">分类名称 <span class="required-mark" aria-hidden="true">*</span></label>
                <input id="category-name" name="name" type="text" value="<?= e((string) $form['name']) ?>" maxlength="40" required placeholder="例如：技术手记">
            </div>
            <div class="form-field">
                <label for="category-slug">URL 别名</label>
                <input id="category-slug" name="slug" type="text" value="<?= e((string) $form['slug']) ?>" maxlength="100" pattern="[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*" placeholder="留空自动生成" autocomplete="off" autocapitalize="none" spellcheck="false" data-lowercase-slug>
                <small class="form-help">例如 <code>tech-notes</code>，仅使用字母、数字和连字符；输入大写字母会自动转为小写。</small>
            </div>
            <div class="form-field">
                <label for="category-description">分类描述</label>
                <textarea id="category-description" name="description" rows="3" maxlength="200" placeholder="用一句话说明这个分类收录什么内容"><?= e((string) $form['description']) ?></textarea>
            </div>
            <div class="form-field">
                <label for="category-sort">排序值</label>
                <input id="category-sort" name="sort_order" type="number" value="<?= e((string) $form['sort_order']) ?>" min="-999" max="999" step="1">
                <small class="form-help">数值越小越靠前，相同数值按名称排序。</small>
            </div>
            <div class="form-actions">
                <button class="admin-button admin-button-primary" type="submit"><?= icon('check') ?><?= $isEditing ? '保存分类' : '创建分类' ?></button>
                <?php if ($isEditing) : ?>
                    <a class="admin-button admin-button-ghost" href="<?= e(url('/admin/categories')) ?>">取消编辑</a>
                <?php endif; ?>
                <?php if ($errors !== []) : ?>
                    <ul class="form-actions-error" role="alert">
                        <?php foreach ($errors as $error) : ?>
                            <li><?= e($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if ($flashes !== []) : ?>
                    <div class="form-actions-flashes" role="status" aria-live="polite">
                        <?php foreach ($flashes as $flash) : ?>
                            <p class="form-actions-flash form-actions-flash-<?= e((string) $flash['type']) ?>"><?= e((string) $flash['message']) ?></p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </form>
    </section>
</div>
