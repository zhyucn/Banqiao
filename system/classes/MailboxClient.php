<?php

declare(strict_types=1);

namespace Banqiao\System;

use RuntimeException;
use Throwable;

/**
 * POP3 / IMAP 收信服务器连接测试（纯 PHP Socket，无 imap 扩展依赖）。
 */
final class MailboxClient
{
    /**
     * @param array<string, mixed> $config
     * @return array{ok: bool, error: string}
     */
    public static function test(string $protocol, array $config): array
    {
        try {
            if ($protocol === 'pop3') {
                self::testPop3($config);
            } elseif ($protocol === 'imap') {
                self::testImap($config);
            } else {
                throw new RuntimeException('不支持的收信协议。');
            }

            return ['ok' => true, 'error' => ''];
        } catch (Throwable $exception) {
            $message = trim((string) preg_replace('/[\r\n]+/', ' ', $exception->getMessage()));
            if (mb_strlen($message) > 240) {
                $message = mb_substr($message, 0, 240) . '…';
            }

            return ['ok' => false, 'error' => $message !== '' ? $message : '收信连接失败。'];
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function testPop3(array $config): void
    {
        $socket = self::connect($config);
        try {
            self::pop3Expect($socket, '+OK', 'POP3 连接');
            if (($config['encryption'] ?? 'ssl') === 'tls') {
                self::pop3Command($socket, 'STLS', '+OK', 'POP3 STARTTLS');
                self::enableTls($socket);
            }
            $username = self::oneLine((string) ($config['username'] ?? ''));
            if ($username !== '') {
                self::pop3Command($socket, 'USER ' . $username, '+OK', 'POP3 USER');
                self::pop3Command($socket, 'PASS ' . self::oneLine((string) ($config['password'] ?? '')), '+OK', 'POP3 PASS');
            }
            self::pop3Command($socket, 'STAT', '+OK', 'POP3 STAT');
            self::pop3Command($socket, 'QUIT', '+OK', 'POP3 QUIT');
        } finally {
            if (is_resource($socket)) {
                fclose($socket);
            }
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function testImap(array $config): void
    {
        $socket = self::connect($config);
        try {
            $greeting = self::readLine($socket, 'IMAP 连接');
            if (!str_starts_with($greeting, '* OK') && !str_starts_with($greeting, '* PREAUTH')) {
                throw new RuntimeException('IMAP 问候响应异常：' . mb_substr($greeting, 0, 160));
            }
            $tag = 1;
            if (($config['encryption'] ?? 'ssl') === 'tls') {
                self::imapCommand($socket, 'a' . $tag++, 'STARTTLS', 'IMAP STARTTLS');
                self::enableTls($socket);
            }
            $username = (string) ($config['username'] ?? '');
            if ($username !== '') {
                self::imapCommand(
                    $socket,
                    'a' . $tag++,
                    'LOGIN ' . self::imapQuoted($username) . ' ' . self::imapQuoted((string) ($config['password'] ?? '')),
                    'IMAP LOGIN'
                );
            }
            self::imapCommand($socket, 'a' . $tag++, 'SELECT "INBOX"', 'IMAP SELECT INBOX');
            try {
                self::imapCommand($socket, 'a' . $tag, 'LOGOUT', 'IMAP LOGOUT');
            } catch (Throwable) {
                // 某些服务器完成 LOGOUT 后立即断开，连接测试仍视为成功。
            }
        } finally {
            if (is_resource($socket)) {
                fclose($socket);
            }
        }
    }

    /**
     * @param array<string, mixed> $config
     * @return resource
     */
    private static function connect(array $config)
    {
        $host = trim((string) ($config['host'] ?? ''));
        $port = (int) ($config['port'] ?? 0);
        $encryption = (string) ($config['encryption'] ?? 'ssl');
        $timeout = (float) ($config['timeout'] ?? 12);
        if ($host === '' || $port < 1 || $port > 65535) {
            throw new RuntimeException('收信服务器地址或端口不完整。');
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
            throw new RuntimeException('无法连接收信服务器：' . ($errstr !== '' ? $errstr : '连接失败'));
        }
        stream_set_timeout($socket, max(1, (int) ceil($timeout)));

        return $socket;
    }

    private static function enableTls($socket): void
    {
        $enabled = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
        if ($enabled !== true) {
            throw new RuntimeException('STARTTLS 握手失败。');
        }
    }

    private static function pop3Command($socket, string $command, string $expectedPrefix, string $label): void
    {
        self::writeAll($socket, $command . "\r\n");
        self::pop3Expect($socket, $expectedPrefix, $label);
    }

    private static function pop3Expect($socket, string $expectedPrefix, string $label): string
    {
        $line = self::readLine($socket, $label);
        if (!str_starts_with($line, $expectedPrefix)) {
            throw new RuntimeException($label . ' 响应异常：' . mb_substr($line, 0, 160));
        }

        return $line;
    }

    private static function imapCommand($socket, string $tag, string $command, string $label): void
    {
        self::writeAll($socket, $tag . ' ' . $command . "\r\n");
        while (true) {
            $line = self::readLine($socket, $label);
            if (str_starts_with($line, $tag . ' ')) {
                if (!str_starts_with($line, $tag . ' OK')) {
                    throw new RuntimeException($label . ' 响应异常：' . mb_substr($line, 0, 160));
                }

                return;
            }
        }
    }

    private static function readLine($socket, string $label): string
    {
        $line = fgets($socket, 8192);
        if ($line === false) {
            $meta = stream_get_meta_data($socket);
            throw new RuntimeException($label . ($meta['timed_out'] ? ' 响应超时。' : ' 连接已中断。'));
        }

        return rtrim($line, "\r\n");
    }

    private static function writeAll($socket, string $data): void
    {
        $length = strlen($data);
        $offset = 0;
        while ($offset < $length) {
            $written = @fwrite($socket, substr($data, $offset, 8192));
            if ($written === false || $written === 0) {
                throw new RuntimeException('收信服务器写入失败。');
            }
            $offset += $written;
        }
    }

    private static function oneLine(string $value): string
    {
        return str_replace(["\r", "\n"], '', $value);
    }

    private static function imapQuoted(string $value): string
    {
        return '"' . str_replace(['\\', '"', "\r", "\n"], ['\\\\', '\\"', '', ''], $value) . '"';
    }
}
