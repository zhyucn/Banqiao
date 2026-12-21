/**
 * Banqiao 前台渐进增强脚本。
 *
 * 不依赖第三方库；所有 DOM 节点都先检查存在再操作。
 */

(function () {
    'use strict';

    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function createBackToTop() {
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'to-top';
        button.setAttribute('aria-label', '返回页面顶部');
        button.innerHTML = '<svg class="icon" viewBox="0 0 24 24" width="24" height="24" fill="none" '
            + 'stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" '
            + 'aria-hidden="true" focusable="false"><path d="M12 19V5m-6 6 6-6 6 6"/></svg>';

        function toggleVisibility() {
            var visible = window.scrollY > 520;
            button.classList.toggle('is-visible', visible);
            button.tabIndex = visible ? 0 : -1;
            button.setAttribute('aria-hidden', visible ? 'false' : 'true');
        }

        button.addEventListener('click', function () {
            window.scrollTo({ top: 0, behavior: reduceMotion ? 'auto' : 'smooth' });
            var main = document.getElementById('main-content');
            if (main) {
                main.focus({ preventScroll: true });
            }
        });

        document.body.appendChild(button);
        toggleVisibility();
        window.addEventListener('scroll', toggleVisibility, { passive: true });
    }

    function enhanceCommentForm() {
        var textarea = document.getElementById('comment-content');
        var counter = document.querySelector('[data-comment-counter]');
        if (!textarea || !counter) {
            return;
        }
        function update() {
            counter.textContent = String(textarea.value.length);
        }
        textarea.addEventListener('input', update);
        update();
    }

    function enhanceCommentMailReply() {
        var email = document.getElementById('comment-email');
        var option = document.querySelector('[data-comment-mail-option]');
        if (!email || !option) {
            return;
        }
        function sync() {
            option.hidden = email.value.trim() === '';
        }
        email.addEventListener('input', sync);
        email.addEventListener('change', sync);
        sync();
    }

    function enhanceCommentReply() {
        var parentInput = document.getElementById('comment-parent-id');
        var replyTarget = document.querySelector('[data-comment-reply-target]');
        var replyName = document.querySelector('[data-comment-reply-target-name]');
        var content = document.getElementById('comment-content');
        if (!parentInput || !replyTarget || !replyName || !content) {
            return;
        }
        var cancel = replyTarget.querySelector('[data-comment-reply-cancel]');

        document.addEventListener('click', function (event) {
            var link = event.target.closest ? event.target.closest('[data-comment-reply-id]') : null;
            if (!link) {
                return;
            }
            event.preventDefault();
            parentInput.value = link.getAttribute('data-comment-reply-id') || '';
            replyName.textContent = link.getAttribute('data-comment-reply-name') || '';
            replyTarget.hidden = false;
            replyTarget.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'center' });
            content.focus({ preventScroll: true });
        });

        if (cancel) {
            cancel.addEventListener('click', function (event) {
                event.preventDefault();
                parentInput.value = '';
                replyName.textContent = '';
                replyTarget.hidden = true;
                content.focus({ preventScroll: true });
            });
        }
    }

    function enableAvatarFallback() {
        var images = document.querySelectorAll('.gravatar-image');
        Array.prototype.forEach.call(images, function (image) {
            var fallbacks = [];
            try {
                fallbacks = JSON.parse(image.getAttribute('data-fallback-srcs') || '[]');
            } catch (error) {
                fallbacks = [];
            }
            var fallbackIndex = 0;
            function hideBrokenImage() {
                if (fallbackIndex < fallbacks.length) {
                    image.src = fallbacks[fallbackIndex];
                    fallbackIndex += 1;
                    return;
                }
                image.classList.add('is-unavailable');
                if (image.parentElement) {
                    image.parentElement.classList.add('is-unavailable');
                }
            }
            image.addEventListener('error', hideBrokenImage);
            if (image.complete && image.naturalWidth === 0) {
                hideBrokenImage();
            }
        });
    }

    function scrollHeatmapToLatest() {
        var scroller = document.querySelector('.heatmap-scroll');
        if (!scroller) {
            return;
        }
        scroller.scrollLeft = scroller.scrollWidth;
    }

    function enhanceCaptchaRefresh() {
        var images = document.querySelectorAll('[data-captcha-image]');
        Array.prototype.forEach.call(images, function (image) {
            var scope = image.getAttribute('data-captcha-scope') || '';
            var button = document.querySelector('[data-captcha-refresh="' + scope + '"]');
            var input = document.getElementById(scope + '-captcha');
            if (!button) {
                return;
            }
            var base = image.getAttribute('data-captcha-src') || image.src;
            button.addEventListener('click', function () {
                var separator = base.indexOf('?') === -1 ? '?' : '&';
                image.src = base + separator + 't=' + Date.now();
                if (input) {
                    input.value = '';
                    input.focus({ preventScroll: true });
                }
            });
        });
    }

    if (document.getElementById('main-content')) {
        createBackToTop();
    }
    enhanceCommentForm();
    enhanceCommentMailReply();
    enhanceCommentReply();
    enableAvatarFallback();
    scrollHeatmapToLatest();
    enhanceCaptchaRefresh();
}());
