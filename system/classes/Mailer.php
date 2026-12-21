<?php

declare(strict_types=1);

namespace Banqiao\System;

use RuntimeException;
use Throwable;

/**
 * 轻量 SMTP 发信客户端，支持 SSL、STARTTLS 与 AUTH PLAIN/LOGIN。
 */
final class Mailer
{
    /**
     * @param array<string, mixed> $config
     * @return array{ok: bool, error: string}
     */
    public static function send(array $config, string $toEmail, string $subject, string $htmlBody): array
    {
        $socket = null;
        try {
            $toEmail = self::cleanAddress($toEmail);
            if (filter_var($toEmail, FILTER_VALIDATE_EMAIL) === false) {
                throw new RuntimeException('收件人邮箱格式不正确。');
            }
            $fromEmail = self::cleanAddress((string) ($config['from_email'] ?? ''));
            if (filter_var($fromEmail, FILTER_VALIDATE_EMAIL) === false) {
                throw new RuntimeException('发件人邮箱格式不正确。');
            }
            $config['from_email'] = $fromEmail;
            [$socket] = self::open($config);
            self::command($socket, 'MAIL FROM:<' . $fromEmail . '>', [250], 'MAIL FROM');
            self::command($socket, 'RCPT TO:<' . $toEmail . '>', [250, 251], 'RCPT TO');
            self::command($socket, 'DATA', [354], 'DATA');
            self::writeAll($socket, self::dotStuff(self::buildMessage($config, $toEmail, $subject, $htmlBody)) . "\r\n.\r\n");
            self::expect($socket, [250], '邮件内容');
            self::quit($socket);
            fclose($socket);
            $socket = null;

            return ['ok' => true, 'error' => ''];
        } catch (Throwable $exception) {
            if (is_resource($socket)) {
                fclose($socket);
            }

            return ['ok' => false, 'error' => self::friendlyError($exception->getMessage())];
        }
    }

    /**
     * @param array<string, mixed> $config
     * @return array{ok: bool, error: string}
     */
    public static function testConnection(array $config): array
    {
        $socket = null;
        try {
            [$socket] = self::open($config);
            self::command($socket, 'NOOP', [250], 'NOOP');
            self::quit($socket);
            fclose($socket);
            $socket = null;

            return ['ok' => true, 'error' => ''];
        } catch (Throwable $exception) {
            if (is_resource($socket)) {
                fclose($socket);
            }

            return ['ok' => false, 'error' => self::friendlyError($exception->getMessage())];
        }
    }

    /**
     * @param array<string, mixed> $config
     * @return array{0: resource, 1: list<string>}
     */
    private static function open(array $config): array
    {
        $host = trim((string) ($config['host'] ?? ''));
        $port = (int) ($config['port'] ?? 0);
        $encryption = (string) ($config['encryption'] ?? 'ssl');
        $timeout = (float) ($config['timeout'] ?? 12);
        if ($host === '' || $port < 1 || $port > 65535) {
            throw new RuntimeException('SMTP 服务器地址或端口不完整。');
        }
        if (!in_array($encryption, ['ssl', 'tls', 'none'], true)) {
            $encryption = 'ssl';
        }
        if ($timeout <= 0) {
            $timeout = 12;
        }

        $remote = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $context = stream_context_create([
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
                'SNI_enabled' => true,
                'peer_name' => $host,
            ],
        ]);
        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client(
            $remote,
            $errno,
            $errstr,
            $timeout,
            STREAM_CLIENT_CONNECT,
            $context
        );
        if (!is_resource($socket)) {
            throw new RuntimeException('无法连接 SMTP 服务器：' . ($errstr !== '' ? $errstr : '连接失败'));
        }
        stream_set_timeout($socket, max(1, (int) ceil($timeout)));

        try {
            self::expect($socket, [220], 'SMTP 连接');
            $capabilities = self::ehlo($socket);
            if ($encryption === 'tls') {
                self::command($socket, 'STARTTLS', [220], 'STARTTLS');
                $enabled = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
                if ($enabled !== true) {
                    throw new RuntimeException('SMTP STARTTLS 握手失败。');
                }
                $capabilities = self::ehlo($socket);
            }
            self::authenticate(
                $socket,
                $capabilities,
                trim((string) ($config['username'] ?? '')),
                (string) ($config['password'] ?? '')
            );

            return [$socket, $capabilities];
        } catch (Throwable $exception) {
            fclose($socket);
            throw $exception;
        }
    }

    /**
     * @return list<string>
     */
    private static function ehlo($socket): array
    {
        self::writeAll($socket, "EHLO localhost\r\n");
        [$code, $lines] = self::readResponse($socket);
        if ($code !== 250) {
            throw new RuntimeException('SMTP EHLO 响应异常（' . $code . '）：' . self::shortResponse($lines));
        }

        return $lines;
    }

    /**
     * @param list<string> $capabilities
     */
    private static function authenticate($socket, array $capabilities, string $username, string $password): void
    {
        if ($username === '') {
            return;
        }
        $mechanisms = [];
        foreach ($capabilities as $line) {
            if (preg_match('/^250[ -]AUTH[ =](.+)$/i', $line, $matches) === 1) {
                foreach (preg_split('/\s+/', trim($matches[1])) ?: [] as $mechanism) {
                    $mechanisms[] = strtoupper($mechanism);
                }
            }
        }
        if (in_array('PLAIN', $mechanisms, true)) {
            self::writeAll($socket, "AUTH PLAIN " . base64_encode("\0" . $username . "\0" . $password) . "\r\n");
            self::expect($socket, [235], 'AUTH PLAIN');

            return;
        }
        if (!in_array('LOGIN', $mechanisms, true) && $mechanisms !== []) {
            throw new RuntimeException('SMTP 服务器不支持 AUTH PLAIN 或 AUTH LOGIN。');
        }
        self::command($socket, 'AUTH LOGIN', [334], 'AUTH LOGIN');
        self::writeAll($socket, base64_encode($username) . "\r\n");
        self::expect($socket, [334], 'AUTH LOGIN 用户名');
        self::writeAll($socket, base64_encode($password) . "\r\n");
        self::expect($socket, [235], 'AUTH LOGIN 密码');
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function buildMessage(array $config, string $toEmail, string $subject, string $htmlBody): string
    {
        $fromEmail = (string) $config['from_email'];
        $fromName = trim((string) preg_replace('/[\r\n]+/', ' ', (string) ($config['from_name'] ?? '')));
        $subject = trim((string) preg_replace('/[\r\n]+/', ' ', $subject));
        $domain = (string) (substr(strrchr($fromEmail, '@') ?: '', 1) ?: 'localhost');
        $headers = [
            'Date: ' . date(DATE_RFC2822),
            'From: ' . ($fromName !== '' ? self::encodeHeader($fromName) . ' ' : '') . '<' . $fromEmail . '>',
            'To: <' . $toEmail . '>',
            'Reply-To: <' . $fromEmail . '>',
            'Subject: ' . self::encodeHeader($subject),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            'Auto-Submitted: auto-replied',
            'X-Auto-Response-Suppress: All',
            'X-Mailer: Banqiao',
        ];

        return implode("\r\n", $headers) . "\r\n\r\n" . rtrim(chunk_split(base64_encode($htmlBody), 76, "\r\n")) . "\r\n";
    }

    private static function encodeHeader(string $value): string
    {
        return mb_encode_mimeheader($value, 'UTF-8', 'B', "\r\n");
    }

    private static function cleanAddress(string $address): string
    {
        return trim((string) preg_replace('/[\r\n]+/', '', $address));
    }

    private static function dotStuff(string $message): string
    {
        $message = str_replace(["\r\n", "\r"], "\n", $message);
        $message = str_replace("\n", "\r\n", $message);

        return (string) preg_replace('/^\./m', '..', $message);
    }

    /**
     * @param list<int> $expectedCodes
     * @return array{0: int, 1: list<string>}
     */
    private static function command($socket, string $command, array $expectedCodes, string $label): array
    {
        self::writeAll($socket, $command . "\r\n");
        [$code, $lines] = self::expect($socket, $expectedCodes, $label);

        return [$code, $lines];
    }

    /**
     * @param list<int> $expectedCodes
     * @return array{0: int, 1: list<string>}
     */
    private static function expect($socket, array $expectedCodes, string $label): array
    {
        [$code, $lines] = self::readResponse($socket);
        if (!in_array($code, $expectedCodes, true)) {
            throw new RuntimeException($label . ' 响应异常（' . $code . '）：' . self::shortResponse($lines));
        }

        return [$code, $lines];
    }

    /**
     * @return array{0: int, 1: list<string>}
     */
    private static function readResponse($socket): array
    {
        $line = fgets($socket, 4096);
        if ($line === false) {
            $meta = stream_get_meta_data($socket);
            throw new RuntimeException($meta['timed_out'] ? 'SMTP 响应超时。' : 'SMTP 连接已中断。');
        }
        $lines = [rtrim($line, "\r\n")];
        $code = (int) substr($line, 0, 3);
        while (isset($line[3]) && $line[3] === '-') {
            $line = fgets($socket, 4096);
            if ($line === false) {
                throw new RuntimeException('SMTP 多行响应不完整。');
            }
            $lines[] = rtrim($line, "\r\n");
        }

        return [$code, $lines];
    }

    private static function writeAll($socket, string $data): void
    {
        $length = strlen($data);
        $offset = 0;
        while ($offset < $length) {
            $written = @fwrite($socket, substr($data, $offset, 8192));
            if ($written === false || $written === 0) {
                throw new RuntimeException('SMTP 写入失败。');
            }
            $offset += $written;
        }
    }

    private static function quit($socket): void
    {
        try {
            self::writeAll($socket, "QUIT\r\n");
            self::readResponse($socket);
        } catch (Throwable) {
            // 发信已经完成，退出握手失败不覆盖发送结果。
        }
    }

    /**
     * @param list<string> $lines
     */
    private static function shortResponse(array $lines): string
    {
        return mb_substr(trim(implode(' ', $lines)), 0, 200);
    }

    private static function friendlyError(string $message): string
    {
        $message = trim((string) preg_replace('/[\r\n]+/', ' ', $message));
        if (mb_strlen($message) > 240) {
            $message = mb_substr($message, 0, 240) . '…';
        }

        return $message !== '' ? $message : '邮件发送失败。';
    }
}
