<?php

declare(strict_types=1);

namespace Banqiao\System\Controllers;

use Banqiao\System\Auth;
use Banqiao\System\Captcha;
use Banqiao\System\Client;
use Banqiao\System\CommentMailer;
use Banqiao\System\CommentSafety;
use Banqiao\System\CommentRepository;
use Banqiao\System\Csrf;
use Banqiao\System\PostRepository;
use Banqiao\System\RateLimiter;
use Banqiao\System\RemoteLinkChecker;

/**
 * 访客评论提交。
 */
final class CommentController
{
    public function store(string $slug): never
    {
        $post = PostRepository::findPublishedBySlug($slug);
        if ($post === null) {
            abort(404);
        }
        $back = post_url($post, '#comments');
        Csrf::requireValid();

        if ((int) $post['allow_comments'] !== 1) {
            flash('error', '这篇文章已关闭评论。');
            redirect($back);
        }

        $user = Auth::user();
        $parentId = post_int('parent_id');
        $parentComment = null;
        if ($parentId !== null) {
            $parentComment = CommentRepository::findApprovedOnPost($parentId, (int) $post['id']);
            if ($parentComment === null) {
                form_error('comment', '要回复的评论不存在或尚未公开。');
                redirect($back);
            }
        }
        $old = [
            'author_name' => post_str('author_name'),
            'author_email' => post_str('author_email'),
            'author_url' => post_str('author_url'),
            'content' => post_raw('content'),
            'parent_id' => $parentId,
            'notify_reply' => post_str('notify_reply') === '1' ? '1' : '0',
        ];
        $_SESSION['_comment_old'] = $old;

        // 蜜罐字段：正常用户看不到，填写者按成功处理但不入库。
        if (post_str('website_confirm') !== '') {
            unset($_SESSION['_comment_old']);
            form_notice('comment', '评论已提交，审核通过后会显示。');
            redirect($back);
        }
        if ($user === null && Captcha::enabled('comment') && !Captcha::verify('comment', post_str('captcha_code'))) {
            form_error('comment', '评论验证码不正确或已过期，请重新输入。');
            redirect($back);
        }

        $limit = RateLimiter::hit('comment', Client::ipHash(), 5, 600);
        if (!$limit['allowed']) {
            form_error('comment', '评论提交过于频繁，请稍后再试。');
            redirect($back);
        }

        if ($user !== null) {
            $name = setting('author_name', (string) $user['username']);
            $email = (string) $user['email'];
        } else {
            $name = trim((string) preg_replace('/\s+/u', ' ', $old['author_name']));
            $email = $old['author_email'];
        }
        $website = $old['author_url'];
        $content = trim(str_replace(["\r\n", "\r"], "\n", $old['content']));

        $errors = [];
        if (mb_strlen($name) < 2 || mb_strlen($name) > 40) {
            $errors[] = '称呼长度需为 2–40 个字符。';
        }
        if ($email !== '' && (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 190)) {
            $errors[] = '请填写有效的电子邮箱，或留空（邮箱不会公开显示）。';
        }
        if ($website !== '') {
            if (!RemoteLinkChecker::isHttpUrl($website) || mb_strlen($website) > 255) {
                $errors[] = '个人网站需为以 http:// 或 https:// 开头的有效地址。';
            }
        }
        if (mb_strlen($content) < 2 || mb_strlen($content) > 1500) {
            $errors[] = '评论内容长度需为 2–1500 个字符。';
        }
        $safetyError = CommentSafety::blockReason($content);
        if ($safetyError !== null) {
            $errors[] = $safetyError;
        }
        if ($errors !== []) {
            form_error('comment', implode(' ', $errors));
            redirect($back);
        }

        $status = 'pending';
        if ($user !== null && Auth::isAdminRole($user)) {
            $status = 'approved';
        } elseif (setting('comment_moderation', '1') !== '1') {
            $status = 'approved';
        }
        if (CommentSafety::requiresReview($content)) {
            $status = 'pending';
        }

        $comment = [
            'post_id' => (int) $post['id'],
            'user_id' => $user !== null ? (int) $user['id'] : null,
            'parent_id' => $parentId,
            'author_name' => $name,
            'author_email' => $email,
            'author_url' => $website,
            'content' => $content,
            'status' => $status,
            'ip_hash' => Client::ipHash(),
            'user_agent' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            'created_at' => now(),
            'notify_reply' => $old['notify_reply'] === '1' ? 1 : 0,
        ];
        $comment['id'] = CommentRepository::create($comment);
        unset($_SESSION['_comment_old']);

        if (
            $parentComment !== null
            && $user !== null
            && Auth::isAdminRole($user)
            && $status === 'approved'
        ) {
            try {
                CommentMailer::sendForReply($comment, $parentComment, $post);
            } catch (\Throwable $exception) {
                CommentRepository::markEmailReplyFailed((int) $parentComment['id'], $exception->getMessage());
                banqiao_log('Comment reply email #' . (int) $parentComment['id'] . ' failed: ' . $exception->getMessage());
            }
        }

        form_notice(
            'comment',
            $status === 'approved' ? '评论已发布，感谢你的分享。' : '评论已提交，审核通过后会显示。'
        );
        redirect($back);
    }
}
