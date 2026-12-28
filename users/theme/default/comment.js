/**
 * 前台文章页留言无刷新提交脚本（comment.js）。
 *
 * 职责：
 * 1. 拦截 #comment-form 提交，使用 fetch 异步 POST 到原表单地址；
 * 2. 在“发表留言”按钮旁的 .comment-form-feedback 中显示成功、失败、验证码错误或违禁拦截提示；
 * 3. 直接发布的留言提交成功后，仅拉取并替换留言列表与分页区域，保持页面滚动位置不变；
 * 4. 图形验证码场景下，使用服务端返回的新验证码刷新图片并清空验证码输入框；
 * 5. 提交成功后重置回复目标（parent_id 归零、标题恢复“发表留言”、移除回复提示），避免下一条留言误当作回复上一条评论。
 * 兼容策略：浏览器不支持 fetch/FormData 或脚本未加载时，表单仍按原 POST 跳转方式提交。
 */
(function () {
  'use strict';

  var form = document.getElementById('comment-form');
  if (!form) {
    return;
  }
  // 仅在支持 fetch、FormData、DOMParser 的浏览器中启用无刷新提交，避免旧浏览器脚本报错。
  if (typeof window.fetch !== 'function' || typeof window.FormData !== 'function' || typeof window.DOMParser !== 'function') {
    return;
  }

  var button = form.querySelector('button[type="submit"]');
  var contentInput = form.querySelector('#comment-content');
  var captchaInput = form.querySelector('#comment-captcha');
  var captchaImage = form.querySelector('.captcha-image');
  var originalLabel = button ? button.textContent : '';
  var submitting = false;

  /**
   * 获取或创建留言提交反馈容器：始终位于“发表留言”按钮正后方，使提示就近显示在按钮旁。
   *
   * @returns {HTMLElement} 反馈容器
   */
  function ensureFeedback() {
    var holder = form.querySelector('.comment-form-feedback');
    if (holder) {
      return holder;
    }
    holder = document.createElement('div');
    holder.className = 'comment-form-feedback';
    holder.setAttribute('role', 'status');
    holder.setAttribute('aria-live', 'polite');
    if (button && button.parentNode) {
      button.insertAdjacentElement('afterend', holder);
    } else {
      form.appendChild(holder);
    }
    return holder;
  }

  /**
   * 在按钮旁显示单条留言提交结果提示。
   *
   * @param {string} type 提示类型：success 或 error
   * @param {string} message 提示文本
   * @returns {void}
   */
  function setFeedback(type, message) {
    var holder = ensureFeedback();
    holder.textContent = '';
    var item = document.createElement('p');
    item.className = 'flash-item ' + (type === 'success' ? 'flash-success' : 'flash-error');
    item.textContent = message;
    holder.appendChild(item);
  }

  /**
   * 使用服务端返回的新验证码刷新页面验证码图片并清空输入框。
   *
   * @param {Object} data 服务端 JSON 响应
   * @returns {void}
   */
  function refreshCaptcha(data) {
    if (data && typeof data.captchaImage === 'string' && data.captchaImage !== '' && captchaImage) {
      captchaImage.src = data.captchaImage;
      if (captchaInput) {
        captchaInput.value = '';
      }
    }
  }

  /**
   * 提交成功后清除回复目标状态：隐藏字段 parent_id 归零、标题恢复“发表留言”并移除“正在回复”提示。
   *
   * @returns {void}
   */
  function resetReplyTarget() {
    var parentInput = form.querySelector('input[name="parent_id"]');
    if (parentInput) {
      parentInput.value = '0';
    }
    var wrap = document.getElementById('comment-form-wrap');
    if (wrap) {
      var title = wrap.querySelector('.comment-form-title');
      if (title) {
        title.textContent = '发表留言';
      }
      var notice = wrap.querySelector('.reply-notice');
      if (notice && notice.parentNode) {
        notice.parentNode.removeChild(notice);
      }
    }
  }

  /**
   * 局部刷新留言列表区域：拉取指定留言页的完整页面，仅替换 #comments-list-area 与留言数量，不重载文章页。
   *
   * @param {string} pageUrl 文章地址
   * @param {number} page 需要显示的留言页码
   * @returns {Promise<void>} 刷新结束
   */
  async function refreshComments(pageUrl, page) {
    try {
      var target = new URL(pageUrl, window.location.href);
      target.hash = '';
      target.searchParams.set('comment_page', String(page));
      var response = await fetch(target.href, {
        method: 'GET',
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      });
      if (!response.ok) {
        return;
      }
      var html = await response.text();
      var doc = new DOMParser().parseFromString(html, 'text/html');
      var section = document.getElementById('comments');
      var newSection = doc.getElementById('comments');
      if (!section || !newSection) {
        return;
      }
      var oldArea = section.querySelector('#comments-list-area');
      var newArea = newSection.querySelector('#comments-list-area');
      // 提交表单作为视觉锚点：替换留言列表前后记录其视口位置，若列表变高或变矮则补偿滚动，保证表单和按钮看起来原地不动。
      var anchor = document.getElementById('comment-form');
      var anchorTopBefore = anchor ? anchor.getBoundingClientRect().top : null;
      if (oldArea && newArea) {
        oldArea.innerHTML = newArea.innerHTML;
      }
      // 同步留言区标题数量与文章元信息中的留言总数。
      var newCountText = newSection.querySelector('.comments-count') ? newSection.querySelector('.comments-count').textContent : '';
      var oldCount = section.querySelector('.comments-count');
      if (oldCount && newCountText !== '') {
        oldCount.textContent = newCountText;
      }
      var postCount = document.querySelector('.single-head .post-comment-count');
      if (postCount && newCountText !== '') {
        postCount.textContent = newCountText.replace('条', '条留言');
      }
      if (anchor && anchorTopBefore !== null) {
        var anchorDelta = anchor.getBoundingClientRect().top - anchorTopBefore;
        if (Math.abs(anchorDelta) > 0.5) {
          // 站点全局开启 scroll-behavior: smooth，补偿滚动时临时切为 auto，避免列表刷新后出现平滑滑动造成的“弹一下”。
          var rootStyle = document.documentElement.style;
          var prevScrollBehavior = rootStyle.scrollBehavior;
          rootStyle.scrollBehavior = 'auto';
          window.scrollBy(0, anchorDelta);
          rootStyle.scrollBehavior = prevScrollBehavior;
        }
      }
    } catch (error) {
      // 留言已经成功提交，局部列表刷新失败时静默忽略，保留按钮旁的成功提示，不误报提交失败。
    }
  }

  form.addEventListener('submit', async function (event) {
    // 提交过程中阻止重复点击或重复回车，避免同一留言写入多次。
    if (submitting) {
      event.preventDefault();
      return;
    }
    event.preventDefault();
    submitting = true;
    if (button) {
      button.disabled = true;
      button.textContent = '发表中…';
    }

    try {
      var response = await fetch(form.action, {
        method: 'POST',
        body: new FormData(form),
        credentials: 'same-origin',
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          'Accept': 'application/json'
        }
      });
      var data = await response.json();
      refreshCaptcha(data);
      if (data && data.ok === true) {
        setFeedback('success', String(data.message || '留言发表成功。'));
        if (contentInput) {
          contentInput.value = '';
        }
        // 本条回复已成功提交：立即恢复为普通新留言状态，避免后续发表被继续当作回复同一条评论。
        resetReplyTarget();
        // 留言已直接发布：仅替换留言列表到对应页面，不修改页面滚动位置，避免发表后页面弹动。
        if (data.status === 'approved' && data.pageUrl && data.page > 0) {
          await refreshComments(data.pageUrl, Number(data.page));
        }
        return;
      }
      setFeedback('error', String((data && data.message) || '留言提交失败，请稍后重试。'));
    } catch (error) {
      setFeedback('error', '留言提交失败，请检查网络后重试。');
    } finally {
      submitting = false;
      if (button) {
        button.disabled = false;
        button.textContent = originalLabel;
      }
    }
  });
})();