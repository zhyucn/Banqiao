<?php

/**
 * 轻量数据库迁移：补充评论回复与文章置顶字段，更新旧版评论邮件默认模板，并将文章地址重编为顺序的 post-N。
 *
 * 运行：php scripts/migrate.php
 */

declare(strict_types=1);

use Banqiao\System\Database;
use Banqiao\System\CommentMailer;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

require dirname(__DIR__) . '/system/bootstrap.php';

$pdo = Database::pdo();

$friendLinksTable = $pdo->query("SHOW TABLES LIKE 'friend_links'")->fetch();
if ($friendLinksTable === false) {
    $pdo->exec(
        'CREATE TABLE friend_links (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            site_name VARCHAR(80) NOT NULL,
            description VARCHAR(255) NOT NULL DEFAULT \'\',
            site_url VARCHAR(500) NOT NULL,
            avatar_url VARCHAR(500) NOT NULL,
            backlink_url VARCHAR(500) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT \'pending\',
            check_result VARCHAR(20) NOT NULL DEFAULT \'unchecked\',
            check_message VARCHAR(255) NOT NULL DEFAULT \'\',
            last_checked_at DATETIME NULL,
            approved_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_friend_links_status (status),
            KEY idx_friend_links_site_url (site_url(191)),
            CONSTRAINT chk_friend_links_status CHECK (status IN (\'pending\', \'approved\', \'rejected\'))
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    echo "已创建 friend_links 友情链接表。\n";
}

$friendLinkDescription = $pdo->query("SHOW COLUMNS FROM friend_links LIKE 'description'")->fetch();
if ($friendLinkDescription === false) {
    $pdo->exec("ALTER TABLE friend_links ADD COLUMN description VARCHAR(255) NOT NULL DEFAULT '' AFTER site_name");
    echo "已添加 friend_links.description 网站简介字段。\n";
}

$friendLinkSortOrder = $pdo->query("SHOW COLUMNS FROM friend_links LIKE 'sort_order'")->fetch();
if ($friendLinkSortOrder === false) {
    $pdo->exec('ALTER TABLE friend_links ADD COLUMN sort_order INT UNSIGNED NOT NULL DEFAULT 0 AFTER status');
    $sortOrderIds = [];
    foreach (
        [
            "SELECT id FROM friend_links WHERE status = 'pending' ORDER BY created_at DESC, id DESC",
            "SELECT id FROM friend_links WHERE status = 'approved' ORDER BY approved_at DESC, id DESC",
            "SELECT id FROM friend_links WHERE status = 'rejected' ORDER BY created_at DESC, id DESC",
        ] as $sortOrderQuery
    ) {
        foreach ($pdo->query($sortOrderQuery)->fetchAll(PDO::FETCH_COLUMN) as $sortOrderId) {
            $sortOrderIds[] = (int) $sortOrderId;
        }
    }
    $sortOrderStatement = $pdo->prepare('UPDATE friend_links SET sort_order = :sort_order WHERE id = :id');
    foreach ($sortOrderIds as $sortOrderIndex => $sortOrderId) {
        $sortOrderStatement->execute(['sort_order' => $sortOrderIndex + 1, 'id' => $sortOrderId]);
    }
    echo "已添加 friend_links.sort_order 排序字段。\n";
}

$scheduleRows = $pdo->exec(
    "UPDATE settings SET value = 'three_days'
     WHERE name = 'links_recheck_schedule' AND value = 'monthly'"
);
if ((int) $scheduleRows > 0) {
    echo "已将友情链接定期检测周期更新为三天一检。\n";
}

$brandRows = $pdo->exec(
    "UPDATE settings SET value = REPLACE(value, 'X-Blog', 'Banqiao')
     WHERE name IN ('footer_left', 'footer_middle', 'footer_right') AND INSTR(value, 'X-Blog') > 0"
);
if ((int) $brandRows > 0) {
    echo "已将页脚设置中的旧品牌文字更新为 Banqiao。\n";
}
$pdo->exec("UPDATE settings SET value = 'Banqiao' WHERE name = 'site_title' AND value = 'X-Blog'");
$pdo->exec("UPDATE settings SET value = 'Banqiao 作者' WHERE name = 'author_name' AND value = 'X-Blog 作者'");

$column = $pdo->query("SHOW COLUMNS FROM comments LIKE 'parent_id'")->fetch();
if ($column === false) {
    $pdo->exec('ALTER TABLE comments ADD COLUMN parent_id INT UNSIGNED NULL AFTER user_id');
    echo "已添加 comments.parent_id 字段。\n";
}

$index = $pdo->query("SHOW INDEX FROM comments WHERE Key_name = 'idx_comments_parent'")->fetch();
if ($index === false) {
    $pdo->exec('ALTER TABLE comments ADD INDEX idx_comments_parent (parent_id)');
    echo "已添加 comments.parent_id 索引。\n";
}

$constraint = $pdo->query(
    "SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'comments'
       AND CONSTRAINT_NAME = 'fk_comments_parent' AND CONSTRAINT_TYPE = 'FOREIGN KEY'"
);
if ($constraint !== false && (int) $constraint->fetchColumn() === 0) {
    $pdo->exec(
        'ALTER TABLE comments ADD CONSTRAINT fk_comments_parent
         FOREIGN KEY (parent_id) REFERENCES comments (id) ON DELETE SET NULL'
    );
    echo "已添加 comments.parent_id 外键。\n";
}

$pinScopeColumn = $pdo->query("SHOW COLUMNS FROM posts LIKE 'pin_scope'")->fetch();
if ($pinScopeColumn === false) {
    $pdo->exec("ALTER TABLE posts ADD COLUMN pin_scope VARCHAR(20) NOT NULL DEFAULT 'none' AFTER allow_comments");
    echo "已添加 posts.pin_scope 置顶范围字段。\n";
}

$pinScopeConstraint = $pdo->query(
    "SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'posts'
       AND CONSTRAINT_NAME = 'chk_posts_pin_scope' AND CONSTRAINT_TYPE = 'CHECK'"
);
if ($pinScopeConstraint !== false && (int) $pinScopeConstraint->fetchColumn() === 0) {
    $pdo->exec(
        "ALTER TABLE posts ADD CONSTRAINT chk_posts_pin_scope
         CHECK (pin_scope IN ('none', 'category', 'global'))"
    );
    echo "已添加 posts.pin_scope 约束。\n";
}

$commentReplyColumns = [
    'notify_reply' => "ALTER TABLE comments ADD COLUMN notify_reply TINYINT(1) NOT NULL DEFAULT 0 AFTER author_email",
    'email_reply_sent_at' => "ALTER TABLE comments ADD COLUMN email_reply_sent_at DATETIME NULL AFTER notify_reply",
    'email_reply_error' => "ALTER TABLE comments ADD COLUMN email_reply_error VARCHAR(255) NOT NULL DEFAULT '' AFTER email_reply_sent_at",
];
foreach ($commentReplyColumns as $commentReplyColumn => $commentReplySql) {
    $commentReplyExists = $pdo->query("SHOW COLUMNS FROM comments LIKE '" . $commentReplyColumn . "'")->fetch();
    if ($commentReplyExists === false) {
        $pdo->exec($commentReplySql);
        echo "已添加 comments." . $commentReplyColumn . " 邮件回复字段。\n";
    }
}

$mailReplyBody = $pdo->query("SELECT value FROM settings WHERE name = 'mail_reply_body'")->fetchColumn();
$legacyMailReplyBody = is_string($mailReplyBody)
    && hash_equals(CommentMailer::LEGACY_DEFAULT_BODY_SHA256, hash('sha256', $mailReplyBody));
if ($legacyMailReplyBody) {
    $updateMailTemplate = $pdo->prepare('UPDATE settings SET value = :value WHERE name = :name');
    $updateMailTemplate->execute(['value' => CommentMailer::DEFAULT_BODY, 'name' => 'mail_reply_body']);
    $mailReplySubject = $pdo->query("SELECT value FROM settings WHERE name = 'mail_reply_subject'")->fetchColumn();
    if (is_string($mailReplySubject) && $mailReplySubject === CommentMailer::LEGACY_DEFAULT_SUBJECT) {
        $updateMailTemplate->execute(['value' => CommentMailer::DEFAULT_SUBJECT, 'name' => 'mail_reply_subject']);
    }
    echo "已将未修改的旧版评论邮件模板更新为博主回复通知模板。\n";
}

$legacyPosts = (int) $pdo->query("SELECT COUNT(*) FROM posts WHERE slug NOT REGEXP '^post-[0-9]+$'")->fetchColumn();
if ($legacyPosts > 0) {
    $postIds = $pdo->query('SELECT id FROM posts ORDER BY id ASC')->fetchAll(PDO::FETCH_COLUMN);
    $pdo->beginTransaction();
    try {
        $updateSlug = $pdo->prepare('UPDATE posts SET slug = :slug WHERE id = :id');
        $temporaryPrefix = 'migrating-' . bin2hex(random_bytes(4)) . '-';
        foreach ($postIds as $postId) {
            $updateSlug->execute(['slug' => $temporaryPrefix . $postId, 'id' => $postId]);
        }
        foreach ($postIds as $index => $postId) {
            $updateSlug->execute(['slug' => 'post-' . ($index + 1), 'id' => $postId]);
        }
        $pdo->commit();
        echo '已将文章地址按顺序重编为 post-1 至 post-' . count($postIds) . "。\n";
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

echo "数据库迁移完成。\n";
