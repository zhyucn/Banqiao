<?php

/**
 * 标签管理。
 *
 * @var list<array<string, mixed>> $tags
 * @var array<string, mixed>|null $editing
 * @var array<string, mixed> $form
 * @var list<string> $errors
 * @var list<array{type: string, message: string}> $flashes
 */

declare(strict_types=1);

$isEditing = $editing !== null;
$tagFormAction = $isEditing
    ? url('/admin/tags/' . (int) $editing['id'])
    : url('/admin/tags');
?>
<div class="admin-columns admin-columns-aside">
    <section class="admin-card admin-card-flush" aria-labelledby="tags-list-title">
        <header class="admin-card-head admin-card-head-padded">
            <div>
                <p class="admin-eyebrow">Tags</p>
                <h2 id="tags-list-title">全部标签</h2>
            </div>
            <span class="admin-count-badge"><?= count($tags) ?> 个</span>
        </header>
        <?php if ($tags === []) : ?>
            <div class="admin-empty">
                <span><?= icon('tag') ?></span>
                <h3>还没有标签</h3>
                <p>在右侧创建标签，或直接在写文章时输入新标签。</p>
            </div>
        <?php else : ?>
            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th scope="col">标签</th>
                            <th scope="col">URL 别名</th>
                            <th scope="col">已发布文章</th>
                            <th scope="col"><span class="sr-only">操作</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tags as $tag) : ?>
                            <tr<?= $isEditing && (int) $editing['id'] === (int) $tag['id'] ? ' class="is-editing-row"' : '' ?>>
            <td><a class="admin-tag-preview" href="<?= e(url('/tag/' . rawurlencode((string) $tag['slug']))) ?>" target="_blank" rel="noopener"><span>#</span><?= e((string) $tag['name']) ?></a></td>
                                <td><code class="admin-code"><?= e((string) $tag['slug']) ?></code></td>
                                <td><span class="admin-count-pill"><?= (int) $tag['post_count'] ?></span></td>
                                <td class="admin-table-actions">
                                    <a class="admin-icon-button" href="<?= e(url('/admin/tags/' . (int) $tag['id'] . '/edit')) ?>" aria-label="编辑标签<?= e((string) $tag['name']) ?>" title="编辑"><?= icon('edit') ?></a>
                                    <form class="admin-inline-form" method="post" action="<?= e(url('/admin/tags/' . (int) $tag['id'] . '/delete')) ?>" data-confirm="确定删除标签“<?= e((string) $tag['name']) ?>”吗？它只会从文章关联中移除，不会删除文章。">
                                        <?= csrf_field() ?>
                                        <button class="admin-icon-button admin-icon-button-danger" type="submit" aria-label="删除标签<?= e((string) $tag['name']) ?>" title="删除"><?= icon('trash') ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="admin-card admin-form-card" aria-labelledby="tag-form-title">
        <header class="admin-card-head admin-card-head-compact">
            <div>
                <p class="admin-eyebrow"><?= $isEditing ? 'Edit' : 'New' ?></p>
                <h2 id="tag-form-title"><?= $isEditing ? '编辑标签' : '新建标签' ?></h2>
            </div>
        </header>
        <form class="admin-form" method="post" action="<?= e($tagFormAction) ?>">
            <?= csrf_field() ?>
            <div class="form-field">
                <label for="tag-name">标签名称 <span class="required-mark" aria-hidden="true">*</span></label>
                <input id="tag-name" name="name" type="text" value="<?= e((string) $form['name']) ?>" maxlength="30" required placeholder="例如：PHP">
                <small class="form-help">标签名称不可重复，最多 30 个字符。</small>
            </div>
            <div class="form-field">
                <label for="tag-slug">URL 别名</label>
                <input id="tag-slug" name="slug" type="text" value="<?= e((string) $form['slug']) ?>" maxlength="100" pattern="[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*" placeholder="留空自动生成" autocomplete="off" autocapitalize="none" spellcheck="false" data-lowercase-slug>
                <small class="form-help">例如 <code>php-notes</code>，仅使用字母、数字和连字符；输入大写字母会自动转为小写。</small>
            </div>
            <div class="form-actions">
                <button class="admin-button admin-button-primary" type="submit"><?= icon('check') ?><?= $isEditing ? '保存标签' : '创建标签' ?></button>
                <?php if ($isEditing) : ?>
                    <a class="admin-button admin-button-ghost" href="<?= e(url('/admin/tags')) ?>">取消编辑</a>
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
