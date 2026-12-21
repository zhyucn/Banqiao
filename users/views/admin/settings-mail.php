<?php

/**
 * 站点设置 → 功能 → 评论安全与邮件：自动邮件回复设置。
 *
 * @var array<string, string> $settings
 * @var array<string, list<array{type: string, message: string, placement?: string}>> $mailTestFlashes
 */

declare(strict_types=1);

$mailTestFlashes = $mailTestFlashes ?? ['smtp' => [], 'pop3' => [], 'imap' => []];
?>

<section class="admin-card feature-card settings-mail-card" id="settings-mail-reply" aria-labelledby="settings-mail-reply-title">
    <header class="admin-card-head admin-card-head-compact">
        <div>
            <p class="admin-eyebrow">Mail reply</p>
            <h2 id="settings-mail-reply-title">邮件自动回复</h2>
        </div>
    </header>
    <p class="settings-card-desc">只有博主回复已通过审核、填写了邮箱且允许接收通知的评论时，才会通过发信服务器（SMTP）发送回复通知；普通评论提交和审核通过不会发送邮件。发信服务器与收信服务器都在下方配置；收信服务器用于 POP3 / IMAP 连接测试。</p>

    <div class="feature-options">
        <div class="form-field form-field-wide">
            <div class="form-check feature-check">
                <input id="setting-mail-reply-enabled" name="mail_reply_enabled" type="checkbox" value="1"<?= $settings['mail_reply_enabled'] === '1' ? ' checked' : '' ?>>
                <label for="setting-mail-reply-enabled">
                    <strong>启用评论自动邮件回复</strong>
                    <small>博主回复后，仅对填写了邮箱且勾选“接收回复邮件通知”的原评论发送；普通提交和审核通过不会发送。</small>
                </label>
            </div>
        </div>
    </div>

    <div class="mail-settings-block" id="mail-smtp-settings">
        <h3 class="mail-settings-title">发信服务器配置（SMTP）</h3>
        <div class="mail-settings-grid">
            <div class="form-field">
                <label for="setting-mail-smtp-host">发信服务器</label>
                <input id="setting-mail-smtp-host" name="mail_smtp_host" type="text" value="<?= e($settings['mail_smtp_host']) ?>" maxlength="255" placeholder="smtp.example.com" autocomplete="off" spellcheck="false">
            </div>
            <div class="form-field">
                <label for="setting-mail-smtp-port">发信端口</label>
                <input id="setting-mail-smtp-port" name="mail_smtp_port" type="number" min="1" max="65535" step="1" value="<?= e($settings['mail_smtp_port']) ?>">
            </div>
            <div class="form-field">
                <label for="setting-mail-smtp-encryption">发信加密方式</label>
                <select id="setting-mail-smtp-encryption" name="mail_smtp_encryption">
                    <option value="ssl"<?= $settings['mail_smtp_encryption'] === 'ssl' ? ' selected' : '' ?>>SSL（通常 465）</option>
                    <option value="tls"<?= $settings['mail_smtp_encryption'] === 'tls' ? ' selected' : '' ?>>STARTTLS（通常 587）</option>
                    <option value="none"<?= $settings['mail_smtp_encryption'] === 'none' ? ' selected' : '' ?>>不加密</option>
                </select>
            </div>
            <div class="form-field">
                <label for="setting-mail-smtp-username">发信用户名</label>
                <input id="setting-mail-smtp-username" name="mail_smtp_username" type="text" value="<?= e($settings['mail_smtp_username']) ?>" maxlength="190" placeholder="name@example.com" autocomplete="username" spellcheck="false">
            </div>
            <div class="form-field">
                <label for="setting-mail-smtp-password">发信密码 / 授权码</label>
                <input id="setting-mail-smtp-password" name="mail_smtp_password" type="password" value="" maxlength="500" placeholder="<?= $settings['mail_smtp_password_set'] ? '已保存，留空保持不变' : '邮箱密码或授权码' ?>" autocomplete="new-password">
                <small class="form-help"><?= $settings['mail_smtp_password_set'] ? '已保存密码，留空不会覆盖。' : '保存后不会回显密码。' ?></small>
            </div>
            <div class="form-field">
                <label for="setting-mail-from-email">发件人邮箱</label>
                <input id="setting-mail-from-email" name="mail_from_email" type="email" value="<?= e($settings['mail_from_email']) ?>" maxlength="190" placeholder="noreply@example.com" autocomplete="email">
            </div>
            <div class="form-field">
                <label for="setting-mail-from-name">发件人名称</label>
                <input id="setting-mail-from-name" name="mail_from_name" type="text" value="<?= e($settings['mail_from_name']) ?>" maxlength="80" placeholder="留空使用站点名称">
            </div>
        </div>
        <div class="mail-test-row" id="mail-test-smtp">
            <span>使用已保存配置测试连接：</span>
            <button class="admin-button admin-button-ghost admin-button-small" type="submit" form="mail-connection-form" name="mail_test_protocol" value="smtp">测试 SMTP</button>
            <?php foreach ($mailTestFlashes['smtp'] as $flash) : ?>
                <p class="mail-test-feedback mail-test-feedback-<?= e((string) $flash['type']) ?>" role="<?= $flash['type'] === 'error' ? 'alert' : 'status' ?>"><?= e((string) $flash['message']) ?></p>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="mail-settings-block" id="mail-inbox-settings">
        <h3 class="mail-settings-title">收信服务器配置（POP3 / IMAP）</h3>
        <p class="mail-settings-note">发信服务器（SMTP）负责发送自动回复；这里的收信服务器是可选配置，用于测试 POP3 或 IMAP 收件箱连接。</p>
        <div class="mail-settings-grid">
            <div class="form-field">
                <label for="setting-mail-inbox-protocol">收信协议</label>
                <select id="setting-mail-inbox-protocol" name="mail_inbox_protocol">
                    <option value="none"<?= $settings['mail_inbox_protocol'] === 'none' ? ' selected' : '' ?>>不启用</option>
                    <option value="pop3"<?= $settings['mail_inbox_protocol'] === 'pop3' ? ' selected' : '' ?>>POP3</option>
                    <option value="imap"<?= $settings['mail_inbox_protocol'] === 'imap' ? ' selected' : '' ?>>IMAP</option>
                </select>
            </div>
            <div class="form-field">
                <label for="setting-mail-inbox-host">收信服务器</label>
                <input id="setting-mail-inbox-host" name="mail_inbox_host" type="text" value="<?= e($settings['mail_inbox_host']) ?>" maxlength="255" placeholder="pop.example.com / imap.example.com" autocomplete="off" spellcheck="false">
            </div>
            <div class="form-field">
                <label for="setting-mail-inbox-port">收信端口</label>
                <input id="setting-mail-inbox-port" name="mail_inbox_port" type="number" min="1" max="65535" step="1" value="<?= e($settings['mail_inbox_port']) ?>">
                <small class="form-help">POP3：995（SSL）/ 110（STARTTLS）；IMAP：993（SSL）/ 143（STARTTLS）。</small>
            </div>
            <div class="form-field">
                <label for="setting-mail-inbox-encryption">收信加密方式</label>
                <select id="setting-mail-inbox-encryption" name="mail_inbox_encryption">
                    <option value="ssl"<?= $settings['mail_inbox_encryption'] === 'ssl' ? ' selected' : '' ?>>SSL</option>
                    <option value="tls"<?= $settings['mail_inbox_encryption'] === 'tls' ? ' selected' : '' ?>>STARTTLS</option>
                    <option value="none"<?= $settings['mail_inbox_encryption'] === 'none' ? ' selected' : '' ?>>不加密</option>
                </select>
            </div>
            <div class="form-field">
                <label for="setting-mail-inbox-username">收信用户名</label>
                <input id="setting-mail-inbox-username" name="mail_inbox_username" type="text" value="<?= e($settings['mail_inbox_username']) ?>" maxlength="190" autocomplete="username" spellcheck="false">
            </div>
            <div class="form-field">
                <label for="setting-mail-inbox-password">收信密码 / 授权码</label>
                <input id="setting-mail-inbox-password" name="mail_inbox_password" type="password" value="" maxlength="500" placeholder="<?= $settings['mail_inbox_password_set'] ? '已保存，留空保持不变' : '邮箱密码或授权码' ?>" autocomplete="new-password">
                <small class="form-help"><?= $settings['mail_inbox_password_set'] ? '已保存密码，留空不会覆盖。' : '保存后不会回显密码。' ?></small>
            </div>
        </div>
        <div class="mail-test-row" id="mail-test-inbox">
            <span>使用已保存配置测试连接：</span>
            <button class="admin-button admin-button-ghost admin-button-small" type="submit" form="mail-connection-form" name="mail_test_protocol" value="pop3">测试 POP3</button>
            <button class="admin-button admin-button-ghost admin-button-small" type="submit" form="mail-connection-form" name="mail_test_protocol" value="imap">测试 IMAP</button>
            <?php foreach (array_merge($mailTestFlashes['pop3'], $mailTestFlashes['imap']) as $flash) : ?>
                <p class="mail-test-feedback mail-test-feedback-<?= e((string) $flash['type']) ?>" role="<?= $flash['type'] === 'error' ? 'alert' : 'status' ?>"><?= e((string) $flash['message']) ?></p>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="mail-settings-block" id="mail-reply-content">
        <h3 class="mail-settings-title">回复邮件内容</h3>
        <div class="mail-settings-grid">
            <div class="form-field form-field-wide">
                <label for="setting-mail-reply-subject">邮件主题</label>
                <input id="setting-mail-reply-subject" name="mail_reply_subject" type="text" value="<?= e($settings['mail_reply_subject']) ?>" maxlength="200">
            </div>
            <div class="form-field form-field-wide">
                <div class="mail-template-head">
                    <label for="setting-mail-reply-body">邮件 HTML 模板</label>
                    <button class="admin-button admin-button-ghost admin-button-small mail-template-preview-button" type="button" data-mail-template-preview aria-haspopup="dialog" aria-controls="mail-template-preview"><?= icon('eye') ?>预览模板</button>
                </div>
                <textarea id="setting-mail-reply-body" name="mail_reply_body" rows="12" maxlength="16000" spellcheck="false" class="mail-template-editor"><?= e($settings['mail_reply_body']) ?></textarea>
                <div class="mail-placeholder-guide">
                    <p class="form-help">可用占位符（发送博主回复通知时使用）：</p>
                    <dl class="mail-placeholder-list">
                        <div><dt><code>{site_title}</code></dt><dd>站点名称</dd></div>
                        <div><dt><code>{site_url}</code></dt><dd>站点首页地址</dd></div>
                        <div><dt><code>{post_title}</code></dt><dd>文章标题</dd></div>
                        <div><dt><code>{post_url}</code></dt><dd>文章地址</dd></div>
                        <div><dt><code>{comment_author}</code></dt><dd>被回复的原评论者名称</dd></div>
                        <div><dt><code>{comment_content}</code></dt><dd>博主的回复内容</dd></div>
                        <div><dt><code>{reply_author}</code></dt><dd>回复者（博主）名称</dd></div>
                        <div><dt><code>{original_comment}</code></dt><dd>被回复的原评论内容</dd></div>
                        <div><dt><code>{comment_status}</code></dt><dd>回复状态，通常为“已发布”</dd></div>
                        <div><dt><code>{year}</code></dt><dd>当前年份</dd></div>
                    </dl>
                    <p class="form-help">支持 HTML 与内联 CSS，保存后立即生效。</p>
                </div>
            </div>
        </div>
    </div>

    <dialog class="mail-preview-dialog" id="mail-template-preview" aria-labelledby="mail-template-preview-title" data-sample-site-title="<?= e(setting('site_title', 'Banqiao')) ?>" data-sample-site-url="<?= e(rtrim(BANQIAO_SITE_URL, '/') . '/') ?>" data-sample-comment-author="示例读者" data-sample-comment-content="感谢你的留言，我已经在文章中补充了相关细节，欢迎继续交流。&#10;第二行回复内容。" data-sample-reply-author="<?= e(setting('author_name', setting('site_title', 'Banqiao'))) ?>" data-sample-original-comment="这是一条示例原评论，用于预览博主回复通知邮件的排版。&#10;第二行原评论内容。" data-sample-comment-status="已发布" data-sample-post-title="示例文章标题" data-sample-post-url="<?= e(post_url(['id' => 1, 'slug' => 'example-post'])) ?>" data-sample-year="<?= e(date('Y')) ?>">
        <div class="mail-preview-dialog-head">
            <div>
                <p class="admin-eyebrow">Mail preview</p>
                <h3 id="mail-template-preview-title">邮件 HTML 模板预览</h3>
            </div>
            <button class="admin-icon-button" type="button" data-mail-template-preview-close aria-label="关闭邮件模板预览" title="关闭预览"><?= icon('close') ?></button>
        </div>
        <p class="mail-preview-note">使用当前编辑中的模板与示例占位数据生成；实际发送时会替换为真实文章和评论信息。</p>
        <iframe class="mail-preview-frame" data-mail-template-preview-frame title="邮件 HTML 模板预览" sandbox="" referrerpolicy="no-referrer"></iframe>
    </dialog>
</section>
