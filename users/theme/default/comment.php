<?php
/**
 * 评论模板（comment.php）。
 *
 * 控制评论框样式：已审核留言按楼层展示（支持多级回复，超过 4 层后平铺展示避免隐藏或过度缩进），下方为发表留言表单。
 * 回复通过 ?reply=评论ID#comment-form 纯链接完成，无需 JavaScript。
 *
 * 可用变量：$post（文章记录）、$comments（已审核评论数组）。
 *
 * @package Banqiao\Theme
 */

declare(strict_types=1);
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

use Banqiao\Auth;
use Banqiao\Security;

// 留言分页数据：默认单页 5 条顶层留言，由 index.php 的 Blog::approvedCommentsPage() 计算后传入。
$commentPagination = isset($commentPagination) && is_array($commentPagination) ? $commentPagination : [
    'page' => 1,
    'pages' => 1,
    'total' => count($comments),
    'per_page' => 5,
];
$commentPage = max(1, (int) ($commentPagination['page'] ?? 1));
$commentPages = max(1, (int) ($commentPagination['pages'] ?? 1));
$commentTotal = max(0, (int) ($commentPagination['total'] ?? count($comments)));

// 已登录管理员身份：前台发表留言时服务端自动使用站点作者显示名、Gravatar 邮箱与当前网站地址，表单无需填写昵称、邮箱和网站。
$currentUser = Auth::user();
$isAdminCommenter = is_array($currentUser);

// 将评论按 parent_id 分组，便于递归渲染楼中楼回复。
$childrenMap = [];
$idSet = [];
foreach ($comments as $c) {
    $idSet[(int) $c['id']] = true;
}
foreach ($comments as $c) {
    $pid = $c['parent_id'] !== null ? (int) $c['parent_id'] : 0;
    // 父评论不存在（如被删除）时按顶层评论显示。
    if ($pid > 0 && !isset($idSet[$pid])) {
        $pid = 0;
    }
    $childrenMap[$pid][] = $c;
}

$replyId = (int) get_str('reply');
$replyTarget = null;
foreach ($comments as $c) {
    if ((int) $c['id'] === $replyId) {
        $replyTarget = $c;
        break;
    }
}
$commentOpen = (int) $post['comment_status'] === 1;
// 留言提交结果提示（成功、失败、验证码错误、违禁拦截等）：由 post.php 按 target=comment 分离后传入，显示在“发表留言”按钮旁。
$commentFlashes = isset($commentFlashes) && is_array($commentFlashes) ? $commentFlashes : [];
// 文章路由统一使用 post_route($post)（漂亮链接下为 /post/{ID}.html，兼容模式下为 ?r=post/{ID}.html）。
$postRoute = post_route($post);
// 评论验证码：后台开启且访问者未登录后台时显示，每次渲染生成新图并写入会话；已登录管理员回复时跳过。
$commentCaptchaRequired = Security::commentCaptchaRequired();
$commentCaptchaImage = $commentCaptchaRequired ? Security::newCaptcha('comment') : '';

// 说明：游客默认勾选“有新回复时邮件通知我”，取消勾选则服务端不会向该留言发送站长回复邮件提醒（逻辑见 index.php）。

/**
 * 递归渲染单条评论及其子回复。
 *
 * @param array<string,mixed> $c 评论记录
 * @param array<int,array<int,array<string,mixed>>> $childrenMap 父子映射
 * @param array<string,mixed> $post 所属文章
 * @param int $depth 当前嵌套深度
 * @param array<int,bool> $visited 已渲染评论 ID 集合（按引用传递，用于阻止异常父子环导致无限递归）
 * @return void
 */
function banqiao_render_comment(array $c, array $childrenMap, array $post, int $depth = 0, array &$visited = []): void
{
    $cid = (int) $c['id'];
    // 同一条评论只渲染一次：正常数据不会成环，此判断防止历史脏数据形成 A→B→A 父子环时递归不终止。
    if (isset($visited[$cid])) {
        return;
    }
    $visited[$cid] = true;
    $authorUrl = trim((string) $c['author_url']);
    // 游客评论头像：开启 Gravatar 且评论填写了有效邮箱时连接头像源，否则继续显示昵称首字符。
    $commentEmail = trim((string) ($c['author_email'] ?? ''));
    $commentGravatar = gravatar_enabled() ? gravatar_url($commentEmail, 68) : '';
    $replyLink = url(post_route($post), ['reply' => $cid]) . '#comment-form';
    ?>
    <li class="comment-item" id="comment-<?php echo $cid; ?>">
      <article class="comment-body glass-card">
        <header class="comment-head">
          <?php if ($commentGravatar !== ''): ?>
            <img class="comment-avatar comment-avatar-img" src="<?php echo e($commentGravatar); ?>" alt="" width="34" height="34" loading="lazy" referrerpolicy="no-referrer">
          <?php else: ?>
            <span class="comment-avatar" aria-hidden="true"><?php echo e(initial_char((string) $c['author_name'])); ?></span>
          <?php endif; ?>
          <div class="comment-author-wrap">
            <span class="comment-author">
              <?php if (preg_match('~^https?://~i', $authorUrl) === 1): ?>
                <a href="<?php echo e($authorUrl); ?>" target="_blank" rel="nofollow ugc noopener noreferrer"><?php echo e((string) $c['author_name']); ?></a>
              <?php else: ?>
                <?php echo e((string) $c['author_name']); ?>
              <?php endif; ?>
            <?php if (comment_is_author($c)): ?><span class="comment-author-badge">博主</span><?php endif; ?>
            </span>
            <time class="comment-time" datetime="<?php echo e(date('c', (int) strtotime((string) $c['created_at']))); ?>"><?php echo e(format_date((string) $c['created_at'], 'Y-m-d H:i')); ?></time>
          </div>
        </header>
        <div class="comment-text"><?php echo nl2br(e((string) $c['content'])); ?></div>
        <footer class="comment-foot">
          <a class="comment-reply-link" href="<?php echo e($replyLink); ?>">回复</a>
        </footer>
      </article>
      <?php
      $kids = $childrenMap[$cid] ?? [];
      if ($kids !== []) {
          // 前 4 层正常缩进；达到第 4 层后子孙回复继续渲染但平铺展示，避免深层回复被隐藏或手机端越缩越窄。
          $flat = $depth >= 4;
          echo $flat ? '<ol class="comment-children comment-children-flat">' : '<ol class="comment-children">';
          foreach ($kids as $kid) {
              banqiao_render_comment($kid, $childrenMap, $post, $flat ? $depth : $depth + 1, $visited);
          }
          echo '</ol>';
      }
      ?>
    </li>
    <?php
}
?>
<section class="comments-section glass-card" id="comments" aria-labelledby="comments-title">
  <div class="comments-head">
    <h2 id="comments-title">留言</h2>
    <span class="comments-count"><?php echo $commentTotal; ?> 条</span>
  </div>

  <!-- 留言列表区域：列表（或空状态）与分页包裹在一起，无刷新提交后由 comment.js 仅替换此区域内容，保持页面滚动位置不变。 -->
  <div class="comments-list-area" id="comments-list-area">
    <?php if (($childrenMap[0] ?? []) === []): ?>
      <p class="comments-empty">还没有留言，欢迎留下你的想法。</p>
    <?php else: ?>
      <ol class="comment-list">
        <?php $renderedCommentIds = []; ?>
        <?php foreach ($childrenMap[0] as $topComment): ?>
          <?php banqiao_render_comment($topComment, $childrenMap, $post, 0, $renderedCommentIds); ?>
        <?php endforeach; ?>
      </ol>
    <?php endif; ?>

    <?php if ($commentPages > 1): ?>
      <!-- 留言分页：每页 5 条顶层留言，超过后显示上一页/页码/下一页；翻页跳到留言区顶部。 -->
      <nav class="pagination comment-pagination" aria-label="留言分页">
        <?php if ($commentPage > 1): ?>
          <a class="page-link" href="<?php echo e(url($postRoute, ['comment_page' => $commentPage - 1]) . '#comments'); ?>">上一页</a>
        <?php endif; ?>
        <?php for ($commentPageNo = 1; $commentPageNo <= $commentPages; $commentPageNo++): ?>
          <?php if ($commentPageNo === $commentPage): ?>
            <span class="page-link is-current" aria-current="page"><?php echo $commentPageNo; ?></span>
          <?php else: ?>
            <a class="page-link" href="<?php echo e(url($postRoute, ['comment_page' => $commentPageNo]) . '#comments'); ?>"><?php echo $commentPageNo; ?></a>
          <?php endif; ?>
        <?php endfor; ?>
        <?php if ($commentPage < $commentPages): ?>
          <a class="page-link" href="<?php echo e(url($postRoute, ['comment_page' => $commentPage + 1]) . '#comments'); ?>">下一页</a>
        <?php endif; ?>
      </nav>
    <?php endif; ?>
  </div>

  <?php if (!$commentOpen): ?>
    <p class="comments-closed">这篇文章已关闭评论。</p>
  <?php else: ?>
    <div class="comment-form-wrap" id="comment-form-wrap">
      <h3 class="comment-form-title"><?php echo $replyTarget !== null ? '回复 @' . e((string) $replyTarget['author_name']) : '发表留言'; ?></h3>
      <?php if ($replyTarget !== null): ?>
        <p class="reply-notice">正在回复 <?php echo e((string) $replyTarget['author_name']); ?>，<a href="<?php echo e(url($postRoute) . '#comment-form'); ?>">取消回复</a></p>
      <?php endif; ?>
      <form class="comment-form" id="comment-form" method="post" action="<?php echo e(url('comment')); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="post_id" value="<?php echo (int) $post['id']; ?>">
        <input type="hidden" name="parent_id" value="<?php echo $replyTarget !== null ? (int) $replyTarget['id'] : 0; ?>">
        <div class="hp-field" aria-hidden="true">
          <label for="comment-hp">请勿填写此项</label>
          <input id="comment-hp" name="hp" type="text" tabindex="-1" autocomplete="off">
        </div>
        <div class="form-grid">
          <?php if ($isAdminCommenter): ?>
            <!-- 管理员留言身份提示：已登录管理员直接显示“管理员已登录”，昵称、邮箱与网站地址均由服务端自动填充。 -->
            <div class="form-field form-field-full comment-identity">
              <span class="comment-identity-label">当前身份</span>
              <p class="comment-identity-note">管理员已登录</p>
            </div>
          <?php else: ?>
            <div class="form-field">
              <label for="comment-author">昵称 <span class="required" aria-hidden="true">*</span></label>
              <input id="comment-author" name="author_name" type="text" required minlength="2" maxlength="40" autocomplete="nickname" placeholder="怎么称呼你">
            </div>
            <div class="form-field">
              <label for="comment-email">邮箱（不公开）</label>
              <input id="comment-email" name="author_email" type="email" maxlength="120" autocomplete="email" placeholder="用于识别头像，不会公开">
            </div>
            <!-- 游客网站字段：管理员登录后当前网站地址自动作为留言网站，无需重复填写，因此仅在游客状态下显示。 -->
            <div class="form-field form-field-full">
              <label for="comment-url">网站（可选）</label>
              <input id="comment-url" name="author_url" type="url" maxlength="200" autocomplete="url" placeholder="https://example.com">
            </div>
          <?php endif; ?>
          <?php if (!$isAdminCommenter): ?>
            <!-- 游客回复邮件通知选项：默认勾选，取消勾选后站长回复该留言将不发送邮件提醒；管理员留言不显示该选项。 -->
            <div class="comment-notify-field form-field-full">
              <label class="comment-notify-option" for="comment-notify">
                <input id="comment-notify" name="notify_reply" type="checkbox" value="1" checked>
                <span>有新回复时邮件通知我</span>
              </label>
            </div>
          <?php endif; ?>
          <div class="form-field form-field-full">
            <label for="comment-content">留言内容 <span class="required" aria-hidden="true">*</span></label>
            <textarea id="comment-content" name="content" rows="5" required minlength="2" maxlength="1000" placeholder="友善交流，说说你的看法…"></textarea>
          </div>
          <?php if ($commentCaptchaRequired): ?>
            <?php // 评论验证码：输入框与内联 SVG 图形验证码左右排列，提交后一次性校验，刷新页面自动换新图。 ?>
            <div class="form-field form-field-full">
              <label for="comment-captcha">验证码 <span class="required" aria-hidden="true">*</span></label>
              <div class="captcha-field">
                <input id="comment-captcha" name="captcha" type="text" required maxlength="4" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="请输入右侧验证码">
                <img class="captcha-image" src="<?php echo e($commentCaptchaImage); ?>" alt="评论验证码" width="120" height="40">
              </div>
            </div>
          <?php endif; ?>
        </div>
        <div class="form-actions">
          <button class="glass-btn glass-btn-primary" type="submit">发表留言</button>
          <?php if ($commentFlashes !== []): ?>
            <!-- 留言提交结果提示：紧邻“发表留言”按钮显示成功、失败、验证码错误或违禁拦截等提示，复用 flash-item 配色并按类型显示。 -->
            <div class="comment-form-feedback" role="status" aria-live="polite">
              <?php foreach ($commentFlashes as $fl): ?>
                <p class="flash-item flash-<?php echo e((string) $fl['type']); ?>"><?php echo e((string) $fl['msg']); ?></p>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
          <span class="form-hint"><?php echo $isAdminCommenter ? '已登录管理员，留言将直接发布。' : (setting('comment_moderation', '1') === '1' ? '留言需经作者审核后显示。' : '提交后将立即显示。'); ?></span>
        </div>
      </form>
    </div>
  <?php endif; ?>
</section>