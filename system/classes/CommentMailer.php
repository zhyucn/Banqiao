<?php

declare(strict_types=1);

namespace Banqiao\System;

/**
 * 评论自动回复邮件：配置、模板渲染与发送结果记录。
 */
final class CommentMailer
{
    public const DEFAULT_SUBJECT = '{reply_author} 回复了你的评论 - {site_title}';
    public const LEGACY_DEFAULT_SUBJECT = '感谢你的评论 - {site_title}';
    public const LEGACY_DEFAULT_BODY_SHA256 = '919e642e05577d7e423269746bc58a1b300331b2e8d3944720daf294d2495e65';

    public const DEFAULT_BODY = <<<'HTML'
<!DOCTYPE html>
<html lang="zh-CN">
<body style="margin:0;padding:24px;background:#f1f6f3;font-family:Arial,'Microsoft YaHei',sans-serif;color:#263d35;">
  <div style="max-width:640px;margin:0 auto;overflow:hidden;border:1px solid #e1ece6;border-radius:16px;background:#ffffff;">
    <div style="padding:24px 28px;background:#315e50;color:#ffffff;">
      <div style="font-size:13px;letter-spacing:.08em;opacity:.8;">{site_title}</div>
      <h1 style="margin:6px 0 0;font-size:22px;font-weight:600;">{reply_author} 回复了你的评论</h1>
    </div>
    <div style="padding:26px 28px;font-size:15px;line-height:1.8;">
      <p style="margin:0 0 12px;">{comment_author}，你好：</p>
      <p style="margin:0 0 14px;">你在《<a style="color:#315e50;" href="{post_url}">{post_title}</a>》留下的评论收到了新回复：</p>
      <div style="margin:0 0 10px;padding:12px 16px;border-left:3px solid #d4e3da;background:#f7fbf9;color:#6b7e77;font-size:13px;line-height:1.7;"><span style="display:block;margin-bottom:4px;color:#8a9b94;font-size:12px;">你的原评论</span>{original_comment}</div>
      <blockquote style="margin:0 0 18px;padding:12px 16px;border-left:3px solid #9bb9aa;background:#f4faf7;color:#4d635b;">{comment_content}</blockquote>
      <p style="margin:0;"><a style="display:inline-block;padding:9px 18px;border-radius:999px;background:#4e7e6c;color:#ffffff;text-decoration:none;" href="{post_url}">查看文章并继续交流</a></p>
    </div>
    <div style="padding:16px 28px;color:#8a9b94;font-size:12px;line-height:1.6;background:#f7fbf9;">这是一封博主回复通知邮件。<br>{site_title} · {site_url}</div>
  </div>
</body>
</html>
HTML;

    public const DEFAULTS = [
        'mail_reply_enabled' => '0',
        'mail_reply_subject' => self::DEFAULT_SUBJECT,
        'mail_reply_body' => self::DEFAULT_BODY,
        'mail_from_email' => '',
        'mail_from_name' => '',
        'mail_smtp_host' => '',
        'mail_smtp_port' => '465',
        'mail_smtp_encryption' => 'ssl',
        'mail_smtp_username' => '',
        'mail_smtp_password' => '',
        'mail_inbox_protocol' => 'none',
        'mail_inbox_host' => '',
        'mail_inbox_port' => '995',
        'mail_inbox_encryption' => 'ssl',
        'mail_inbox_username' => '',
        'mail_inbox_password' => '',
    ];

    public const PLACEHOLDERS = [
        '{site_title}',
        '{site_url}',
        '{post_title}',
        '{post_url}',
        '{comment_author}',
        '{comment_content}',
        '{reply_author}',
        '{original_comment}',
        '{comment_status}',
        '{year}',
    ];

    public static function isEnabled(): bool
    {
        return setting('mail_reply_enabled', '0') === '1';
    }

    /**
     * @return array<string, mixed>
     */
    public static function smtpConfig(): array
    {
        return [
            'host' => trim(setting('mail_smtp_host', '')),
            'port' => (int) setting('mail_smtp_port', '465'),
            'encryption' => setting('mail_smtp_encryption', 'ssl'),
            'username' => trim(setting('mail_smtp_username', '')),
            'password' => setting('mail_smtp_password', ''),
            'from_email' => trim(setting('mail_from_email', '')),
            'from_name' => trim(setting('mail_from_name', '')) ?: setting('site_title', 'Banqiao'),
            'timeout' => 12,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function inboxConfig(): array
    {
        return [
            'host' => trim(setting('mail_inbox_host', '')),
            'port' => (int) setting('mail_inbox_port', '995'),
            'encryption' => setting('mail_inbox_encryption', 'ssl'),
            'username' => trim(setting('mail_inbox_username', '')),
            'password' => setting('mail_inbox_password', ''),
            'timeout' => 12,
        ];
    }

    /**
     * @param array<string, mixed> $comment
     * @param array<string, mixed> $post
     * @return array{sent: bool, skipped: bool, error: string}
     */
    public static function sendForComment(array $comment, array $post): array
    {
        if (!self::isEnabled()) {
            return ['sent' => false, 'skipped' => true, 'error' => ''];
        }
        if ((int) ($comment['notify_reply'] ?? 0) !== 1) {
            return ['sent' => false, 'skipped' => true, 'error' => ''];
        }
        $email = trim((string) ($comment['author_email'] ?? ''));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return ['sent' => false, 'skipped' => true, 'error' => ''];
        }
        $commentId = (int) ($comment['id'] ?? 0);
        $subject = self::renderSubject((string) setting('mail_reply_subject', self::DEFAULT_SUBJECT), $comment, $post);
        $html = self::renderHtml((string) setting('mail_reply_body', self::DEFAULT_BODY), $comment, $post);
        $result = Mailer::send(self::smtpConfig(), $email, $subject, $html);
        if ($result['ok']) {
            if ($commentId > 0) {
                CommentRepository::markEmailReplySent($commentId, now());
            }

            return ['sent' => true, 'skipped' => false, 'error' => ''];
        }

        $error = (string) ($result['error'] ?? '邮件发送失败。');
        if ($commentId > 0) {
            CommentRepository::markEmailReplyFailed($commentId, $error);
        }
        banqiao_log('Comment reply email #' . $commentId . ' failed: ' . $error);

        return ['sent' => false, 'skipped' => false, 'error' => $error];
    }

    /**
     * 博主回复后，按原评论的邮箱和通知偏好发送回复通知。
     *
     * @param array<string, mixed> $reply
     * @param array<string, mixed> $parent
     * @param array<string, mixed> $post
     * @return array{sent: bool, skipped: bool, error: string}
     */
    public static function sendForReply(array $reply, array $parent, array $post): array
    {
        if ((string) ($reply['status'] ?? '') !== 'approved') {
            return ['sent' => false, 'skipped' => true, 'error' => ''];
        }
        $recipient = $parent;
        $recipient['content'] = (string) ($reply['content'] ?? '');
        $recipient['status'] = (string) ($reply['status'] ?? 'approved');
        $recipient['reply_author'] = (string) ($reply['author_name'] ?? '');
        $recipient['original_comment'] = (string) ($parent['content'] ?? '');

        return self::sendForComment($recipient, $post);
    }

    /**
     * @param array<string, mixed> $comment
     * @param array<string, mixed> $post
     */
    private static function renderSubject(string $template, array $comment, array $post): string
    {
        $values = [];
        foreach (self::rawValues($comment, $post) as $key => $value) {
            $values[$key] = trim((string) preg_replace('/[\r\n]+/', ' ', $value));
        }

        return strtr($template, $values);
    }

    /**
     * @param array<string, mixed> $comment
     * @param array<string, mixed> $post
     */
    private static function renderHtml(string $template, array $comment, array $post): string
    {
        $values = [];
        foreach (self::rawValues($comment, $post) as $key => $value) {
            if ($key === '{comment_content}' || $key === '{original_comment}') {
                $values[$key] = nl2br(e($value), false);
            } else {
                $values[$key] = e($value);
            }
        }

        return strtr($template, $values);
    }

    /**
     * @param array<string, mixed> $comment
     * @param array<string, mixed> $post
     * @return array<string, string>
     */
    private static function rawValues(array $comment, array $post): array
    {
        $status = (string) ($comment['status'] ?? 'pending');

        return [
            '{site_title}' => setting('site_title', 'Banqiao'),
            '{site_url}' => rtrim(BANQIAO_SITE_URL, '/') . '/',
            '{comment_author}' => (string) ($comment['author_name'] ?? ''),
            '{comment_content}' => (string) ($comment['content'] ?? ''),
            '{reply_author}' => (string) ($comment['reply_author'] ?? ''),
            '{original_comment}' => (string) ($comment['original_comment'] ?? ''),
            '{comment_status}' => $status === 'approved' ? '已发布' : '待审核',
            '{post_title}' => (string) ($post['title'] ?? ''),
            '{post_url}' => post_canonical_url($post),
            '{year}' => date('Y'),
        ];
    }
}
