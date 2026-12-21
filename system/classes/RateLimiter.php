<?php

declare(strict_types=1);

namespace Banqiao\System;

/**
 * 基于固定时间窗口的原子计数限流器。
 */
final class RateLimiter
{
    /**
     * @return array{allowed: bool, hits: int, retry_after: int}
     */
    public static function hit(string $action, string $identifier, int $maxHits, int $windowSeconds): array
    {
        $pdo = Database::pdo();
        $maxHits = max(1, $maxHits);
        $windowSeconds = max(10, $windowSeconds);
        $bucket = intdiv(time(), $windowSeconds) * $windowSeconds;
        $identifierHash = hash_hmac('sha256', $action . '|' . $identifier, BANQIAO_KEY);

        $statement = $pdo->prepare(
            'INSERT INTO rate_limits (action, identifier, window_start, hits) '
            . 'VALUES (:action, :identifier, :bucket, 1) ON DUPLICATE KEY UPDATE hits = hits + 1'
        );
        $statement->execute([
            'action' => substr($action, 0, 40),
            'identifier' => $identifierHash,
            'bucket' => $bucket,
        ]);
        $select = $pdo->prepare(
            'SELECT hits FROM rate_limits WHERE action = :action AND identifier = :identifier '
            . 'AND window_start = :bucket'
        );
        $select->execute([
            'action' => substr($action, 0, 40),
            'identifier' => $identifierHash,
            'bucket' => $bucket,
        ]);
        $hits = (int) $select->fetchColumn();

        // 低概率清理过期桶，避免表无限增长。
        if (random_int(1, 100) === 1) {
            $cleanup = $pdo->prepare('DELETE FROM rate_limits WHERE window_start < :before');
            $cleanup->execute(['before' => time() - 86400]);
        }

        return [
            'allowed' => $hits <= $maxHits,
            'hits' => $hits,
            'retry_after' => max(1, $bucket + $windowSeconds - time()),
        ];
    }
}
