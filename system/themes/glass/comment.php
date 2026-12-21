<?php

/**
 * 评论框与评论列表：由 comment.php 控制评论区域。
 *
 * @var array<string, mixed> $post
 * @var list<array<string, mixed>> $comments
 */

declare(strict_types=1);

use Banqiao\System\Auth;
use Banqiao\System\CommentMailer;

$commentUser = Auth::user();
$oldComment = $_SESSION['_comment_old'] ?? [];
unset($_SESSION['_comment_old']);
if (!is_array($oldComment)) {
    $oldComment = [];
}
$commentError = take_form_error('comment');
$commentNotice = take_form_notice('comment');
$commentDisplayName = $commentUser !== null
    ? setting('author_name', (string) $commentUser['username'])
    : (string) ($oldComment['author_name'] ?? '');
$commentName = $commentDisplayName;
$commentEmail = $commentUser !== null ? (string) $commentUser['email'] : (string) ($oldComment['author_email'] ?? '');
$commentWebsite = (string) ($oldComment['author_url'] ?? '');
$commentContent = (string) ($oldComment['content'] ?? '');
$commentCount = count($comments);
$commentMailReplyEnabled = CommentMailer::isEnabled();
$commentNotifyReply = $commentMailReplyEnabled && (string) ($oldComment['notify_reply'] ?? '1') === '1';

$commentAuthors = [];
foreach ($comments as $commentRow) {
    $commentAuthors[(int) $commentRow['id']] = (string) $commentRow['author_name'];
}
$commentReplies = [];
$commentRoots = [];
foreach ($comments as $commentRow) {
    $commentParentId = (int) ($commentRow['parent_id'] ?? 0);
    if ($commentParentId > 0 && isset($commentAuthors[$commentParentId])) {
        $commentReplies[$commentParentId][] = $commentRow;
    } else {
        $commentRoots[] = $commentRow;
    }
}
$orderedComments = [];
$walkComments = function (array $commentRow, int $depth) use (&$walkComments, &$orderedComments, $commentReplies): void {
    $commentRow['_depth'] = $depth;
    $orderedComments[] = $commentRow;
    foreach ($commentReplies[(int) $commentRow['id']] ?? [] as $childComment) {
        $walkComments($childComment, $depth + 1);
    }
};
foreach ($commentRoots as $rootComment) {
    $walkComments($rootComment, 0);
}
$replyCandidateId = array_key_exists('parent_id', $oldComment) ? (int) $oldComment['parent_id'] : query_int('reply', 0);
$replyTarget = null;
if ($replyCandidateId > 0) {
    foreach ($comments as $candidateComment) {
        if ((int) $candidateComment['id'] === $replyCandidateId) {
            $replyTarget = $candidateComment;
            break;
        }
    }
}
$replyTargetName = $replyTarget !== null ? (string) $replyTarget['author_name'] : '';
?>
<section class="comments-panel glass-panel" id="comments" aria-labelledby="comments-title">
    <header class="section-heading">
        <div>
            <p class="eyebrow">Conversation</p>
            <h2 id="comments-title">评论 <span class="heading-count"><?= $commentCount ?></span></h2>
        </div>
        <span class="section-mark" aria-hidden="true"><?= icon('comment') ?></span>
    </header>

<?php if ($comments === []) : ?>
        <p class="comments-empty">这里还很安静。<?= (int) $post['allow_comments'] === 1 ? '来写下第一条评论吧。' : '' ?></p>
<?php else : ?>
        <ol class="comment-list">
            <?php foreach ($orderedComments as $comment) : ?>
                <?php
                $commentUrl = (string) $comment['author_url'];
                $commentHost = $commentUrl !== '' ? (string) parse_url($commentUrl, PHP_URL_HOST) : '';
                $commentTimestamp = strtotime((string) $comment['created_at']);
                $commentDepth = (int) ($comment['_depth'] ?? 0);
                $commentParentId = (int) ($comment['parent_id'] ?? 0);
                $commentParentName = $commentParentId > 0 ? ($commentAuthors[$commentParentId] ?? '') : '';
                ?>
                <li class="comment-item<?= $commentDepth > 0 ? ' comment-item-reply' : '' ?>" id="comment-<?= (int) $comment['id'] ?>">
                    <?= avatar_html(
                        (string) $comment['author_email'],
                        (string) $comment['author_name'],
                        'comment-avatar',
                        42,
                        96
                    ) ?>
                    <div class="comment-main">
                        <header class="comment-meta">
                            <strong><?= e((string) $comment['author_name']) ?></strong>
                            <?php if ($comment['user_id'] !== null) : ?>
                                <span class="comment-badge">博主</span>
                            <?php endif; ?>
                            <?php if ($commentParentName !== '') : ?>
                                <span class="comment-reply-to">回复 <a href="#comment-<?= $commentParentId ?>">@<?= e($commentParentName) ?></a></span>
                            <?php endif; ?>
                            <?php if ($commentHost !== '' && in_array(strtolower((string) parse_url($commentUrl, PHP_URL_SCHEME)), ['http', 'https'], true)) : ?>
                                <a href="<?= e($commentUrl) ?>" target="_blank" rel="nofollow ugc noopener noreferrer"><?= e($commentHost) ?></a>
                            <?php endif; ?>
                            <time datetime="<?= e(date('c', $commentTimestamp !== false ? $commentTimestamp : time())) ?>" title="<?= e((string) $comment['created_at']) ?>"><?= e(time_ago((string) $comment['created_at'])) ?></time>
                        </header>
                        <div class="comment-body"><?= nl2br(e((string) $comment['content']), false) ?></div>
                        <?php if ((int) $post['allow_comments'] === 1) : ?>
                            <div class="comment-actions">
                                <a class="comment-reply-link" href="<?= e(post_url($post, '?reply=' . (int) $comment['id']) . '#comment-form-wrap') ?>" data-comment-reply-id="<?= (int) $comment['id'] ?>" data-comment-reply-name="<?= e((string) $comment['author_name']) ?>" aria-label="回复 <?= e((string) $comment['author_name']) ?>">
                                    <?= icon('reply') ?>回复
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ol>
<?php endif; ?>

    <?php if ((int) $post['allow_comments'] === 1) : ?>
        <div class="comment-form-wrap" id="comment-form-wrap">
            <div class="comment-form-head">
                <h3>留下你的想法</h3>
                <p>邮箱选填且不会公开，仅用于显示 Gravatar 头像。</p>
            </div>
            <?php if ($commentUser !== null) : ?>
                <p class="comment-as">
                    <?= avatar_html(
                        (string) $commentUser['email'],
                        $commentDisplayName,
                        'mini-avatar',
                        25,
                        64
                    ) ?>
                    以 <strong><?= e($commentDisplayName) ?></strong> 的身份评论
                </p>
                <?php if ($commentMailReplyEnabled) : ?>
                    <div class="comment-mail-opt-row">
                        <span class="comment-mail-address"><?= e((string) $commentUser['email']) ?></span>
                        <label class="comment-mail-opt" for="comment-mail-reply-logged" title="勾选后接收评论邮件回复">
                            <input id="comment-mail-reply-logged" name="notify_reply" type="checkbox" value="1"<?= $commentNotifyReply ? ' checked' : '' ?>>
                            <span class="comment-mail-opt-ui" aria-hidden="true"></span>
                            <span>邮件回复</span>
                        </label>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
            <form class="comment-form" method="post" action="<?= e(url('/post/' . rawurlencode((string) $post['slug']) . '/comment')) ?>#comment-form-wrap">
                <?= csrf_field() ?>
                <input type="hidden" name="parent_id" id="comment-parent-id" value="<?= $replyTarget !== null ? (int) $replyTarget['id'] : '' ?>">
                <div class="hp-field" aria-hidden="true">
                    <label for="website_confirm">请勿填写此字段</label>
                    <input id="website_confirm" name="website_confirm" type="text" tabindex="-1" autocomplete="off">
                </div>
                <div class="comment-reply-target" data-comment-reply-target<?= $replyTarget === null ? ' hidden' : '' ?> role="status" aria-live="polite">
                    <span><?= icon('reply') ?>正在回复 <strong data-comment-reply-target-name><?= e($replyTargetName) ?></strong></span>
                    <a href="<?= e(post_url($post) . '#comment-form-wrap') ?>" data-comment-reply-cancel>取消回复</a>
                </div>

                <?php if ($commentUser === null) : ?>
                    <div class="comment-fields">
                        <div class="field">
                            <label for="comment-author">称呼 <span aria-hidden="true">*</span></label>
                            <input id="comment-author" name="author_name" type="text" value="<?= e($commentName) ?>" minlength="2" maxlength="40" required autocomplete="name" placeholder="怎么称呼你">
                        </div>
                        <div class="field comment-email-field">
                            <label for="comment-email">邮箱（选填）</label>
                            <div class="comment-email-control">
                                <input id="comment-email" name="author_email" type="email" value="<?= e($commentEmail) ?>" maxlength="190" autocomplete="email" placeholder="name@example.com">
                                <?php if ($commentMailReplyEnabled) : ?>
                                    <label class="comment-mail-opt" for="comment-mail-reply" title="勾选后接收评论邮件回复">
                                        <input id="comment-mail-reply" name="notify_reply" type="checkbox" value="1"<?= $commentNotifyReply ? ' checked' : '' ?>>
                                        <span class="comment-mail-opt-ui" aria-hidden="true"></span>
                                        <span>邮件回复</span>
                                    </label>
                                <?php endif; ?>
                            </div>
                            <small class="field-hint">用于显示 Gravatar 头像，不会公开。<?= $commentMailReplyEnabled ? '勾选“邮件回复”可接收自动回复。' : '' ?></small>
                        </div>
                        <div class="field">
                            <label for="comment-url">个人网站</label>
                            <input id="comment-url" name="author_url" type="url" value="<?= e($commentWebsite) ?>" maxlength="255" autocomplete="url" placeholder="https://（可选）">
                        </div>
                    </div>
<?php endif; // phpcs:ignore Squiz.WhiteSpace.ScopeClosingBrace.Indent ?>

                <div class="field">
                    <label for="comment-content">评论内容 <span aria-hidden="true">*</span></label>
                    <textarea id="comment-content" name="content" rows="5" minlength="2" maxlength="1500" required placeholder="友善地表达你的想法…"><?= e($commentContent) ?></textarea>
                    <small class="field-hint">最多 1500 个字符。评论提交后需经博主审核才会公开显示。</small>
                </div>
                <?php if ($commentUser === null && \Banqiao\System\Captcha::enabled('comment')) : ?>
                    <div class="field captcha-field">
                        <label for="comment-captcha">验证码 <span aria-hidden="true">*</span></label>
                        <div class="captcha-row">
                            <input id="comment-captcha" name="captcha_code" type="text" maxlength="8" required autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="输入右侧字符">
                            <img class="captcha-image" src="<?= e(\Banqiao\System\Captcha::imageUrl('comment')) ?>" data-captcha-image data-captcha-scope="comment" data-captcha-src="<?= e(\Banqiao\System\Captcha::imageUrl('comment')) ?>" width="150" height="48" alt="评论验证码">
                            <button class="captcha-refresh" type="button" data-captcha-refresh="comment">换一张</button>
                        </div>
                    </div>
                <?php endif; ?>
                <?php if ($commentError !== '') : ?>
                    <p class="field-error comment-form-error" role="alert"><?= e($commentError) ?></p>
                <?php endif; ?>
                <?php if ($commentNotice !== '') : ?>
                    <p class="field-notice comment-form-notice" role="status"><?= e($commentNotice) ?></p>
                <?php endif; ?>
                <div class="comment-form-foot">
                    <span><?= icon('spark') ?>认真表达，也温柔交流</span>
                    <button class="button button-primary" type="submit">提交评论 <?= icon('send') ?></button>
                </div>
            </form>
        </div>
    <?php else : ?>
        <p class="comment-closed"><?= icon('lock') ?>这篇文章的评论已关闭。</p>
    <?php endif; ?>
</section>
