/**
 * Banqiao 后台通用交互脚本。
 *
 * 仅承担 CSS 无法完成的少量原生交互：
 * 1. 表单提交前根据 data-confirm 弹出确认框（删除等不可逆操作）；
 * 2. 样式开关表单（form[data-autosubmit]）拨动后自动提交，实现“拨动即保存、立即生效”；
 * 3. 邮件自动回复页：编辑邮件主题或 HTML 模板时，实时替换示例占位符并刷新主题文字与 iframe 预览；
 * 4. 首页侧栏卡片排序：支持原生拖放与上下方向键调整顺序，顺序变化后自动提交保存；
 * 5. 文章编辑页：分类下拉与置顶方式联动（未选分类时禁用分类置顶并回退不置顶）；
 * 6. 文章编辑页：发布时间选择未来时间时自动切换为“定时发送”，时间改为当前或过去时自动切回“发布”（草稿保持草稿）；
 * 7. 文章编辑页：常用标签点击加入 / 移出标签输入框，并同步选中态；
 * 8. 在文章编辑页挂载 Tiptap 编辑器（打包文件 editor.js 暴露 window.BanqiaoEditor）。
 */
(function () {
  'use strict';

  /**
   * 样式开关自动提交：监听带 data-autosubmit 的表单内复选框、单选框与范围拉杆变化，变化后立即提交整张表单。
   * 说明：表单同时包含标签样式、热力样式两组单选与透明度/磨砂度/圆角三个拉杆，提交时会把当前状态一并保存；
   * 范围拉杆只在松手触发 change 时提交，拖动过程不会反复刷新页面；
   * 优先使用 requestSubmit 以保留 HTML5 表单校验与 submit 事件，旧浏览器回退到 form.submit()。
   * @returns {void}
   */
  function initAutoSubmit() {
    var forms = document.querySelectorAll('form[data-autosubmit]');
    Array.prototype.forEach.call(forms, function (form) {
      form.addEventListener('change', function (event) {
        var target = event.target;
        // 只响应复选框、单选框与范围拉杆的变化，避免文本输入触发频繁提交。
        if (!target || target.tagName !== 'INPUT' || ['checkbox', 'radio', 'range'].indexOf(target.type) === -1) {
          return;
        }
        if (typeof form.requestSubmit === 'function') {
          form.requestSubmit();
        } else {
          form.submit();
        }
      });
    });
  }

  /**
   * 范围拉杆数值实时显示：拖动拉杆时同步更新同组 <output> 的文字，不触发提交。
   * 说明：输出元素通过 data-output 指定 id，data-unit 指定后缀（% 或 px）；脚本未加载时服务端已输出初始值。
   * @returns {void}
   */
  function initRangeOutput() {
    var inputs = document.querySelectorAll('.style-range-input[data-output]');
    Array.prototype.forEach.call(inputs, function (input) {
      var output = document.getElementById(input.getAttribute('data-output') || '');
      if (!output) {
        return;
      }
      var unit = input.getAttribute('data-unit') || '';
      var sync = function () {
        output.textContent = input.value + unit;
      };
      // 拖动过程中实时刷新数值；提交由左侧表单底部“保存”按钮统一处理。
      input.addEventListener('input', sync);
      sync();
    });
  }

  // 删除类表单确认：监听 submit，用户取消时阻止提交。
  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!form || !form.matches || !form.matches('form[data-confirm]')) {
      return;
    }
    var message = form.getAttribute('data-confirm') || '确定执行此操作吗？';
    if (!window.confirm(message)) {
      event.preventDefault();
    }
  });

  /**
   * 首页侧栏卡片排序：在带 data-sidebar-order 的表单内，对 data-sidebar-sort-list 列表项启用原生拖放排序。
   * 说明：仅用原生拖放事件（dragstart / dragover / drop / dragend）完成 DOM 移动；
   * 拖动结束或键盘按 ↑ ↓ 移动后，若顺序确实发生变化才同步隐藏字段并提交表单，避免无意义刷新。
   * @returns {void}
   */
  function initSidebarSort() {
    var form = document.querySelector('form[data-sidebar-order]');
    var list = form ? form.querySelector('[data-sidebar-sort-list]') : null;
    var orderInput = form ? form.querySelector('input[name="sidebar_order"]') : null;
    if (!form || !list || !orderInput) {
      return;
    }

    // 读取当前列表项顺序并拼接为设置项要求的英文逗号分隔键名。
    var getOrder = function () {
      return Array.prototype.map.call(list.querySelectorAll('[data-widget-key]'), function (item) {
        return item.getAttribute('data-widget-key') || '';
      }).join(',');
    };

    // 将当前顺序写入隐藏字段并提交表单；优先 requestSubmit 以保留 HTML5 表单提交行为。
    var saveOrder = function () {
      orderInput.value = getOrder();
      if (typeof form.requestSubmit === 'function') {
        form.requestSubmit();
      } else {
        form.submit();
      }
    };

    var dragging = null;
    var startOrder = '';

    // 拖动开始：记录起始顺序与当前被拖动卡片，写入纯文本数据保证主流浏览器可正常启动拖放。
    list.addEventListener('dragstart', function (event) {
      var item = event.target && event.target.closest ? event.target.closest('[data-widget-key]') : null;
      if (!item || item.parentNode !== list) {
        return;
      }
      dragging = item;
      startOrder = getOrder();
      item.classList.add('is-dragging');
      if (event.dataTransfer) {
        event.dataTransfer.effectAllowed = 'move';
        try {
          event.dataTransfer.setData('text/plain', startOrder);
        } catch (error) {
          // 部分旧浏览器禁止写入自定义数据，忽略即可，不影响基于 DOM 的排序。
        }
      }
    });

    // 拖动经过：根据指针位于目标卡片上半部还是下半部决定插入到目标之前或之后，实现自由实时预览。
    list.addEventListener('dragover', function (event) {
      if (!dragging) {
        return;
      }
      event.preventDefault();
      if (event.dataTransfer) {
        event.dataTransfer.dropEffect = 'move';
      }
      var target = event.target && event.target.closest ? event.target.closest('[data-widget-key]') : null;
      if (!target || target === dragging || target.parentNode !== list) {
        return;
      }
      var rect = target.getBoundingClientRect();
      var insertAfter = (event.clientY - rect.top) > (rect.height / 2);
      list.insertBefore(dragging, insertAfter ? target.nextSibling : target);
    });

    // 允许放置：阻止浏览器默认行为，避免拖放结束时触发页面跳转。
    list.addEventListener('drop', function (event) {
      if (dragging) {
        event.preventDefault();
      }
    });

    // 拖动结束：移除拖动样式；若顺序发生变化则自动保存，刷新后显示保存成功提示。
    list.addEventListener('dragend', function () {
      if (!dragging) {
        return;
      }
      dragging.classList.remove('is-dragging');
      dragging = null;
      if (getOrder() !== startOrder) {
        saveOrder();
      }
    });

    // 键盘排序：聚焦卡片后用 ↑ ↓ 键与相邻卡片交换位置，作为拖动的无障碍替代操作。
    list.addEventListener('keydown', function (event) {
      if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') {
        return;
      }
      var item = event.target && event.target.closest ? event.target.closest('[data-widget-key]') : null;
      if (!item || item.parentNode !== list) {
        return;
      }
      var sibling = event.key === 'ArrowUp' ? item.previousElementSibling : item.nextElementSibling;
      if (!sibling || sibling.parentNode !== list || !sibling.hasAttribute('data-widget-key')) {
        return;
      }
      event.preventDefault();
      var before = getOrder();
      if (event.key === 'ArrowUp') {
        list.insertBefore(item, sibling);
      } else {
        list.insertBefore(sibling, item);
      }
      if (getOrder() !== before) {
        saveOrder();
      }
    });
  }

  /**
   * 邮件模板实时预览：监听带 data-mail-preview-form 的表单内主题与模板输入，把示例占位符替换为示例数据后刷新预览。
   * 说明：示例 HTML 与纯文本占位符值由服务端 JSON 编码在表单 data-sample-html / data-sample-text 属性中；
   * 预览 iframe 带 sandbox 隔离脚本，脚本未加载时服务端已渲染好初始预览，仍可正常使用。
   * @returns {void}
   */
  function initMailPreview() {
    var form = document.querySelector('form[data-mail-preview-form]');
    if (!form) {
      return;
    }
    var subjectInput = form.querySelector('[name="mail_reply_subject"]');
    var templateInput = form.querySelector('[name="mail_reply_template"]');
    var subjectOut = document.getElementById('mail-preview-subject');
    var frame = document.getElementById('mail-preview-frame');
    if (!subjectInput || !templateInput || !subjectOut || !frame) {
      return;
    }
    var sampleHtml = {};
    var sampleText = {};
    try {
      sampleHtml = JSON.parse(form.getAttribute('data-sample-html') || '{}');
      sampleText = JSON.parse(form.getAttribute('data-sample-text') || '{}');
    } catch (error) {
      // 示例数据解析失败时保持服务端初始预览，不影响表单正常提交。
      return;
    }
    // 逐条替换占位符：使用 split/join 而非正则，避免占位符中的花括号被当作正则语法。
    var replaceAll = function (source, map) {
      var result = source;
      Object.keys(map).forEach(function (key) {
        result = result.split(key).join(String(map[key]));
      });
      return result;
    };
    var update = function () {
      subjectOut.textContent = replaceAll(subjectInput.value || '', sampleText);
      frame.setAttribute('srcdoc', replaceAll(templateInput.value || '', sampleHtml));
    };
    subjectInput.addEventListener('input', update);
    templateInput.addEventListener('input', update);
  }

  /**
   * 挂载 Tiptap 编辑器：隐藏降级文本框，初始化工具栏并同步 HTML / JSON 字段。
   * @returns {void}
   */
  function initEditor() {
    var shell = document.querySelector('[data-editor-root]');
    if (!shell || !window.BanqiaoEditor) {
      return;
    }
    var mountPoint = document.getElementById('editor-mount');
    var toolbar = document.getElementById('editor-toolbar');
    var htmlField = document.getElementById('content_html');
    var jsonField = document.getElementById('content_json');
    if (!mountPoint || !toolbar || !htmlField) {
      return;
    }
    // 编辑器就绪后隐藏原始 textarea；脚本未加载时 textarea 仍可正常提交。
    htmlField.classList.add('is-hidden');
    // 读取正文容器上的图片上传接口地址与当前表单的 CSRF 令牌，供编辑器工具栏“图片”按钮上传时使用。
    var uploadUrl = shell.getAttribute('data-upload-url') || '';
    var csrfField = document.querySelector('input[name="_csrf"]');
    var csrfToken = csrfField && typeof csrfField.value === 'string' ? csrfField.value : '';
    window.BanqiaoEditor.mount({
      root: mountPoint,
      toolbar: toolbar,
      htmlField: htmlField,
      jsonField: jsonField,
      uploadUrl: uploadUrl,
      csrfToken: csrfToken
    });
  }

  /**
   * 文章编辑页置顶联动：分类选择为“未分类”时禁用“分类置顶”按钮；若当前正选中分类置顶，则自动回退到“不置顶”。
   * 说明：原生 disabled 已阻止点击，此处仅补充无障碍 aria-disabled 状态并与下拉框 change 事件同步。
   * @returns {void}
   */
  function initPostPinState() {
    var categorySelect = document.getElementById('post-category');
    var categoryPin = document.getElementById('post-pin-category');
    var nonePin = document.getElementById('post-pin-none');
    if (!categorySelect || !categoryPin || !nonePin) {
      return;
    }
    var sync = function () {
      // 分类下拉框使用 0 表示未分类，只有大于 0 的有效分类才允许选择分类置顶。
      var hasCategory = parseInt(categorySelect.value, 10) > 0;
      categoryPin.disabled = !hasCategory;
      var label = document.querySelector('label[for="post-pin-category"]');
      if (label) {
        label.classList.toggle('is-disabled', !hasCategory);
        label.setAttribute('aria-disabled', hasCategory ? 'false' : 'true');
      }
      // 切换为未分类时，如果原先停留在分类置顶，自动切回不置顶，避免提交无效组合。
      if (!hasCategory && categoryPin.checked) {
        nonePin.checked = true;
      }
    };
    categorySelect.addEventListener('change', sync);
    // 页面初始化即同步一次，覆盖浏览器回退缓存中分类为未选中的情况。
    sync();
  }

  /**
   * 文章编辑页定时发送联动：发布时间选择未来时间时，状态自动切换为“定时发送”；时间改为当前或过去时，定时发送自动切回“发布”。
   * 说明：草稿状态不自动改动，草稿下选择未来时间仍保持草稿；之后手动点“发布”时若时间仍在未来，会自动切到定时发送。
   * 服务端保存时也会按同样规则再次校正，确保关闭 JavaScript 直接提交时结果一致。
   * @returns {void}
   */
  function initPostScheduleState() {
    var pubInput = document.getElementById('post-published-at');
    var publishInput = document.getElementById('post-status-publish');
    var draftInput = document.getElementById('post-status-draft');
    var scheduledInput = document.getElementById('post-status-scheduled');
    if (!pubInput || !publishInput || !draftInput || !scheduledInput) {
      return;
    }
    var statusInputs = [publishInput, draftInput, scheduledInput];

    // 判断发布时间输入框当前值是否晚于浏览器当前时间；空值或格式不完整时按非未来处理。
    var isFutureTime = function () {
      var value = pubInput.value;
      if (!value) {
        return false;
      }
      var parsed = new Date(value);
      if (isNaN(parsed.getTime())) {
        return false;
      }
      return parsed.getTime() > Date.now();
    };

    // 根据发布时间决定是否需要自动切换发布 / 定时发送；草稿状态保持不变。
    var syncFromTime = function () {
      var future = isFutureTime();
      if (future) {
        // 未来时间且当前是“发布”：自动转为“定时发送”。
        if (publishInput.checked) {
          scheduledInput.checked = true;
        }
      } else if (scheduledInput.checked) {
        // 时间不再是未来且当前是“定时发送”：自动切回“发布”。
        publishInput.checked = true;
      }
    };

    // 用户手动切换状态时同样校验：定时发送只对应未来时间；发布在未来时间下自动转为定时发送；草稿不受限制。
    var syncFromStatus = function () {
      var future = isFutureTime();
      if (publishInput.checked && future) {
        scheduledInput.checked = true;
      } else if (scheduledInput.checked && !future) {
        publishInput.checked = true;
      }
    };

    pubInput.addEventListener('change', syncFromTime);
    pubInput.addEventListener('input', syncFromTime);
    Array.prototype.forEach.call(statusInputs, function (input) {
      input.addEventListener('change', syncFromStatus);
    });
    // 页面加载完成后立即同步一次，覆盖浏览器回退缓存或历史未来时间数据。
    syncFromTime();
  }

  /**
   * 文章编辑页常用标签快捷选择：点击标签胶囊可加入或移出 #post-tags 输入框，并实时同步高亮与 aria-pressed。
   * 说明：仅修改输入框的值与选中态，最终仍由整张文章表单统一提交保存；支持中英文逗号分隔并去除首尾空白。
   * @returns {void}
   */
  function initCommonTags() {
    var wrappers = document.querySelectorAll('[data-common-tags]');
    Array.prototype.forEach.call(wrappers, function (wrap) {
      var targetId = wrap.getAttribute('data-tags-target') || '';
      var input = document.getElementById(targetId);
      if (!input) {
        return;
      }
      var chips = wrap.querySelectorAll('[data-tag-name]');
      // 解析输入框当前标签列表：按中英文逗号拆分、去空白、丢弃空项。
      var parseTags = function () {
        return input.value.split(/[,，]+/).map(function (part) {
          return part.trim();
        }).filter(function (part) {
          return part !== '';
        });
      };
      // 同步每个标签胶囊的选中样式与读屏按压状态，匹配时忽略大小写。
      var syncChips = function () {
        var current = parseTags().map(function (name) {
          return name.toLocaleLowerCase();
        });
        Array.prototype.forEach.call(chips, function (chip) {
          var name = (chip.getAttribute('data-tag-name') || '').toLocaleLowerCase();
          var selected = current.indexOf(name) !== -1;
          chip.classList.toggle('is-selected', selected);
          chip.setAttribute('aria-pressed', selected ? 'true' : 'false');
        });
      };
      // 监听常用标签区域点击：已存在则移除，不存在则追加到末尾，重新拼接输入框值。
      wrap.addEventListener('click', function (event) {
        var target = event.target;
        var chip = target && target.closest ? target.closest('[data-tag-name]') : null;
        if (!chip || !wrap.contains(chip)) {
          return;
        }
        var name = chip.getAttribute('data-tag-name') || '';
        if (name === '') {
          return;
        }
        var lower = name.toLocaleLowerCase();
        var next = [];
        var removed = false;
        parseTags().forEach(function (tag) {
          if (tag.toLocaleLowerCase() === lower) {
            removed = true;
          } else {
            next.push(tag);
          }
        });
        if (!removed) {
          next.push(name);
        }
        input.value = next.join(', ');
        syncChips();
        // 派发原生 input 事件，便于后续可能的监听者同步状态。
        input.dispatchEvent(new Event('input', { bubbles: true }));
      });
      // 手动修改标签输入框时也实时刷新常用标签高亮。
      input.addEventListener('input', syncChips);
      syncChips();
    });
  }

  // 所有后台页面都需要初始化样式开关自动提交；脚本以 defer 加载，这里再统一等待 DOM 就绪。
  function initAdmin() {
    initAutoSubmit();
    initRangeOutput();
    initSidebarSort();
    initMailPreview();
    initPostPinState();
    initPostScheduleState();
    initCommonTags();
    initEditor();
  }

  // 脚本以 defer 加载，若 DOM 尚未就绪则等待 DOMContentLoaded。
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAdmin);
  } else {
    initAdmin();
  }
})();