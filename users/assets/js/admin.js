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

    var emojiCategories = [
        {
            id: 'common',
            label: '常用',
            items: [
                ['😀', '开心 笑脸'], ['😄', '大笑 开心'], ['😂', '笑哭 开心'], ['🤣', '笑翻 开心'],
                ['😊', '微笑 害羞'], ['😍', '喜欢 花痴'], ['🥰', '喜爱 爱心'], ['😘', '飞吻 亲吻'],
                ['😎', '酷 墨镜'], ['🤔', '思考 疑惑'], ['😅', '尴尬 流汗'], ['😭', '大哭 难过'],
                ['😡', '生气 愤怒'], ['😴', '睡觉 困'], ['🤗', '拥抱 开心'], ['😉', '眨眼 调皮'],
                ['🥳', '庆祝 派对'], ['🤩', '惊喜 星星眼'], ['🥺', '期待 可怜'], ['😳', '惊讶 脸红'],
                ['🤯', '震惊 爆炸头'], ['😱', '害怕 惊恐'], ['😇', '天使 微笑'], ['🙂', '微笑 平静']
            ]
        },
        {
            id: 'faces',
            label: '表情',
            items: [
                ['😁', '露齿笑 开心'], ['😃', '开心 笑'], ['😆', '眯眼笑'], ['😋', '好吃 调皮'],
                ['😜', '吐舌 调皮'], ['🤪', '搞怪'], ['🤑', '发财 钱'], ['🤓', '书呆子 眼镜'],
                ['😌', '放松 满足'], ['😔', '失落 难过'], ['😢', '流泪 难过'], ['😤', '哼 生气'],
                ['😠', '生气'], ['🤬', '愤怒 骂人'], ['😬', '尴尬 咬牙'], ['🙄', '翻白眼'],
                ['😏', '得意 笑'], ['😒', '无语 不屑'], ['😑', '无语 平静'], ['😶', '无言'],
                ['😮', '惊讶'], ['😲', '震惊'], ['😵', '晕 眼冒金星'], ['🤐', '闭嘴 保密'],
                ['🤨', '怀疑 挑眉'], ['🫠', '融化 尴尬'], ['🫡', '敬礼']
            ]
        },
        {
            id: 'gestures',
            label: '手势',
            items: [
                ['👍', '赞 好的'], ['👎', '踩 不好'], ['👏', '鼓掌 拍手'], ['🙌', '欢呼 举手'],
                ['🙏', '感谢 祈祷'], ['🤝', '握手 合作'], ['👌', '好的 OK'], ['✌️', '胜利 耶'],
                ['🤞', '好运 交叉手指'], ['🤟', '爱你 手势'], ['🤘', '摇滚 手势'], ['👉', '右 指向'],
                ['👈', '左 指向'], ['👆', '上 指向'], ['👇', '下 指向'], ['👋', '你好 挥手'],
                ['💪', '加油 肌肉'], ['🙇', '鞠躬 抱歉'], ['🤦', '扶额 无奈'], ['🤷', '耸肩 不知道'],
                ['🫰', '比心 手指'], ['🤙', '打电话 手势'], ['🤌', '捏合 手势'], ['🙋', '举手 提问'],
                ['💅', '美甲 涂指甲']
            ]
        },
        {
            id: 'animals',
            label: '动物',
            items: [
                ['🐶', '狗 小狗'], ['🐱', '猫 小猫'], ['🐭', '鼠 老鼠'], ['🐹', '仓鼠'],
                ['🐰', '兔子'], ['🦊', '狐狸'], ['🐻', '熊'], ['🐼', '熊猫'],
                ['🐨', '考拉'], ['🐯', '老虎'], ['🦁', '狮子'], ['🐮', '牛'],
                ['🐷', '猪'], ['🐸', '青蛙'], ['🐵', '猴子'], ['🐔', '鸡'],
                ['🐧', '企鹅'], ['🐦', '鸟'], ['🐴', '马'], ['🐝', '蜜蜂'],
                ['🦋', '蝴蝶'], ['🐢', '乌龟'], ['🐙', '章鱼'], ['🦄', '独角兽'],
                ['🌸', '樱花 花'], ['🌻', '向日葵 花'], ['🌈', '彩虹'], ['☀️', '太阳 晴天'],
                ['🌙', '月亮 晚安'], ['⭐', '星星'], ['🔥', '火 热门'], ['❄️', '雪 冷'], ['🌊', '海浪 水']
            ]
        },
        {
            id: 'food',
            label: '食物',
            items: [
                ['🍎', '苹果'], ['🍊', '橙子'], ['🍋', '柠檬'], ['🍉', '西瓜'],
                ['🍇', '葡萄'], ['🍓', '草莓'], ['🍑', '桃子'], ['🍍', '菠萝'],
                ['🥭', '芒果'], ['🥝', '猕猴桃'], ['🍒', '樱桃'], ['🥥', '椰子'],
                ['🍔', '汉堡'], ['🍟', '薯条'], ['🍕', '披萨'], ['🍜', '面条 拉面'],
                ['🍚', '米饭'], ['🍣', '寿司'], ['🍰', '蛋糕'], ['🍩', '甜甜圈'],
                ['🍪', '饼干'], ['🍫', '巧克力'], ['☕', '咖啡 热饮'], ['🍵', '茶'],
                ['🥤', '饮料 可乐'], ['🍺', '啤酒'], ['🍷', '红酒'], ['🥂', '干杯 庆祝']
            ]
        },
        {
            id: 'activity',
            label: '活动',
            items: [
                ['⚽', '足球'], ['🏀', '篮球'], ['🏈', '橄榄球'], ['⚾', '棒球'],
                ['🎾', '网球'], ['🏐', '排球'], ['🏓', '乒乓球'], ['🏸', '羽毛球'],
                ['🎯', '目标 飞镖'], ['🎮', '游戏 手柄'], ['🎲', '骰子 游戏'], ['🎸', '吉他 音乐'],
                ['🎹', '钢琴 音乐'], ['🎵', '音乐 音符'], ['🎨', '画画 调色板'], ['🎬', '电影 场记板'],
                ['🎉', '庆祝 彩带'], ['🎁', '礼物'], ['🏆', '奖杯 冠军'], ['🏅', '奖牌'],
                ['🎂', '生日 蛋糕'], ['🎈', '气球 派对'], ['🎤', '唱歌 麦克风'], ['🎧', '耳机 音乐'],
                ['🏃', '跑步 运动'], ['🚴', '骑车 骑行']
            ]
        },
        {
            id: 'places',
            label: '地点',
            items: [
                ['✈️', '飞机 旅行'], ['🚗', '汽车'], ['🚕', '出租车'], ['🚌', '公交 巴士'],
                ['🚲', '自行车'], ['🚆', '火车 高铁'], ['🚢', '轮船 邮轮'], ['🏠', '家 房子'],
                ['🏢', '办公楼 城市'], ['🏫', '学校'], ['🏥', '医院'], ['🏖️', '海滩 度假'],
                ['🏔️', '雪山 山'], ['🌋', '火山'], ['🗺️', '地图 旅行'], ['🧳', '行李箱 旅行'],
                ['🏕️', '露营 帐篷'], ['🌍', '地球 世界'], ['🌏', '地球 亚洲'], ['🗽', '自由女神 纽约'],
                ['🗼', '东京塔 日本'], ['🏯', '城堡 建筑'], ['🚀', '火箭 出发'], ['🛸', '飞碟 外星'],
                ['🌉', '桥 夜景']
            ]
        },
        {
            id: 'objects',
            label: '物品',
            items: [
                ['💡', '灯泡 想法'], ['💻', '电脑 笔记本'], ['📱', '手机'], ['📷', '相机 拍照'],
                ['🎥', '摄像机 视频'], ['📚', '书 学习'], ['📖', '阅读 书'], ['📝', '笔记 写字'],
                ['✏️', '铅笔 编辑'], ['📌', '图钉 标记'], ['📎', '回形针 附件'], ['🔗', '链接'],
                ['🔒', '锁 安全'], ['🔑', '钥匙'], ['⏰', '闹钟 时间'], ['⌛', '沙漏 时间'],
                ['📅', '日历 日期'], ['📊', '图表 数据'], ['📈', '上升 增长'], ['💰', '钱 财富'],
                ['💎', '钻石'], ['🛒', '购物车'], ['🧰', '工具箱'], ['🧹', '打扫 清洁'], ['🔔', '铃铛 通知']
            ]
        },
        {
            id: 'symbols',
            label: '符号',
            items: [
                ['✅', '对勾 完成'], ['❌', '叉 错误'], ['❗', '感叹号 注意'], ['❓', '问号 疑问'],
                ['💯', '满分 一百'], ['⚠️', '警告 注意'], ['❤️', '红心 爱'], ['💔', '心碎 难过'],
                ['💕', '双心 喜欢'], ['✨', '闪光 星光'], ['💫', '眩晕 星星'], ['🔕', '静音 关闭'],
                ['⚡', '闪电 能量'], ['💤', '睡眠 呼噜'], ['💬', '对话 消息'], ['💭', '想法 气泡'],
                ['📢', '喇叭 公告'], ['🔍', '搜索 放大镜'], ['➕', '加号 添加'], ['➖', '减号 删除'],
                ['➡️', '右箭头 下一步'], ['⬆️', '上箭头 向上'], ['⬇️', '下箭头 向下'], ['🔄', '刷新 循环'],
                ['⏳', '沙漏 等待'], ['🧡', '橙心'], ['💛', '黄心'], ['💚', '绿心'], ['💙', '蓝心'],
                ['💜', '紫心'], ['🤍', '白心'], ['🖤', '黑心'], ['🎊', '庆祝 彩球']
            ]
        }
    ];

    function createTableSelector(tableModule, picker) {
        var root = document.createElement('span');
        root.className = 'table-up-select-box';
        var grid = document.createElement('span');
        grid.className = 'table-up-select-box__block';
        var items = [];
        var maxRows = 8;
        var maxCols = 8;
        var markActive = function (row, col) {
            items.forEach(function (item) {
                item.classList.toggle('active', Number(item.getAttribute('data-row')) <= row && Number(item.getAttribute('data-col')) <= col);
            });
        };
        for (var row = 1; row <= maxRows; row++) {
            for (var col = 1; col <= maxCols; col++) {
                var item = document.createElement('span');
                item.className = 'table-up-select-box__item';
                item.setAttribute('data-row', String(row));
                item.setAttribute('data-col', String(col));
                item.setAttribute('role', 'button');
                item.setAttribute('aria-label', row + ' 行 × ' + col + ' 列');
                item.setAttribute('title', row + ' 行 × ' + col + ' 列');
                grid.appendChild(item);
                items.push(item);
            }
        }
        grid.addEventListener('mouseover', function (event) {
            var target = event.target.closest ? event.target.closest('.table-up-select-box__item') : null;
            if (!target || !grid.contains(target)) {
                return;
            }
            root.setAttribute('data-row', target.getAttribute('data-row'));
            root.setAttribute('data-col', target.getAttribute('data-col'));
            markActive(Number(target.getAttribute('data-row')), Number(target.getAttribute('data-col')));
        });
        grid.addEventListener('mouseleave', function () {
            root.removeAttribute('data-row');
            root.removeAttribute('data-col');
            markActive(0, 0);
        });
        grid.addEventListener('click', function (event) {
            var target = event.target.closest ? event.target.closest('.table-up-select-box__item') : null;
            if (!target || !grid.contains(target)) {
                return;
            }
            var rows = Number(target.getAttribute('data-row'));
            var cols = Number(target.getAttribute('data-col'));
            if (rows > 0 && cols > 0) {
                tableModule.insertTable(rows, cols, 'user');
                if (picker && typeof picker.close === 'function') {
                    picker.close();
                }
            }
        });
        root.appendChild(grid);
        return root;
    }

    function TinyEmojiPicker(options) {
        options = options || {};
        var root = document.createElement('div');
        root.className = 'tiny-emoji-picker';
        root.setAttribute('role', 'dialog');
        root.setAttribute('aria-label', '选择表情');
        var tabs = document.createElement('div');
        tabs.className = 'tiny-emoji-tabs';
        var search = document.createElement('input');
        search.type = 'search';
        search.className = 'tiny-emoji-search';
        search.placeholder = '搜索表情…';
        search.setAttribute('aria-label', '搜索表情');
        search.setAttribute('spellcheck', 'false');
        var grid = document.createElement('div');
        grid.className = 'tiny-emoji-grid';
        root.appendChild(tabs);
        root.appendChild(search);
        root.appendChild(grid);
        var activeCategory = emojiCategories[0].id;
        var query = '';
        var updateTabs = function () {
            Array.prototype.forEach.call(tabs.children, function (tab) {
                var active = tab.getAttribute('data-category') === activeCategory;
                tab.classList.toggle('is-active', active);
                tab.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
        };
        var renderGrid = function () {
            grid.innerHTML = '';
            var normalized = query.trim().toLowerCase();
            var items = [];
            var seen = {};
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
                var empty = document.createElement('div');
                empty.className = 'tiny-emoji-empty';
                empty.textContent = '没有找到匹配的表情';
                grid.appendChild(empty);
                return;
            }
            items.forEach(function (item) {
                var button = document.createElement('button');
                button.type = 'button';
                button.className = 'tiny-emoji-item';
                button.textContent = item[0];
                button.title = item[1];
                button.setAttribute('aria-label', item[1]);
                button.addEventListener('click', function () {
                    if (typeof options.onEmojiSelect === 'function') {
                        options.onEmojiSelect({ native: item[0], name: item[1] });
                    }
                });
                grid.appendChild(button);
            });
        };
        emojiCategories.forEach(function (category) {
            var tab = document.createElement('button');
            tab.type = 'button';
            tab.className = 'tiny-emoji-tab';
            tab.textContent = category.label;
            tab.setAttribute('data-category', category.id);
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
        var handleMouseDown = function (event) {
            if (root.contains(event.target)) {
                return;
            }
            if (typeof options.onClickOutside === 'function') {
                options.onClickOutside(event);
            }
        };
        var handleKeyDown = function (event) {
            if (event.key === 'Escape' && typeof options.onClickOutside === 'function') {
                options.onClickOutside({ target: document.body });
            }
        };
        document.addEventListener('mousedown', handleMouseDown, true);
        document.addEventListener('keydown', handleKeyDown, true);
        var remove = root.remove.bind(root);
        root.remove = function () {
            document.removeEventListener('mousedown', handleMouseDown, true);
            document.removeEventListener('keydown', handleKeyDown, true);
            remove();
        };
        updateTabs();
        renderGrid();
        return root;
    }

    function positionEmojiPicker(button, picker) {
        return new Promise(function (resolve) {
            var rect = button.getBoundingClientRect();
            var width = picker.offsetWidth;
            var height = picker.offsetHeight;
            var margin = 12;
            var gap = 8;
            var x = Math.min(Math.max(margin, rect.left), Math.max(margin, window.innerWidth - width - margin));
            var y = rect.bottom + gap;
            if (y + height > window.innerHeight - margin) {
                y = Math.max(margin, rect.top - height - gap);
            }
            resolve({
                x: x + (window.pageXOffset || 0),
                y: y + (window.pageYOffset || 0)
            });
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
                    'table-up': {
                        customSelect: createTableSelector,
                        texts: { fullCheckboxText: '表格占满整行' }
                    },
                    emoji: {
                        EmojiPicker: TinyEmojiPicker,
                        emojiData: emojiCategories,
                        emojiPickerPosition: positionEmojiPicker
                    },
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
