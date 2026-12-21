import { Editor } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import { TableKit } from '@tiptap/extension-table';
import TextAlign from '@tiptap/extension-text-align';
import { TextStyleKit } from '@tiptap/extension-text-style';
import Image from '@tiptap/extension-image';
import Placeholder from '@tiptap/extension-placeholder';
import Subscript from '@tiptap/extension-subscript';
import Superscript from '@tiptap/extension-superscript';
import { Slice } from '@tiptap/pm/model';
import { emojiCategories } from './emoji-data.js';

export const version = typeof __TIPTAP_VERSION__ === 'string' ? __TIPTAP_VERSION__ : '0.0.0';

const ICONS = {
    undo: '<path d="M9 14 4 9l5-5"/><path d="M4 9h10a6 6 0 0 1 6 6v2"/>',
    redo: '<path d="m15 14 5-5-5-5"/><path d="M20 9H10a6 6 0 0 0-6 6v2"/>',
    bold: '<path d="M7 5h6.2a3.8 3.8 0 0 1 0 7.6H7z"/><path d="M7 12.6h7.2a3.9 3.9 0 0 1 0 7.8H7z"/>',
    italic: '<path d="M19 4h-8"/><path d="M13 20H5"/><path d="M15 4 9 20"/>',
    underline: '<path d="M6 4v6a6 6 0 0 0 12 0V4"/><path d="M4 21h16"/>',
    strike: '<path d="M17 5H9a4 4 0 0 0-4 4"/><path d="M7 19h8a4 4 0 0 0 4-4"/><path d="M4 12h16"/>',
    code: '<path d="m8 8-4 4 4 4"/><path d="m16 8 4 4-4 4"/><path d="m13.5 5-3 14"/>',
    codeBlock: '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="m9 10-2 2 2 2"/><path d="m15 10 2 2-2 2"/>',
    blockquote: '<path d="M10 7H4v6h4c0 3-1 4-3 5"/><path d="M20 7h-6v6h4c0 3-1 4-3 5"/>',
    bulletList: '<path d="M9 6h11"/><path d="M9 12h11"/><path d="M9 18h11"/><circle cx="4" cy="6" r="1.2" fill="currentColor" stroke="none"/><circle cx="4" cy="12" r="1.2" fill="currentColor" stroke="none"/><circle cx="4" cy="18" r="1.2" fill="currentColor" stroke="none"/>',
    orderedList: '<path d="M10 6h11"/><path d="M10 12h11"/><path d="M10 18h11"/><path d="M4 6h1v4"/><path d="M4 10h2"/><path d="M4 15h2v2H4"/>',
    alignLeft: '<path d="M4 6h16"/><path d="M4 10h10"/><path d="M4 14h16"/><path d="M4 18h10"/>',
    alignCenter: '<path d="M4 6h16"/><path d="M7 10h10"/><path d="M4 14h16"/><path d="M7 18h10"/>',
    alignRight: '<path d="M4 6h16"/><path d="M10 10h10"/><path d="M4 14h16"/><path d="M10 18h10"/>',
    alignJustify: '<path d="M4 6h16"/><path d="M4 10h16"/><path d="M4 14h16"/><path d="M4 18h16"/>',
    link: '<path d="M10 13a5 5 0 0 0 7.1.1l2-2a5 5 0 0 0-7.1-7.1l-1.1 1.1"/><path d="M14 11a5 5 0 0 0-7.1-.1l-2 2A5 5 0 0 0 12 20l1.1-1.1"/>',
    image: '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9.5" r="1.5"/><path d="m21 16-5-5L5 20"/>',
    sparkles: '<path d="m12 3 1.7 5.3L19 10l-5.3 1.7L12 17l-1.7-5.3L5 10l5.3-1.7z"/><path d="m19 15 .8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/>',
    table: '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18"/><path d="M3 15h18"/><path d="M9 4v16"/><path d="M15 4v16"/>',
    emoji: '<circle cx="12" cy="12" r="9"/><path d="M8 14s1.5 2 4 2 4-2 4-2"/><path d="M9 9h.01"/><path d="M15 9h.01"/>',
    textColor: '<path d="m7 19 5-14 5 14"/><path d="M9.5 13h5"/><path d="M4 22h16"/>',
    backgroundColor: '<path d="m15 4 5 5-9 9H6v-5z"/><path d="M4 21h16"/>',
    clearFormatting: '<path d="m7 21-4.3-4.3a1 1 0 0 1 0-1.4l10-10a1 1 0 0 1 1.4 0l5.6 5.6a1 1 0 0 1 0 1.4L13 21"/><path d="M22 21H7"/><path d="m5 11 9 9"/>',
    fullscreen: '<path d="M8 3H5a2 2 0 0 0-2 2v3"/><path d="M16 3h3a2 2 0 0 1 2 2v3"/><path d="M21 16v3a2 2 0 0 1-2 2h-3"/><path d="M3 16v3a2 2 0 0 0 2 2h3"/>',
    exitFullscreen: '<path d="M8 3v3a2 2 0 0 1-2 2H3"/><path d="M16 3v3a2 2 0 0 0 2 2h3"/><path d="M21 16h-3a2 2 0 0 0-2 2v3"/><path d="M3 16h3a2 2 0 0 1 2 2v3"/>'
};

const FONT_FAMILIES = [
    ['', '字体'],
    ['"Microsoft YaHei", "PingFang SC", sans-serif', '微软雅黑'],
    ['"SimSun", "Songti SC", serif', '宋体'],
    ['"SimHei", "Heiti SC", sans-serif', '黑体'],
    ['"KaiTi", "STKaiti", serif', '楷体'],
    ['Georgia, "Noto Serif SC", serif', '衬线'],
    ['"Cascadia Code", Consolas, monospace', '等宽']
];

const FONT_SIZES = ['', '12px', '14px', '16px', '18px', '20px', '24px', '28px', '32px'];
const LINE_HEIGHTS = ['', '1.2', '1.5', '1.7', '1.9', '2.2'];

const TEXT_COLORS = [
    ['墨绿', '#1e322c'], ['灰色', '#64748b'], ['红色', '#c2413b'],
    ['橙色', '#c26a2d'], ['金色', '#a17f12'], ['绿色', '#3f7d5b'],
    ['蓝色', '#3b6ea5'], ['紫色', '#7a5a9e'], ['玫红', '#b65b7a']
];

const BACKGROUND_COLORS = [
    ['浅绿', '#deece5'], ['浅蓝', '#e5eef5'], ['浅橙', '#f7e8dd'],
    ['浅紫', '#ede9f4'], ['浅黄', '#fbf3c9'], ['浅红', '#fbece9'],
    ['浅灰', '#eef1f0'], ['白色', '#ffffff']
];

function svgIcon(name) {
    return '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' + (ICONS[name] || '') + '</svg>';
}

function createButton(label, iconHtml, onClick, className) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'tiptap-button' + (className ? ' ' + className : '');
    button.title = label;
    button.setAttribute('aria-label', label);
    button.innerHTML = iconHtml;
    button.addEventListener('mousedown', function (event) {
        // 保持编辑区当前选区，避免点击工具栏时丢失光标。
        event.preventDefault();
    });
    button.addEventListener('click', function (event) {
        event.preventDefault();
        onClick(button);
    });
    return button;
}

function createSelect(label, options) {
    const select = document.createElement('select');
    select.className = 'tiptap-select';
    select.setAttribute('aria-label', label);
    select.title = label;
    options.forEach(function (option) {
        const element = document.createElement('option');
        element.value = option[0];
        element.textContent = option[1];
        select.appendChild(element);
    });
    return select;
}

function normalizeLink(rawValue) {
    const value = String(rawValue || '').trim();
    if (value === '' || /\s/.test(value)) {
        return null;
    }
    if (/^(?:https?:\/\/|mailto:|\/|#)/i.test(value)) {
        return value;
    }
    if (/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
        return 'mailto:' + value;
    }
    if (/^[a-z0-9][a-z0-9.-]*\.[a-z]{2,}(?:[/:?#].*)?$/i.test(value)) {
        return 'https://' + value;
    }
    return null;
}

function sameColor(left, right) {
    return String(left || '').toLowerCase() === String(right || '').toLowerCase();
}

function openSingleParagraphSlice(slice) {
    if (slice.openStart !== 0 || slice.openEnd !== 0 || slice.content.childCount !== 1) {
        return slice;
    }
    const first = slice.content.firstChild;
    if (!first || first.type.name !== 'paragraph' || first.content.size === 0) {
        return slice;
    }
    // 复制整段文字后粘贴到段落末尾时，把单个段落作为可合并的行内片段处理。
    return new Slice(slice.content, 1, 1);
}

export function createEditor(mount, options = {}) {
    if (!mount || typeof mount.appendChild !== 'function') {
        throw new TypeError('Tiptap 编辑器需要一个有效的挂载元素。');
    }

    mount.innerHTML = '';
    mount.classList.add('tiptap-editor-mount');

    const shell = document.createElement('div');
    shell.className = 'tiptap-editor-shell';
    const toolbar = document.createElement('div');
    toolbar.className = 'tiptap-toolbar';
    toolbar.setAttribute('role', 'toolbar');
    toolbar.setAttribute('aria-label', '富文本工具栏');
    const tableBar = document.createElement('div');
    tableBar.className = 'tiptap-table-bar';
    tableBar.hidden = true;
    tableBar.setAttribute('aria-label', '表格工具');
    const status = document.createElement('div');
    status.className = 'tiptap-editor-status';
    status.setAttribute('role', 'status');
    status.setAttribute('aria-live', 'polite');
    status.hidden = true;
    const surface = document.createElement('div');
    surface.className = 'tiptap-editor-surface';
    shell.appendChild(toolbar);
    shell.appendChild(tableBar);
    shell.appendChild(status);
    shell.appendChild(surface);
    mount.appendChild(shell);

    let editor = null;
    let toolbarReady = false;
    let activePopover = null;
    let isFullscreen = false;
    let tableHeaderDefault = true;
    let statusTimer = null;
    const toggleStates = [];
    const selectStates = [];

    function setStatus(message, tone, duration) {
        window.clearTimeout(statusTimer);
        status.textContent = message || '';
        status.setAttribute('data-tone', tone || 'info');
        status.hidden = !message;
        if (message && duration) {
            statusTimer = window.setTimeout(function () {
                status.hidden = true;
                status.textContent = '';
            }, duration);
        }
    }

    function closePopover() {
        if (!activePopover) {
            return;
        }
        const current = activePopover;
        activePopover = null;
        document.removeEventListener('mousedown', current.onOutside, true);
        window.removeEventListener('scroll', current.onScroll, true);
        window.removeEventListener('resize', current.onResize);
        current.panel.remove();
        if (current.anchor && typeof current.anchor.setAttribute === 'function') {
            current.anchor.setAttribute('aria-expanded', 'false');
        }
    }

    function positionPopover(panel, anchor) {
        const rect = anchor.getBoundingClientRect();
        const margin = 12;
        const gap = 8;
        const width = panel.offsetWidth;
        const height = panel.offsetHeight;
        let left = rect.left;
        if (left + width > window.innerWidth - margin) {
            left = window.innerWidth - width - margin;
        }
        left = Math.max(margin, left);
        let top = rect.bottom + gap;
        if (top + height > window.innerHeight - margin) {
            const above = rect.top - height - gap;
            top = above >= margin ? above : Math.max(margin, window.innerHeight - height - margin);
        }
        panel.style.left = Math.round(left) + 'px';
        panel.style.top = Math.round(top) + 'px';
    }

    function showPopover(panel, anchor, kind) {
        closePopover();
        panel.classList.add('tiptap-popover');
        if (!panel.hasAttribute('role')) {
            panel.setAttribute('role', 'dialog');
        }
        document.body.appendChild(panel);
        positionPopover(panel, anchor);
        const onOutside = function (event) {
            if (panel.contains(event.target) || anchor.contains(event.target)) {
                return;
            }
            closePopover();
        };
        const onScroll = function (event) {
            if (panel.contains(event.target) || anchor.contains(event.target)) {
                return;
            }
            closePopover();
        };
        const onResize = function () {
            closePopover();
        };
        document.addEventListener('mousedown', onOutside, true);
        window.addEventListener('scroll', onScroll, true);
        window.addEventListener('resize', onResize);
        anchor.setAttribute('aria-expanded', 'true');
        activePopover = {
            panel: panel,
            anchor: anchor,
            kind: kind,
            onOutside: onOutside,
            onScroll: onScroll,
            onResize: onResize
        };
        return panel;
    }

    function togglePopover(anchor, kind, buildPanel) {
        if (activePopover && activePopover.anchor === anchor && activePopover.kind === kind) {
            closePopover();
            return;
        }
        closePopover();
        const panel = buildPanel();
        if (panel) {
            showPopover(panel, anchor, kind);
        }
    }

    function addPopupAttributes(button) {
        button.setAttribute('aria-haspopup', 'dialog');
        button.setAttribute('aria-expanded', 'false');
        return button;
    }

    function addToggle(container, label, iconName, isActive, command) {
        const button = createButton(label, svgIcon(iconName), function () {
            command(editor.chain().focus()).run();
        });
        button.setAttribute('aria-pressed', 'false');
        toggleStates.push({ button: button, isActive: isActive });
        container.appendChild(button);
        return button;
    }

    function addGroup() {
        const group = document.createElement('div');
        group.className = 'tiptap-toolbar-group';
        Array.prototype.forEach.call(arguments, function (child) {
            group.appendChild(child);
        });
        toolbar.appendChild(group);
        return group;
    }

    function createColorPanel(kind) {
        const panel = document.createElement('div');
        panel.className = 'tiptap-color-panel';
        panel.setAttribute('aria-label', kind === 'color' ? '文字颜色' : '背景颜色');
        const title = document.createElement('div');
        title.className = 'tiptap-popover-title';
        title.textContent = kind === 'color' ? '文字颜色' : '背景颜色';
        panel.appendChild(title);
        const grid = document.createElement('div');
        grid.className = 'tiptap-color-grid';
        const current = kind === 'color'
            ? editor.getAttributes('textStyle').color
            : editor.getAttributes('textStyle').backgroundColor;
        const colors = kind === 'color' ? TEXT_COLORS : BACKGROUND_COLORS;
        colors.forEach(function (entry) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'tiptap-color-swatch ' + (kind === 'color' ? 'is-text-color' : 'is-background-color');
            button.title = entry[0];
            button.setAttribute('aria-label', entry[0] + ' ' + entry[1]);
            button.style.setProperty('--tiptap-swatch', entry[1]);
            if (sameColor(current, entry[1])) {
                button.classList.add('is-active');
            }
            button.addEventListener('mousedown', function (event) {
                event.preventDefault();
            });
            button.addEventListener('click', function (event) {
                event.preventDefault();
                if (kind === 'color') {
                    editor.chain().focus().setColor(entry[1]).run();
                } else {
                    editor.chain().focus().setBackgroundColor(entry[1]).run();
                }
                closePopover();
            });
            grid.appendChild(button);
        });
        panel.appendChild(grid);
        const actions = document.createElement('div');
        actions.className = 'tiptap-color-actions';
        const reset = document.createElement('button');
        reset.type = 'button';
        reset.className = 'tiptap-popover-button';
        reset.textContent = '清除颜色';
        reset.addEventListener('mousedown', function (event) {
            event.preventDefault();
        });
        reset.addEventListener('click', function (event) {
            event.preventDefault();
            if (kind === 'color') {
                editor.chain().focus().unsetColor().run();
            } else {
                editor.chain().focus().unsetBackgroundColor().run();
            }
            closePopover();
        });
        actions.appendChild(reset);
        const customLabel = document.createElement('label');
        customLabel.className = 'tiptap-color-custom';
        customLabel.textContent = '自定义';
        const customInput = document.createElement('input');
        customInput.type = 'color';
        customInput.value = /^#[0-9a-f]{6}$/i.test(String(current || '')) ? String(current) : (kind === 'color' ? '#1e322c' : '#deece5');
        customInput.setAttribute('aria-label', '自定义' + (kind === 'color' ? '文字颜色' : '背景颜色'));
        customInput.addEventListener('change', function () {
            if (kind === 'color') {
                editor.chain().focus().setColor(customInput.value).run();
            } else {
                editor.chain().focus().setBackgroundColor(customInput.value).run();
            }
            closePopover();
        });
        customLabel.appendChild(customInput);
        actions.appendChild(customLabel);
        panel.appendChild(actions);
        return panel;
    }

    function openLinkPanel(button) {
        const selection = editor.state.selection;
        const href = String(editor.getAttributes('link').href || '');
        const linkActive = editor.isActive('link');
        if (selection.from === selection.to && !linkActive) {
            setStatus('请先选中需要添加链接的文字。', 'info', 3000);
            return;
        }
        closePopover();
        const panel = document.createElement('form');
        panel.className = 'tiptap-link-panel';
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-label', linkActive ? '编辑链接' : '插入链接');
        const title = document.createElement('div');
        title.className = 'tiptap-popover-title';
        title.textContent = linkActive ? '编辑链接' : '插入链接';
        panel.appendChild(title);
        const input = document.createElement('input');
        input.type = 'text';
        input.className = 'tiptap-input';
        input.placeholder = 'https://example.com';
        input.value = href;
        input.inputMode = 'url';
        input.setAttribute('spellcheck', 'false');
        input.setAttribute('aria-label', '链接地址');
        input.setAttribute('autocomplete', 'off');
        panel.appendChild(input);
        const error = document.createElement('p');
        error.className = 'tiptap-link-error';
        error.setAttribute('role', 'alert');
        error.hidden = true;
        panel.appendChild(error);
        const actions = document.createElement('div');
        actions.className = 'tiptap-link-actions';
        const apply = document.createElement('button');
        apply.type = 'submit';
        apply.className = 'tiptap-popover-button is-primary';
        apply.textContent = '应用';
        actions.appendChild(apply);
        if (linkActive) {
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'tiptap-popover-button';
            remove.textContent = '移除链接';
            remove.addEventListener('click', function () {
                editor.chain().focus().extendMarkRange('link').unsetLink().run();
                closePopover();
            });
            actions.appendChild(remove);
        }
        const cancel = document.createElement('button');
        cancel.type = 'button';
        cancel.className = 'tiptap-popover-button';
        cancel.textContent = '取消';
        cancel.addEventListener('click', function () {
            closePopover();
        });
        actions.appendChild(cancel);
        panel.appendChild(actions);
        panel.addEventListener('submit', function (event) {
            event.preventDefault();
            const normalized = normalizeLink(input.value);
            if (!normalized) {
                error.textContent = '请输入有效的链接地址，例如 https://example.com。';
                error.hidden = false;
                input.focus();
                return;
            }
            editor.chain().focus().extendMarkRange('link').setLink({ href: normalized }).run();
            closePopover();
        });
        showPopover(panel, button, 'link');
        window.setTimeout(function () {
            input.focus();
            input.select();
        }, 0);
    }

    function buildEmojiPanel() {
        const panel = document.createElement('div');
        panel.className = 'tiptap-emoji-panel';
        panel.setAttribute('aria-label', '选择表情');
        const tabs = document.createElement('div');
        tabs.className = 'tiptap-emoji-tabs';
        const search = document.createElement('input');
        search.type = 'search';
        search.className = 'tiptap-input tiptap-emoji-search';
        search.placeholder = '搜索表情…';
        search.setAttribute('aria-label', '搜索表情');
        search.setAttribute('spellcheck', 'false');
        const grid = document.createElement('div');
        grid.className = 'tiptap-emoji-grid';
        panel.appendChild(tabs);
        panel.appendChild(search);
        panel.appendChild(grid);
        let activeCategory = emojiCategories[0].id;
        let query = '';
        function updateTabs() {
            Array.prototype.forEach.call(tabs.children, function (tab) {
                const active = tab.getAttribute('data-category') === activeCategory;
                tab.classList.toggle('is-active', active);
                tab.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
        }
        function renderGrid() {
            grid.innerHTML = '';
            const normalized = query.trim().toLowerCase();
            const seen = {};
            const items = [];
            emojiCategories.forEach(function (category) {
                if (normalized === '' && category.id !== activeCategory) {
                    return;
                }
                category.items.forEach(function (item) {
                    if (normalized !== '' && item[1].toLowerCase().indexOf(normalized) === -1) {
                        return;
                    }
                    if (seen[item[0]]) {
                        return;
                    }
                    seen[item[0]] = true;
                    items.push(item);
                });
            });
            if (items.length === 0) {
                const empty = document.createElement('div');
                empty.className = 'tiptap-emoji-empty';
                empty.textContent = '没有找到匹配的表情';
                grid.appendChild(empty);
                return;
            }
            items.forEach(function (item) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'tiptap-emoji-item';
                button.textContent = item[0];
                button.title = item[1];
                button.setAttribute('aria-label', item[1]);
                button.addEventListener('mousedown', function (event) {
                    event.preventDefault();
                });
                button.addEventListener('click', function (event) {
                    event.preventDefault();
                    editor.chain().focus().insertContent(item[0]).run();
                    closePopover();
                });
                grid.appendChild(button);
            });
        }
        emojiCategories.forEach(function (category) {
            const tab = document.createElement('button');
            tab.type = 'button';
            tab.className = 'tiptap-emoji-tab';
            tab.textContent = category.label;
            tab.setAttribute('data-category', category.id);
            tab.setAttribute('aria-pressed', 'false');
            tab.addEventListener('mousedown', function (event) {
                event.preventDefault();
            });
            tab.addEventListener('click', function () {
                activeCategory = category.id;
                query = '';
                search.value = '';
                updateTabs();
                renderGrid();
            });
            tabs.appendChild(tab);
        });
        search.addEventListener('input', function () {
            query = search.value;
            renderGrid();
        });
        updateTabs();
        renderGrid();
        return panel;
    }

    function buildTablePanel() {
        const panel = document.createElement('div');
        panel.className = 'tiptap-table-panel';
        panel.setAttribute('aria-label', '插入表格');
        const heading = document.createElement('div');
        heading.className = 'tiptap-table-panel-head';
        const title = document.createElement('span');
        title.className = 'tiptap-popover-title';
        title.textContent = '插入表格';
        const sizeLabel = document.createElement('span');
        sizeLabel.className = 'tiptap-table-size';
        sizeLabel.textContent = '选择行列';
        heading.appendChild(title);
        heading.appendChild(sizeLabel);
        panel.appendChild(heading);
        const grid = document.createElement('div');
        grid.className = 'tiptap-table-grid';
        const cells = [];
        const headerCheckbox = document.createElement('input');
        headerCheckbox.type = 'checkbox';
        headerCheckbox.checked = tableHeaderDefault;
        headerCheckbox.id = 'tiptap-table-header-toggle';
        function setHighlight(rows, cols) {
            cells.forEach(function (cell) {
                cell.classList.toggle('is-active', Number(cell.getAttribute('data-rows')) <= rows && Number(cell.getAttribute('data-cols')) <= cols);
            });
            sizeLabel.textContent = rows > 0 ? rows + ' 行 × ' + cols + ' 列' : '选择行列';
        }
        for (let rows = 1; rows <= 8; rows++) {
            for (let cols = 1; cols <= 8; cols++) {
                const cell = document.createElement('button');
                cell.type = 'button';
                cell.className = 'tiptap-table-grid-item';
                cell.setAttribute('data-rows', String(rows));
                cell.setAttribute('data-cols', String(cols));
                cell.setAttribute('aria-label', rows + ' 行 × ' + cols + ' 列');
                cell.title = rows + ' 行 × ' + cols + ' 列';
                cell.addEventListener('mouseenter', function () {
                    setHighlight(rows, cols);
                });
                cell.addEventListener('focus', function () {
                    setHighlight(rows, cols);
                });
                cell.addEventListener('mousedown', function (event) {
                    event.preventDefault();
                });
                cell.addEventListener('click', function (event) {
                    event.preventDefault();
                    tableHeaderDefault = headerCheckbox.checked;
                    editor.chain().focus().insertTable({
                        rows: rows,
                        cols: cols,
                        withHeaderRow: tableHeaderDefault
                    }).run();
                    closePopover();
                });
                grid.appendChild(cell);
                cells.push(cell);
            }
        }
        grid.addEventListener('mouseleave', function () {
            setHighlight(0, 0);
        });
        panel.appendChild(grid);
        const footer = document.createElement('label');
        footer.className = 'tiptap-table-header-toggle';
        footer.setAttribute('for', headerCheckbox.id);
        footer.appendChild(headerCheckbox);
        const footerText = document.createElement('span');
        footerText.textContent = '首行作为表头';
        footer.appendChild(footerText);
        panel.appendChild(footer);
        return panel;
    }

    function createTableBar() {
        const label = document.createElement('span');
        label.className = 'tiptap-table-bar-label';
        label.textContent = '表格工具';
        tableBar.appendChild(label);
        const actions = [
            ['上方加行', function () { editor.chain().focus().addRowBefore().run(); }, false],
            ['下方加行', function () { editor.chain().focus().addRowAfter().run(); }, false],
            ['左侧加列', function () { editor.chain().focus().addColumnBefore().run(); }, false],
            ['右侧加列', function () { editor.chain().focus().addColumnAfter().run(); }, false],
            ['删除行', function () { editor.chain().focus().deleteRow().run(); }, false],
            ['删除列', function () { editor.chain().focus().deleteColumn().run(); }, false],
            ['合并单元格', function () { editor.chain().focus().mergeCells().run(); }, false],
            ['拆分单元格', function () { editor.chain().focus().splitCell().run(); }, false],
            ['切换表头行', function () { editor.chain().focus().toggleHeaderRow().run(); }, false],
            ['删除表格', function () { editor.chain().focus().deleteTable().run(); }, true]
        ];
        actions.forEach(function (action) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'tiptap-table-bar-button' + (action[2] ? ' is-danger' : '');
            button.textContent = action[0];
            button.addEventListener('mousedown', function (event) {
                event.preventDefault();
            });
            button.addEventListener('click', function (event) {
                event.preventDefault();
                action[1]();
            });
            tableBar.appendChild(button);
        });
    }

    function toggleFullscreen(next) {
        isFullscreen = typeof next === 'boolean' ? next : !isFullscreen;
        shell.classList.toggle('is-fullscreen', isFullscreen);
        document.body.classList.toggle('editor-fullscreen-open', isFullscreen);
        const card = shell.closest ? shell.closest('.admin-card') : null;
        if (card) {
            card.classList.toggle('editor-fullscreen-active', isFullscreen);
        }
        fullscreenButton.innerHTML = svgIcon(isFullscreen ? 'exitFullscreen' : 'fullscreen');
        fullscreenButton.title = isFullscreen ? '退出全屏（Esc）' : '全屏编辑';
        fullscreenButton.setAttribute('aria-label', fullscreenButton.title);
        fullscreenButton.setAttribute('aria-pressed', isFullscreen ? 'true' : 'false');
        closePopover();
        window.setTimeout(function () {
            if (editor) {
                editor.commands.focus();
            }
        }, 0);
    }

    // 工具栏
    const undoButton = createButton('撤销', svgIcon('undo'), function () {
        editor.chain().focus().undo().run();
    });
    const redoButton = createButton('重做', svgIcon('redo'), function () {
        editor.chain().focus().redo().run();
    });
    addGroup(undoButton, redoButton);

    const headingSelect = createSelect('段落样式', [
        ['paragraph', '正文'],
        ['1', '标题 1'],
        ['2', '标题 2'],
        ['3', '标题 3']
    ]);
    headingSelect.addEventListener('change', function () {
        if (headingSelect.value === 'paragraph') {
            editor.chain().focus().setParagraph().run();
        } else {
            editor.chain().focus().setHeading({ level: Number(headingSelect.value) }).run();
        }
    });
    addGroup(headingSelect);

    const fontFamilySelect = createSelect('字体', FONT_FAMILIES);
    fontFamilySelect.classList.add('tiptap-select-font');
    fontFamilySelect.addEventListener('change', function () {
        if (fontFamilySelect.value === '') {
            editor.chain().focus().unsetFontFamily().run();
        } else {
            editor.chain().focus().setFontFamily(fontFamilySelect.value).run();
        }
    });
    selectStates.push({ select: fontFamilySelect, read: function () { return editor.getAttributes('textStyle').fontFamily || ''; } });
    const fontSizeSelect = createSelect('字号', FONT_SIZES.map(function (size) {
        return [size, size === '' ? '字号' : size];
    }));
    fontSizeSelect.addEventListener('change', function () {
        if (fontSizeSelect.value === '') {
            editor.chain().focus().unsetFontSize().run();
        } else {
            editor.chain().focus().setFontSize(fontSizeSelect.value).run();
        }
    });
    selectStates.push({ select: fontSizeSelect, read: function () { return editor.getAttributes('textStyle').fontSize || ''; } });
    const lineHeightSelect = createSelect('行距', LINE_HEIGHTS.map(function (lineHeight) {
        return [lineHeight, lineHeight === '' ? '行距' : lineHeight];
    }));
    lineHeightSelect.addEventListener('change', function () {
        if (lineHeightSelect.value === '') {
            editor.chain().focus().unsetLineHeight().run();
        } else {
            editor.chain().focus().setLineHeight(lineHeightSelect.value).run();
        }
    });
    selectStates.push({ select: lineHeightSelect, read: function () { return editor.getAttributes('textStyle').lineHeight || ''; } });
    addGroup(fontFamilySelect, fontSizeSelect, lineHeightSelect);

    const marksGroup = document.createElement('div');
    marksGroup.className = 'tiptap-toolbar-group';
    addToggle(marksGroup, '粗体', 'bold', function () { return editor.isActive('bold'); }, function (chain) { return chain.toggleBold(); });
    addToggle(marksGroup, '斜体', 'italic', function () { return editor.isActive('italic'); }, function (chain) { return chain.toggleItalic(); });
    addToggle(marksGroup, '下划线', 'underline', function () { return editor.isActive('underline'); }, function (chain) { return chain.toggleUnderline(); });
    addToggle(marksGroup, '删除线', 'strike', function () { return editor.isActive('strike'); }, function (chain) { return chain.toggleStrike(); });
    addToggle(marksGroup, '行内代码', 'code', function () { return editor.isActive('code'); }, function (chain) { return chain.toggleCode(); });
    const subscriptButton = createButton('下标', '<span class="tiptap-text-icon">x<sub>2</sub></span>', function () {
        editor.chain().focus().toggleSubscript().run();
    });
    toggleStates.push({ button: subscriptButton, isActive: function () { return editor.isActive('subscript'); } });
    marksGroup.appendChild(subscriptButton);
    const superscriptButton = createButton('上标', '<span class="tiptap-text-icon">x<sup>2</sup></span>', function () {
        editor.chain().focus().toggleSuperscript().run();
    });
    toggleStates.push({ button: superscriptButton, isActive: function () { return editor.isActive('superscript'); } });
    marksGroup.appendChild(superscriptButton);
    const clearFormattingButton = createButton('清除格式', svgIcon('clearFormatting'), function () {
        editor.chain().focus().unsetAllMarks().clearNodes().run();
    });
    marksGroup.appendChild(clearFormattingButton);
    toolbar.appendChild(marksGroup);

    let textColorButton;
    textColorButton = addPopupAttributes(createButton('文字颜色', svgIcon('textColor'), function () {
        togglePopover(textColorButton, 'text-color', function () { return createColorPanel('color'); });
    }));
    let backgroundColorButton;
    backgroundColorButton = addPopupAttributes(createButton('背景颜色', svgIcon('backgroundColor'), function () {
        togglePopover(backgroundColorButton, 'background-color', function () { return createColorPanel('background'); });
    }));
    addGroup(textColorButton, backgroundColorButton);

    const listGroup = document.createElement('div');
    listGroup.className = 'tiptap-toolbar-group';
    addToggle(listGroup, '无序列表', 'bulletList', function () { return editor.isActive('bulletList'); }, function (chain) { return chain.toggleBulletList(); });
    addToggle(listGroup, '有序列表', 'orderedList', function () { return editor.isActive('orderedList'); }, function (chain) { return chain.toggleOrderedList(); });
    toolbar.appendChild(listGroup);

    const blockGroup = document.createElement('div');
    blockGroup.className = 'tiptap-toolbar-group';
    addToggle(blockGroup, '引用', 'blockquote', function () { return editor.isActive('blockquote'); }, function (chain) { return chain.toggleBlockquote(); });
    addToggle(blockGroup, '代码块', 'codeBlock', function () { return editor.isActive('codeBlock'); }, function (chain) { return chain.toggleCodeBlock(); });
    toolbar.appendChild(blockGroup);

    const alignGroup = document.createElement('div');
    alignGroup.className = 'tiptap-toolbar-group';
    ['left', 'center', 'right', 'justify'].forEach(function (align) {
        const names = { left: '左对齐', center: '居中对齐', right: '右对齐', justify: '两端对齐' };
        const icons = { left: 'alignLeft', center: 'alignCenter', right: 'alignRight', justify: 'alignJustify' };
        addToggle(alignGroup, names[align], icons[align], function () { return editor.isActive({ textAlign: align }); }, function (chain) { return chain.setTextAlign(align); });
    });
    toolbar.appendChild(alignGroup);

    const insertGroup = document.createElement('div');
    insertGroup.className = 'tiptap-toolbar-group';
    let linkButton;
    linkButton = addPopupAttributes(createButton('插入链接', svgIcon('link'), function () { openLinkPanel(linkButton); }));
    insertGroup.appendChild(linkButton);
    const fileInput = document.createElement('input');
    fileInput.type = 'file';
    fileInput.accept = 'image/jpeg,image/png,image/webp,image/gif';
    fileInput.hidden = true;
    fileInput.setAttribute('aria-hidden', 'true');
    insertGroup.appendChild(fileInput);
    const imageButton = createButton('上传图片', svgIcon('image'), function () {
        fileInput.value = '';
        fileInput.click();
    });
    fileInput.addEventListener('change', async function () {
        const file = fileInput.files && fileInput.files[0];
        if (!file) {
            return;
        }
        if (typeof options.uploadImage !== 'function') {
            setStatus('图片上传功能尚未配置。', 'error', 4500);
            return;
        }
        imageButton.disabled = true;
        setStatus('正在上传图片，请稍候…', 'info', 0);
        try {
            const url = await options.uploadImage(file);
            if (!url) {
                throw new Error('图片上传失败，请稍后重试。');
            }
            editor.chain().focus().setImage({ src: url, alt: file.name || '图片' }).run();
            setStatus('图片已插入正文。', 'success', 2600);
        } catch (error) {
            setStatus(error && error.message ? error.message : '图片上传失败，请稍后重试。', 'error', 5000);
        } finally {
            imageButton.disabled = false;
            fileInput.value = '';
        }
    });
    insertGroup.appendChild(imageButton);
    if (typeof options.generateAiImage === 'function') {
        const aiImageButton = createButton(
            'AI配图（800×400）',
            svgIcon('sparkles') + '<span class="tiptap-ai-label">AI配图</span>',
            async function () {
                if (aiImageButton.disabled) {
                    return;
                }
                aiImageButton.disabled = true;
                setStatus('正在根据文章内容生成 800×400 AI 配图，请稍候…', 'info', 0);
                try {
                    const result = await options.generateAiImage({ content: editor.getHTML() });
                    const url = result && typeof result === 'object' ? result.url : result;
                    if (!url || typeof url !== 'string') {
                        throw new Error('AI 配图生成失败，请稍后重试。');
                    }
                    const alt = result && typeof result === 'object' && result.alt
                        ? String(result.alt)
                        : 'AI配图';
                    editor.chain().focus().insertContentAt(editor.state.selection.to, {
                        type: 'image',
                        attrs: { src: url, alt: alt }
                    }).run();
                    setStatus('AI 配图已生成并插入正文（800×400）。', 'success', 3200);
                } catch (error) {
                    setStatus(
                        error && error.message ? error.message : 'AI 配图生成失败，请稍后重试。',
                        'error',
                        6500
                    );
                } finally {
                    aiImageButton.disabled = false;
                }
            },
            'tiptap-ai-image-button'
        );
        insertGroup.appendChild(aiImageButton);
    }
    let tableButton;
    tableButton = addPopupAttributes(createButton('插入表格', svgIcon('table'), function () {
        if (editor.isActive('table')) {
            setStatus('当前光标位于表格中，请先离开或删除该表格，再插入新表格。', 'info', 3500);
            return;
        }
        togglePopover(tableButton, 'table', buildTablePanel);
    }));
    insertGroup.appendChild(tableButton);
    let emojiButton;
    emojiButton = addPopupAttributes(createButton('插入表情', svgIcon('emoji'), function () {
        togglePopover(emojiButton, 'emoji', buildEmojiPanel);
    }));
    insertGroup.appendChild(emojiButton);
    toolbar.appendChild(insertGroup);

    const viewGroup = document.createElement('div');
    viewGroup.className = 'tiptap-toolbar-group tiptap-toolbar-group-view';
    let fullscreenButton;
    fullscreenButton = createButton('全屏编辑', svgIcon('fullscreen'), function () {
        toggleFullscreen();
    });
    fullscreenButton.setAttribute('aria-pressed', 'false');
    viewGroup.appendChild(fullscreenButton);
    toolbar.appendChild(viewGroup);

    createTableBar();

    const editorInstance = new Editor({
        element: surface,
        content: options.content || '',
        extensions: [
            StarterKit.configure({
                heading: { levels: [1, 2, 3] },
                link: { openOnClick: false, autolink: true, linkOnPaste: true }
            }),
            TableKit.configure({
                table: {
                    resizable: true,
                    renderWrapper: true,
                    allowTableNodeSelection: true,
                    cellMinWidth: 80,
                    lastColumnResizable: true
                }
            }),
            TextAlign.configure({ types: ['heading', 'paragraph'] }),
            TextStyleKit,
            Image.configure({ inline: false, allowBase64: false }),
            Placeholder.configure({ placeholder: options.placeholder || '开始写作…' }),
            Subscript,
            Superscript
        ],
        editorProps: {
            attributes: {
                class: 'tiptap-editor-content',
                'aria-label': '文章正文',
                role: 'textbox',
                'aria-multiline': 'true',
                spellcheck: 'true'
            },
            transformPasted: function (slice) {
                return openSingleParagraphSlice(slice);
            }
        }
    });
    editor = editorInstance;

    function updateToolbar() {
        if (!toolbarReady || !editor) {
            return;
        }
        toggleStates.forEach(function (state) {
            const active = Boolean(state.isActive());
            state.button.classList.toggle('is-active', active);
            state.button.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        undoButton.disabled = !editor.can().undo();
        redoButton.disabled = !editor.can().redo();
        let headingValue = 'paragraph';
        if (editor.isActive('heading', { level: 1 })) {
            headingValue = '1';
        } else if (editor.isActive('heading', { level: 2 })) {
            headingValue = '2';
        } else if (editor.isActive('heading', { level: 3 })) {
            headingValue = '3';
        }
        headingSelect.value = headingValue;
        selectStates.forEach(function (state) {
            const value = String(state.read() || '');
            let found = false;
            Array.prototype.forEach.call(state.select.options, function (option) {
                if (option.value === value) {
                    found = true;
                }
            });
            state.select.value = found ? value : '';
        });
        textColorButton.classList.toggle('is-active', Boolean(editor.getAttributes('textStyle').color));
        backgroundColorButton.classList.toggle('is-active', Boolean(editor.getAttributes('textStyle').backgroundColor));
        linkButton.classList.toggle('is-active', editor.isActive('link'));
        tableBar.hidden = !editor.isActive('table');
        fullscreenButton.setAttribute('aria-pressed', isFullscreen ? 'true' : 'false');
    }

    editor.on('update', function () {
        if (typeof options.onUpdate === 'function') {
            options.onUpdate(editor.getHTML());
        }
        updateToolbar();
    });
    editor.on('selectionUpdate', updateToolbar);
    editor.on('transaction', updateToolbar);
    toolbarReady = true;
    updateToolbar();

    const onDocumentKeyDown = function (event) {
        if (event.key !== 'Escape') {
            return;
        }
        if (activePopover) {
            event.preventDefault();
            event.stopPropagation();
            closePopover();
            editor.commands.focus();
            return;
        }
        if (isFullscreen) {
            event.preventDefault();
            toggleFullscreen(false);
        }
    };
    document.addEventListener('keydown', onDocumentKeyDown, true);

    let destroyed = false;
    return {
        getHTML: function () {
            return editor.getHTML();
        },
        setHTML: function (html) {
            editor.commands.setContent(html || '', { emitUpdate: false });
        },
        focus: function () {
            editor.commands.focus();
        },
        isFullscreen: function () {
            return isFullscreen;
        },
        destroy: function () {
            if (destroyed) {
                return;
            }
            destroyed = true;
            closePopover();
            document.removeEventListener('keydown', onDocumentKeyDown, true);
            document.body.classList.remove('editor-fullscreen-open');
            const card = shell.closest ? shell.closest('.admin-card') : null;
            if (card) {
                card.classList.remove('editor-fullscreen-active');
            }
            editor.destroy();
            shell.remove();
            mount.classList.remove('tiptap-editor-mount');
        }
    };
}
