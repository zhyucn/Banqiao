<?php
/**
 * Banqiao 安装程序入口。
 *
 * 流程：环境检测 → 填写数据库与管理员信息 → 写入 users/config.php → 建表 → 初始化设置 → 完成。
 * 已存在 users/config.php 时自动锁定，防止被重复安装覆盖。
 *
 * @package Banqiao
 */

declare(strict_types=1);

// 定义安装中标记，避免引导文件把请求重定向回安装页。
define('BANQIAO_INSTALLING', true);
define('BANQIAO_ROOT', dirname(__DIR__));

/**
 * 安装页专用的 HTML 转义函数。
 *
 * @param mixed $value 待输出内容
 * @return string 转义后的字符串
 */
function ih(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$configFile = BANQIAO_ROOT . '/users/config.php';
$locked = is_file($configFile);
$errors = [];
$done = false;
$values = [
    'db_host' => 'localhost',
    'db_port' => '3306',
    'db_name' => '',
    'db_user' => '',
    'site_url' => '',
    'site_title' => 'Banqiao',
    'admin_user' => 'admin',
    'admin_email' => '',
];

// 推导站点根地址，作为表单默认值。
$scheme = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') ? 'https' : 'http';
$host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
$scriptDir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/install/index.php'))), '/');
$basePath = preg_replace('~/install$~', '', $scriptDir) ?? '';
$values['site_url'] = $scheme . '://' . $host . $basePath;

if (!$locked && session_status() !== PHP_SESSION_ACTIVE && PHP_SAPI !== 'cli') {
    // 安装表单使用一次性会话令牌，避免安装请求被跨站伪造。
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'secure' => $scheme === 'https', 'samesite' => 'Lax']);
    session_start();
}

// 检查 PHP 版本与必需扩展。
$requirements = [
    'PHP >= 8.0' => version_compare(PHP_VERSION, '8.0.0', '>='),
    'PDO 扩展' => extension_loaded('pdo'),
    'PDO MySQL 驱动' => extension_loaded('pdo_mysql'),
    'mbstring 扩展' => extension_loaded('mbstring'),
    'DOM 扩展' => extension_loaded('dom'),
    'JSON 扩展' => extension_loaded('json'),
    'users 目录可写' => is_dir(BANQIAO_ROOT . '/users') && is_writable(BANQIAO_ROOT . '/users'),
];
$requirementsOk = !in_array(false, $requirements, true);

if (!$locked && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    // 读取并校验表单字段。
    foreach (['db_host', 'db_port', 'db_name', 'db_user', 'site_url', 'site_title', 'admin_user', 'admin_email'] as $key) {
        $raw = $_POST[$key] ?? '';
        $values[$key] = is_string($raw) ? trim($raw) : '';
    }
    $dbPass = (string) ($_POST['db_pass'] ?? '');
    $adminPass = (string) ($_POST['admin_pass'] ?? '');
    $adminPass2 = (string) ($_POST['admin_pass2'] ?? '');
    $token = (string) ($_POST['_csrf'] ?? '');

    if (!isset($_SESSION['install_csrf']) || !hash_equals((string) $_SESSION['install_csrf'], $token)) {
        $errors[] = '页面令牌已失效，请刷新后重新提交。';
    }
    if (!$requirementsOk) {
        $errors[] = '当前服务器环境未满足运行要求，请先解决标记为“未通过”的项。';
    }
    if ($values['db_host'] === '' || $values['db_name'] === '' || $values['db_user'] === '') {
        $errors[] = '数据库地址、数据库名称与数据库用户名均为必填项。';
    }
    if (!ctype_digit($values['db_port']) || (int) $values['db_port'] < 1 || (int) $values['db_port'] > 65535) {
        $errors[] = '数据库端口必须是 1–65535 之间的整数。';
    }
    if ($values['site_title'] === '') {
        $errors[] = '站点标题不能为空。';
    }
    if (filter_var($values['site_url'], FILTER_VALIDATE_URL) === false) {
        $errors[] = '站点地址必须是完整的 URL，例如 https://knmo.cn。';
    }
    if (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $values['admin_user'])) {
        $errors[] = '管理员账号需为 3–30 位字母、数字或下划线。';
    }
    if (filter_var($values['admin_email'], FILTER_VALIDATE_EMAIL) === false) {
        $errors[] = '管理员邮箱格式不正确。';
    }
    if (strlen($adminPass) < 8) {
        $errors[] = '管理员密码至少需要 8 位。';
    }
    if ($adminPass !== $adminPass2) {
        $errors[] = '两次输入的管理员密码不一致。';
    }

    $pdo = null;
    $workingHost = $values['db_host'];
    if ($errors === []) {
        // 依次尝试所填主机与 localhost，兼容部分虚拟主机数据库仅允许本机连接的情况。
        $hostsToTry = [$values['db_host']];
        if (!in_array($values['db_host'], ['localhost', '127.0.0.1'], true)) {
            $hostsToTry[] = 'localhost';
        }
        $lastError = null;
        foreach ($hostsToTry as $tryHost) {
            try {
                $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $tryHost, (int) $values['db_port'], $values['db_name']);
                $pdo = new PDO($dsn, $values['db_user'], $dbPass, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]);
                $workingHost = $tryHost;
                break;
            } catch (PDOException $e) {
                $lastError = $e;
            }
        }
        if (!$pdo instanceof PDO) {
            $errors[] = '数据库连接失败：请检查数据库地址、名称、用户名、密码，并确认数据库已创建。' . ($lastError !== null ? '（错误码 ' . ih((string) $lastError->getCode()) . '）' : '');
        }
    }

    if ($errors === [] && $pdo instanceof PDO) {
        try {
            // 执行建表脚本，按分号拆分并忽略注释行。
            $sql = (string) file_get_contents(__DIR__ . '/schema.sql');
            $sql = preg_replace('/^--.*$/m', '', $sql) ?? $sql;
            foreach (explode(';', $sql) as $statement) {
                $statement = trim($statement);
                if ($statement !== '') {
                    $pdo->exec($statement);
                }
            }

            $now = date('Y-m-d H:i:s');
            // 写入或更新管理员账号（重复安装尝试时覆盖为本次填写的信息）。
            $stmt = $pdo->prepare(
                'INSERT INTO users (username, email, password_hash, display_name, role, created_at)
                 VALUES (:u, :e, :p, :d, :r, :c)
                 ON DUPLICATE KEY UPDATE email = VALUES(email), password_hash = VALUES(password_hash), display_name = VALUES(display_name), role = VALUES(role)'
            );
            $stmt->execute([
                ':u' => $values['admin_user'],
                ':e' => $values['admin_email'],
                ':p' => password_hash($adminPass, PASSWORD_DEFAULT),
                ':d' => $values['admin_user'],
                ':r' => 'admin',
                ':c' => $now,
            ]);

            // 初始化站点设置默认值。
            $siteTitle = $values['site_title'];
            $settings = [
                'site_title' => $siteTitle,
                'site_subtitle' => '记录技术与生活的小站',
                'site_url' => rtrim($values['site_url'], '/'),
                'author_name' => $values['admin_user'],
                'author_bio' => '欢迎来到我的博客，这里记录学习、开发与生活。',
                'author_avatar' => '',
                'footer_left_text' => '© ' . date('Y') . ' ' . $siteTitle,
                'footer_center_text' => '',
                'footer_right_text' => '',
                'posts_per_page' => '8',
                'comment_moderation' => '1',
                'pretty_urls' => '0',
                'theme' => 'default',
            ];
            $set = $pdo->prepare('INSERT INTO settings (option_name, option_value) VALUES (:k, :v) ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)');
            foreach ($settings as $k => $v) {
                $set->execute([':k' => $k, ':v' => $v]);
            }

            // 生成用户配置文件；先写临时文件再重命名，避免半写入状态。
            $config = [
                'db' => [
                    'host' => $workingHost,
                    'port' => (int) $values['db_port'],
                    'name' => $values['db_name'],
                    'user' => $values['db_user'],
                    'pass' => $dbPass,
                    'charset' => 'utf8mb4',
                ],
                'installed_at' => $now,
            ];
            $content = "<?php\n"
                . "/**\n"
                . " * Banqiao 用户配置文件（由安装程序自动生成）。\n"
                . " * 注意：本文件包含数据库凭据，请勿提交到公开仓库或泄露给他人。\n"
                . " */\n\n"
                . "declare(strict_types=1);\n\n"
                . 'return ' . var_export($config, true) . ";\n";
            $tmp = $configFile . '.tmp';
            if (file_put_contents($tmp, $content, LOCK_EX) === false || !rename($tmp, $configFile)) {
                throw new RuntimeException('无法写入 users/config.php，请检查 users 目录写权限。');
            }
            @chmod($configFile, 0640);
            unset($_SESSION['install_csrf']);
            $done = true;
        } catch (Throwable $e) {
            $errors[] = '安装执行失败：' . $e->getMessage();
        }
    }
}

if (!$locked && !isset($_SESSION['install_csrf'])) {
    $_SESSION['install_csrf'] = bin2hex(random_bytes(32));
}
$csrf = (string) ($_SESSION['install_csrf'] ?? '');
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>安装 Banqiao</title>
  <link rel="stylesheet" href="assets/install.css">
</head>
<body>
<div class="install-shell">
  <header class="install-head">
    <p class="install-kicker">Banqiao · 轻量博客程序</p>
    <h1>安装向导</h1>
    <p class="install-sub">简单四步：环境检测、填写配置、自动建表、完成安装。</p>
  </header>

  <?php if ($locked): ?>
    <section class="install-card">
      <h2>安装程序已锁定</h2>
      <p>检测到 <code>users/config.php</code> 已存在，说明站点已经完成安装。如需重新安装，请先自行备份并删除该配置文件。</p>
      <p class="install-actions"><a class="btn btn-primary" href="../index.php">访问站点首页</a></p>
    </section>
  <?php elseif ($done): ?>
    <section class="install-card">
      <h2>安装完成</h2>
      <p>Banqiao 已成功安装到当前主机，现在可以访问前台与后台。建议首次登录后立即在“站点设置”中完善作者信息与站点地址。</p>
      <ul class="install-links">
        <li><a class="btn btn-primary" href="../index.php">打开站点首页</a></li>
        <li><a class="btn" href="../system/admin/index.php">进入管理后台</a></li>
      </ul>
      <p class="install-tip">安全提示：安装程序已自动锁定。如不再需要安装目录，可在确认站点运行正常后自行删除 <code>install/</code> 目录。</p>
    </section>
  <?php else: ?>
    <section class="install-card">
      <h2>1. 运行环境检测</h2>
      <ul class="req-list">
        <?php foreach ($requirements as $label => $ok): ?>
          <li class="<?php echo $ok ? 'is-ok' : 'is-bad'; ?>">
            <span class="req-dot" aria-hidden="true"></span>
            <span><?php echo ih($label); ?></span>
            <strong><?php echo $ok ? '通过' : '未通过'; ?></strong>
          </li>
        <?php endforeach; ?>
      </ul>
      <p class="install-note">当前 PHP 版本：<?php echo ih(PHP_VERSION); ?>。若“users 目录可写”未通过，请先将该目录权限调整为 Web 服务可写。</p>
    </section>

    <?php if ($errors !== []): ?>
      <section class="install-card install-errors" role="alert">
        <h2>请修正以下问题</h2>
        <ul>
          <?php foreach ($errors as $err): ?>
            <li><?php echo ih($err); ?></li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endif; ?>

    <form class="install-card" method="post" action="index.php" autocomplete="off">
      <h2>2. 数据库配置</h2>
      <input type="hidden" name="_csrf" value="<?php echo ih($csrf); ?>">
      <div class="field-grid">
        <div class="field">
          <label for="db_host">数据库地址</label>
          <input id="db_host" name="db_host" type="text" required value="<?php echo ih($values['db_host']); ?>" placeholder="例如 localhost 或数据库主机名">
          <p class="hint">虚拟主机通常填写服务商提供的数据库主机名；若连接失败，程序会自动再尝试 localhost。</p>
        </div>
        <div class="field field-small">
          <label for="db_port">端口</label>
          <input id="db_port" name="db_port" type="number" required min="1" max="65535" value="<?php echo ih($values['db_port']); ?>">
        </div>
        <div class="field">
          <label for="db_name">数据库名称</label>
          <input id="db_name" name="db_name" type="text" required value="<?php echo ih($values['db_name']); ?>">
        </div>
        <div class="field">
          <label for="db_user">数据库用户名</label>
          <input id="db_user" name="db_user" type="text" required value="<?php echo ih($values['db_user']); ?>">
        </div>
        <div class="field">
          <label for="db_pass">数据库密码</label>
          <input id="db_pass" name="db_pass" type="password" autocomplete="new-password">
        </div>
      </div>

      <h2>3. 站点与管理员</h2>
      <div class="field-grid">
        <div class="field">
          <label for="site_title">站点标题</label>
          <input id="site_title" name="site_title" type="text" required maxlength="80" value="<?php echo ih($values['site_title']); ?>">
        </div>
        <div class="field">
          <label for="site_url">站点地址</label>
          <input id="site_url" name="site_url" type="url" required value="<?php echo ih($values['site_url']); ?>">
          <p class="hint">用于生成文章链接与 RSS，末尾不要带斜杠。</p>
        </div>
        <div class="field">
          <label for="admin_user">管理员账号</label>
          <input id="admin_user" name="admin_user" type="text" required pattern="[A-Za-z0-9_]{3,30}" value="<?php echo ih($values['admin_user']); ?>">
        </div>
        <div class="field">
          <label for="admin_email">管理员邮箱</label>
          <input id="admin_email" name="admin_email" type="email" required value="<?php echo ih($values['admin_email']); ?>">
        </div>
        <div class="field">
          <label for="admin_pass">管理员密码</label>
          <input id="admin_pass" name="admin_pass" type="password" required minlength="8" autocomplete="new-password">
        </div>
        <div class="field">
          <label for="admin_pass2">确认管理员密码</label>
          <input id="admin_pass2" name="admin_pass2" type="password" required minlength="8" autocomplete="new-password">
        </div>
      </div>

      <p class="install-actions">
        <button class="btn btn-primary" type="submit"<?php echo $requirementsOk ? '' : ' disabled'; ?>>开始安装</button>
      </p>
    </form>
  <?php endif; ?>
</div>
</body>
</html>