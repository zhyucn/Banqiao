<?php

/**
 * Banqiao 安装程序。
 *
 * 仅允许在未安装状态下使用；成功后写入 system/config.php 与 install/.installed。
 */

declare(strict_types=1);

use Banqiao\System\Auth;
use Banqiao\System\Csrf;
use Banqiao\System\Database;

if (!defined('BANQIAO_INSTALLER')) {
    define('BANQIAO_INSTALLER', true);
}

require_once dirname(__DIR__) . '/system/bootstrap.php';

$lockFile = __DIR__ . '/.installed';

/**
 * 安装日志：不记录密码与连接字符串。
 */
function banqiao_install_log(string $message): void
{
    $directory = BANQIAO_STORAGE . '/logs';
    if (is_dir($directory) && is_writable($directory)) {
        @file_put_contents(
            $directory . '/install.log',
            '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL,
            FILE_APPEND | LOCK_EX
        );
    }
}

/**
 * @return list<array{label: string, ok: bool, detail: string}>
 */
function banqiao_install_checks(): array
{
    $checks = [
        [
            'label' => 'PHP 版本',
            'ok' => version_compare(PHP_VERSION, '8.1.0', '>='),
            'detail' => '需要 8.1 或更高，当前 ' . PHP_VERSION,
        ],
    ];
    $requiredExtensions = [
        'pdo_mysql' => '连接 MySQL',
        'mbstring' => '处理中文与多字节文本',
        'openssl' => '生成安全随机数与签名',
        'fileinfo' => '识别上传文件的真实类型',
        'dom' => '清洗富文本',
        'gd' => '重编码上传图片',
        'session' => '维护登录与 CSRF 会话',
    ];
    foreach ($requiredExtensions as $extension => $purpose) {
        $checks[] = [
            'label' => '扩展 ' . $extension,
            'ok' => extension_loaded($extension),
            'detail' => $purpose,
        ];
    }
    $writablePaths = [
        'system' => BANQIAO_SYSTEM,
        'storage/logs' => BANQIAO_STORAGE . '/logs',
        'content/uploads' => BANQIAO_ROOT . '/content/uploads',
        'install' => __DIR__,
    ];
    foreach ($writablePaths as $label => $path) {
        $checks[] = [
            'label' => $label . ' 可写',
            'ok' => is_dir($path) && is_writable($path),
            'detail' => $label === 'system' ? '写入 config.php' : ($label === 'install' ? '写入安装锁' : '保存运行时文件'),
        ];
    }

    return $checks;
}

function banqiao_install_head(string $title): void
{
    ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title) ?> · Banqiao 安装程序</title>
    <link rel="icon" type="image/svg+xml" href="<?= e(url('/system/assets/images/favicon.svg')) ?>">
    <link rel="stylesheet" href="<?= e(url('/install/style.css')) ?>">
</head>
<body class="installer">
<a class="skip-link" href="#install-main">跳到主要内容</a>
<div class="install-backdrop" aria-hidden="true"><span></span><span></span><span></span></div>
<div class="install-layout">
    <aside class="install-hero">
        <a class="install-brand" href="<?= e(url('/')) ?>">
            <span class="install-brand-mark">B</span>
            <span>Banqiao <small>v<?= e(BANQIAO_VERSION) ?></small></span>
        </a>
        <p class="eyebrow">Installation · 约 2 分钟</p>
        <h1>给文字一个<br><em>安静的角落。</em></h1>
        <p class="lead">Banqiao 是一个简洁、克制的 PHP + MySQL 博客程序。安装完成后即可开始写作、管理分类与标签，并与读者在评论里相遇。</p>
        <ul class="install-points">
            <li><span>01</span>原创磨砂玻璃主题与响应式宽屏布局</li>
            <li><span>02</span>TinyEditor 富文本编辑器与本地图片上传</li>
            <li><span>03</span>文章、分类、标签、评论审核、RSS 与日历</li>
            <li><span>04</span>CSRF、预处理语句、会话保护与输出清洗</li>
        </ul>
        <p class="hero-note">安装成功后，本入口会自动锁定。配置只写入当前服务器。</p>
    </aside>
    <main id="install-main" class="install-card">
    <?php
}

function banqiao_install_foot(): void
{
    ?>
    </main>
</div>
</body>
</html>
    <?php
}

/**
 * @param array<string, mixed> $data
 */
function banqiao_seed_sample(PDO $pdo, int $adminId): void
{
    /** @var array<string, mixed> $sample */
    $sample = require __DIR__ . '/sample-data.php';
    $now = date('Y-m-d H:i:s');

    $categoryIds = [];
    $insertCategory = $pdo->prepare(
        'INSERT INTO categories (name, slug, description, sort_order, created_at) '
        . 'VALUES (:name, :slug, :description, :sort_order, :created_at)'
    );
    foreach ($sample['categories'] as $category) {
        $insertCategory->execute([
            'name' => $category['name'],
            'slug' => $category['slug'],
            'description' => $category['description'],
            'sort_order' => $category['sort_order'],
            'created_at' => $now,
        ]);
        $categoryIds[$category['slug']] = (int) $pdo->lastInsertId();
    }

    $tagIds = [];
    $insertTag = $pdo->prepare('INSERT INTO tags (name, slug, created_at) VALUES (:name, :slug, :created_at)');
    foreach ($sample['tags'] as $tag) {
        $insertTag->execute(['name' => $tag['name'], 'slug' => $tag['slug'], 'created_at' => $now]);
        $tagIds[$tag['name']] = (int) $pdo->lastInsertId();
    }

    $postIds = [];
    $insertPost = $pdo->prepare(
        'INSERT INTO posts (user_id, category_id, title, slug, excerpt, content, status, allow_comments, views, '
        . 'created_at, updated_at, published_at) VALUES (:user_id, :category_id, :title, :slug, :excerpt, :content, '
        . '\'published\', 1, :views, :created_at, :updated_at, :published_at)'
    );
    $insertPostTag = $pdo->prepare('INSERT INTO post_tags (post_id, tag_id) VALUES (:post_id, :tag_id)');
    foreach ($sample['posts'] as $index => $post) {
        $timestamp = strtotime('-' . (int) $post['days_ago'] . ' days');
        $datetime = date('Y-m-d H:i:s', $timestamp !== false ? $timestamp : time());
        $insertPost->execute([
            'user_id' => $adminId,
            'category_id' => $categoryIds[$post['category']] ?? null,
            'title' => $post['title'],
            'slug' => $post['slug'],
            'excerpt' => $post['excerpt'],
            'content' => $post['content'],
            'views' => [128, 96, 74, 61][$index] ?? 20,
            'created_at' => $datetime,
            'updated_at' => $datetime,
            'published_at' => $datetime,
        ]);
        $postId = (int) $pdo->lastInsertId();
        $postIds[$post['slug']] = $postId;
        foreach ($post['tags'] as $tagName) {
            if (isset($tagIds[$tagName])) {
                $insertPostTag->execute(['post_id' => $postId, 'tag_id' => $tagIds[$tagName]]);
            }
        }
    }

    $insertComment = $pdo->prepare(
        'INSERT INTO comments (post_id, user_id, author_name, author_email, author_url, content, status, ip_hash, '
        . 'user_agent, created_at) VALUES (:post_id, NULL, :author_name, :author_email, :author_url, :content, '
        . ':status, :ip_hash, :user_agent, :created_at)'
    );
    foreach ($sample['comments'] as $comment) {
        $postId = $postIds[$comment['post']] ?? null;
        if ($postId === null) {
            continue;
        }
        $timestamp = strtotime('-' . (int) $comment['days_ago'] . ' days');
        $insertComment->execute([
            'post_id' => $postId,
            'author_name' => $comment['author_name'],
            'author_email' => $comment['author_email'],
            'author_url' => $comment['author_url'],
            'content' => $comment['content'],
            'status' => $comment['status'],
            'ip_hash' => hash('sha256', 'sample-comment|' . $comment['author_email']),
            'user_agent' => 'Banqiao sample data',
            'created_at' => date('Y-m-d H:i:s', $timestamp !== false ? $timestamp : time()),
        ]);
    }
}

$checks = banqiao_install_checks();
$requirementsOk = !in_array(false, array_column($checks, 'ok'), true);

if (is_file(BANQIAO_CONFIG) || is_file($lockFile)) {
    http_response_code(403);
    banqiao_install_head('安装入口已锁定');
    ?>
    <div class="install-state">
        <span class="state-icon"><?= icon('lock') ?></span>
        <p class="eyebrow">Installed</p>
        <h2>Banqiao 已经安装好了</h2>
        <p>安装入口现已锁定，不能再次运行。如果这是一次意外访问，直接前往站点即可。</p>
        <div class="state-actions">
            <a class="btn btn-primary" href="<?= e(url('/')) ?>">访问博客</a>
            <a class="btn btn-ghost" href="<?= e(url('/admin')) ?>">进入后台</a>
        </div>
        <p class="fine-print">如需重新安装，请先备份数据，再由服务器管理员删除 <code>system/config.php</code> 与 <code>install/.installed</code>，并清空原数据库。</p>
    </div>
    <?php
    banqiao_install_foot();
    exit;
}

$form = [
    'db_host' => '127.0.0.1',
        'db_port' => '3306',
    'db_name' => 'banqiao',
    'db_user' => 'banqiao',
    'db_pass' => '',
    'admin_username' => 'admin',
    'admin_email' => '',
    'author_name' => '',
    'site_title' => 'Banqiao',
    'site_tagline' => '把日常写成值得回望的篇章。',
    'sample' => '1',
];
$errors = [];
$success = false;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    foreach (['db_host', 'db_port', 'db_name', 'db_user', 'admin_username', 'admin_email', 'author_name', 'site_title', 'site_tagline'] as $key) {
        $form[$key] = post_str($key);
    }
    $form['sample'] = post_str('sample', '0') === '1' ? '1' : '0';
    $dbPass = post_raw('db_pass');
    $adminPassword = post_raw('admin_password');
    $adminPasswordConfirmation = post_raw('admin_password_confirmation');
    $form['db_pass'] = '';

    if (!Csrf::verify(post_str('_csrf'))) {
        $errors[] = '安全令牌无效或已过期，请刷新页面后重试。';
    }
    if (!$requirementsOk) {
        $errors[] = '当前环境未满足安装要求，请先解决上方标出的问题。';
    }

    $dbPort = filter_var($form['db_port'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
    if ($form['db_host'] === '' || strlen($form['db_host']) > 190) {
        $errors[] = '数据库主机不能为空，且不能超过 190 个字符。';
    }
    if ($dbPort === false) {
        $errors[] = '数据库端口需为 1–65535 之间的整数。';
    }
    if (preg_match('/^[A-Za-z0-9_]{1,64}$/', $form['db_name']) !== 1) {
        $errors[] = '数据库名只能包含字母、数字和下划线，长度 1–64。';
    }
    if ($form['db_user'] === '' || strlen($form['db_user']) > 80 || preg_match('/[\x00-\x1F\x7F]/', $form['db_user']) === 1) {
        $errors[] = '数据库用户名不能为空，且不能包含控制字符。';
    }
    if (strlen($dbPass) > 255) {
        $errors[] = '数据库密码过长。';
    }
    if (preg_match('/^[A-Za-z0-9_.-]{3,30}$/', $form['admin_username']) !== 1) {
        $errors[] = '管理员用户名需为 3–30 位字母、数字、下划线、点或连字符。';
    }
    if ($form['admin_email'] !== '' && (filter_var($form['admin_email'], FILTER_VALIDATE_EMAIL) === false || strlen($form['admin_email']) > 190)) {
        $errors[] = '管理员邮箱格式不正确；不填写时可以留空。';
    }
    if (mb_strlen($form['author_name']) < 1 || mb_strlen($form['author_name']) > 40) {
        $errors[] = '作者名称长度需为 1–40 个字符。';
    }
    if (mb_strlen($form['site_title']) < 1 || mb_strlen($form['site_title']) > 60) {
        $errors[] = '站点名称长度需为 1–60 个字符。';
    }
    if (mb_strlen($form['site_tagline']) > 120) {
        $errors[] = '站点副标题不能超过 120 个字符。';
    }
    if (strlen($adminPassword) < 10 || strlen($adminPassword) > 200) {
        $errors[] = '管理员密码长度需为 10–200 个字符。';
    } elseif (preg_match('/[A-Za-z]/', $adminPassword) !== 1 || preg_match('/[0-9]/', $adminPassword) !== 1) {
        $errors[] = '管理员密码需同时包含字母和数字。';
    }
    if (!hash_equals($adminPassword, $adminPasswordConfirmation)) {
        $errors[] = '两次输入的管理员密码不一致。';
    }

    $pdo = null;
    if ($errors === []) {
        $dbHost = $form['db_host'];
        $dbName = $form['db_name'];
        $dbUser = $form['db_user'];
        try {
            $server = new PDO(
                sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $dbHost, (int) $dbPort),
                $dbUser,
                $dbPass,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
            $lookup = $server->prepare(
                'SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = :name LIMIT 1'
            );
            $lookup->execute(['name' => $dbName]);
            if ($lookup->fetchColumn() === false) {
                $server->exec(
                    'CREATE DATABASE `' . $dbName . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
                );
            }
            $pdo = Database::make([
                'host' => $dbHost,
                'port' => (int) $dbPort,
                'name' => $dbName,
                'user' => $dbUser,
                'pass' => $dbPass,
                'charset' => 'utf8mb4',
            ], 'Asia/Shanghai');
        } catch (PDOException $exception) {
            banqiao_install_log('数据库连接失败：' . $exception->getMessage());
            $errors[] = '数据库连接或创建失败，请检查主机、端口、数据库账号、密码与权限。';
        }
    }

    if ($errors === [] && $pdo instanceof PDO) {
        try {
            $existing = $pdo->query(
                "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN "
                . "('users','categories','tags','posts','post_tags','comments','settings','friend_links','rate_limits','login_attempts')"
            )->fetchColumn();
            if ((int) $existing > 0) {
                $errors[] = '该数据库中已经存在 Banqiao 数据表。请换一个空数据库，或先备份并移除旧表。';
            }
        } catch (PDOException $exception) {
            banqiao_install_log('数据表检查失败：' . $exception->getMessage());
            $errors[] = '无法检查数据库状态，请确认数据库账号拥有查询与建表权限。';
        }
    }

    if ($errors === [] && $pdo instanceof PDO) {
        try {
            $sql = (string) file_get_contents(__DIR__ . '/schema.sql');
            $sql = (string) preg_replace('/^\s*--.*$/m', '', $sql);
            $statements = array_filter(array_map('trim', explode(';', $sql)), static fn (string $s): bool => $s !== '');
            foreach ($statements as $statement) {
                $pdo->exec($statement);
            }

            $pdo->beginTransaction();
            $now = date('Y-m-d H:i:s');
            $insertUser = $pdo->prepare(
                'INSERT INTO users (username, display_name, email, password_hash, role, created_at, updated_at) '
                . 'VALUES (:username, :display_name, :email, :password_hash, :role, :created_at, :updated_at)'
            );
            $insertUser->execute([
                'username' => $form['admin_username'],
                'display_name' => $form['author_name'],
                'email' => strtolower($form['admin_email']),
                'password_hash' => Auth::hashPassword($adminPassword),
                'role' => 'admin',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $adminId = (int) $pdo->lastInsertId();

            $settings = [
                'site_title' => $form['site_title'],
                'site_tagline' => $form['site_tagline'],
                'site_description' => $form['site_tagline'],
                'author_name' => $form['author_name'],
                'author_bio' => '写代码，也写生活。在这里记录正在发生的事，以及那些值得慢慢想清楚的问题。',
                'show_author_bio' => '1',
                'avatar_shape' => 'circle',
                'footer_left' => '由 Banqiao {version} 驱动',
                'footer_middle' => '用心记录每一段日常',
                'footer_right' => '© {year} 保留所有权利',
                'posts_per_page' => '6',
                'comment_moderation' => '1',
            ];
            $insertSetting = $pdo->prepare('INSERT INTO settings (name, value) VALUES (:name, :value)');
            foreach ($settings as $name => $value) {
                $insertSetting->execute(['name' => $name, 'value' => $value]);
            }
            if ($form['sample'] === '1') {
                banqiao_seed_sample($pdo, $adminId);
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            banqiao_install_log('数据表初始化失败：' . $exception->getMessage());
            $errors[] = '创建数据表或写入初始数据失败，请确认数据库为空且账号拥有 CREATE、ALTER、INDEX、INSERT 权限。';
        }
    }

    if ($errors === [] && $pdo instanceof PDO) {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $hostHeader = (string) ($_SERVER['HTTP_HOST'] ?? '127.0.0.1');
        if (preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $hostHeader) !== 1) {
            $hostHeader = '127.0.0.1';
        }
        $config = [
            'app' => [
                'version' => BANQIAO_VERSION,
                'debug' => false,
                'key' => bin2hex(random_bytes(32)),
                'timezone' => 'Asia/Shanghai',
                'installed_at' => date('Y-m-d H:i:s'),
            ],
            'db' => [
                'host' => $form['db_host'],
                'port' => (int) $dbPort,
                'name' => $form['db_name'],
                'user' => $form['db_user'],
                'pass' => $dbPass,
                'charset' => 'utf8mb4',
            ],
            'site' => [
                'url' => $scheme . '://' . $hostHeader . BANQIAO_BASE,
            ],
        ];
        $contents = "<?php\n\n// 此文件由安装程序生成，包含敏感信息，请勿提交到版本库。\n\n"
            . "declare(strict_types=1);\n\nreturn " . var_export($config, true) . ";\n";
        $temporary = tempnam(BANQIAO_SYSTEM, 'xbcfg_');
        $written = $temporary !== false && file_put_contents($temporary, $contents, LOCK_EX) !== false;
        if ($written && @rename($temporary, BANQIAO_CONFIG)) {
            @chmod(BANQIAO_CONFIG, 0640);
            @file_put_contents(
                $lockFile,
                json_encode(['installed_at' => date(DATE_ATOM), 'version' => BANQIAO_VERSION], JSON_UNESCAPED_SLASHES),
                LOCK_EX
            );
            $success = true;
            $_SESSION = [];
            session_regenerate_id(true);
        } else {
            if (is_string($temporary) && is_file($temporary)) {
                @unlink($temporary);
            }
            banqiao_install_log('配置文件写入失败：' . BANQIAO_CONFIG);
            $errors[] = '数据库已初始化，但 system/config.php 写入失败。请检查 system 目录写权限后重试；若提示数据表已存在，请先清理本次创建的数据库。';
        }
    }
}

banqiao_install_head($success ? '安装完成' : '安装 Banqiao');

if ($success) {
    ?>
    <div class="install-state">
        <span class="state-icon state-icon-success"><?= icon('check') ?></span>
        <p class="eyebrow">All set</p>
        <h2>安装完成，开始写吧。</h2>
        <p>管理员账号 <strong><?= e($form['admin_username']) ?></strong> 已创建，安装入口已经自动锁定。</p>
        <div class="state-actions">
            <a class="btn btn-primary" href="<?= e(url('/')) ?>">访问博客</a>
            <a class="btn btn-ghost" href="<?= e(url('/login')) ?>">登录后台</a>
        </div>
        <p class="fine-print">建议首次登录后立即在“个人资料”中确认邮箱并更换一个仅自己知道的强密码。</p>
    </div>
    <?php
    banqiao_install_foot();
    exit;
}

$failedChecks = array_filter($checks, static fn (array $check): bool => !$check['ok']);
?>
    <header class="card-head">
        <p class="eyebrow">Setup</p>
        <h2>安装 Banqiao</h2>
        <p>填写数据库与管理员信息。带 <span class="required" aria-hidden="true">*</span> 的项目为必填。</p>
    </header>

    <details class="checks" <?= $failedChecks !== [] ? 'open' : '' ?>>
        <summary>
            <span class="summary-title">环境检查</span>
            <span class="summary-status <?= $requirementsOk ? 'is-ok' : 'is-bad' ?>">
                <?= $requirementsOk ? '全部通过' : count($failedChecks) . ' 项需要处理' ?>
            </span>
        </summary>
        <ul class="check-list">
            <?php foreach ($checks as $check) : ?>
                <li class="<?= $check['ok'] ? 'is-ok' : 'is-bad' ?>">
                    <span class="check-dot" aria-hidden="true"><?= $check['ok'] ? '✓' : '!' ?></span>
                    <span><strong><?= e($check['label']) ?></strong><small><?= e($check['detail']) ?></small></span>
                </li>
            <?php endforeach; ?>
        </ul>
    </details>

    <?php if ($errors !== []) : ?>
        <div class="alert alert-error" role="alert">
            <strong>安装未能完成</strong>
            <ul>
                <?php foreach ($errors as $error) : ?>
                    <li><?= e($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form class="install-form" method="post" action="<?= e(url('/install/')) ?>" novalidate>
        <?= csrf_field() ?>

        <fieldset>
            <legend><span>01</span> 数据库连接</legend>
            <div class="field-grid two">
                <div class="field field-wide">
                    <label for="db_host">数据库主机 <span class="required" aria-hidden="true">*</span></label>
                    <input id="db_host" name="db_host" type="text" value="<?= e($form['db_host']) ?>" maxlength="190" required autocomplete="off" spellcheck="false" placeholder="127.0.0.1">
                </div>
                <div class="field">
                    <label for="db_port">端口 <span class="required" aria-hidden="true">*</span></label>
                    <input id="db_port" name="db_port" type="number" value="<?= e($form['db_port']) ?>" min="1" max="65535" required inputmode="numeric">
                </div>
                <div class="field">
                    <label for="db_name">数据库名 <span class="required" aria-hidden="true">*</span></label>
                    <input id="db_name" name="db_name" type="text" value="<?= e($form['db_name']) ?>" maxlength="64" required autocomplete="off" spellcheck="false" pattern="[A-Za-z0-9_]+">
                </div>
                <div class="field">
                    <label for="db_user">数据库用户名 <span class="required" aria-hidden="true">*</span></label>
                    <input id="db_user" name="db_user" type="text" value="<?= e($form['db_user']) ?>" maxlength="80" required autocomplete="off" spellcheck="false">
                </div>
                <div class="field">
                    <label for="db_pass">数据库密码</label>
                    <input id="db_pass" name="db_pass" type="password" value="" maxlength="255" autocomplete="new-password">
                    <small>本地空密码可留空；生产环境请使用独立强密码账号。</small>
                </div>
            </div>
        </fieldset>

        <fieldset>
            <legend><span>02</span> 站点与管理员</legend>
            <div class="field-grid two">
                <div class="field">
                    <label for="site_title">站点名称 <span class="required" aria-hidden="true">*</span></label>
                    <input id="site_title" name="site_title" type="text" value="<?= e($form['site_title']) ?>" maxlength="60" required>
                </div>
                <div class="field">
                    <label for="site_tagline">站点副标题</label>
                    <input id="site_tagline" name="site_tagline" type="text" value="<?= e($form['site_tagline']) ?>" maxlength="120">
                    <small>用于浏览器标签标题，格式为“站点名称 - 副标题”，不在首页显示。</small>
                </div>
                <div class="field">
                    <label for="author_name">作者名称 <span class="required" aria-hidden="true">*</span></label>
                    <input id="author_name" name="author_name" type="text" value="<?= e($form['author_name']) ?>" maxlength="40" required autocomplete="name">
                </div>
                <div class="field">
                    <label for="admin_username">管理员用户名 <span class="required" aria-hidden="true">*</span></label>
                    <input id="admin_username" name="admin_username" type="text" value="<?= e($form['admin_username']) ?>" maxlength="30" required autocomplete="username" spellcheck="false" pattern="[A-Za-z0-9_.\-]{3,30}">
                </div>
                <div class="field field-wide">
                    <label for="admin_email">管理员邮箱</label>
                    <input id="admin_email" name="admin_email" type="email" value="<?= e($form['admin_email']) ?>" maxlength="190" autocomplete="email">
                </div>
                <div class="field">
                    <label for="admin_password">管理员密码 <span class="required" aria-hidden="true">*</span></label>
                    <input id="admin_password" name="admin_password" type="password" value="" minlength="10" maxlength="200" required autocomplete="new-password" aria-describedby="password-help">
                    <small id="password-help">至少 10 位，同时包含字母和数字。</small>
                </div>
                <div class="field">
                    <label for="admin_password_confirmation">确认密码 <span class="required" aria-hidden="true">*</span></label>
                    <input id="admin_password_confirmation" name="admin_password_confirmation" type="password" value="" minlength="10" maxlength="200" required autocomplete="new-password">
                </div>
            </div>
            <div class="sample-option">
                <input type="hidden" name="sample" value="0">
                <input id="sample" name="sample" type="checkbox" value="1" <?= $form['sample'] === '1' ? 'checked' : '' ?>>
                <label for="sample"><strong>写入示例内容</strong><span>导入 3 个分类、6 个标签、4 篇示例文章与 3 条评论，方便立即看到完整效果。</span></label>
            </div>
        </fieldset>

        <button class="btn btn-primary btn-submit" type="submit" <?= $requirementsOk ? '' : 'disabled' ?>>
            开始安装
            <?= icon('arrow-right') ?>
        </button>
        <p class="form-note">点击“开始安装”即表示你确认数据库信息正确，并了解安装会向该数据库写入 Banqiao 所需的数据表。</p>
    </form>
    <?php
    banqiao_install_foot();
