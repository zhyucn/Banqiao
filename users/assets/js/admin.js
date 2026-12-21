/**
 * Banqiao 后台交互：移动端导航、危险操作确认、TinyEditor 初始化。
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

        // Fluent Editor 未加载或初始化失败时，保留原生 textarea 作为回退。
        if (typeof window.TinyEditor !== 'function') {
            host.hidden = true;
            fallback.hidden = false;
            return;
        }

        try {
            var uploadUrl = host.getAttribute('data-upload-url') || '';
            var uploadFiles = function (files) {
                if (!uploadUrl || !files || files.length === 0) {
                    return Promise.resolve([]);
                }
                return Promise.all(Array.prototype.map.call(files, function (file) {
                    var body = new FormData();
                    body.append('file', file);
                    return window.fetch(uploadUrl, {
                        method: 'POST',
                        body: body,
                        credentials: 'same-origin'
                    }).then(function (response) {
                        return response.json().then(function (data) {
                            return response.ok && data && data.ok && data.url ? data.url : false;
                        });
                    }).catch(function () {
                        return false;
                    });
                }));
            };

            var fallbackToolbar = [
                ['bold', 'italic', 'underline', 'link'],
                [{ header: [2, 3, false] }],
                [{ list: 'ordered' }, { list: 'bullet' }],
                [{ indent: '-1' }, { indent: '+1' }],
                ['image', 'clean']
            ];
            var toolbar = Array.isArray(window.TinyEditorFullToolbar)
                ? window.TinyEditorFullToolbar.map(function (group) {
                    if (!Array.isArray(group)) {
                        return group;
                    }
                    return group.filter(function (item) {
                        // 文件、视频、公式和截图需要额外的上传/渲染链路，当前站点只接入图片上传。
                        return item !== 'file' && item !== 'video' && item !== 'formula' && item !== 'screenshot';
                    });
                }).filter(function (group) {
                    return !Array.isArray(group) || group.length > 0;
                })
                : fallbackToolbar;

            var editor = new window.TinyEditor(host, {
                theme: 'snow',
                placeholder: host.getAttribute('data-editor-placeholder') || '开始写作…',
                modules: {
                    toolbar: toolbar,
                    'table-up': {},
                    uploader: {
                        mimetypes: {
                            image: ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
                            file: [],
                            video: []
                        },
                        maxSize: { image: 2097152, file: 0, video: 0 },
                        multiple: false,
                        handler: function (range, files) {
                            return uploadFiles(files);
                        }
                    },
                    i18n: { locale: 'zh-CN' }
                }
            });

            var syncValue = function () {
                fallback.value = editor.getSemanticHTML();
            };
            if ((fallback.value || '').trim() !== '') {
                var initialDelta = editor.clipboard.convert({ html: fallback.value });
                editor.setContents(initialDelta, 'silent');
            }
            editor.on('text-change', syncValue);
            syncValue();

            var editorCard = host.closest ? host.closest('.admin-card') : null;
            if (editorCard && typeof MutationObserver === 'function') {
                var syncFullscreenState = function () {
                    var isFullscreen = host.classList.contains('fullscreen');
                    editorCard.classList.toggle('editor-fullscreen-active', isFullscreen);
                    if (isFullscreen) {
                        // 卡片恢复为普通包含块后，让编辑器重新测量工具栏高度并更新全屏偏移。
                        window.dispatchEvent(new Event('resize'));
                    }
                };
                new MutationObserver(syncFullscreenState).observe(host, {
                    attributes: true,
                    attributeFilter: ['class']
                });
                syncFullscreenState();
            }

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
            var activate = function (name, updateHistory, focusTab) {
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
            var clearDropTargets = function () {
                Array.prototype.forEach.call(getItems(), function (item) {
                    item.classList.remove('is-drop-target');
                });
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
    initializeEditor();
}());
