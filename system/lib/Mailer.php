<?php
/**
 * 邮件自动回复与收发信配置工具类（system/lib/Mailer.php）。
 *
 * 职责：
 * 1. 读取后台“邮件自动回复”页面保存的 SMTP 发信、POP3/IMAP 收信配置；
 * 2. 通过原生 socket 实现 SMTP 发信（支持 ssl / tls / none、AUTH LOGIN、UTF-8 主题与 HTML 正文）；
 * 3. 渲染博主回复提醒邮件主题与 HTML 模板（支持后台自定义模板与占位符）；
 * 4. 提供 SMTP 发信连接测试与 POP3/IMAP 收信连接测试。
 *
 * @package Banqiao
 */

declare(strict_types=1);

namespace Banqiao;

// 防止绕过入口直接请求类文件：必须由已定义根目录的入口脚本加载。
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

final class Mailer
{
    /** 网络连接与读写超时时间（秒）。 */
    private const TIMEOUT = 10;

    /**
     * 禁止实例化工具类。
     */
    private function __construct()
    {
    }

    /**
     * 读取站点名称：优先使用后台站点设置 site_title，兼容旧数据 setting site_name，最后回退 Banqiao。
     *
     * @return string 站点名称
     */
    private static function siteName(): string
    {
        $siteName = trim(setting('site_title', ''));
        if ($siteName === '') {
            // 兼容历史版本可能写入过的 site_name，当前后台只保存 site_title。
            $siteName = trim(setting('site_name', ''));
        }
        return $siteName !== '' ? $siteName : 'Banqiao';
    }

    /**
     * 读取邮件配置（SMTP 发信与 POP3/IMAP 收信），带类型与范围兜底。
     *
     * @return array<string,string|int> 配置数组
     */
    public static function config(): array
    {
        $siteName = self::siteName();
        $smtpUser = trim(setting('mail_smtp_user', ''));
        $fromEmail = trim(setting('mail_from_email', ''));
        if ($fromEmail === '') {
            $fromEmail = $smtpUser;
        }
        $fromName = trim(setting('mail_from_name', ''));
        if ($fromName === '') {
            $fromName = $siteName;
        }
        $smtpSecure = setting('mail_smtp_secure', 'ssl');
        if (!in_array($smtpSecure, ['ssl', 'tls', 'none'], true)) {
            $smtpSecure = 'ssl';
        }
        $inProtocol = setting('mail_in_protocol', 'imap');
        if (!in_array($inProtocol, ['imap', 'pop3'], true)) {
            $inProtocol = 'imap';
        }
        $inSecure = setting('mail_in_secure', 'ssl');
        if (!in_array($inSecure, ['ssl', 'tls', 'none'], true)) {
            $inSecure = 'ssl';
        }
        return [
            'smtp_host' => trim(setting('mail_smtp_host', '')),
            'smtp_port' => (int) setting('mail_smtp_port', '465'),
            'smtp_secure' => $smtpSecure,
            'smtp_user' => $smtpUser,
            'smtp_pass' => (string) setting('mail_smtp_pass', ''),
            'from_email' => $fromEmail,
            'from_name' => $fromName,
            'in_protocol' => $inProtocol,
            'in_host' => trim(setting('mail_in_host', '')),
            'in_port' => (int) setting('mail_in_port', '993'),
            'in_secure' => $inSecure,
            'in_user' => trim(setting('mail_in_user', '')),
            'in_pass' => (string) setting('mail_in_pass', ''),
        ];
    }

    /**
     * 判断 SMTP 发信配置是否完整（主机与发件人邮箱有效，填写账号时必须有密码/授权码）。
     *
     * @return bool 配置完整返回 true
     */
    public static function isConfigured(): bool
    {
        $cfg = self::config();
        if ((string) $cfg['smtp_host'] === '' || filter_var((string) $cfg['from_email'], FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }
        if ((string) $cfg['smtp_user'] !== '' && (string) $cfg['smtp_pass'] === '') {
            return false;
        }
        return true;
    }

    /**
     * 默认邮件主题模板。
     *
     * @return string 主题模板
     */
    public static function defaultSubject(): string
    {
        return '你在《{post_title}》的留言有新回复';
    }

    /**
     * 默认回复提醒邮件 HTML 模板（内联样式，可直接被后台编辑）。
     *
     * @return string HTML 模板
     */
    public static function defaultTemplate(): string
    {
        return '<!DOCTYPE html>'
            . '<html lang="zh-CN"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>{site_name}</title></head>'
            . '<body style="margin:0;padding:24px;background:#eef3f7;color:#22323f;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',\'Microsoft YaHei\',sans-serif;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;margin:0 auto;border-collapse:separate;background:#ffffff;border-radius:16px;overflow:hidden;box-shadow:0 8px 28px rgba(60,102,148,.14);">'
            . '<tr><td style="padding:26px 30px;background:linear-gradient(135deg,#3c6694,#2f4b61);color:#ffffff;">'
            . '<h1 style="margin:0;font-size:20px;line-height:1.4;font-weight:700;">{site_name}</h1>'
            . '<p style="margin:6px 0 0;font-size:13px;line-height:1.6;opacity:.88;">你的留言收到了新回复</p>'
            . '</td></tr>'
            . '<tr><td style="padding:26px 30px 8px;">'
            . '<p style="margin:0 0 12px;font-size:15px;line-height:1.7;">{guest_name}，你好：</p>'
            . '<p style="margin:0 0 16px;font-size:14px;line-height:1.8;">你在文章《<a href="{post_url}" style="color:#3c6694;text-decoration:none;font-weight:600;">{post_title}</a>》下的留言收到了 <strong>{reply_author}</strong> 的回复：</p>'
            . '<div style="margin:0 0 16px;padding:14px 16px;border-radius:12px;background:#f4f4f4;border-left:4px solid #3c6694;">'
            . '<p style="margin:0;font-size:13px;line-height:1.8;color:#445768;">{reply_content}</p>'
            . '</div>'
            . '<p style="margin:0 0 8px;font-size:13px;line-height:1.7;color:#6b7b88;">你原来的留言：</p>'
            . '<div style="margin:0 0 18px;padding:12px 16px;border-radius:12px;background:#f8fafc;border:1px solid #e1e6e9;color:#5c7083;font-size:13px;line-height:1.75;">{original_comment}</div>'
            . '</td></tr>'
            . '<tr><td style="padding:0 30px 28px;">'
            . '<a href="{post_url}" style="display:inline-block;padding:10px 22px;border-radius:999px;background:#3c6694;color:#ffffff;font-size:14px;font-weight:600;text-decoration:none;">查看完整留言</a>'
            . '</td></tr>'
            . '<tr><td style="padding:16px 30px;background:#f4f4f4;color:#6b7b88;font-size:12px;line-height:1.6;">本邮件由 {site_name} 自动发送，请勿直接回复。<br>回复时间：{reply_time}</td></tr>'
            . '</table></body></html>';
    }

    /**
     * 生成邮件模板占位符的 HTML 安全值映射。
     *
     * @param array<string,mixed> $parent 被回复的原留言
     * @param array<string,mixed> $reply 博主回复内容
     * @param array<string,mixed> $post 文章记录
     * @param int $commentId 新回复的评论 ID（用于定位锚点）
     * @return array{html:array<string,string>,plain:array<string,string>} html 与 plain 两套占位符值
     */
    public static function buildVars(array $parent, array $reply, array $post, int $commentId = 0): array
    {
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $siteName = self::siteName();
        $postUrl = post_url($post);
        if ($commentId > 0) {
            $postUrl .= '#comment-' . $commentId;
        }
        $raw = [
            'guest_name' => (string) ($parent['author_name'] ?? ''),
            'post_title' => (string) ($post['title'] ?? ''),
            'original_comment' => (string) ($parent['content'] ?? ''),
            'reply_content' => (string) ($reply['content'] ?? ''),
            'reply_author' => (string) ($reply['author_name'] ?? ''),
            'reply_time' => date('Y-m-d H:i'),
            'site_name' => $siteName,
            'site_url' => site_base(),
            'post_url' => $postUrl,
        ];
        $html = [];
        $plain = [];
        foreach ($raw as $key => $val) {
            $plain['{' . $key . '}'] = $val;
            $html['{' . $key . '}'] = in_array($key, ['original_comment', 'reply_content'], true)
                ? nl2br($e($val))
                : $e($val);
        }
        return ['html' => $html, 'plain' => $plain];
    }

    /**
     * 渲染后台自定义邮件主题（纯文本占位符替换，去除换行）。
     *
     * @param string $subject 主题模板
     * @param array<string,string> $plainVars 纯文本占位符映射
     * @return string 渲染后的主题
     */
    public static function renderSubject(string $subject, array $plainVars): string
    {
        $rendered = strtr($subject, $plainVars);
        return trim((string) preg_replace('/[\r\n]+/u', ' ', $rendered));
    }

    /**
     * 发送博主回复提醒邮件并记录最近一次发送结果。
     *
     * @param array<string,mixed> $parent 被回复的原留言（需含 author_name/author_email/content/notify_reply）
     * @param array<string,mixed> $reply 博主回复（需含 author_name/content）
     * @param array<string,mixed> $post 文章记录（需含 id/slug/title）
     * @param int $commentId 新回复评论 ID
     * @return array{ok:bool,skipped?:bool,error:string} 发送结果
     */
    public static function sendReplyNotification(array $parent, array $reply, array $post, int $commentId = 0): array
    {
        // 仅向留言时明确勾选“有新回复时邮件通知我”的游客发送提醒，未勾选或历史留言一律跳过。
        if ((int) ($parent['notify_reply'] ?? 0) !== 1) {
            return ['ok' => false, 'skipped' => true, 'error' => '该留言未勾选有新回复时邮件通知我'];
        }
        if (setting('mail_reply_enabled', '0') !== '1') {
            return ['ok' => false, 'skipped' => true, 'error' => '邮件自动回复未开启'];
        }
        $to = trim((string) ($parent['author_email'] ?? ''));
        if ($to === '' || filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return ['ok' => false, 'skipped' => true, 'error' => '被回复留言未填写有效邮箱'];
        }
        $subjectTpl = trim(setting('mail_reply_subject', ''));
        if ($subjectTpl === '') {
            $subjectTpl = self::defaultSubject();
        }
        $bodyTpl = (string) setting('mail_reply_template', '');
        if (trim($bodyTpl) === '') {
            $bodyTpl = self::defaultTemplate();
        }
        $vars = self::buildVars($parent, $reply, $post, $commentId);
        $subject = self::renderSubject($subjectTpl, $vars['plain']);
        $html = strtr($bodyTpl, $vars['html']);
        $res = self::send($to, $subject, $html);
        set_setting('mail_reply_last_at', date('Y-m-d H:i:s'));
        set_setting('mail_reply_last_status', $res['ok'] ? 'success' : 'error');
        set_setting('mail_reply_last_message', $res['ok'] ? '已向 ' . $to . ' 发送回复提醒邮件。' : $res['error']);
        return $res;
    }

    /**
     * 通过 SMTP 发送一封 UTF-8 HTML 邮件。
     *
     * @param string $toEmail 收件人邮箱
     * @param string $subject 邮件主题
     * @param string $html HTML 正文
     * @return array{ok:bool,error:string} 发送结果
     */
    public static function send(string $toEmail, string $subject, string $html): array
    {
        if (filter_var($toEmail, FILTER_VALIDATE_EMAIL) === false) {
            return ['ok' => false, 'error' => '收件人邮箱地址格式不正确'];
        }
        $cfg = self::config();
        $fromEmail = (string) $cfg['from_email'];
        if (filter_var($fromEmail, FILTER_VALIDATE_EMAIL) === false) {
            return ['ok' => false, 'error' => '发件人邮箱地址格式不正确，请先配置 SMTP 发信参数'];
        }
        $dial = self::dialSmtp($cfg);
        if ($dial['fp'] === null) {
            return ['ok' => false, 'error' => $dial['error']];
        }
        $fp = $dial['fp'];
        $reply = self::smtpCmd($fp, 'MAIL FROM:<' . $fromEmail . '>', [250]);
        if ($reply['ok'] !== true) {
            fclose($fp);
            return ['ok' => false, 'error' => 'SMTP MAIL FROM 失败：' . $reply['text']];
        }
        $reply = self::smtpCmd($fp, 'RCPT TO:<' . $toEmail . '>', [250, 251]);
        if ($reply['ok'] !== true) {
            fclose($fp);
            return ['ok' => false, 'error' => 'SMTP RCPT TO 失败：' . $reply['text']];
        }
        $reply = self::smtpCmd($fp, 'DATA', [354]);
        if ($reply['ok'] !== true) {
            fclose($fp);
            return ['ok' => false, 'error' => 'SMTP DATA 失败：' . $reply['text']];
        }
        $fromName = str_replace(["\r", "\n"], '', (string) $cfg['from_name']);
        $headers = [
            'Date: ' . date('r'),
            'From: ' . self::encodeHeader($fromName) . ' <' . $fromEmail . '>',
            'To: <' . $toEmail . '>',
            'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];
        $data = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($html), 76, "\r\n") . "\r\n.\r\n";
        fwrite($fp, $data);
        $reply = self::smtpRead($fp);
        if (in_array($reply['code'], [250], true) !== true) {
            fclose($fp);
            return ['ok' => false, 'error' => 'SMTP 发送邮件失败：' . $reply['text']];
        }
        self::smtpCmd($fp, 'QUIT', [221]);
        fclose($fp);
        return ['ok' => true, 'error' => ''];
    }

    /**
     * 测试当前已保存的 SMTP 配置能否连接并登录（不实际发信）。
     *
     * @return array{ok:bool,error:string} 测试结果
     */
    public static function testSmtp(): array
    {
        if (!self::isConfigured()) {
            return ['ok' => false, 'error' => 'SMTP 配置不完整，请先填写 SMTP 服务器、发件人邮箱与账号授权码并保存。'];
        }
        $cfg = self::config();
        if ((string) $cfg['smtp_host'] === '') {
            return ['ok' => false, 'error' => '请先填写 SMTP 服务器地址。'];
        }
        $dial = self::dialSmtp($cfg);
        if ($dial['fp'] === null) {
            return ['ok' => false, 'error' => $dial['error']];
        }
        self::smtpCmd($dial['fp'], 'QUIT', [221]);
        fclose($dial['fp']);
        return ['ok' => true, 'error' => 'SMTP 连接与登录测试成功。'];
    }

    /**
     * 测试当前已保存的 POP3 / IMAP 收信配置能否连接并登录。
     *
     * @return array{ok:bool,error:string} 测试结果
     */
    public static function testIncoming(): array
    {
        $cfg = self::config();
        $host = (string) $cfg['in_host'];
        $port = (int) $cfg['in_port'];
        $secure = (string) $cfg['in_secure'];
        $protocol = (string) $cfg['in_protocol'];
        $user = (string) $cfg['in_user'];
        $pass = (string) $cfg['in_pass'];
        if ($host === '') {
            return ['ok' => false, 'error' => '请先填写收信服务器地址并保存。'];
        }
        $fp = self::openSocket($host, $port, $secure);
        if ($fp === null) {
            return ['ok' => false, 'error' => '无法连接收信服务器 ' . $host . ':' . $port];
        }
        $greeting = self::sockReadLine($fp);
        if ($greeting === '' || $protocol === 'pop3' && !str_starts_with($greeting, '+OK') || $protocol === 'imap' && stripos($greeting, 'OK') === false) {
            fclose($fp);
            return ['ok' => false, 'error' => '收信服务器未返回正常欢迎信息：' . $greeting];
        }
        // 显式 TLS（STARTTLS / STLS）升级加密连接后再登录。
        if ($secure === 'tls') {
            if ($protocol === 'imap') {
                fwrite($fp, "a1 STARTTLS\r\n");
                $line = self::sockReadLine($fp);
                if (stripos($line, 'a1 OK') !== 0) {
                    fclose($fp);
                    return ['ok' => false, 'error' => 'IMAP STARTTLS 失败：' . $line];
                }
            } else {
                fwrite($fp, "STLS\r\n");
                $line = self::sockReadLine($fp);
                if (!str_starts_with($line, '+OK')) {
                    fclose($fp);
                    return ['ok' => false, 'error' => 'POP3 STLS 失败：' . $line];
                }
            }
            if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                fclose($fp);
                return ['ok' => false, 'error' => '收信服务器 TLS 加密握手失败'];
            }
        }
        if ($user !== '') {
            if ($protocol === 'imap') {
                $u = addcslashes($user, "\\\"");
                $p = addcslashes($pass, "\\\"");
                fwrite($fp, 'a2 LOGIN "' . $u . '" "' . $p . "\"\r\n");
                $line = '';
                for ($i = 0; $i < 10; $i++) {
                    $line = self::sockReadLine($fp);
                    if (str_starts_with($line, 'a2 ')) {
                        break;
                    }
                }
                if (stripos($line, 'a2 OK') !== 0) {
                    fclose($fp);
                    return ['ok' => false, 'error' => 'IMAP 登录失败：' . $line];
                }
                fwrite($fp, "a3 LOGOUT\r\n");
            } else {
                fwrite($fp, 'USER ' . $user . "\r\n");
                $r1 = self::sockReadLine($fp);
                fwrite($fp, 'PASS ' . $pass . "\r\n");
                $r2 = self::sockReadLine($fp);
                if (!str_starts_with($r1, '+OK') || !str_starts_with($r2, '+OK')) {
                    fclose($fp);
                    return ['ok' => false, 'error' => 'POP3 登录失败：' . trim($r2 !== '' ? $r2 : $r1)];
                }
                fwrite($fp, "QUIT\r\n");
            }
        }
        fclose($fp);
        return ['ok' => true, 'error' => '收信服务器连接与登录测试成功。'];
    }

    /**
     * 建立 SMTP 连接并完成 EHLO / STARTTLS / AUTH LOGIN，返回可用连接句柄。
     *
     * @param array<string,string|int> $cfg 邮件配置
     * @return array{fp:resource|null,error:string} 连接结果
     */
    private static function dialSmtp(array $cfg): array
    {
        $host = (string) $cfg['smtp_host'];
        $port = (int) $cfg['smtp_port'];
        $secure = (string) $cfg['smtp_secure'];
        $fp = self::openSocket($host, $port, $secure === 'ssl' ? 'ssl' : 'none');
        if ($fp === null) {
            return ['fp' => null, 'error' => '无法连接 SMTP 服务器 ' . $host . ':' . $port . '，请检查服务器地址、端口或网络。'];
        }
        $greet = self::smtpRead($fp);
        if ($greet['code'] !== 220) {
            fclose($fp);
            return ['fp' => null, 'error' => 'SMTP 服务器未就绪：' . $greet['text']];
        }
        $ehloHost = (string) (parse_url(site_base(), PHP_URL_HOST) ?: 'localhost');
        $ehloHost = preg_replace('~[^A-Za-z0-9.\-]~', '', $ehloHost) ?: 'localhost';
        $ehlo = self::smtpCmd($fp, 'EHLO ' . $ehloHost, [250]);
        if ($ehlo['ok'] !== true) {
            fclose($fp);
            return ['fp' => null, 'error' => 'SMTP EHLO 失败：' . $ehlo['text']];
        }
        if ($secure === 'tls') {
            $start = self::smtpCmd($fp, 'STARTTLS', [220]);
            if ($start['ok'] !== true) {
                fclose($fp);
                return ['fp' => null, 'error' => 'SMTP STARTTLS 失败：' . $start['text']];
            }
            if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                fclose($fp);
                return ['fp' => null, 'error' => 'SMTP TLS 加密握手失败'];
            }
            $ehlo = self::smtpCmd($fp, 'EHLO ' . $ehloHost, [250]);
            if ($ehlo['ok'] !== true) {
                fclose($fp);
                return ['fp' => null, 'error' => 'SMTP STARTTLS 后 EHLO 失败：' . $ehlo['text']];
            }
        }
        $user = (string) $cfg['smtp_user'];
        $pass = (string) $cfg['smtp_pass'];
        if ($user !== '') {
            if ($pass === '') {
                fclose($fp);
                return ['fp' => null, 'error' => 'SMTP 账号已填写但密码/授权码为空'];
            }
            $auth = self::smtpCmd($fp, 'AUTH LOGIN', [334]);
            if ($auth['ok'] !== true) {
                fclose($fp);
                return ['fp' => null, 'error' => 'SMTP 不支持 AUTH LOGIN 或认证失败：' . $auth['text']];
            }
            $auth = self::smtpCmd($fp, base64_encode($user), [334]);
            if ($auth['ok'] !== true) {
                fclose($fp);
                return ['fp' => null, 'error' => 'SMTP 账号校验失败：' . $auth['text']];
            }
            $auth = self::smtpCmd($fp, base64_encode($pass), [235]);
            if ($auth['ok'] !== true) {
                fclose($fp);
                return ['fp' => null, 'error' => 'SMTP 密码/授权码校验失败：' . $auth['text']];
            }
        }
        return ['fp' => $fp, 'error' => ''];
    }

    /**
     * 打开网络连接；ssl 使用 ssl:// 直接加密，其余使用明文连接。
     *
     * @param string $host 主机
     * @param int $port 端口
     * @param string $secure 加密方式（ssl/tls/none）
     * @return resource|null 连接句柄，失败返回 null
     */
    private static function openSocket(string $host, int $port, string $secure)
    {
        $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $context = stream_context_create([
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'peer_name' => $host,
                'SNI_enabled' => true,
            ],
        ]);
        $fp = @stream_socket_client($remote, $errno, $errstr, self::TIMEOUT, STREAM_CLIENT_CONNECT, $context);
        if ($fp === false) {
            return null;
        }
        stream_set_timeout($fp, self::TIMEOUT);
        return $fp;
    }

    /**
     * 发送一条 SMTP 命令并校验响应码。
     *
     * @param resource $fp 连接句柄
     * @param string $command 命令文本
     * @param list<int> $codes 允许的响应码
     * @return array{ok:bool,code:int,text:string} 响应结果
     */
    private static function smtpCmd($fp, string $command, array $codes): array
    {
        fwrite($fp, $command . "\r\n");
        $res = self::smtpRead($fp);
        return ['ok' => in_array($res['code'], $codes, true), 'code' => $res['code'], 'text' => $res['text']];
    }

    /**
     * 读取完整 SMTP 响应（合并多行响应，直到第 4 个字符不是 '-'）。
     *
     * @param resource $fp 连接句柄
     * @return array{code:int,text:string} 响应码与文本
     */
    private static function smtpRead($fp): array
    {
        $text = '';
        $code = 0;
        for ($i = 0; $i < 40; $i++) {
            $line = fgets($fp, 4096);
            if ($line === false) {
                break;
            }
            $text .= $line;
            if ($code === 0 && strlen($line) >= 3) {
                $code = (int) substr($line, 0, 3);
            }
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }
        return ['code' => $code, 'text' => trim($text)];
    }

    /**
     * 读取一行文本响应（用于收信服务器 POP3 / IMAP 测试）。
     *
     * @param resource $fp 连接句柄
     * @return string 去换行后的响应
     */
    private static function sockReadLine($fp): string
    {
        $line = fgets($fp, 4096);
        return $line === false ? '' : trim($line);
    }

    /**
     * 对含非 ASCII 字符的发件人名称做 MIME Base64 编码。
     *
     * @param string $text 原始名称
     * @return string 编码后的头内容
     */
    private static function encodeHeader(string $text): string
    {
        if ($text === '') {
            return '';
        }
        if (preg_match('~[^\x20-\x7E]~', $text) === 1) {
            return '=?UTF-8?B?' . base64_encode($text) . '?=';
        }
        return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $text) . '"';
    }
}