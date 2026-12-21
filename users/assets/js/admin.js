/**
 * Banqiao 后台交互：移动端导航、危险操作确认、Tiptap 初始化。
 */

(function () {
    'use strict';

    var body = document.body;
    var menuToggle = document.querySelector('[data-admin-menu]');
    var overlay = document.querySelector('[data-admin-overlay]');
    var sidebar = document.getElementById('admin-sidebar');

    function setNavigation(open) {
        body.classList.toggle('admin-nav-open', open);
        if (menuToggle) {
            menuToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
        if (overlay) {
            overlay.tabIndex = open ? 0 : -1;
        }
        if (sidebar) {
            sidebar.setAttribute('aria-hidden', open || window.innerWidth > 900 ? 'false' : 'true');
        }
    }

    if (menuToggle && sidebar) {
        menuToggle.addEventListener('click', function () {
            setNavigation(!body.classList.contains('admin-nav-open'));
        });
    }
    if (overlay) {
        overlay.addEventListener('click', function () {
            setNavigation(false);
        });
    }
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && body.classList.contains('admin-nav-open')) {
            setNavigation(false);
            if (menuToggle) {
                menuToggle.focus();
            }
        }
    });
    window.addEventListener('resize', function () {
        if (window.innerWidth > 900 && body.classList.contains('admin-nav-open')) {
            setNavigation(false);
        }
    });

    // 所有带 data-confirm 的表单在提交前二次确认。
    var confirmForms = document.querySelectorAll('form[data-confirm]');
    Array.prototype.forEach.call(confirmForms, function (form) {
        form.addEventListener('submit', function (event) {
            var message = form.getAttribute('data-confirm') || '确定执行此操作吗？';
            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
    });
    var confirmButtons = document.querySelectorAll('button[data-confirm]');
    Array.prototype.forEach.call(confirmButtons, function (button) {
        button.addEventListener('click', function (event) {
            var message = button.getAttribute('data-confirm') || '确定执行此操作吗？';
            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
    });

    var postForm = document.getElementById('post-form');
    if (postForm) {
        document.addEventListener('keydown', function (event) {
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
                event.preventDefault();
                if (typeof postForm.requestSubmit === 'function') {
                    postForm.requestSubmit();
                } else {
                    postForm.submit();
                }
            }
        });
    }

    function initializeEditor() {
        var host = document.getElementById('post-editor');
        var fallback = document.getElementById('post-content');
        if (!host || !fallback) {
            return;
        }

        if (!window.BanqiaoTiptap || typeof window.BanqiaoTiptap.createEditor !== 'function') {
            host.hidden = true;
            fallback.hidden = false;
            return;
        }

        var uploadUrl = host.getAttribute('data-upload-url') || '';
        var aiImageUrl = host.getAttribute('data-ai-image-url') || '';
        var uploadImage = function (file) {
            if (!uploadUrl) {
                return Promise.reject(new Error('图片上传地址不可用，请刷新页面后重试。'));
            }
            var body = new FormData();
            body.append('file', file);
            return window.fetch(uploadUrl, {
                method: 'POST',
                body: body,
                credentials: 'same-origin'
            }).then(function (response) {
                return response.json().catch(function () {
                    return {};
                }).then(function (data) {
                    if (!response.ok || !data || !data.ok || !data.url) {
                        throw new Error(data && data.message ? data.message : '图片上传失败，请稍后重试。');
                    }
                    return data.url;
                });
            });
        };
        var generateAiImage = aiImageUrl
            ? function (payload) {
                var titleInput = document.getElementById('post-title');
                var excerptInput = document.getElementById('post-excerpt');
                return window.fetch(aiImageUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        title: titleInput ? titleInput.value : '',
                        excerpt: excerptInput ? excerptInput.value : '',
                        content: payload && payload.content ? payload.content : ''
                    })
                }).then(function (response) {
                    return response.json().catch(function () {
                        return {};
                    }).then(function (data) {
                        if (!response.ok || !data || !data.ok || !data.url) {
                            throw new Error(data && data.message ? data.message : 'AI 配图生成失败，请稍后重试。');
                        }
                        return data;
                    });
                });
            }
            : null;

        try {
            var editor = window.BanqiaoTiptap.createEditor(host, {
                content: fallback.value || '',
                placeholder: host.getAttribute('data-editor-placeholder') || '开始写作…',
                uploadImage: uploadImage,
                generateAiImage: generateAiImage,
                onUpdate: function (html) {
                    fallback.value = html;
                }
            });

            var syncValue = function () {
                fallback.value = editor.getHTML();
            };
            syncValue();

            host.classList.add('is-ready');
            fallback.hidden = true;
            fallback.required = false;
            fallback.setAttribute('aria-hidden', 'true');

            if (postForm) {
                postForm.addEventListener('submit', syncValue);
            }
        } catch (error) {
            host.hidden = true;
            fallback.hidden = false;
            fallback.required = true;
            fallback.removeAttribute('aria-hidden');
            if (window.console && typeof window.console.error === 'function') {
                window.console.error('编辑器初始化失败，已切换到基础编辑器。', error);
            }
        }
    }

    function enableAvatarFallback() {
        var images = document.querySelectorAll('.admin-avatar .gravatar-image');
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
            }
            image.addEventListener('error', hideBrokenImage);
            if (image.complete && image.naturalWidth === 0) {
                hideBrokenImage();
            }
        });
    }

    function enableRangeOutputs() {
        var inputs = document.querySelectorAll('input[type="range"][data-range-output]');
        Array.prototype.forEach.call(inputs, function (input) {
            var output = document.getElementById(input.getAttribute('data-range-output') || '');
            if (!output) {
                return;
            }
            var unit = input.getAttribute('data-range-unit') || '';
            var sync = function () {
                output.textContent = input.value + unit;
            };
            input.addEventListener('input', sync);
            input.addEventListener('change', sync);
            sync();
        });
    }

    function enableLevers() {
        var groups = document.querySelectorAll('[data-lever-control]');
        Array.prototype.forEach.call(groups, function (group) {
            var inputs = group.querySelectorAll('input[type="radio"]');
            var sync = function () {
                var index = 0;
                Array.prototype.forEach.call(inputs, function (input, position) {
                    if (input.checked) {
                        index = position;
                    }
                });
                group.style.setProperty('--lever-index', String(index));
            };
            Array.prototype.forEach.call(inputs, function (input) {
                input.addEventListener('change', sync);
            });
            sync();
        });
    }

    function enableSettingsTabs() {
        var tabLists = document.querySelectorAll('[data-settings-tabs]');
        Array.prototype.forEach.call(tabLists, function (tabList) {
            var tabs = tabList.querySelectorAll('[data-settings-tab]');
            var form = tabList.closest('form');
            if (!tabs.length) {
                return;
            }
            var clearFlashes = function () {
                var flashRoot = form || document;
                var flashes = flashRoot.querySelectorAll('.form-actions-flashes, .admin-link-flashes');
                Array.prototype.forEach.call(flashes, function (flash) {
                    if (flash.parentNode) {
                        flash.parentNode.removeChild(flash);
                    }
                });
            };
            var activate = function (name, updateHistory, focusTab) {
                var previous = tabList.querySelector('[data-settings-tab].is-active');
                var previousName = previous ? previous.getAttribute('data-settings-tab') : '';
                var selected = null;
                Array.prototype.forEach.call(tabs, function (tab) {
                    var active = tab.getAttribute('data-settings-tab') === name;
                    tab.classList.toggle('is-active', active);
                    tab.setAttribute('aria-selected', active ? 'true' : 'false');
                    if (active) {
                        selected = tab;
                    }
                });
                if (!selected) {
                    return;
                }
                if (name !== previousName) {
                    clearFlashes();
                }
                var panels = document.querySelectorAll('[data-tab-panel]');
                Array.prototype.forEach.call(panels, function (panel) {
                    panel.hidden = panel.getAttribute('data-tab-panel') !== name;
                });
                var input = form ? form.querySelector('input[name="active_tab"]') : null;
                if (input) {
                    input.value = name;
                }
                if (updateHistory && window.history && typeof window.history.replaceState === 'function') {
                    var nextUrl = new URL(window.location.href);
                    nextUrl.searchParams.set('tab', name);
                    window.history.replaceState(null, '', nextUrl.toString());
                }
                if (focusTab) {
                    selected.focus();
                }
            };
            Array.prototype.forEach.call(tabs, function (tab, index) {
                tab.addEventListener('click', function (event) {
                    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) {
                        return;
                    }
                    event.preventDefault();
                    activate(tab.getAttribute('data-settings-tab') || '', true, false);
                });
                tab.addEventListener('keydown', function (event) {
                    var direction = event.key === 'ArrowRight' ? 1 : (event.key === 'ArrowLeft' ? -1 : 0);
                    if (direction === 0) {
                        return;
                    }
                    event.preventDefault();
                    var next = tabs[(index + direction + tabs.length) % tabs.length];
                    activate(next.getAttribute('data-settings-tab') || '', true, true);
                });
            });
        });
    }

    function enableSidebarCardOrder() {
        var containers = document.querySelectorAll('[data-sidebar-card-order]');
        Array.prototype.forEach.call(containers, function (container) {
            var list = container.querySelector('.sidebar-card-order-list');
            var input = container.querySelector('input[name="sidebar_card_order"]');
            if (!list || !input) {
                return;
            }
            var dragged = null;
            var getItems = function () {
                return Array.prototype.slice.call(list.querySelectorAll('[data-sidebar-card-key]'));
            };
            var sync = function () {
                var items = getItems();
                input.value = items.map(function (item) {
                    return item.getAttribute('data-sidebar-card-key') || '';
                }).join(',');
                Array.prototype.forEach.call(items, function (item, index) {
                    var number = item.querySelector('.sidebar-card-order-number');
                    if (number) {
                        number.textContent = String(index + 1);
                    }
                });
            };
            var stopAnimations = function () {
                Array.prototype.forEach.call(getItems(), function (item) {
                    if (item._orderAnimation && typeof item._orderAnimation.cancel === 'function') {
                        item._orderAnimation.cancel();
                    }
                    item._orderAnimation = null;
                });
            };
            var animateReorder = function (mutate) {
                var positions = new Map();
                getItems().forEach(function (item) {
                    positions.set(item, item.getBoundingClientRect().top);
                });
                mutate();
                stopAnimations();
                getItems().forEach(function (item) {
                    if (item === dragged || !positions.has(item)) {
                        return;
                    }
                    var delta = positions.get(item) - item.getBoundingClientRect().top;
                    if (Math.abs(delta) < 0.5 || typeof item.animate !== 'function') {
                        return;
                    }
                    item._orderAnimation = item.animate(
                        [{ transform: 'translateY(' + delta + 'px)' }, { transform: 'translateY(0)' }],
                        { duration: 180, easing: 'cubic-bezier(0.2, 0.75, 0.25, 1)' }
                    );
                });
            };
            var findInsertionPoint = function (clientY) {
                var items = getItems();
                var i;
                for (i = 0; i < items.length; i++) {
                    if (items[i] === dragged) {
                        continue;
                    }
                    var rect = items[i].getBoundingClientRect();
                    if (clientY < rect.top + rect.height / 2) {
                        return { item: items[i], after: false };
                    }
                }
                for (i = items.length - 1; i >= 0; i--) {
                    if (items[i] !== dragged) {
                        return { item: items[i], after: true };
                    }
                }
                return null;
            };
            var finishDrag = function () {
                if (dragged) {
                    dragged.classList.remove('is-dragging');
                }
                dragged = null;
                sync();
            };
            Array.prototype.forEach.call(getItems(), function (item) {
                item.addEventListener('dragstart', function (event) {
                    dragged = item;
                    item.classList.add('is-dragging');
                    if (event.dataTransfer) {
                        event.dataTransfer.effectAllowed = 'move';
                        try {
                            event.dataTransfer.setData('text/plain', item.getAttribute('data-sidebar-card-key') || '');
                        } catch (error) {
                            // Some browsers reject custom drag data; the sortable DOM still works.
                        }
                    }
                });
                item.addEventListener('dragend', function () {
                    finishDrag();
                });
            });
            list.addEventListener('dragover', function (event) {
                if (!dragged) {
                    return;
                }
                event.preventDefault();
                if (event.dataTransfer) {
                    event.dataTransfer.dropEffect = 'move';
                }
                var point = findInsertionPoint(event.clientY);
                if (!point) {
                    return;
                }
                if (
                    (point.after && dragged.previousElementSibling === point.item)
                    || (!point.after && dragged.nextElementSibling === point.item)
                ) {
                    return;
                }
                var reference = point.after ? point.item.nextElementSibling : point.item;
                if (reference === dragged) {
                    return;
                }
                animateReorder(function () {
                    list.insertBefore(dragged, reference);
                });
                sync();
            });
            list.addEventListener('drop', function (event) {
                if (!dragged) {
                    return;
                }
                event.preventDefault();
                finishDrag();
            });
            sync();
        });
    }

    function enableFriendLinkOrder() {
        var list = document.querySelector('.admin-link-list');
        var input = document.querySelector('input[name="link_order"]');
        if (!list || !input) {
            return;
        }
        var dragged = null;
        var getItems = function () {
            return Array.prototype.slice.call(list.querySelectorAll('[data-friend-link-id]'));
        };
        var clearDropTargets = function () {
            Array.prototype.forEach.call(getItems(), function (item) {
                item.classList.remove('is-drop-target');
            });
        };
        var sync = function () {
            input.value = getItems().map(function (item) {
                return item.getAttribute('data-friend-link-id') || '';
            }).join(',');
        };
        Array.prototype.forEach.call(getItems(), function (item) {
            item.addEventListener('dragstart', function (event) {
                dragged = item;
                item.classList.add('is-dragging');
                if (event.dataTransfer) {
                    event.dataTransfer.effectAllowed = 'move';
                    try {
                        event.dataTransfer.setData('text/plain', item.getAttribute('data-friend-link-id') || '');
                    } catch (error) {
                        // Some browsers reject custom drag data; the sortable DOM still works.
                    }
                }
            });
            item.addEventListener('dragover', function (event) {
                if (!dragged || dragged === item) {
                    return;
                }
                event.preventDefault();
                if (event.dataTransfer) {
                    event.dataTransfer.dropEffect = 'move';
                }
                item.classList.add('is-drop-target');
            });
            item.addEventListener('dragleave', function (event) {
                if (!event.relatedTarget || !item.contains(event.relatedTarget)) {
                    item.classList.remove('is-drop-target');
                }
            });
            item.addEventListener('drop', function (event) {
                if (!dragged || dragged === item) {
                    return;
                }
                event.preventDefault();
                var rect = item.getBoundingClientRect();
                if (event.clientY >= rect.top + rect.height / 2) {
                    list.insertBefore(dragged, item.nextElementSibling);
                } else {
                    list.insertBefore(dragged, item);
                }
                dragged.classList.remove('is-dragging');
                dragged = null;
                clearDropTargets();
                sync();
            });
            item.addEventListener('dragend', function () {
                item.classList.remove('is-dragging');
                clearDropTargets();
                dragged = null;
                sync();
            });
        });
        sync();
    }

    function enableAppearancePreview() {
        var preview = document.querySelector('[data-appearance-preview]');
        if (!preview) {
            return;
        }
        var form = preview.closest('form');
        if (!form) {
            return;
        }
        var colorVariables = {
            theme_bg_color: '--pv-bg',
            theme_color_text: '--pv-text',
            theme_color_muted: '--pv-muted',
            theme_color_primary: '--pv-primary',
            theme_color_primary_dark: '--pv-primary-dark',
            theme_color_accent: '--pv-accent',
        };
        var valueOf = function (name) {
            var input = form.querySelector('[name="' + name + '"]');
            return input ? input.value : '';
        };
        var sync = function () {
            Object.keys(colorVariables).forEach(function (name) {
                var value = valueOf(name);
                if (value !== '') {
                    preview.style.setProperty(colorVariables[name], value);
                }
            });
            preview.style.setProperty('--pv-card-opacity', valueOf('theme_card_opacity'));
            preview.style.setProperty('--pv-blur', valueOf('theme_glass_blur') + 'px');
            preview.style.setProperty('--pv-radius', valueOf('theme_card_radius') + 'px');
        };
        form.addEventListener('input', sync);
        form.addEventListener('change', sync);
        sync();
    }

    function enablePseudoStaticRules() {
        var container = document.querySelector('[data-pseudo-static-rules]');
        if (!container) {
            return;
        }
        var radios = container.querySelectorAll('input[name="pseudo_static_server"]');
        var panels = container.querySelectorAll('[data-pseudo-static-rule]');
        var sync = function () {
            var checked = container.querySelector('input[name="pseudo_static_server"]:checked');
            var value = checked ? checked.value : '';
            Array.prototype.forEach.call(panels, function (panel) {
                panel.hidden = panel.getAttribute('data-pseudo-static-rule') !== value;
            });
        };
        Array.prototype.forEach.call(radios, function (radio) {
            radio.addEventListener('change', sync);
        });
        var copyWithFallback = function (text, done) {
            var area = document.createElement('textarea');
            area.value = text;
            area.style.position = 'fixed';
            area.style.opacity = '0';
            document.body.appendChild(area);
            area.select();
            try {
                document.execCommand('copy');
                done();
            } catch (error) {
                // Clipboard access can be unavailable in restricted browsers.
            }
            document.body.removeChild(area);
        };
        Array.prototype.forEach.call(container.querySelectorAll('[data-copy-pseudo-rule]'), function (button) {
            button.addEventListener('click', function () {
                var panel = button.closest('[data-pseudo-static-rule]');
                var code = panel ? panel.querySelector('code') : null;
                if (!code) {
                    return;
                }
                var text = code.textContent || '';
                var done = function () {
                    var original = button.textContent;
                    button.textContent = '已复制';
                    window.setTimeout(function () {
                        button.textContent = original;
                    }, 1600);
                };
                if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                    navigator.clipboard.writeText(text).then(done).catch(function () {
                        copyWithFallback(text, done);
                    });
                } else {
                    copyWithFallback(text, done);
                }
            });
        });
        sync();
    }

    function enablePseudoStaticPresets() {
        var root = document.querySelector('[data-pseudo-settings]');
        if (!root) {
            return;
        }
        var input = root.querySelector('[data-pseudo-post-pattern]');
        if (!input) {
            return;
        }
        var recommendedPattern = root.getAttribute('data-pseudo-recommended') || '';
        var applyPreset = function (radio) {
            if (!radio.checked) {
                return;
            }
            input.value = radio.value === 'recommended' ? recommendedPattern : '';
            input.dispatchEvent(new Event('input', { bubbles: true }));
        };
        Array.prototype.forEach.call(root.querySelectorAll('input[name="pseudo_static_style"]'), function (radio) {
            radio.addEventListener('click', function () {
                applyPreset(radio);
            });
            radio.addEventListener('change', function () {
                applyPreset(radio);
            });
        });
        var checked = root.querySelector('input[name="pseudo_static_style"]:checked');
        if (checked && checked.value === 'recommended' && input.value.trim() === '') {
            input.value = recommendedPattern;
        }
    }

    function enableGravatarSourcePicker() {
        var root = document.querySelector('[data-gravatar-settings]');
        if (!root) {
            return;
        }
        var radios = root.querySelectorAll('input[name="gravatar_source_mode"]');
        var customField = root.querySelector('[data-gravatar-custom]');
        if (!radios.length || !customField) {
            return;
        }
        var sync = function () {
            var checked = root.querySelector('input[name="gravatar_source_mode"]:checked');
            customField.hidden = !checked || checked.value !== 'custom';
        };
        Array.prototype.forEach.call(radios, function (radio) {
            radio.addEventListener('change', sync);
        });
        sync();
    }

    function enableSlugLowercase() {
        var inputs = document.querySelectorAll('[data-lowercase-slug]');
        Array.prototype.forEach.call(inputs, function (input) {
            var normalize = function () {
                var lower = input.value.toLowerCase();
                if (lower === input.value) {
                    return;
                }
                var start = input.selectionStart;
                var end = input.selectionEnd;
                input.value = lower;
                if (document.activeElement === input && start !== null && end !== null && typeof input.setSelectionRange === 'function') {
                    input.setSelectionRange(Math.min(start, lower.length), Math.min(end, lower.length));
                }
            };
            input.addEventListener('input', normalize);
            input.addEventListener('change', normalize);
            normalize();
        });
    }

    function enablePostTagPicker() {
        var input = document.getElementById('post-tags');
        var picker = document.querySelector('[data-post-tag-picker]');
        if (!input || !picker) {
            return;
        }
        var buttons = picker.querySelectorAll('[data-post-tag-option]');
        var maxTags = 8;
        var splitTags = function () {
            var names = [];
            input.value.split(/[,，]+/).forEach(function (part) {
                var name = part.trim().replace(/\s+/g, ' ');
                if (name !== '') {
                    names.push(name);
                }
            });
            return names;
        };
        var findTag = function (names, name) {
            var key = name.toLowerCase();
            for (var i = 0; i < names.length; i++) {
                if (names[i].toLowerCase() === key) {
                    return i;
                }
            }
            return -1;
        };
        var sync = function () {
            var names = splitTags();
            Array.prototype.forEach.call(buttons, function (button) {
                var name = button.getAttribute('data-post-tag-option') || '';
                var selected = findTag(names, name) !== -1;
                button.setAttribute('aria-pressed', selected ? 'true' : 'false');
                if (!selected && names.length >= maxTags) {
                    button.setAttribute('aria-disabled', 'true');
                    button.setAttribute('title', '最多选择 8 个标签');
                } else {
                    button.removeAttribute('aria-disabled');
                    button.setAttribute('title', '已发布文章 ' + (button.getAttribute('data-post-tag-count') || '0') + ' 篇');
                }
            });
        };
        Array.prototype.forEach.call(buttons, function (button) {
            button.addEventListener('click', function () {
                var name = button.getAttribute('data-post-tag-option') || '';
                if (name === '') {
                    return;
                }
                var names = splitTags();
                var index = findTag(names, name);
                if (index !== -1) {
                    names.splice(index, 1);
                } else {
                    if (names.length >= maxTags) {
                        return;
                    }
                    names.push(name);
                }
                input.value = names.join(', ');
                input.dispatchEvent(new Event('input', { bubbles: true }));
                sync();
            });
        });
        input.addEventListener('input', sync);
        input.addEventListener('change', sync);
        sync();
    }

    function enablePostStatusPreview() {
        var preview = document.querySelector('[data-post-status-preview]');
        var published = document.getElementById('post-status-published');
        var draft = document.getElementById('post-status-draft');
        var date = document.getElementById('post-date');
        var time = document.getElementById('post-time');
        if (!preview || !published || !draft || !date || !time) {
            return;
        }
        var update = function () {
            preview.classList.remove('is-scheduled', 'is-error');
            if (draft.checked) {
                preview.textContent = '当前状态：草稿 · 不会自动发布';
                return;
            }
            if (!date.value || !time.value) {
                preview.textContent = '请填写完整的文章日期与时间。';
                preview.classList.add('is-error');
                return;
            }
            var timestamp = new Date(date.value + 'T' + time.value + ':00').getTime();
            if (isNaN(timestamp)) {
                preview.textContent = '文章日期格式不正确，请填写完整的年月日与时分。';
                preview.classList.add('is-error');
                return;
            }
            if (timestamp > Date.now()) {
                preview.textContent = '当前状态：定时发送 · 将于 ' + date.value + ' ' + time.value + ' 自动发布';
                preview.classList.add('is-scheduled');
                return;
            }
            preview.textContent = '当前状态：发布 · 将公开展示';
        };
        [published, draft].forEach(function (input) {
            input.addEventListener('change', update);
        });
        [date, time].forEach(function (input) {
            input.addEventListener('input', update);
            input.addEventListener('change', update);
        });
        update();
    }

    function enablePostDatePickers() {
        var dateInput = document.getElementById('post-date');
        var timeInput = document.getElementById('post-time');
        var dateTrigger = document.querySelector('[data-post-date-trigger="date"]');
        var timeTrigger = document.querySelector('[data-post-date-trigger="time"]');
        if (!dateInput || !timeInput || !dateTrigger || !timeTrigger) {
            return;
        }
        var activePicker = null;
        var pad = function (value) {
            return value < 10 ? '0' + value : String(value);
        };
        var make = function (tag, className, text) {
            var element = document.createElement(tag);
            element.className = className;
            if (text !== undefined) {
                element.textContent = text;
            }
            return element;
        };
        var formatDate = function (date) {
            return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate());
        };
        var parseDate = function (value) {
            var match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || '');
            if (!match) {
                return null;
            }
            var date = new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]));
            if (date.getFullYear() !== Number(match[1])
                || date.getMonth() !== Number(match[2]) - 1
                || date.getDate() !== Number(match[3])) {
                return null;
            }
            return date;
        };
        var setDate = function (value) {
            dateInput.value = value;
            dateInput.dispatchEvent(new Event('input', { bubbles: true }));
            dateInput.dispatchEvent(new Event('change', { bubbles: true }));
        };
        var setTime = function (value) {
            timeInput.value = value;
            timeInput.dispatchEvent(new Event('input', { bubbles: true }));
            timeInput.dispatchEvent(new Event('change', { bubbles: true }));
        };
        var closePicker = function () {
            if (!activePicker) {
                return;
            }
            var current = activePicker;
            activePicker = null;
            document.removeEventListener('mousedown', current.onOutside, true);
            window.removeEventListener('scroll', current.onScroll, true);
            window.removeEventListener('resize', current.onResize);
            document.removeEventListener('keydown', current.onKeyDown, true);
            current.panel.remove();
            current.trigger.setAttribute('aria-expanded', 'false');
        };
        var positionPanel = function (panel, trigger) {
            var rect = trigger.getBoundingClientRect();
            var margin = 12;
            var gap = 8;
            var width = panel.offsetWidth;
            var height = panel.offsetHeight;
            var left = rect.right - width;
            if (left < margin) {
                left = margin;
            }
            if (left + width > window.innerWidth - margin) {
                left = window.innerWidth - width - margin;
            }
            var top = rect.bottom + gap;
            if (top + height > window.innerHeight - margin) {
                var above = rect.top - height - gap;
                top = above >= margin ? above : Math.max(margin, window.innerHeight - height - margin);
            }
            panel.style.left = Math.round(Math.max(margin, left)) + 'px';
            panel.style.top = Math.round(top) + 'px';
        };
        var showPicker = function (panel, trigger) {
            closePicker();
            panel.classList.add('post-date-popover');
            panel.tabIndex = -1;
            document.body.appendChild(panel);
            positionPanel(panel, trigger);
            trigger.setAttribute('aria-expanded', 'true');
            var onOutside = function (event) {
                var target = event.target;
                if (target instanceof Node && (panel.contains(target) || trigger.contains(target))) {
                    return;
                }
                closePicker();
            };
            var onScroll = function (event) {
                var target = event.target;
                if (target instanceof Node && (panel.contains(target) || trigger.contains(target))) {
                    return;
                }
                closePicker();
            };
            var onResize = function () {
                closePicker();
            };
            var onKeyDown = function (event) {
                if (event.key !== 'Escape') {
                    return;
                }
                event.preventDefault();
                closePicker();
                trigger.focus();
            };
            document.addEventListener('mousedown', onOutside, true);
            window.addEventListener('scroll', onScroll, true);
            window.addEventListener('resize', onResize);
            document.addEventListener('keydown', onKeyDown, true);
            activePicker = {
                panel: panel,
                trigger: trigger,
                onOutside: onOutside,
                onScroll: onScroll,
                onResize: onResize,
                onKeyDown: onKeyDown
            };
            Array.prototype.forEach.call(panel.querySelectorAll('.post-time-option[aria-pressed="true"]'), function (option) {
                var list = option.parentNode;
                list.scrollTop = option.offsetTop - list.clientHeight / 2 + option.offsetHeight / 2;
            });
            panel.focus({ preventScroll: true });
        };
        var buildDatePanel = function () {
            var panel = make('div', 'post-date-popover post-calendar-popover');
            panel.id = 'post-date-picker';
            panel.setAttribute('role', 'dialog');
            panel.setAttribute('aria-label', '选择文章日期');
            var selected = parseDate(dateInput.value) || new Date();
            var viewYear = selected.getFullYear();
            var viewMonth = selected.getMonth();
            var head = make('div', 'post-calendar-head');
            var prev = make('button', 'post-calendar-nav', '‹');
            prev.type = 'button';
            prev.setAttribute('data-calendar-nav', '-1');
            prev.setAttribute('aria-label', '上个月');
            var title = make('strong', 'post-calendar-title');
            var next = make('button', 'post-calendar-nav', '›');
            next.type = 'button';
            next.setAttribute('data-calendar-nav', '1');
            next.setAttribute('aria-label', '下个月');
            head.appendChild(prev);
            head.appendChild(title);
            head.appendChild(next);
            var weekdays = make('div', 'post-calendar-weekdays');
            weekdays.setAttribute('aria-hidden', 'true');
            ['一', '二', '三', '四', '五', '六', '日'].forEach(function (label) {
                weekdays.appendChild(make('span', 'post-calendar-weekday', label));
            });
            var grid = make('div', 'post-calendar-grid');
            var foot = make('div', 'post-calendar-foot');
            var todayButton = make('button', 'post-date-quick', '今天');
            todayButton.type = 'button';
            todayButton.setAttribute('data-date-today', '');
            var hint = make('span', 'post-calendar-hint', '选择日期后自动更新');
            foot.appendChild(todayButton);
            foot.appendChild(hint);
            panel.appendChild(head);
            panel.appendChild(weekdays);
            panel.appendChild(grid);
            panel.appendChild(foot);
            var render = function () {
                title.textContent = viewYear + '年' + (viewMonth + 1) + '月';
                while (grid.firstChild) {
                    grid.removeChild(grid.firstChild);
                }
                var firstWeekday = (new Date(viewYear, viewMonth, 1).getDay() + 6) % 7;
                var daysInMonth = new Date(viewYear, viewMonth + 1, 0).getDate();
                var current = parseDate(dateInput.value);
                var today = new Date();
                var i;
                for (i = 0; i < firstWeekday; i++) {
                    var blank = make('span', 'post-calendar-blank', '');
                    blank.setAttribute('aria-hidden', 'true');
                    grid.appendChild(blank);
                }
                for (i = 1; i <= daysInMonth; i++) {
                    var date = new Date(viewYear, viewMonth, i);
                    var button = make('button', 'post-calendar-day', String(i));
                    button.type = 'button';
                    button.setAttribute('data-date', formatDate(date));
                    button.setAttribute('aria-label', (viewMonth + 1) + '月' + i + '日');
                    button.setAttribute('aria-pressed', 'false');
                    if (current && current.getFullYear() === viewYear && current.getMonth() === viewMonth && current.getDate() === i) {
                        button.classList.add('is-selected');
                        button.setAttribute('aria-pressed', 'true');
                    }
                    if (today.getFullYear() === viewYear && today.getMonth() === viewMonth && today.getDate() === i) {
                        button.classList.add('is-today');
                    }
                    grid.appendChild(button);
                }
            };
            panel.addEventListener('click', function (event) {
                var button = event.target.closest ? event.target.closest('button') : null;
                if (!button || !panel.contains(button)) {
                    return;
                }
                if (button.hasAttribute('data-calendar-nav')) {
                    var step = Number(button.getAttribute('data-calendar-nav'));
                    var target = new Date(viewYear, viewMonth + step, 1);
                    viewYear = target.getFullYear();
                    viewMonth = target.getMonth();
                    render();
                    return;
                }
                if (button.hasAttribute('data-date')) {
                    setDate(button.getAttribute('data-date') || '');
                    closePicker();
                    dateTrigger.focus();
                    return;
                }
                if (button.hasAttribute('data-date-today')) {
                    setDate(formatDate(new Date()));
                    closePicker();
                    dateTrigger.focus();
                }
            });
            render();
            return panel;
        };
        var buildTimePanel = function () {
            var panel = make('div', 'post-date-popover post-time-popover');
            panel.id = 'post-time-picker';
            panel.setAttribute('role', 'dialog');
            panel.setAttribute('aria-label', '选择文章时间');
            var valueParts = (timeInput.value || '').split(':');
            var hour = parseInt(valueParts[0], 10);
            var minute = parseInt(valueParts[1], 10);
            if (isNaN(hour)) {
                hour = new Date().getHours();
            }
            if (isNaN(minute)) {
                minute = new Date().getMinutes();
            }
            var head = make('div', 'post-time-head');
            var title = make('strong', 'post-time-title', '选择时间');
            var display = make('span', 'post-time-display', pad(hour) + ':' + pad(minute));
            head.appendChild(title);
            head.appendChild(display);
            var columns = make('div', 'post-time-columns');
            var hourColumn = make('div', 'post-time-column');
            hourColumn.appendChild(make('span', 'post-time-label', '时'));
            var hourList = make('div', 'post-time-list');
            hourList.setAttribute('role', 'group');
            hourList.setAttribute('aria-label', '小时');
            hourColumn.appendChild(hourList);
            var minuteColumn = make('div', 'post-time-column');
            minuteColumn.appendChild(make('span', 'post-time-label', '分'));
            var minuteList = make('div', 'post-time-list');
            minuteList.setAttribute('role', 'group');
            minuteList.setAttribute('aria-label', '分钟');
            minuteColumn.appendChild(minuteList);
            columns.appendChild(hourColumn);
            columns.appendChild(minuteColumn);
            var foot = make('div', 'post-time-foot');
            var nowButton = make('button', 'post-date-quick', '现在');
            nowButton.type = 'button';
            nowButton.setAttribute('data-time-now', '');
            var doneButton = make('button', 'post-date-quick is-primary', '完成');
            doneButton.type = 'button';
            doneButton.setAttribute('data-time-done', '');
            foot.appendChild(nowButton);
            foot.appendChild(doneButton);
            panel.appendChild(head);
            panel.appendChild(columns);
            panel.appendChild(foot);
            var appendOptions = function (list, part, count) {
                for (var i = 0; i < count; i++) {
                    var option = make('button', 'post-time-option', pad(i));
                    option.type = 'button';
                    option.setAttribute('data-time-part', part);
                    option.setAttribute('data-time-value', pad(i));
                    option.setAttribute('aria-pressed', 'false');
                    list.appendChild(option);
                }
            };
            appendOptions(hourList, 'hour', 24);
            appendOptions(minuteList, 'minute', 60);
            var syncOptions = function () {
                var parts = (timeInput.value || '').split(':');
                hour = parseInt(parts[0], 10);
                minute = parseInt(parts[1], 10);
                if (isNaN(hour)) {
                    hour = 0;
                }
                if (isNaN(minute)) {
                    minute = 0;
                }
                display.textContent = pad(hour) + ':' + pad(minute);
                Array.prototype.forEach.call(panel.querySelectorAll('.post-time-option'), function (option) {
                    var part = option.getAttribute('data-time-part');
                    var optionValue = Number(option.getAttribute('data-time-value'));
                    option.setAttribute('aria-pressed', optionValue === (part === 'hour' ? hour : minute) ? 'true' : 'false');
                });
            };
            panel.addEventListener('click', function (event) {
                var button = event.target.closest ? event.target.closest('button') : null;
                if (!button || !panel.contains(button)) {
                    return;
                }
                if (button.hasAttribute('data-time-part')) {
                    var parts = (timeInput.value || '').split(':');
                    var nextHour = parseInt(parts[0], 10);
                    var nextMinute = parseInt(parts[1], 10);
                    if (isNaN(nextHour)) {
                        nextHour = hour;
                    }
                    if (isNaN(nextMinute)) {
                        nextMinute = minute;
                    }
                    if (button.getAttribute('data-time-part') === 'hour') {
                        nextHour = Number(button.getAttribute('data-time-value'));
                    } else {
                        nextMinute = Number(button.getAttribute('data-time-value'));
                    }
                    setTime(pad(nextHour) + ':' + pad(nextMinute));
                    syncOptions();
                    return;
                }
                if (button.hasAttribute('data-time-now')) {
                    var now = new Date();
                    setTime(pad(now.getHours()) + ':' + pad(now.getMinutes()));
                    syncOptions();
                    return;
                }
                if (button.hasAttribute('data-time-done')) {
                    closePicker();
                    timeTrigger.focus();
                }
            });
            syncOptions();
            return panel;
        };
        dateTrigger.addEventListener('click', function () {
            if (activePicker && activePicker.trigger === dateTrigger) {
                closePicker();
                return;
            }
            showPicker(buildDatePanel(), dateTrigger);
        });
        timeTrigger.addEventListener('click', function () {
            if (activePicker && activePicker.trigger === timeTrigger) {
                closePicker();
                return;
            }
            showPicker(buildTimePanel(), timeTrigger);
        });
    }

    function enableAiImageSettings() {
        var protocol = document.querySelector('[data-ai-image-protocol]');
        var apiUrl = document.getElementById('setting-ai-image-api-url');
        var model = document.getElementById('setting-ai-image-model');
        if (!protocol || !apiUrl || !model) {
            return;
        }
        var previous = protocol.options[protocol.selectedIndex];
        protocol.addEventListener('change', function () {
            var current = protocol.options[protocol.selectedIndex];
            if (!current || !previous) {
                return;
            }
            var currentUrl = current.getAttribute('data-default-api-url') || '';
            var currentModel = current.getAttribute('data-default-model') || '';
            if (apiUrl.value.trim() === '' || apiUrl.value.trim() === (previous.getAttribute('data-default-api-url') || '')) {
                apiUrl.value = currentUrl;
            }
            if (model.value.trim() === '' || model.value.trim() === (previous.getAttribute('data-default-model') || '')) {
                model.value = currentModel;
            }
            apiUrl.placeholder = currentUrl;
            model.placeholder = currentModel;
            previous = current;
        });
    }

    function enableMailTemplatePreview() {
        var button = document.querySelector('[data-mail-template-preview]');
        var dialog = document.getElementById('mail-template-preview');
        var textarea = document.getElementById('setting-mail-reply-body');
        var frame = dialog ? dialog.querySelector('[data-mail-template-preview-frame]') : null;
        if (!button || !dialog || !textarea || !frame) {
            return;
        }
        var escapeHtml = function (value) {
            return String(value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        };
        var render = function (template) {
            return template.replace(/\{(site_title|site_url|post_title|post_url|comment_author|comment_content|reply_author|original_comment|comment_status|year)\}/g, function (token) {
                var key = token.slice(1, -1).replace(/_/g, '-');
                var value = dialog.getAttribute('data-sample-' + key);
                var rendered = escapeHtml(value === null ? '' : value);
                if (key === 'comment-content' || key === 'original-comment') {
                    rendered = rendered.replace(/\r?\n/g, '<br>');
                }
                return rendered;
            });
        };
        var close = function () {
            if (typeof dialog.close === 'function') {
                dialog.close();
            } else {
                dialog.removeAttribute('open');
            }
        };
        button.addEventListener('click', function () {
            var rendered = render(textarea.value);
            if (rendered.trim() === '') {
                rendered = '<!DOCTYPE html><html lang="zh-CN"><body style="margin:0;padding:28px;background:#f1f6f3;color:#52685f;font-family:Arial,sans-serif;"><p>模板为空，请输入邮件 HTML 后预览。</p></body></html>';
            }
            frame.setAttribute('srcdoc', rendered);
            if (typeof dialog.showModal === 'function') {
                if (!dialog.open) {
                    dialog.showModal();
                }
            } else {
                dialog.setAttribute('open', '');
            }
        });
        Array.prototype.forEach.call(dialog.querySelectorAll('[data-mail-template-preview-close]'), function (closeButton) {
            closeButton.addEventListener('click', close);
        });
        dialog.addEventListener('click', function (event) {
            if (event.target === dialog) {
                close();
            }
        });
        dialog.addEventListener('close', function () {
            button.focus({ preventScroll: true });
        });
    }

    enableAvatarFallback();
    enableRangeOutputs();
    enableLevers();
    enableSettingsTabs();
    enableSidebarCardOrder();
    enableFriendLinkOrder();
    enableAppearancePreview();
    enablePseudoStaticRules();
    enablePseudoStaticPresets();
    enableGravatarSourcePicker();
    enableSlugLowercase();
    enablePostTagPicker();
    enablePostStatusPreview();
    enablePostDatePickers();
    enableAiImageSettings();
    enableMailTemplatePreview();
    initializeEditor();
}());
