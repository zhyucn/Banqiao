<?php
/**
 * Banqiao 前台统一入口控制器。
 *
 * 职责：解析路由（兼容 ?r= 与伪静态路径）、处理评论提交、查询数据并渲染主题模板。
 * 支持路由：首页 / 分页 / 分类 / 标签 / 搜索 / 日期归档 / 文章 / 独立页面 / RSS / 404。
 *
 * @package Banqiao
 */

declare(strict_types=1);

define('BANQIAO_ROOT', __DIR__);
require_once __DIR__ . '/system/bootstrap.php';

use Banqiao\Auth;
use Banqiao\Blog;
use Banqiao\CommentGuard;
use Banqiao\Csrf;
use Banqiao\FriendLinks;
use Banqiao\Mailer;
use Banqiao\Security;
use Banqiao\View;

// 若后台开启“每周自动检测”，注册收尾任务：每周三 02:00 后首次访问时自动检测全部友情链接。
FriendLinks::registerAutoCheck();

// ---------- 路由解析 ----------

if (isset($_GET['r']) && is_string($_GET['r'])) {
    // 兼容模式：index.php?r=post/hello 或服务器重写后传入的 r 参数。
    $route = trim($_GET['r'], '/');
} else {
    // 伪静态模式：直接从 REQUEST_URI 路径解析，并剥离站点子目录前缀。
    $path = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?? '/');
    $basePath = rtrim((string) parse_url(setting('site_url', ''), PHP_URL_PATH), '/');
    if ($basePath !== '' && str_starts_with($path, $basePath)) {
        $path = substr($path, strlen($basePath));
    }
    $route = trim($path, '/');
    if ($route === 'index.php') {
        $route = '';
    }
}
$route = preg_replace('~/+~', '/', $route) ?? '';

// 兼容伪静态下的 /rss.xml 与 /sitemap.xml 友好地址（重写后路径分别即 rss.xml、sitemap.xml）。
if ($route === 'rss.xml') {
    $route = 'rss';
}
if ($route === 'sitemap.xml') {
    $route = 'sitemap';
}

// 解析路由末尾的 /page/N 分页后缀（如 /page/2、/category/news/page/2）。
$page = get_page('page', 1);
if (preg_match('~^(.*?)/?page/(\d+)$~', $route, $m) === 1) {
    $route = trim($m[1], '/');
    $page = max(1, (int) $m[2]);
}

/**
 * 输出 404 页面并终止。
 *
 * @return never
 */
function banqiao_not_found(): never
{
    http_response_code(404);
    View::themeRender('404', ['pageTitle' => '页面未找到']);
    exit;
}

/**
 * 处理评论提交（POST r=comment）。
 *
 * 支持两种响应方式：普通表单提交后 302 跳回文章页留言表单并写入一次性提示；
 * 无刷新提交（请求头 X-Requested-With: XMLHttpRequest）返回 JSON，由前台脚本在“发表留言”按钮旁显示提示并按需刷新留言列表。
 *
 * @return never
 */
function banqiao_handle_comment(): never
{
    Csrf::requireValid();

    // 判断是否为前台留言脚本发起的无刷新请求（普通表单与旧浏览器仍走原来的跳转流程）。
    $isAjax = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
    $postId = (int) ($_POST['post_id'] ?? 0);
    $stmt = db()->prepare("SELECT id, slug, title, comment_status FROM posts WHERE id = :id AND status = 'publish' LIMIT 1");
    $stmt->execute([':id' => $postId]);
    $post = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!is_array($post)) {
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(404);
            echo json_encode(['ok' => false, 'message' => '文章不存在或已删除。'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        banqiao_not_found();
    }
    $back = post_url($post) . '#comment-form';

    /**
     * 统一输出留言提交失败结果：无刷新请求返回 JSON（并刷新已消费的图形验证码），普通提交写入按钮旁提示并跳回表单。
     *
     * @param string $message 失败提示文案
     * @param int $httpCode HTTP 状态码
     * @param string $target 普通提交时的提示目标（comment 表示显示在发表留言按钮旁，空字符串表示页面顶部）
     * @param string $fallbackBack 普通提交时的跳转地址（留空使用留言表单锚点）
     * @return never
     */
    $fail = static function (string $message, int $httpCode = 200, string $target = 'comment', string $fallbackBack = '') use ($isAjax, $back): never {
        if ($isAjax) {
            $captchaImage = Security::commentCaptchaRequired() ? Security::newCaptcha('comment') : '';
            header('Content-Type: application/json; charset=utf-8');
            http_response_code($httpCode);
            echo json_encode(
                ['ok' => false, 'message' => $message, 'captchaImage' => $captchaImage],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
            exit;
        }
        flash('error', $message, $target);
        redirect($fallbackBack !== '' ? $fallbackBack : $back);
    };

    if ((int) $post['comment_status'] !== 1) {
        // 文章已关闭评论时留言表单不存在，普通提交提示保留在文章页顶部显示。
        $fail('这篇文章已关闭评论。', 200, '', post_url($post));
    }
    // 蜜罐字段：正常用户不可见且不会填写，填写则视为机器人提交。
    if (post_str('hp') !== '') {
        $fail('评论提交失败，请稍后重试。');
    }

    // 已登录管理员自动使用站点作者显示名、后台 Gravatar 邮箱与当前网站地址，无需填写昵称、邮箱和网站，且留言直接审核通过。
    $currentUser = Auth::check() ? Auth::user() : null;
    $isAdminAuthor = is_array($currentUser);
    if ($isAdminAuthor) {
        $name = trim(setting('author_name', ''));
        if (mb_strlen($name, 'UTF-8') < 2) {
            $name = trim((string) ($currentUser['display_name'] ?? ''));
        }
        if (mb_strlen($name, 'UTF-8') < 2) {
            $name = trim((string) ($currentUser['username'] ?? ''));
        }
        if (mb_strlen($name, 'UTF-8') < 2) {
            $name = '作者';
        }
        // 留言邮箱优先使用后台“Gravatar 头像”设置的作者邮箱，使管理员留言头像与全站 Gravatar 头像保持一致；未配置时回退账号邮箱。
        $email = trim(gravatar_author_email());
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $email = trim((string) ($currentUser['email'] ?? ''));
        }
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $email = '';
        }
        // 管理员留言网站固定使用当前站点地址，忽略表单中可能存在的旧值。
        $url = site_base();
    } else {
        $name = post_str('author_name');
        $email = post_str('author_email');
        $url = post_str('author_url');
    }
    $content = post_str('content');
    $parentId = (int) ($_POST['parent_id'] ?? 0);
    // 游客可勾选“有新回复时邮件通知我”：只有勾选后站长回复该留言才发送邮件提醒；管理员留言不参与游客提醒。
    $notifyReply = !$isAdminAuthor && post_str('notify_reply') === '1';

    $errors = [];
    if (!$isAdminAuthor && (mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 40)) {
        $errors[] = '昵称长度需为 2–40 个字符。';
    }
    if (!$isAdminAuthor && $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $errors[] = '邮箱格式不正确（可留空）。';
    }
    // 勾选回复邮件通知但没有填写邮箱时无法发送提醒，直接提示游客补充有效邮箱。
    if ($notifyReply && ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
        $errors[] = '勾选“有新回复时邮件通知我”时，请填写有效的邮箱地址。';
    }
    if ($url !== '' && filter_var($url, FILTER_VALIDATE_URL) === false) {
        $errors[] = '网站地址格式不正确（可不填）。';
    } elseif ($url !== '' && preg_match('~^https?://~i', $url) !== 1) {
        $errors[] = '网站地址仅支持 http 或 https 链接。';
    }
    if (mb_strlen($content, 'UTF-8') < 2 || mb_strlen($content, 'UTF-8') > 1000) {
        $errors[] = '评论内容长度需为 2–1000 个字符。';
    }
    $parentComment = null;
    if ($parentId > 0) {
        // 回复目标必须是同一篇文章下已审核通过的评论；同时取出原留言的昵称、邮箱、回复邮件通知勾选状态与内容，供博主回复后按需发送邮件提醒。
        $p = db()->prepare("SELECT id, author_name, author_email, notify_reply, content FROM comments WHERE id = :id AND post_id = :pid AND status = 'approved' LIMIT 1");
        $p->execute([':id' => $parentId, ':pid' => $postId]);
        $parentRow = $p->fetch(PDO::FETCH_ASSOC);
        if (!is_array($parentRow)) {
            $errors[] = '回复的评论不存在或尚未通过审核。';
        } else {
            $parentComment = $parentRow;
        }
    }
    if ($errors !== []) {
        $fail(implode(' ', $errors));
    }

    // 评论验证码：后台开启且当前访问者未登录后台时必须填写正确验证码，验证后立即消费，失败则提示并返回表单。
    if (Security::commentCaptchaRequired() && !Security::verifyCaptcha('comment', post_str('captcha'))) {
        $fail('验证码不正确，请重新输入。');
    }

    // 评论安全检测：开启后先检测绝对违禁词（命中直接禁止发布），再检测灰度违禁词（累计超过阈值进入人工审核）；管理员本人留言不受此限制。
    $guard = $isAdminAuthor ? ['action' => 'allow', 'score' => 0] : CommentGuard::evaluate($content);
    if ($guard['action'] === 'block') {
        $fail('评论包含违禁内容，禁止发布。');
    }
    $guardPending = $guard['action'] === 'pending';

    // 已登录管理员直接发布；普通访客按原评论审核设置或评论安全灰度分数决定是否进入待审核。
    $status = $isAdminAuthor ? 'approved' : (($guardPending || setting('comment_moderation', '1') === '1') ? 'pending' : 'approved');
    $insert = db()->prepare(
        'INSERT INTO comments (post_id, parent_id, author_name, author_email, notify_reply, author_url, content, status, ip, created_at)
         VALUES (:post_id, :parent_id, :name, :email, :notify_reply, :url, :content, :status, :ip, :created_at)'
    );
    $insert->execute([
        ':post_id' => $postId,
        ':parent_id' => $parentId > 0 ? $parentId : null,
        ':name' => $name,
        ':email' => $email,
        ':notify_reply' => $notifyReply ? 1 : 0,
        ':url' => $url,
        ':content' => $content,
        ':status' => $status,
        ':ip' => substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
        ':created_at' => date('Y-m-d H:i:s'),
    ]);
    $newCommentId = (int) db()->lastInsertId();

    // 邮件自动回复：只处理对某条游客留言的回复，且回复人为博主（后台登录状态或填写了管理员邮箱），
    // 被回复留言必须由游客勾选了“有新回复时邮件通知我”（notify_reply = 1）、留有有效邮箱、与回复邮箱不同，
    // 并且邮件自动回复已开启，才向游客发送回复提醒邮件；未勾选的留言即使填写了邮箱也不会收到邮件。
    // 整个发信过程包裹 try/catch，任何邮件异常都不影响评论正常提交与跳转。
    if ($parentComment !== null && (int) ($parentComment['notify_reply'] ?? 0) === 1 && setting('mail_reply_enabled', '0') === '1') {
        try {
            $replyEmailLower = strtolower($email);
            $isOwnerReply = $isAdminAuthor || ($replyEmailLower !== '' && in_array($replyEmailLower, admin_emails(), true));
            $guestEmailLower = strtolower(trim((string) ($parentComment['author_email'] ?? '')));
            if ($isOwnerReply && $guestEmailLower !== '' && $guestEmailLower !== $replyEmailLower) {
                Mailer::sendReplyNotification(
                    $parentComment,
                    ['author_name' => $name, 'content' => $content],
                    $post,
                    $newCommentId
                );
            }
        } catch (\Throwable $mailError) {
            // 邮件发送失败已在 Mailer 内记录最近一次状态；此处静默忽略，确保评论提交成功。
        }
    }

    // 留言结果文案：管理员直接发布；普通访客分为直接发布、灰度待审核与常规待审核。
    if ($status === 'approved') {
        $message = $isAdminAuthor ? '留言发表成功。' : '评论发表成功，感谢你的留言。';
    } elseif ($guardPending) {
        $message = '评论包含较多敏感内容，已提交待审核。';
    } else {
        $message = '评论已提交，审核通过后会显示在文章下方。';
    }

    if ($isAjax) {
        // 无刷新提交结果：直接发布的留言同时返回其所在留言页码，由前台脚本局部刷新留言列表与分页，不改变页面滚动位置。
        $displayPage = 0;
        $displayPages = 0;
        if ($status === 'approved') {
            $focusCommentId = $parentId > 0 ? $parentId : $newCommentId;
            $pageInfo = Blog::approvedCommentsPage($postId, 1, 5, $focusCommentId);
            $displayPage = (int) $pageInfo['page'];
            $displayPages = (int) $pageInfo['pages'];
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => true,
            'message' => $message,
            'status' => $status,
            'commentId' => $newCommentId,
            'page' => $displayPage,
            'pages' => $displayPages,
            'pageUrl' => post_url($post),
            'captchaImage' => Security::commentCaptchaRequired() ? Security::newCaptcha('comment') : '',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    flash('success', $message, 'comment');
    redirect($back);
}

// ---------- 友情链接申请提交 ----------

/**
 * 处理前台友情链接申请（POST r=links）。
 *
 * 校验必填字段（网站名称、网站地址）与可选字段（简介、头像地址、回链页面地址）并防止重复提交；若后台开启“申请自动检测”，
 * 则抓取申请方填写的回链页面检测是否包含本站链接：
 * 检测到则自动审核通过，未检测到或检测异常则进入后台人工审核。
 *
 * @return never
 */
function banqiao_handle_friend_link(): never
{
    Csrf::requireValid();
    $back = url('links') . '#friend-link-form';
    // 蜜罐字段：正常用户不可见，填写视为机器人提交。
    if (post_str('hp') !== '') {
        flash('error', '友情链接申请提交失败，请稍后重试。');
        redirect($back);
    }
    $name = post_str('name');
    $urlRaw = post_str('url');
    $description = post_str('description');
    $avatarRaw = post_str('avatar_url');
    $backlinkRaw = post_str('backlink_url');

    $errors = [];
    if (mb_strlen($name, 'UTF-8') < 1 || mb_strlen($name, 'UTF-8') > 60) {
        $errors[] = '网站名称需为 1–60 个字符。';
    }
    $siteUrl = FriendLinks::normalizeUrl($urlRaw);
    if ($siteUrl === null) {
        $errors[] = '网站地址格式不正确，请输入以 http:// 或 https:// 开头的有效地址。';
    }
    // 网站简介为可选项：允许留空，仅限制最大长度。
    if (mb_strlen($description, 'UTF-8') > 200) {
        $errors[] = '网站简介不能超过 200 个字符。';
    }
    // 头像地址为可选：留空时自动尝试获取对方网站头像，获取不到则前台显示网站名称首字；填写了则必须是合法的 http/https 地址。
    $avatarUrl = $avatarRaw === '' ? '' : FriendLinks::normalizeUrl($avatarRaw);
    if ($avatarRaw !== '' && $avatarUrl === null) {
        $errors[] = '头像地址格式不正确，请输入以 http:// 或 https:// 开头的有效图片地址，或留空不填。';
    }
    // 包含本站链接的页面地址为可选项：留空时跳过自动回链检测，申请直接进入后台人工审核。
    $backlinkUrl = $backlinkRaw === '' ? '' : FriendLinks::normalizeUrl($backlinkRaw);
    if ($backlinkRaw !== '' && $backlinkUrl === null) {
        $errors[] = '包含本站链接的页面地址格式不正确，请输入以 http:// 或 https:// 开头的有效地址，或留空不填。';
    }
    // 本站地址校验：网站地址与回链页面地址均不能填写本站（含本站子域名），避免填本站链接自证自动通过。
    $siteBaseUrl = site_base();
    $siteUrlIsOwn = $siteUrl !== null && FriendLinks::sameRootDomain((string) $siteUrl, $siteBaseUrl);
    if ($siteUrlIsOwn) {
        $errors[] = '网站地址不能填写本站链接。';
    }
    if ($backlinkUrl !== '' && $backlinkUrl !== null) {
        if (FriendLinks::sameRootDomain((string) $backlinkUrl, $siteBaseUrl)) {
            $errors[] = '包含本站链接的页面地址不能填写本站链接。';
        } elseif ($siteUrl !== null && !$siteUrlIsOwn && !FriendLinks::sameRootDomain((string) $siteUrl, (string) $backlinkUrl)) {
            // 回链页面必须与网站地址同属一个主域名（允许 www、blog 等不同子域名），防止借用第三方页面冒充回链。
            $errors[] = '网站地址与包含本站链接的页面地址的主域名必须一致。';
        }
    }
    if ($errors !== []) {
        flash('error', implode(' ', $errors));
        redirect($back);
    }
    // 校验通过后两个地址已确定为非空字符串（仅可选回链地址可能为空字符串），统一转为 string 便于后续判断。
    $siteUrl = (string) $siteUrl;
    $backlinkUrl = (string) $backlinkUrl;
    // 未填写头像地址时自动尝试获取对方网站头像（首页声明的 icon 或 /favicon.ico），失败则保持为空由前台显示首字。
    if ($avatarRaw === '') {
        $avatarUrl = FriendLinks::discoverAvatar($siteUrl);
    }

    // 同一网站地址已有待审核或已通过记录时不再重复受理，避免后台重复审核。
    $dup = db()->prepare("SELECT id FROM friend_links WHERE url = :url AND status IN ('pending', 'approved') LIMIT 1");
    $dup->execute([':url' => $siteUrl]);
    if ($dup->fetch() !== false) {
        flash('error', '该网站已提交申请或已收录，无需重复申请。');
        redirect($back);
    }

    $status = 'pending';
    $checkState = 'unchecked';
    $checkMessage = '';
    $checkedAt = null;
    $autoCheck = setting('friend_link_auto_check', '1') === '1';
    // 仅在填写了回链页面地址且开启“申请自动检测”时抓取检测；回链地址留空时直接进入人工审核。
    if ($autoCheck && $backlinkUrl !== '') {
        $result = FriendLinks::checkBacklink($backlinkUrl);
        $checkState = (string) $result['state'];
        $checkMessage = (string) $result['message'];
        $checkedAt = date('Y-m-d H:i:s');
        if ($checkState === 'ok') {
            $status = 'approved';
        }
    }

    $insert = db()->prepare(
        'INSERT INTO friend_links (name, url, description, avatar_url, backlink_url, status, check_state, check_message, checked_at, created_at)
         VALUES (:name, :url, :description, :avatar_url, :backlink_url, :status, :check_state, :check_message, :checked_at, :created_at)'
    );
    $insert->execute([
        ':name' => $name,
        ':url' => $siteUrl,
        ':description' => $description,
        ':avatar_url' => (string) $avatarUrl,
        ':backlink_url' => $backlinkUrl,
        ':status' => $status,
        ':check_state' => $checkState,
        ':check_message' => $checkMessage,
        ':checked_at' => $checkedAt,
        ':created_at' => date('Y-m-d H:i:s'),
    ]);

    if ($status === 'approved') {
        flash('success', '检测到贵站已添加本站友情链接，申请已自动审核通过。');
        redirect(url('links') . '#friend-link-list');
    }
    if (!$autoCheck || $backlinkUrl === '') {
        // 未开启自动检测或未填写回链页面地址时按人工审核处理，不误报“自动检测异常”。
        flash('success', '友情链接申请已提交，等待人工审核。');
    } elseif ($checkState === 'missing') {
        flash('success', '友情链接申请已提交；暂未在填写的页面中检测到本站链接，已转入人工审核。');
    } else {
        flash('success', '友情链接申请已提交；自动检测异常（' . $checkMessage . '），已转入人工审核。');
    }
    redirect($back);
}

// ---------- 评论提交 ----------

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $route === 'comment') {
    banqiao_handle_comment();
}

// ---------- 友情链接申请提交 ----------

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $route === 'links') {
    banqiao_handle_friend_link();
}

// ---------- RSS ----------

if ($route === 'rss') {
    require BANQIAO_ROOT . '/system/rss.php';
    exit;
}

// ---------- Sitemap ----------
// 仅当后台“SEO优化 → 启用 Sitemap”开启时输出 /sitemap.xml，关闭后统一按 404 处理。
if ($route === 'sitemap') {
    if (setting('seo_sitemap', '1') !== '1') {
        banqiao_not_found();
    }
    require BANQIAO_ROOT . '/system/sitemap.php';
    exit;
}

$perPage = (int) setting('posts_per_page', '8');
$perPage = max(1, min(30, $perPage));

// ---------- 友情链接 ----------

if ($route === 'links') {
    // 前台只展示审核通过的友情链接；检测异常/对方下掉链接时不自动撤下，由管理员在后台人工决定。
    $linkRows = db()->query("SELECT id, name, url, description, avatar_url, created_at FROM friend_links WHERE status = 'approved' ORDER BY created_at DESC, id DESC")->fetchAll(PDO::FETCH_ASSOC);
    // 页面标题与介绍文字由后台“友情链接 → 前台页面文案”维护，未设置或留空时使用默认文案。
    $linksPageTitle = trim(setting('friend_link_page_title', ''));
    if ($linksPageTitle === '') {
        $linksPageTitle = '友情链接';
    }
    $linksPageDesc = trim(setting('friend_link_page_desc', ''));
    if ($linksPageDesc === '') {
        $linksPageDesc = '欢迎与本站交换友情链接。目前已收录 {count} 个站点，填写下方申请表即可提交申请。';
    }
    View::themeRender('links', [
        'links' => $linkRows,
        'autoCheckEnabled' => setting('friend_link_auto_check', '1') === '1',
        'pageTitle' => $linksPageTitle,
        'pageDesc' => $linksPageDesc,
        'searchQuery' => '',
        'canonicalUrl' => url('links'),
        'pageKeywords' => [$linksPageTitle],
    ]);
    exit;
}

// ---------- 文章详情 ----------

// 新漂亮链接规则：/post/{文章ID}.html（ID 从 1 开始）；同时保留旧 /post/{slug} 路由兼容历史链接。
$postRow = null;
if (preg_match('~^post/(\d+)\.html$~', $route, $m) === 1) {
    $postRow = Blog::findPublishedById((int) $m[1], 'post');
} elseif (preg_match('~^post/([^/]+)$~', $route, $m) === 1) {
    $postRow = Blog::findPublishedBySlug(rawurldecode($m[1]), 'post');
}
if ($postRow !== null) {
    Blog::addView((int) $postRow['id']);
    // 留言分页：每页仅显示 5 条顶层留言，楼中楼回复随所属留言一起显示；回复链接自动定位到目标留言所在页。
    // reply 参数表示打开回复表单并定位目标留言；focus 参数仅用于侧栏“最新留言”等锚点链接定位目标所在页，不打开回复表单。
    $focusCommentId = (int) get_str('reply');
    if ($focusCommentId <= 0) {
        $focusCommentId = (int) get_str('focus');
    }
    $commentPageData = Blog::approvedCommentsPage((int) $postRow['id'], get_page('comment_page', 1), 5, $focusCommentId);
    View::themeRender('post', [
        'post' => $postRow,
        'postTags' => Blog::tagsForPost((int) $postRow['id']),
        'comments' => $commentPageData['comments'],
        'commentPagination' => [
            'page' => $commentPageData['page'],
            'pages' => $commentPageData['pages'],
            'total' => $commentPageData['total'],
            'per_page' => $commentPageData['per_page'],
        ],
        'pageTitle' => (string) $postRow['title'],
        'searchQuery' => '',
        'canonicalUrl' => post_url($postRow),
    ]);
    exit;
}
// 路由形态匹配文章但查无此文时直接返回 404，避免继续落入首页逻辑。
if (preg_match('~^post/~', $route) === 1) {
    banqiao_not_found();
}

// ---------- 独立页面 ----------

if (preg_match('~^p/([^/]+)$~', $route, $m) === 1) {
    $pageRow = Blog::findPublishedBySlug(rawurldecode($m[1]), 'page');
    if ($pageRow === null) {
        banqiao_not_found();
    }
    View::themeRender('page', [
        'pageRow' => $pageRow,
        'pageTitle' => (string) $pageRow['title'],
        'searchQuery' => '',
        'canonicalUrl' => page_url($pageRow),
    ]);
    exit;
}

// ---------- 日期归档（/archive/年-月-日） ----------

// 日历与热力图日期链接统一使用 /archive/YYYY-MM-DD；日期非法直接 404，防止拼接非法时间范围。
if (preg_match('~^archive/(\d{4})-(\d{2})-(\d{2})$~', $route, $m) === 1) {
    $y = (int) $m[1];
    $mo = (int) $m[2];
    $d = (int) $m[3];
    if ($y < 2000 || $y > 2100 || !checkdate($mo, $d, $y)) {
        banqiao_not_found();
    }
    $dayStart = sprintf('%04d-%02d-%02d 00:00:00', $y, $mo, $d);
    $result = Blog::listPosts([
        'date_from' => $dayStart,
        'date_to' => date('Y-m-d H:i:s', (int) strtotime($dayStart . ' +1 day')),
    ], $page, $perPage);
    // 使用数据层夹紧后的有效页码，保证越界页码下 canonical、模板页码与实际内容一致。
    $page = $result['page'];
    $dateKey = sprintf('%04d-%02d-%02d', $y, $mo, $d);
    $dateLabel = sprintf('%d年%d月%d日', $y, $mo, $d);
    View::themeRender('index', [
        'posts' => $result['posts'],
        'total' => $result['total'],
        'page' => $page,
        'pages' => $result['pages'],
        'route' => 'archive/' . $dateKey,
        'pageParams' => [],
        'heading' => '文章归档',
        'subheading' => '归档日期：' . $dateLabel . '，共 ' . $result['total'] . ' 篇。',
        'emptyText' => '这一天暂时还没有发布文章。',
        'searchQuery' => '',
        'pageTitle' => '归档：' . $dateLabel,
        'canonicalUrl' => url('archive/' . $dateKey, $page > 1 ? ['page' => $page] : []),
    ]);
    exit;
}

// ---------- 文章归档（按年份分组） ----------

if ($route === 'archive') {
    $archiveRows = Blog::archivePosts();
    $archiveGroups = [];
    foreach ($archiveRows as $row) {
        $ts = strtotime((string) ($row['published_at'] ?? $row['created_at']));
        $year = $ts !== false ? date('Y', $ts) : date('Y');
        if (!isset($archiveGroups[$year])) {
            $archiveGroups[$year] = [];
        }
        $archiveGroups[$year][] = $row;
    }
    View::themeRender('archive', [
        'groups' => $archiveGroups,
        'total' => count($archiveRows),
        'pageTitle' => '归档',
        'searchQuery' => '',
        'canonicalUrl' => url('archive'),
    ]);
    exit;
}

// ---------- 搜索 ----------

if ($route === 'search') {
    $q = get_str('q');
    $result = Blog::listPosts(['search' => $q], $page, $perPage);
    $page = $result['page'];
    View::themeRender('index', [
        'posts' => $result['posts'],
        'total' => $result['total'],
        'page' => $page,
        'pages' => $result['pages'],
        'route' => 'search',
        'pageParams' => ['q' => $q],
        'heading' => $q === '' ? '搜索文章' : '搜索：' . $q,
        'subheading' => $q === '' ? '请输入关键词查找文章标题与正文。' : '共找到 ' . $result['total'] . ' 篇相关文章。',
        'emptyText' => $q === '' ? '请输入关键词开始搜索。' : '没有找到相关文章，换一个关键词试试。',
        'searchQuery' => $q,
        'pageTitle' => '搜索',
        'canonicalUrl' => url('search', array_merge($q !== '' ? ['q' => $q] : [], $page > 1 ? ['page' => $page] : [])),
        'pageKeywords' => $q !== '' ? [$q] : [],
    ]);
    exit;
}

// ---------- 分类归档 ----------

if (preg_match('~^category/([^/]+)$~', $route, $m) === 1) {
    $slug = rawurldecode($m[1]);
    $stmt = db()->prepare('SELECT id, name, slug, description FROM categories WHERE slug = :slug LIMIT 1');
    $stmt->execute([':slug' => $slug]);
    $category = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!is_array($category)) {
        banqiao_not_found();
    }
    $result = Blog::listPosts(['category_id' => (int) $category['id']], $page, $perPage);
    $page = $result['page'];
    View::themeRender('index', [
        'posts' => $result['posts'],
        'total' => $result['total'],
        'page' => $page,
        'pages' => $result['pages'],
        'route' => 'category/' . $category['slug'],
        'pageParams' => [],
        'heading' => '分类：' . $category['name'],
        'subheading' => $category['description'] !== '' ? (string) $category['description'] : '该分类下共有 ' . $result['total'] . ' 篇文章。',
        'emptyText' => '该分类下暂时还没有文章。',
        'searchQuery' => '',
        'pageTitle' => (string) $category['name'],
        'canonicalUrl' => url('category/' . (string) $category['slug'], $page > 1 ? ['page' => $page] : []),
        'pageKeywords' => [(string) $category['name']],
    ]);
    exit;
}

// ---------- 标签归档 ----------

if (preg_match('~^tag/([^/]+)$~', $route, $m) === 1) {
    $slug = rawurldecode($m[1]);
    $stmt = db()->prepare('SELECT id, name, slug FROM tags WHERE slug = :slug LIMIT 1');
    $stmt->execute([':slug' => $slug]);
    $tag = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!is_array($tag)) {
        banqiao_not_found();
    }
    $result = Blog::listPosts(['tag_id' => (int) $tag['id']], $page, $perPage);
    $page = $result['page'];
    View::themeRender('index', [
        'posts' => $result['posts'],
        'total' => $result['total'],
        'page' => $page,
        'pages' => $result['pages'],
        'route' => 'tag/' . $tag['slug'],
        'pageParams' => [],
        'heading' => '标签：' . $tag['name'],
        'subheading' => '带有该标签的文章共 ' . $result['total'] . ' 篇。',
        'emptyText' => '该标签下暂时还没有文章。',
        'searchQuery' => '',
        'pageTitle' => (string) $tag['name'],
        'canonicalUrl' => url('tag/' . (string) $tag['slug'], $page > 1 ? ['page' => $page] : []),
        'pageKeywords' => [(string) $tag['name']],
    ]);
    exit;
}

// ---------- 首页（含日期归档与分页） ----------

if ($route === '') {
    $filters = [];
    $pageParams = [];
    $subheading = '';
    $y = (int) get_str('y');
    $mo = (int) get_str('m');
    $d = (int) get_str('d');
    if ($y >= 2000 && $y <= 2100 && $mo >= 1 && $mo <= 12) {
        if ($d >= 1 && checkdate($mo, $d, $y)) {
            $dayStart = sprintf('%04d-%02d-%02d 00:00:00', $y, $mo, $d);
            $filters['date_from'] = $dayStart;
            $filters['date_to'] = date('Y-m-d H:i:s', strtotime($dayStart . ' +1 day'));
            $pageParams = ['y' => $y, 'm' => $mo, 'd' => $d];
            $subheading = sprintf('归档日期：%d年%d月%d日', $y, $mo, $d);
        } else {
            $monthStart = sprintf('%04d-%02d-01 00:00:00', $y, $mo);
            $filters['date_from'] = $monthStart;
            $filters['date_to'] = date('Y-m-d H:i:s', strtotime($monthStart . ' +1 month'));
            $pageParams = ['y' => $y, 'm' => $mo];
            $subheading = sprintf('归档月份：%d年%d月', $y, $mo);
        }
    }
    $result = Blog::listPosts($filters, $page, $perPage);
    $page = $result['page'];
    View::themeRender('index', [
        'posts' => $result['posts'],
        'total' => $result['total'],
        'page' => $page,
        'pages' => $result['pages'],
        'route' => '',
        'pageParams' => $pageParams,
        'heading' => $subheading === '' ? '最新文章' : '文章归档',
        'subheading' => $subheading !== '' ? $subheading . '，共 ' . $result['total'] . ' 篇。' : '记录技术、开发与生活里的点滴思考。',
        'emptyText' => '还没有发布文章，登录后台写下第一篇吧。',
        'searchQuery' => '',
        'pageTitle' => '',
        'canonicalUrl' => url('', array_merge($pageParams, $page > 1 ? ['page' => $page] : [])),
    ]);
    exit;
}

// ---------- 未匹配路由 ----------

banqiao_not_found();