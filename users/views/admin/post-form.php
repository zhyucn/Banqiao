<?php

/**
 * 文章编辑表单（Tiptap + 无 JS 回退）。
 *
 * @var array<string, mixed>|null $post
 * @var array<string, mixed> $form
 * @var list<string> $errors
 * @var list<array<string, mixed>> $categories
 * @var list<array<string, mixed>> $allTags
 * @var string $uploadUrl
 * @var string $aiImageUrl
 */

declare(strict_types=1);

$isEdit = $post !== null;
$formAction = $isEdit ? url('/admin/posts/' . (int) $post['id']) : url('/admin/posts');
$selectedCategory = (int) ($form['category_id'] ?? 0);
$selectedStatus = (string) ($form['status'] ?? 'published');
$selectedPinScope = post_pin_scope($form);
$pinScopeIndex = $selectedPinScope === 'category' ? 1 : ($selectedPinScope === 'global' ? 2 : 0);
$allowComments = (int) ($form['allow_comments'] ?? 1) === 1;
$publishedDateValue = (string) ($form['published_at_date'] ?? '');
$publishedTimeValue = (string) ($form['published_at_time'] ?? '');
$publishedPreviewTimestamp = $publishedDateValue !== '' && $publishedTimeValue !== ''
    ? strtotime($publishedDateValue . ' ' . $publishedTimeValue)
    : false;
$statusPreviewText = '请填写完整的文章日期与时间。';
$statusPreviewClass = ' is-error';
if ($selectedStatus === 'draft') {
    $statusPreviewText = '当前状态：草稿 · 不会自动发布';
    $statusPreviewClass = '';
} elseif ($publishedPreviewTimestamp !== false) {
    if ($publishedPreviewTimestamp > time()) {
        $statusPreviewText = '当前状态：定时发送 · 将于 ' . date('Y-m-d H:i', $publishedPreviewTimestamp) . ' 自动发布';
        $statusPreviewClass = ' is-scheduled';
    } else {
        $statusPreviewText = '当前状态：发布 · 将公开展示';
        $statusPreviewClass = '';
    }
}
$commonTags = array_values(array_filter(
    $allTags,
    static fn (array $tag): bool => (int) ($tag['post_count'] ?? 0) > 0
));
$commonTags = array_slice($commonTags === [] ? $allTags : $commonTags, 0, 12);
$contentErrors = [];
$generalErrors = [];
$contentErrorMessages = ['正文不能为空。', '正文过长，最多约 300000 个字符。'];
foreach ($errors as $error) {
    if (in_array($error, $contentErrorMessages, true)) {
        $contentErrors[] = $error;
    } else {
        $generalErrors[] = $error;
    }
}
?>
<?php if ($generalErrors !== []) : ?>
    <div class="admin-alert admin-alert-error" role="alert">
        <span class="admin-alert-icon">!</span>
        <div>
            <strong>保存前请修正以下问题</strong>
            <ul>
                <?php foreach ($generalErrors as $error) : ?>
                    <li><?= e($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<form id="post-form" class="admin-form editor-form" method="post" action="<?= e($formAction) ?>" data-editor-form>
    <?= csrf_field() ?>
    <div class="editor-layout">
        <div class="editor-main">
            <section class="admin-card">
                <div class="form-field">
                    <label for="post-title">文章标题 <span class="required-mark" aria-hidden="true">*</span></label>
                    <input id="post-title" name="title" type="text" value="<?= e((string) $form['title']) ?>" maxlength="160" required placeholder="给这篇文章起一个清晰、有温度的名字">
                    <small class="form-help">文章地址由系统生成（例如 /post/post-1）；可在“功能 → SEO 与伪静态设置”中自定义文章页 URL 模板。</small>
                </div>

                <div class="form-field">
                    <label for="post-excerpt">文章摘要</label>
                    <textarea id="post-excerpt" name="excerpt" rows="3" maxlength="500" placeholder="用一两句话介绍这篇文章，留空会自动截取正文开头"><?= e((string) $form['excerpt']) ?></textarea>
                    <small class="form-help">显示在列表卡片、搜索结果与 RSS 中，建议 60–160 个字符。</small>
                </div>
            </section>

            <section class="admin-card editor-card">
                <div class="editor-card-head">
                    <div>
                        <div class="editor-card-title">
                            <h2>正文内容 <span class="required-mark" aria-hidden="true">*</span></h2>
                            <?php if ($contentErrors !== []) : ?>
                                <p id="post-content-error" class="form-field-error editor-head-error" role="alert"><?= e(implode(' ', $contentErrors)) ?></p>
                            <?php endif; ?>
                        </div>
                        <p>使用 Tiptap 编写。支持标题、字体字号、行距、颜色、对齐、列表、引用、代码块、表格、链接、上下标、撤销重做、全屏与本地图片上传。</p>
                    </div>
                    <span class="editor-tech-badge" title="Tiptap 版本">Tiptap <span class="editor-tech-version"><?= e(BANQIAO_TIPTAP_VERSION) ?></span></span>
                </div>
                <noscript>
                    <div class="admin-alert admin-alert-info">JavaScript 未启用，你可以直接在下方文本框中编写 HTML 正文（仅允许安全的基础标签）。</div>
                </noscript>
                <div class="form-field">
                    <label class="sr-only" for="post-content">文章正文</label>
                    <div
                        id="post-editor"
                        class="tiptap-editor-host"
                        data-upload-url="<?= e($uploadUrl) ?>"
                        data-ai-image-url="<?= e((string) ($aiImageUrl ?? '')) ?>"
                        data-editor-placeholder="从这里开始写下你的想法…"
                    ></div>
                    <textarea id="post-content" class="editor-fallback" name="content" rows="20" maxlength="300000" required placeholder="在这里编写正文，支持基础 HTML 标签…"<?= $contentErrors !== [] ? ' aria-invalid="true" aria-describedby="post-content-error"' : '' ?>><?= e((string) $form['content']) ?></textarea>
                    <small class="form-help">图片会保存到本站 <code>content/uploads/</code>，单张不超过 2 MB。所有富文本在保存时都会经过服务端白名单清洗。</small>
                </div>
            </section>
        </div>

        <aside class="editor-side" aria-label="文章发布设置">
            <section class="admin-card">
                <header class="admin-card-head admin-card-head-compact">
                    <h2>发布设置</h2>
                </header>
                <div class="form-field">
                    <label id="post-status-label">文章状态</label>
                    <div class="lever-control post-status-control" data-lever-control style="--lever-count: 2; --lever-index: <?= $selectedStatus === 'draft' ? 1 : 0 ?>;" role="radiogroup" aria-labelledby="post-status-label" aria-describedby="post-status-preview">
                        <label class="lever-option">
                            <input id="post-status-published" name="status" type="radio" value="published"<?= $selectedStatus === 'published' ? ' checked' : '' ?>>
                            <span>发布</span>
                        </label>
                        <label class="lever-option">
                            <input id="post-status-draft" name="status" type="radio" value="draft"<?= $selectedStatus === 'draft' ? ' checked' : '' ?>>
                            <span>草稿</span>
                        </label>
                    </div>
                    <p class="post-status-preview<?= $statusPreviewClass ?>" id="post-status-preview" data-post-status-preview aria-live="polite"><?= e($statusPreviewText) ?></p>
                </div>
                <div class="form-field post-date-field">
                    <label for="post-date">文章日期</label>
                    <div class="post-date-control">
                        <div class="post-date-part">
                            <span class="post-date-caption" aria-hidden="true">日期</span>
                            <div class="post-date-input-wrap">
                                <input id="post-date" name="published_at_date" type="date" value="<?= e($publishedDateValue) ?>" aria-label="文章日期（年-月-日）" aria-describedby="post-date-help post-status-preview">
                                <button class="post-date-trigger" type="button" data-post-date-trigger="date" aria-label="打开日历选择文章日期" title="选择日期" aria-haspopup="dialog" aria-expanded="false" aria-controls="post-date-picker"><?= icon('calendar') ?></button>
                            </div>
                        </div>
                        <div class="post-date-part">
                            <span class="post-date-caption" aria-hidden="true">时间</span>
                            <div class="post-date-input-wrap">
                                <input id="post-time" name="published_at_time" type="time" step="60" value="<?= e($publishedTimeValue) ?>" aria-label="文章时间（时:分）" aria-describedby="post-date-help post-status-preview">
                                <button class="post-date-trigger" type="button" data-post-date-trigger="time" aria-label="打开时钟选择文章时间" title="选择时间" aria-haspopup="dialog" aria-expanded="false" aria-controls="post-time-picker"><?= icon('clock') ?></button>
                            </div>
                        </div>
                    </div>
                    <small class="form-help" id="post-date-help">可自由修改年月日与时分，精确到分钟；未来时间会自动转为定时发送。</small>
                </div>
                <div class="form-field">
                    <label for="post-category">所属分类</label>
                    <select id="post-category" name="category_id">
                        <option value="0">未分类</option>
                        <?php foreach ($categories as $category) : ?>
                            <option value="<?= (int) $category['id'] ?>"<?= $selectedCategory === (int) $category['id'] ? ' selected' : '' ?>><?= e((string) $category['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-field">
                    <label id="post-pin-scope-label">置顶设置</label>
                    <div class="lever-control post-pin-control" data-lever-control style="--lever-count: 3; --lever-index: <?= $pinScopeIndex ?>;" role="radiogroup" aria-labelledby="post-pin-scope-label" aria-describedby="post-pin-scope-help">
                        <label class="lever-option">
                            <input id="post-pin-none" name="pin_scope" type="radio" value="none"<?= $selectedPinScope === 'none' ? ' checked' : '' ?>>
                            <span>不置顶</span>
                        </label>
                        <label class="lever-option">
                            <input id="post-pin-category" name="pin_scope" type="radio" value="category"<?= $selectedPinScope === 'category' ? ' checked' : '' ?>>
                            <span>分类置顶</span>
                        </label>
                        <label class="lever-option">
                            <input id="post-pin-global" name="pin_scope" type="radio" value="global"<?= $selectedPinScope === 'global' ? ' checked' : '' ?>>
                            <span>全局置顶</span>
                        </label>
                    </div>
                    <small class="form-help" id="post-pin-scope-help">全局置顶会在首页及分类、标签、归档与搜索结果中优先展示；分类置顶仅在所属分类页优先展示，需先选择分类。</small>
                </div>
                <div class="form-field">
                    <label for="post-tags">标签</label>
                    <input id="post-tags" name="tags" type="text" value="<?= e((string) $form['tags']) ?>" maxlength="260" list="tag-suggestions" placeholder="PHP, 安全, 随笔" autocomplete="off">
                    <datalist id="tag-suggestions">
                        <?php foreach ($allTags as $tag) : ?>
                            <option value="<?= e((string) $tag['name']) ?>"></option>
                        <?php endforeach; ?>
                    </datalist>
                    <small class="form-help">用逗号分隔，最多 8 个；不存在的标签会自动创建。</small>
                    <?php if ($commonTags !== []) : ?>
                        <div class="post-tag-picker" data-post-tag-picker>
                            <span class="post-tag-picker-label" id="post-tag-picker-label">常用标签（点击选择）</span>
                            <div class="post-tag-picker-list" role="group" aria-labelledby="post-tag-picker-label">
                                <?php foreach ($commonTags as $tag) : ?>
                                    <button
                                        class="post-tag-option"
                                        type="button"
                                        data-post-tag-option="<?= e((string) $tag['name']) ?>"
                                        data-post-tag-count="<?= (int) $tag['post_count'] ?>"
                                        aria-pressed="false"
                                        title="已发布文章 <?= (int) $tag['post_count'] ?> 篇"
                                    >#<?= e((string) $tag['name']) ?><small><?= (int) $tag['post_count'] ?></small></button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="form-check">
                    <input type="hidden" name="allow_comments" value="0">
                    <input id="allow-comments" name="allow_comments" type="checkbox" value="1"<?= $allowComments ? ' checked' : '' ?>>
                    <label for="allow-comments"><span><strong>允许评论</strong><small>关闭后读者将无法在文章下提交新评论。</small></span></label>
                </div>
            </section>

            <section class="admin-card editor-actions-card">
                <button class="admin-button admin-button-primary admin-button-block" type="submit"><?= icon('check') ?><?= $isEdit ? '保存修改' : '保存文章' ?></button>
                <a class="admin-button admin-button-ghost admin-button-block" href="<?= e(url('/admin/posts')) ?>">取消并返回</a>
                <?php if ($isEdit && (string) $post['status'] === 'published') : ?>
                    <a class="admin-text-link" href="<?= e(post_url($post)) ?>" target="_blank" rel="noopener"><?= icon('eye') ?>查看已发布文章</a>
                <?php endif; ?>
            </section>

            <p class="editor-tip"><?= icon('spark') ?><span>按 <kbd>Ctrl</kbd> + <kbd>S</kbd> 保存。正文会在服务端过滤脚本、事件属性、危险链接与外链图片。</span></p>
        </aside>
    </div>
</form>
<script src="<?= e(asset('users/assets/vendor/tiptap/tiptap-editor.min.js')) ?>" defer></script>
