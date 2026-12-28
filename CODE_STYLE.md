# Banqiao 代码规范与标准作业流程（CODE_STYLE）

> 适用范围：本项目内所有 PHP、HTML 模板、CSS、JavaScript、SQL 与服务器配置代码。
> 新增或修改代码时，必须同时满足以下四项要求，并在交付前完成“自检清单”。

## 一、PHP 书写规范

1. **严格类型**：所有 PHP 文件首行 `<?php` 后声明 `declare(strict_types=1);`。
2. **PSR-12 基础**：4 空格缩进；类使用大驼峰、方法使用小驼峰、常量全大写；控制结构左花括号不换行；文件末尾保留换行。
3. **类型声明完整**：函数、方法参数与返回值均声明类型（含 `void`、`never`、`?Type`）；类属性声明类型。
4. **严格比较**：业务判断统一使用 `===` / `!==`；`in_array` 第三参数传 `true`。
5. **数据库访问**：只允许 PDO 预处理语句（`prepare` + `execute` / `bindValue`），禁止字符串拼接用户输入；动态表名、排序字段必须走白名单。
6. **输出转义**：模板输出用户可控内容必须经过 `e()`（`htmlspecialchars` + `ENT_QUOTES`）；富文本入库前与输出前均经过 `sanitize_html()` 白名单净化。
7. **CSRF 防护**：所有写操作表单包含 `csrf_field()`；POST 处理入口调用 `Csrf::requireValid()` 或 `Csrf::verify()`，使用 `hash_equals` 比较。
8. **认证与会话**：后台页面入口统一 `require_admin()`；密码使用 `password_hash(PASSWORD_DEFAULT)` 与 `password_verify`；登录成功后 `session_regenerate_id(true)`；会话 Cookie 开启 `HttpOnly` 与 `SameSite=Lax`。
9. **文件访问保护**：非入口 PHP 文件（类库、函数库、模板、布局）顶部必须包含 `if (!defined('BANQIAO_ROOT')) { http_response_code(404); exit; }`；入口文件才定义 `BANQIAO_ROOT`。
10. **错误处理**：数据库写事务使用 `try / commit / rollBack`；不在页面直接输出密码、哈希或完整连接串。

## 二、W3C 与语义化规范

1. HTML5 结构完整：`<!DOCTYPE html>`、`<html lang="zh-CN">`、`<meta charset="utf-8">`、viewport 与唯一 `<title>`。
2. 语义标签：`header`、`nav`、`main`、`article`、`section`、`aside`、`footer` 按内容职责使用。
3. **每页唯一 `<h1>`**：前台首页 h1 为列表标题，文章页为文章标题，后台页面为页面标题；页眉品牌与侧栏标题不使用 h1。
4. **id 唯一**：同一页面不得出现重复 id；模板局部变量与表单 id 使用语义化前缀（如 `comment-`、`set-`）。
5. 表单无障碍：每个输入控件都有关联 `<label for>`；装饰性内容标记 `aria-hidden="true"`；分组导航带 `aria-label`。
6. 图片必须有 `alt`；外部链接带 `rel="noopener noreferrer"`。
7. 表格结构完整：保留 `thead / tbody / tr / th / td`，表头使用 `scope="col"`，合并单元格使用 `colspan / rowspan`。
8. 禁止行内事件属性（`onclick` 等）与内联脚本；JavaScript 全部放在外部文件并通过 `<script src>` 引入。
9. 前台默认页面不依赖 JavaScript（表单、评论回复、日历、搜索均使用原生 HTML + CSS 完成）。
10. CSS 属性合法：颜色统一引用 `:root` 变量；避免使用废弃属性。

## 三、注释规范（100% 中文注释）

1. **每个文件头**：说明文件职责、所属包或主题、关键约束。
2. **每个 PHP 函数 / 方法**：包含功能说明与 `@param`、`@return`，异常情况注明 `@throws`。
3. **每个关键分支**：如登录限流、事务回滚、删除级联清理、CSRF 校验失败等，必须说明“为什么这样处理”。
4. **每个 HTML 模板块**：标明该区块用途（页眉品牌、工具条、作者卡片、评论表单等）。
5. **每条 CSS 规则或规则组**：注明用途与状态（悬停 / 选中 / 聚焦 / 禁用 / 当前日 / 响应式 / 减少动效等）。本项目的 `install.css`、`style.css`、`admin.css` 已逐条注释。
6. **每段 JavaScript**：说明触发时机、作用与边界条件；打包入口 `entry.js` 的工具函数含 JSDoc。
7. **每条 SQL / 字段**：`install/schema.sql` 中每张表均有表级说明；页面内联 SQL 在关键处说明用途与安全处理（如 LIKE 通配符转义、事务顺序）。
8. 修改代码时同步补全或更新注释，禁止出现与实现不一致的过时注释。

## 四、CSS 优先原则

1. 能用 CSS 与原生 HTML 实现的样式、状态与交互（`:hover`、`:focus-within`、`:checked`、`transition`、原生表单校验、`<details>/<summary>`）必须用 CSS 实现。
2. 禁止用 JavaScript 重复实现 CSS 已有能力（如悬停、弹层显隐、简单选项卡）。
3. 仅当 CSS 无法完成时才允许少量原生 JavaScript：本项目仅有后台“删除确认”、后台“外观拉杆实时数值显示（含保留的样式表单自动提交能力，当前前台样式页为手动保存）”和“Tiptap 编辑器挂载”三处。
4. 不引入任何第三方前端 JS 库；Tiptap 通过 npm 包本地打包为 `system/admin/assets/editor.js`，不依赖外部 CDN。
5. **后台设置卡片统一规范**：后台“样式与功能”“Gravatar 头像”等设置页的所有卡片必须同时添加 `.settings-card` 共享类，统一由该类控制卡片内边距与文字层级，禁止按页面或按左右卡片单独覆盖标题、说明、表单标签与按钮字号，避免出现一个卡片大、一个卡片小：
   - 卡片内边距统一 `18px 22px 16px`，卡片标题 `.panel-title` 统一 `17px / 1.4`、`margin: 0 0 8px`；
   - 卡片说明 `.panel-desc` 统一 `12px / 1.55`、`margin: -2px 0 10px`；
   - 表单标签与分组标题统一 `13px / 600 / 1.5`，字段提示 `.field-hint` 统一 `12px / 1.55`，输入框与文件选择框文字统一 `14px`；
   - 卡片内操作按钮统一为小号胶囊（`12px / 700 / 1.5`，内边距 `3px 12px`，普通 `.glass-btn` 在 `.settings-card` 内自动收为该规格）；
   - 新增设置卡片必须复用同一套共享类与规则；调整卡片紧凑度时统一修改 `.settings-card`，不得只改单页或单张卡片。左右卡片仍需等高、底边对齐，主要操作按钮沉底对齐；一侧为多张卡片纵向排列时（如“Gravatar 头像”页右侧“添加自定义头像源”与“使用说明”），整列总高度必须与相邻单张卡片顶部、底边同时对齐，由网格等高拉伸配合最后一张卡片弹性填充实现，禁止出现右栏比左卡长或短一截。

## 五、安全基线

| 风险 | 处置方式 | 主要位置 |
| --- | --- | --- |
| SQL 注入 | PDO 真实预处理 + 表名白名单 | `system/lib/Database.php`、`Blog.php`、各后台页面 |
| XSS | 输出 `e()` + 富文本白名单 `sanitize_html()` | `system/functions.php`、前后台模板 |
| CSRF | 会话令牌 + `hash_equals` | `system/lib/Csrf.php` |
| 暴力登录 | 连续失败 5 次锁定 60 秒 | `system/admin/pages/login.php` |
| 会话固定 | 登录后重置会话 ID | `system/lib/Auth.php` |
| 点击劫持 | `X-Frame-Options: SAMEORIGIN` + CSP `frame-ancestors` | `system/bootstrap.php` |
| 脚本注入 | CSP `script-src 'self'`，无内联脚本 | `system/bootstrap.php` |
| 垃圾评论 | CSRF + 蜜罐字段 + 审核队列 | `index.php`、后台留言管理 |
| 刷阅读量 | 同一会话同一文章只计一次 | `Blog::addView()` |
| 安装重入 | 存在 `users/config.php` 即锁定 | `install/index.php` |

## 六、标准作业流程（SOP）

1. **需求确认**：明确本次改动范围、涉及文件与验收点，不擅自扩大范围、不参考或修改无关的已有程序。
2. **变更设计**：先确定数据结构与路由影响；涉及数据库字段时同步更新 `install/schema.sql`。
3. **编码实现**：按本规范逐文件书写，补全中文注释；CSS 规则逐条注释。
4. **本地校验**：
   - `php -l` 检查全部 PHP 文件（0 错误）；
   - `node --check` 检查全部 JS 文件；
   - 需要时用 `php -S 127.0.0.1:8181 router.php` 启动内置服务器做冒烟测试；
   - 核对 HTML 结构（唯一 h1、id 唯一、label、alt、表格结构）。
5. **版本与记录**：功能或修复完成后更新 `VERSION` 与 `README.md` 的版本记录。版本号规则：起始 `0.1`，之后依次为 `0.1.1`、`0.1.2`……。
6. **打包发布**：将 `Banqiao/` 目录内容打包为 `Banqiao-<版本号>.zip`（zip 根目录直接是 `index.php`、`system/`、`users/`、`install/`）。
7. **部署调试**：FTP 上传至站点 `www` 目录；浏览器执行 `install/index.php` 完成安装；随后依次验证：
   前台首页、分类页、标签页、搜索、日期归档、文章页、评论提交与审核、RSS；
   后台登录、写文章（Tiptap 文本/标题/列表/引用/代码块/链接/表格）、保存、编辑、删除、分类标签、留言审核、站点设置、修改密码、退出登录。
8. **在线回归**：检查 HTTP 状态码、PHP 报错输出、资源 404、样式与响应式；若修复缺陷则递增版本号并重新打包上传。

## 七、交付前自检清单

- [ ] 全部 PHP 文件 `declare(strict_types=1)`，函数有参数与返回类型、有 `@param/@return`。
- [ ] 新增 SQL 全部使用预处理，表名/排序字段在白名单内。
- [ ] 新增输出均经过 `e()` 或 `sanitize_html()`。
- [ ] 新增表单包含 CSRF 隐藏域，POST 入口已校验。
- [ ] 每页唯一 h1，id 唯一，表单控件有 label，图片有 alt，表格有 thead/tbody/th。
- [ ] 无内联事件、无内联脚本、无第三方 JS 库。
- [ ] CSS 每条规则有中文注释，颜色使用 `:root` 变量，包含悬停/聚焦/响应式/减少动效说明。
- [ ] 后台设置页所有卡片均带 `.settings-card` 共享类，标题、说明、表单标签、提示与按钮字号及卡片内边距一致（对照“样式与功能”与“Gravatar 头像”两页检查，不能一个卡片大、一个卡片小）；一侧多张卡片的右栏总高度与左侧相邻卡片顶底对齐。
- [ ] PHP 文件头、HTML 模板块、关键分支、JS 段落均有中文注释。
- [ ] `php -l` 与 `node --check` 全部通过。
- [ ] `VERSION` 与 `README.md` 版本记录已同步更新。