# Banqiao 0.4.31

Banqiao 是一个使用 **PHP + MySQL** 编写的轻量博客程序，面向个人写作、长期归档和低依赖部署。项目不使用运行时框架或 Composer 依赖：核心由 `system/classes` 中的 `final class` 静态服务、Repository、PDO 和原生 PHP 模板组成，前后台共用同一个入口和路由表。

> 当前版本：**0.4.31**。版本号以根目录 `VERSION` 为唯一版本源。
>
> 本文档随**纯净安装包**分发。安装包不包含 `docs/`、`tests/`、示例截图、`system/config.php` 和安装锁；这些内容在源码仓库中的用途见“源码仓库附加文件”。

## 文档目录

1. 功能概览
2. 环境要求
3. 安装、配置与升级
4. 架构与请求生命周期
5. 完整文件结构
6. 变量插值
7. 页面路由
8. 接口列表（HTTP API 与 PHP API）
9. 函数列表
10. SQL 链式查询与 PDO 约定
11. 自定义数据类型
12. 网络组件
13. 安全设计摘要
14. CLI、迁移与应急工具
15. 版本与许可

## 1. 功能概览

- **文章**：草稿/发布/定时发送、全局/分类置顶、可自由修改文章日期与时间（自定义日历和时间弹层）、分类、标签与常用标签快捷选择、摘要、评论开关、浏览量、上下篇、相关文章、按月归档、RSS 2.0。
- **编辑器**：离线版 Tiptap 3.35.3（`window.BanqiaoTiptap`，基于 `@tiptap/core`、StarterKit 与 `@tiptap/extension-table`），支持标题、字体字号、行距、颜色、对齐、列表、引用、代码、链接、上下标、清除格式、表格、表情、全屏和本地图片上传；JavaScript 不可用时回退到原生 `textarea`。
- **AI 配图**：后台“站点设置 → 功能 → AI 配图”可启用并配置 OpenAI 兼容或 Google Gemini 协议的 API 地址、模型和密钥；文章编辑器工具栏的“AI配图”按钮根据标题、摘要和正文生成并保存 800×400 JPG，自动插入正文。
- **前台**：磨砂玻璃主题、可切换 Logo/标题、作者卡片、分类/随机彩色标签/日历或年度热力图/最新留言侧栏、友情链接页、搜索、登录和错误页。
- **评论**：访客评论、回复、待审核/通过/垃圾状态、蜜罐、频率限制、可配置的登录/评论图形验证码、绝对屏蔽词与灰度屏蔽词/正则；可选评论自动邮件回复，博主回复有邮箱且允许通知的原评论时发送邮件，支持 SMTP 发信及 POP3/IMAP 收信连接测试。
- **友情链接**：公开申请、手动添加、审核/拒绝、拖拽排序、定时复查、远程回链检测；检测时固定 DNS 结果并验证 TLS 证书。
- **外观**：站点 Logo/背景、颜色、卡片透明度、模糊、圆角、侧栏卡片顺序、月历/热力图切换；后台提供实时预览。
- **SEO 与伪静态**：文章 URL 模板、canonical、Open Graph、robots、自动描述/关键词、可启用的标准 XML Sitemap；Apache/IIS/Nginx 规则预览和写入。
- **安全默认值**：PDO 预处理、CSRF、会话轮换、登录限流与锁定、Argon2id/bcrypt 密码、服务端 HTML 白名单清洗、上传图片重编码、安全响应头。
- **安装**：浏览器安装向导、环境检测、建表、管理员创建、可选示例数据、安装锁与 `system/config.php` 生成。

## 2. 环境要求

- PHP **8.1+**，推荐 PHP 8.2 或 8.4。
- PHP 扩展：`pdo_mysql`、`mbstring`、`openssl`、`fileinfo`、`dom`、`gd`、`session`；友情链接复查、IP 地区查询和 AI 配图还需要 `curl`。
- MySQL **8.0+** 或 MariaDB **10.6+**。
- Web 服务器：Apache 2.4（`mod_rewrite`、`mod_headers`）、Nginx + PHP-FPM，或 IIS 7+（FastCGI + URL Rewrite Module 2.x）。
- 本地开发可使用 PHP 内置服务器，但不要用于公网生产。
- 需要写入的目录：安装时 `system/`、`install/`、`content/uploads/`、`storage/`；运行期间至少 `content/uploads/`、`storage/` 和 `system/config.php`（仅在安装时写入）必须由 PHP 进程可写。安装完成后建议把 `system/config.php` 和 `install/.installed` 设为只读。

## 3. 安装、配置与升级

### 3.1 安装

1. 将安装包解压到 Web 根目录，例如 `/var/www/banqiao` 或 `htdocs/banqiao`。
2. 准备 MySQL 数据库和账号。账号至少需要目标库的 `CREATE`、`ALTER`、`INDEX`、`INSERT`、`UPDATE`、`DELETE`、`SELECT` 权限；安装器也可以在账号有权限时创建数据库。
3. 浏览器访问 `https://你的域名/install/`（子目录部署时自动计算基础路径），按向导填写数据库、管理员和站点信息，并选择是否导入示例数据。
4. 安装成功后，安装器写入 `system/config.php` 和 `install/.installed`；安装目录会锁定为 HTTP 403。之后从 `/login` 登录后台 `/admin`。
5. 生产环境启用 HTTPS，并在 Web 服务器层配置重写规则。文章 URL 模板的 Nginx 规则可从后台“功能 → SEO 与伪静态设置”生成并写入 `storage/nginx-custom-rewrite.conf`，然后在 Nginx 中 include 该文件。
6. 不要将真实 `system/config.php`、`.installed`、数据库备份或上传目录提交到版本库。

本地开发命令（在项目根目录执行）：

```bash
php -d extension=gd -S 127.0.0.1:8088 -t . router.php
```

然后访问 `http://127.0.0.1:8088/install/`。内置服务器只用于开发和测试；HTTPS 的 `Secure` Cookie 仅在 HTTPS 下生效。

### 3.2 配置数组

`system/config.example.php` 是配置样例，`site.url` 故意留空，数据库端口使用通用默认 `3306`；安装器会在安装时生成 `system/config.php`，自动写入当前访问地址（协议 + Host + 子目录）。`config()` 支持点号路径，例如 `config('db.host')`。

| 配置键 | 类型 | 作用 |
| --- | --- | --- |
| `app.version` | string | 配置中记录的安装版本标记。运行时版本仍以 `VERSION` 文件定义 `BANQIAO_VERSION` 为准。 |
| `app.debug` | bool | 是否开启调试显示；可在后台“安全中心 → 调试模式”切换，需要 `system/config.php` 可写。生产环境应保持 `false`。 |
| `app.key` | string | 至少 32 字节的随机密钥；用于 HMAC（IP 标识、限流键等），不要泄露或随意更换。 |
| `app.timezone` | string | 站点与数据库连接的时区，默认 `Asia/Shanghai`。 |
| `app.installed_at` | string | 安装时间标记。 |
| `db.host` | string | 数据库主机。 |
| `db.port` | int | 数据库端口。 |
| `db.name` | string | 数据库名。 |
| `db.user` | string | 数据库用户名。 |
| `db.pass` | string | 数据库密码。 |
| `db.charset` | string | 连接字符集；仅允许 `utf8mb4` 或 `utf8`，非法值回退 `utf8mb4`。 |
| `site.url` | string | 站点绝对 URL（可包含子目录）；示例中为空，安装器会按访问地址写入。用于 `absolute_url()`、文章模板 `{%host%}`、canonical 与 RSS。 |

### 3.3 升级

- 先备份数据库和 `system/config.php`，再替换程序文件；不要删除 `content/uploads/`、`storage/`、`system/config.php` 和 `install/.installed`。
- 有数据库结构变更的版本运行 `php scripts/migrate.php`。该脚本可重复执行；全新安装已包含完整结构，不需要迁移。当前未发布版本的迁移脚本还会把未修改的旧版评论邮件默认模板更新为博主回复通知模板，自定义模板不会被覆盖。
- 升级后确认 `VERSION`、页面版本、登录、文章与伪静态规则正常。
- **0.4.27 修正配置示例中的本机地址：`site.url` 留空由安装器写入实际访问地址，示例数据库端口改为通用默认 `3306`；数据库表结构未变更**。从 0.4.26 升级可备份后直接替换程序文件，继续使用原 `system/config.php` 即可，无需运行迁移脚本。
- **0.4.28 新增 Gravatar 官方源、Cravatar 国内镜像与自定义多源头像源选项；数据库表结构未变更**。从 0.4.27 升级可备份后直接替换程序文件，无需运行迁移脚本。
- **0.4.29 修复页脚超链接输出，后台安全中心新增调试模式开关并适配 PHP 8.5 PDO 常量，优化后台侧栏与安全中心开关布局；数据库表结构未变更**。从 0.4.28 升级可备份后直接替换程序文件，无需运行迁移脚本。
- **0.4.30 后台富文本编辑器由 TinyEditor 替换为 Tiptap 3.35.3，表格改用 `@tiptap/extension-table`；移除 Fluent Editor/quill-table-up 资源与依赖，新增编辑器构建链，并适配 Tiptap HTML 清洗；数据库表结构未变更**。从 0.4.29 升级可备份后直接替换程序文件，无需运行迁移脚本；旧 TinyEditor 表格正文保持可读。
- **0.4.31 修复 Tiptap 复制粘贴换段与编辑器校验布局，优化分类、标签、安全中心与站点设置的提示位置；新增别名自动小写、彩色标签、常用标签快捷选择、文章日期自定义日历与时间弹层、未来日期自动定时发送、文章状态按钮和 Tiptap 清除格式按钮，并移除基础设置中的“预览前台”按钮；数据库结构未变更**。从 0.4.30 升级可备份后直接替换程序文件，无需运行迁移脚本。

## 4. 架构与请求生命周期

### 4.1 目录分层

| 位置 | 作用 |
| --- | --- |
| `index.php`、`router.php` | HTTP 入口与 PHP 内置服务器开发路由。 |
| `system/bootstrap.php` | 定义常量、加载助手函数和自动加载器、加载配置、启动会话、初始化数据库与错误处理。 |
| `system/helpers.php` | 全局辅助函数（URL、转义、设置、输入、响应、日志、日期、分页等）。 |
| `system/routes.php` | 注册 61 条 GET/POST 路由。 |
| `system/classes/` | 核心服务、Repository、安全组件、渲染器与基础控制器。 |
| `system/classes/Controllers/` | 前台、认证、验证码、评论、友情链接控制器。 |
| `system/themes/glass/` | 前台原生 PHP 模板与组件。 |
| `users/controllers/` | 后台控制器（均继承 `AdminBaseController`）。 |
| `users/views/admin/` | 后台原生 PHP 模板。 |
| `users/assets/`、`system/assets/` | 后台/前台 CSS、JS、图标和离线编辑器资源。 |
| `install/` | 安装向导、初始 SQL 和示例数据。 |
| `scripts/` | CLI 迁移和到期友情链接复查。 |
| `content/uploads/` | 上传图片，按年/月分目录保存。 |
| `storage/` | 日志、会话、IP 地区缓存、锁文件和 Nginx include 文件，Web 不可访问。 |

### 4.2 请求流程

1. Web 服务器把不存在对应文件的请求重写到 `index.php`；Apache/IIS 规则分别在 `.htaccess`/`web.config` 中。
2. `index.php` 加载 `system/bootstrap.php`，随后 `require system/routes.php` 得到 `Router`。
3. 对 GET 请求，入口通过 `register_shutdown_function` 在响应结束后调用 `FriendLinkService::runScheduledIfDue()`，执行到期的友链复查。
4. `banqiao_request_path()` 解析当前请求路径并去掉部署子目录前缀；`PseudoStatic::resolvePostPath()` 把自定义文章 URL 映射回内部 `/post/{slug}` 路径。
5. `Router::dispatch()` 匹配路由并实例化控制器；控制器调用 Repository/Service，最后通过 `View` 返回 HTML、RSS XML、PNG 或 JSON。
6. 任何未捕获异常交给 `banqiao_handle_exception()`：`HttpException` 保留 HTTP 状态和安全文案，其他异常只记日志并输出 500。

### 4.3 自动加载

`system/bootstrap.php` 使用两个命名空间前缀，不需要 Composer：

- `Banqiao\System\` → `system/classes/`（例如 `Banqiao\System\Auth` → `system/classes/Auth.php`，`Banqiao\System\Controllers\FrontController` → `system/classes/Controllers/FrontController.php`）。
- `Banqiao\Users\Controllers\` → `users/controllers/`（例如 `Banqiao\Users\Controllers\AdminController` → `users/controllers/AdminController.php`）。

### 4.4 响应类型

- 普通页面：`text/html; charset=UTF-8`，由 `View::render()` / `View::admin()` 输出。
- RSS：`GET /feed` 返回 `application/rss+xml; charset=UTF-8`。
- Sitemap：启用后 `GET /sitemap.xml` 返回 `application/xml; charset=UTF-8` 的标准 `urlset` 文档。
- 验证码：`GET /captcha/{scope}` 返回 `image/png`，带 `Cache-Control: no-store` 与 `X-Content-Type-Options: nosniff`。
- 上传：`POST /admin/upload` 返回 JSON（成功含 `ok`、`url`、`path`、`filename`）。
- 其余后台表单 POST 成功/失败通常返回 303 重定向并写入一次性 flash；表单校验错误可返回 422 的 HTML 页面。

## 5. 完整文件结构

### 5.1 纯净安装包文件树

以下是纯净安装包中的全部 **120** 个文件（包括本 README 和 `CHANGELOG.md`）。每行 `#` 后是该文件的职责。

```text
Banqiao/
├── content/  # 公开内容目录
│   └── uploads/  # 公开图片上传目录
│       ├── .gitkeep  # 保留空的图片上传目录。
│       └── .htaccess  # Apache 下禁止上传目录执行 PHP/CGI 等脚本并拒绝危险扩展名。
├── install/  # 安装器与数据库结构
│   ├── .htaccess  # 安装目录只允许访问 index.php，拒绝 SQL/MD/日志等文件。
│   ├── index.php  # 安装向导：环境检测、数据库建表、管理员、可选示例数据、写配置和安装锁。
│   ├── sample-data.php  # 安装器可选导入的示例分类、标签、文章、评论与默认设置数据。
│   ├── schema.sql  # 初始数据库结构：10 张 InnoDB/utf8mb4 表、索引、外键和 CHECK 约束。
│   └── style.css  # 安装向导专用样式。
├── scripts/  # CLI 维护脚本
│   ├── .htaccess  # 禁止通过 Web 访问 scripts 目录。
│   ├── migrate.php  # 幂等 CLI 迁移：补充历史表、文章置顶范围与评论邮件回复字段，更新旧版邮件模板，并重编顺序文章地址。
│   └── recheck-links.php  # CLI 友情链接检测入口：仅执行到期的定时复查，可配合系统计划任务。
├── storage/  # 不可公开的运行时目录
│   ├── logs/  # 应用/安装/PHP 错误日志
│   │   └── .gitkeep  # 保留 logs 目录。
│   ├── .htaccess  # 禁止 Web 访问 storage 中的日志、缓存、会话和锁文件。
│   └── nginx-custom-rewrite.conf  # Nginx 自定义文章 URL include 规则的写入/替换文件，初始为空。
├── system/  # 系统代码与资源
│   ├── assets/  # 前台静态资源
│   │   ├── css/  # 前台样式
│   │   │   └── theme.css  # 前台主题、响应式、日历/热力图、评论和富文本内容的视觉样式。
│   │   ├── images/  # 站点图片
│   │   │   └── favicon.svg  # 站点 SVG 图标。
│   │   ├── js/  # 前台脚本
│   │   │   └── theme.js  # 前台脚本：移动导航、Gravatar 源回退、外观预览/交互等。
│   │   └── .htaccess  # 允许直接访问 system/assets 下的静态资源。
│   ├── certs/  # 受信任 CA 证书
│   │   └── cacert.pem  # Mozilla CA 根证书包；IpRegion 与 RemoteLinkChecker 的 cURL HTTPS 校验使用。
│   ├── classes/  # 核心类与仓储/服务
│   │   ├── Controllers/  # 前台/认证/验证码/评论/友链控制器
│   │   │   ├── AdminBaseController.php  # 后台控制器基类：requireAdmin 鉴权并把 adminUser 注入模板。
│   │   │   ├── AuthController.php  # 登录页、登录提交（限流/验证码/地区限制）与注销。
│   │   │   ├── CaptchaController.php  # 输出 image/png 会话验证码并禁止缓存。
│   │   │   ├── CommentController.php  # 访客评论/回复：CSRF、蜜罐、限流、验证码、审核状态；博主回复有邮箱且允许通知的原评论时发送邮件。
│   │   │   ├── FriendLinkController.php  # 前台友情链接页与公开申请提交。
│   │   │   └── FrontController.php  # 前台页面控制器：首页、文章、分类、标签、归档、搜索、RSS 与 Sitemap。
│   │   ├── AiImageGenerator.php  # AI 配图：OpenAI 兼容 / Gemini 请求、文章内容提示词、800×400 图片保存。
│   │   ├── Appearance.php  # 外观设置值：Logo、背景图、配色、玻璃卡片与安全 CSS。
│   │   ├── Auth.php  # 登录态、角色校验、密码哈希与登录失败键。
│   │   ├── Captcha.php  # 会话图形验证码：按 login/comment 分别生成、校验、渲染 PNG。
│   │   ├── Client.php  # 访客 IP：只信任 REMOTE_ADDR，并提供 HMAC 后的 IP 标识。
│   │   ├── CommentMailer.php  # 评论自动回复邮件：模板占位符渲染、SMTP 发送与结果记录。
│   │   ├── CommentRepository.php  # comments 表的查询、分页、状态变更、邮件回复状态、删除与计数。
│   │   ├── CommentSafety.php  # 评论安全检查：绝对/灰度屏蔽词、正则、异常 Unicode 与控制字符。
│   │   ├── Csrf.php  # 会话绑定的 CSRF 令牌生成、轮换与校验。
│   │   ├── Database.php  # PDO 连接工厂与全局连接容器；初始化时设置时区与严格 sql_mode。
│   │   ├── FriendLinkRepository.php  # friend_links 表访问：申请、审核、排序、检测结果记录。
│   │   ├── FriendLinkService.php  # 友情链接申请/人工复查/自动审核/定时复查/周期计算。
│   │   ├── HtmlSanitizer.php  # 基于 DOM 的富文本白名单清洗与纯文本提取。
│   │   ├── HttpException.php  # 带 HTTP 状态码的预期异常（业务错误、403/404/419 等）。
│   │   ├── IpRegion.php  # 后台 IP 地区查询与关键词授权；公网查询缓存 24 小时。
│   │   ├── LoginThrottle.php  # 登录失败锁定：连续失败 5 次锁定 15 分钟。
│   │   ├── Mailer.php  # 纯 Socket 轻量 SMTP 客户端：SSL/STARTTLS、AUTH PLAIN/LOGIN、邮件组装与连接测试。
│   │   ├── MailboxClient.php  # 纯 Socket POP3/IMAP 收信连接测试，不依赖 imap 扩展。
│   │   ├── PostRepository.php  # posts 表：文章查询、分页、增删改、浏览量、相邻/相关文章、归档和日历统计。
│   │   ├── PseudoStatic.php  # 文章自定义 URL 模板：校验、路径匹配、URL 生成、服务器规则预览与写入。
│   │   ├── RateLimiter.php  # 基于数据库的固定时间窗口原子计数限流器。
│   │   ├── RemoteLinkChecker.php  # SSRF 安全的远程回链检测：校验并固定 DNS IP、限跳转、限大小、验证 TLS。
│   │   ├── Router.php  # 轻量路由器：GET/POST、命名占位符、后缀 .html 兼容、405 与 404。
│   │   ├── Session.php  # 安全会话：HttpOnly、SameSite=Lax、HTTPS Secure、严格模式、空闲超时与 ID 轮换。
│   │   ├── SettingRepository.php  # settings 键值表读写；事务式 updateMany。
│   │   ├── SidebarCards.php  # 侧栏卡片注册表与排序规范化。
│   │   ├── Sitemap.php  # 标准 XML Sitemap 生成：首页、已发布文章、分类、标签与归档。
│   │   ├── Slug.php  # slug 合法性、生成和唯一性处理。
│   │   ├── TermRepository.php  # categories/tags/post_tags 的分类标签读写和关联。
│   │   ├── Uploader.php  # 图片校验与重编码：上传文件安全处理，或把 AI 返回图居中裁切为 800×400 JPG。
│   │   ├── UserRepository.php  # users 表：登录用户、管理员、邮箱与密码更新。
│   │   └── View.php  # 原生 PHP 模板渲染（render/admin/error/partial），extract 数据并隔离输出缓冲。
│   ├── themes/  # 前台主题
│   │   └── glass/  # Banqiao 磨砂玻璃主题模板
│   │       ├── archives.php  # 归档总览页：按年/月分组的文章计数导航。
│   │       ├── article.php  # 文章详情页：正文、标签、上下篇、相关文章与评论区。
│   │       ├── calendar-heatmap.php  # 侧栏年度文章热力图卡片（calendar_style=heatmap）。
│   │       ├── calendar.php  # 侧栏月历卡片；?cal=YYYY-MM 可切换月份。
│   │       ├── classify.php  # 前台分类导航/归档筛选区域。
│   │       ├── comment.php  # 评论列表、回复目标、评论表单、验证码与邮件回复选择。
│   │       ├── error.php  # HTTP 错误页。
│   │       ├── footer.php  # 三栏页脚；替换 {version}/{year}，启用 Sitemap 时在最后追加链接。
│   │       ├── header.php  # 页面框架、SEO/OG/Canonical、Sitemap 发现链接、搜索与侧栏卡片装配。
│   │       ├── latest-comments.php  # 最新审核通过的顶级留言侧栏卡片。
│   │       ├── links.php  # 友情链接展示与申请表单。
│   │       ├── listing.php  # 首页/分类/标签/搜索/月归档共用的列表布局与分页。
│   │       ├── login.php  # 后台登录视图（含可选验证码）。
│   │       ├── pagination.php  # 分页导航组件。
│   │       ├── post.php  # 文章卡片与文章正文共用模板，$detail 区分详情/列表形态。
│   │       ├── search.php  # 顶部站内搜索表单。
│   │       └── tags.php  # 标签云侧栏区域。
│   ├── .htaccess  # 禁止直接访问系统源码、配置和模板，只放行常见静态资源扩展名。
│   ├── bootstrap.php  # 引导：路径/版本常量、自动加载、配置、时区、错误处理、会话与数据库初始化。
│   ├── config.example.php  # 配置样例（app/db/site）；安装器据此生成 system/config.php。
│   ├── helpers.php  # 全局辅助函数：转义、URL、设置、输入、响应、日志、日期、摘要和分页等。
│   └── routes.php  # 返回 Router 实例并注册前台、登录与后台的全部 61 条路由。
├── users/  # 后台用户侧代码与资源
│   ├── assets/  # 后台静态资源
│   │   ├── css/  # 后台样式
│   │   │   └── admin.css  # 后台布局、表单、导航、编辑器、外观预览和响应式样式。
│   │   ├── js/  # 后台脚本
│   │   │   └── admin.js  # 后台交互：导航、选项卡、编辑器初始化、上传与 AI 配图、邮件模板预览、排序和外观预览。
│   │   ├── vendor/  # 第三方离线依赖
│   │   │   └── tiptap/  # Tiptap 编辑器离线产物
│   │   │       ├── LICENSE-linkifyjs.txt  # linkifyjs 上游 MIT 许可证。
│   │   │       ├── LICENSE-prosemirror.txt  # ProseMirror 上游 MIT 许可证。
│   │   │       ├── LICENSE-tiptap.txt  # Tiptap 上游 MIT 许可证。
│   │   │       ├── THIRD_PARTY_LICENSES.txt  # ProseMirror 及其子包许可说明。
│   │   │       ├── VERSION  # Tiptap 版本号 3.35.3。
│   │   │       ├── tiptap-editor.min.css  # 离线编辑器、表格与弹层样式。
│   │   │       └── tiptap-editor.min.js  # esbuild 离线包，暴露 window.BanqiaoTiptap。
│   │   └── .htaccess  # 允许直接访问后台样式和脚本。
│   ├── controllers/  # 后台控制器
│   │   ├── AdminController.php  # 后台概览：统计、最新文章与运行环境。
│   │   ├── AiImageController.php  # 管理员 AI 配图 JSON API：CSRF、同源、限流、文章内容校验与错误提示。
│   │   ├── CommentAdminController.php  # 后台评论列表、审核状态切换和删除。
│   │   ├── FriendLinkAdminController.php  # 后台手动添加、审核、拒绝、删除、复查与全量检测。
│   │   ├── PostAdminController.php  # 后台文章列表、新建、编辑、删除与发布选项。
│   │   ├── SecurityAdminController.php  # 安全中心：登录/评论验证码、后台 IP 地区限制、调试模式、修改密码。
│   │   ├── SettingAdminController.php  # 站点基础设置、功能（SEO/伪静态/Sitemap/Gravatar/友链/评论安全与邮件/AI 配图）和样式设置。
│   │   ├── TermAdminController.php  # 后台分类与标签的增删改和排序。
│   │   └── UploadController.php  # 管理员图片上传 JSON API：CSRF、同源、限流、GD 重编码。
│   ├── views/  # 后台视图
│   │   └── admin/  # 后台页面模板
│   │       ├── categories.php  # 后台分类列表与分类编辑表单。
│   │       ├── comments.php  # 后台评论审核列表、状态筛选与操作按钮。
│   │       ├── dashboard.php  # 后台概览：统计卡、快捷行动、最新文章与环境信息。
│   │       ├── layout.php  # 后台壳层：侧栏、顶栏、admin flash、主内容插槽与脚本。
│   │       ├── links.php  # 功能页友情链接管理面板：审核、手动添加、拖拽排序、检测结果。
│   │       ├── post-form.php  # 文章新建/编辑表单：标题、正文编辑器、文章日期、分类、常用标签、状态和上传 / AI 配图 URL。
│   │       ├── posts.php  # 后台文章列表：状态/搜索筛选、分页和操作。
│   │       ├── security.php  # 安全中心视图：验证码、IP 地区限制、调试模式与修改密码。
│   │       ├── settings-ai-image.php  # AI 配图设置：协议、API 地址、模型、密钥与 800×400 生成说明。
│   │       ├── settings-features.php  # 功能设置：SEO/伪静态/Sitemap、Gravatar 源、友情链接、评论安全邮件与 AI 配图标签。
│   │       ├── settings-mail.php  # 博主回复邮件通知卡片：SMTP、POP3/IMAP、连接测试、可编辑 HTML 模板、占位符说明与预览弹窗。
│   │       ├── settings-style.php  # 样式设置：日历与标签样式、Logo/背景、配色、玻璃效果与实时预览。
│   │       ├── settings.php  # 站点设置：站点信息、作者资料、显示互动和页脚。
│   │       └── tags.php  # 后台标签列表与标签编辑表单。
│   └── .htaccess  # 禁止直接访问后台控制器/视图，仅放行常见静态资源扩展名。
├── .htaccess  # Apache 重写、文章 URL 标记块、私有目录/隐藏文件保护与安全响应头。
├── CHANGELOG.md  # 版本变更记录。
├── LICENSE  # 项目 MIT 许可证；第三方许可证见 vendor 目录。
├── README.md  # 本文档：安装、文件结构、变量、路由、接口、函数、SQL、数据与网络组件参考。
├── VERSION  # 唯一版本源；当前版本 0.4.31。
├── index.php  # 唯一 HTTP 入口：引导、到期友链复查、文章 URL 解析、路由分发与异常处理。
├── router.php  # PHP 内置服务器开发路由：拦截私有路径、静态资源直通、转交安装器或 index.php。
└── web.config  # IIS 的 URL Rewrite、默认文档、隐藏文件与私有目录访问保护。
```

### 5.2 源码仓库附加文件（不随纯净安装包）

| 路径 | 作用 |
| --- | --- |
| `.editorconfig` | 编辑器缩进、换行和字符集约定。 |
| `.gitattributes` | 将生成的 Tiptap 压缩资源标记为 generated，并关闭其空白检查。 |
| `.gitignore` | 忽略真实配置、安装锁、运行日志、缓存、会话、锁文件、本地图片、Node 构建依赖、测试缓存、IDE 文件和临时管理员重置工具。 |
| `package.json` | Tiptap、StarterKit、`@tiptap/extension-table` 等依赖与 `build:editor` 构建脚本。 |
| `pnpm-lock.yaml` | pnpm 11 依赖锁定文件，固定 Tiptap 3.35.3 等构建依赖。 |
| `pnpm-workspace.yaml` | pnpm 11 允许 esbuild 安装脚本的配置。 |
| `scripts/build-editor.mjs` | 使用 esbuild 将 `scripts/editor/` 源码打包到 `users/assets/vendor/tiptap/`，并写出 VERSION 与许可证。 |
| `scripts/editor/emoji-data.js` | 本地表情数据（9 个分类、搜索关键词）。 |
| `scripts/editor/tiptap-editor.css` | Tiptap 编辑器、表格工具条与弹层的样式源文件。 |
| `scripts/editor/tiptap-editor.js` | Tiptap 编辑器入口：扩展配置、工具栏、链接/表情/表格弹层、图片上传、AI 配图按钮、全屏和表单同步。 |
| `phpcs.xml` | PHPCS 规则集：PSR-12、模板长行豁免、入口脚本 SideEffects 豁免。 |
| `SECURITY.md` | 安全策略与漏洞报告说明。 |
| `CONTRIBUTING.md` | 开发环境、测试、代码约定和 Pull Request 指南。 |
| `CODE_OF_CONDUCT.md` | 项目行为准则。 |
| `.github/ISSUE_TEMPLATE/bug_report.yml` | Bug 报告表单。 |
| `.github/ISSUE_TEMPLATE/feature_request.yml` | 功能建议表单。 |
| `.github/pull_request_template.md` | Pull Request 检查清单。 |
| `.github/workflows/ci.yml` | GitHub Actions：PHP 8.1–8.4 语法检查与 36 项单元测试。 |
| `docs/.htaccess` | 禁止 Web 访问文档目录。 |
| `docs/DEPLOYMENT.md` | 部署与加固指南。 |
| `docs/PENTEST_REPORT.md` | 授权渗透测试报告。 |
| `docs/wireframe.png` | 界面线框图。 |
| `docs/screenshots/*.png` | 首页、文章、后台、安装、移动端等界面截图。 |
| `tests/.htaccess` | 禁止 Web 访问测试目录。 |
| `tests/unit.php` | 核心单元测试运行器（无需数据库）。 |
| `tests/e2e/smoke.mjs` | 浏览器端到端测试。 |
| `tests/security/pentest.py` | 本地授权渗透测试脚本。 |
| `tests/security/xss-runtime.mjs` | XSS 运行时测试脚本。 |
| `tests/security/pentest-results.json` | 渗透测试原始结果。 |
| `scripts/build-release.py` | 源码发布构建脚本；与本文档所指的纯净安装包构建分开。 |

### 5.3 运行时生成或修改的文件

| 路径 | 作用 |
| --- | --- |
| `system/config.php` | 安装器生成的真实配置；不要提交或公开。 |
| `install/.installed` | 安装完成锁；安装目录据此返回 403。 |
| `storage/logs/app.log` | 应用日志（`banqiao_log()`），不记录密码、Cookie 或完整正文。 |
| `storage/logs/install.log` | 安装器日志。 |
| `storage/logs/php-error.log` | PHP 错误日志。 |
| `storage/sessions/sess_*` | 独立会话存储文件。 |
| `storage/cache/ip-region-<sha256>.json` | IP 地区查询的 24 小时缓存。 |
| `storage/locks/friend-link-recheck.lock` | 定时友情链接复查的进程锁。 |
| `content/uploads/YYYY/MM/<32位随机名>.<ext>` | 重编码后的上传图片（jpg/png/webp/gif）。 |
| `storage/nginx-custom-rewrite.conf` | 初始随包提供，后台保存 Nginx 规则时写入/替换内容。 |

## 6. 变量插值

Banqiao 的“变量插值”分为四类：URL 模板、页脚文本、路由占位符、原生 PHP 模板变量。四者互不通用，下面分别说明。

### 6.1 文章 URL 模板：`{%host%}`、`{%id%}`、`{%slug%}`

配置键：`pseudo_static_post_pattern`。模板为空时使用默认文章地址 `/post/{slug}`；推荐模板为：

```text
{%host%}post/{%id%}.html
```

| 占位符 | 替换值 | 说明 |
| --- | --- | --- |
| `{%host%}` | `rtrim(BANQIAO_SITE_URL, '/') . '/'` | 来自 `site.url` 的完整站点根地址（含子目录），末尾保证有一个 `/`。 |
| `{%id%}` | `(string) (int) $post['id']` | 文章数字 ID，不带前导零。 |
| `{%slug%}` | `rawurlencode((string) $post['slug'])` | 经过 URL 编码的文章 slug。 |

- 三个占位符由 `PseudoStatic::postUrl()` 使用 `strtr()` 一次性替换；模板中可重复出现，但没有其他占位符。
- 如果模板替换后不是 `http://`/`https://` 开头，会自动在前面拼接 `BANQIAO_SITE_URL`。
- `$suffix`（如 `#comments`）会追加在生成 URL 的最后。
- 只有**文章页**支持自定义模板；分类、标签、归档不解析 `{%...%}` 模板。旧版 `pseudo_static_style=html` 的 `.html` 后缀逻辑仅作为历史兼容保留，当前后台只写入 `default`/`recommended` 两个预设。
- 示例：文章 `id=12`、`slug=post-12`、`site.url=https://example.com/blog` 时，模板 `{%host%}post/{%id%}.html` 生成 `https://example.com/blog/post/12.html`。
- 对应的服务器规则由 `PseudoStatic::previewServerRule()` 预览、`PseudoStatic::writeServerRule()` 写入；Nginx 使用 `storage/nginx-custom-rewrite.conf`，Apache 使用 `.htaccess` 中的标记块，IIS 使用 `web.config` 的规则块。

### 6.2 页脚文本：`{version}`、`{year}`

页脚左、中、右三栏的文本分别来自设置 `footer_left`、`footer_middle`、`footer_right`；`footer.php` 使用 `str_replace()` 替换：

| 占位符 | 替换值 | 说明 |
| --- | --- | --- |
| `{version}` | `BANQIAO_VERSION` | 当前 Banqiao 版本，例如 `0.4.31`。 |
| `{year}` | `date('Y')` | 服务器当前年份（受 `app.timezone` 影响）。 |

替换后文本先 `trim()`，再由 `footer_html()` 处理：支持 Markdown 风格链接 `[文字](https://example.com)` 和安全 HTML 链接（如 `<a href="https://example.com">文字</a>`），并保留换行。链接地址只允许 `http(s)`、`mailto`、站内相对路径或 `#`；`javascript:` 等危险协议会被移除。三栏都为空时页脚整体隐藏。其他花括号内容不会被求值，也不会执行 PHP。默认值为 `由 Banqiao {version} 驱动`、`用心记录每一段日常`、`© {year} 保留所有权利`。

### 6.3 路由占位符

`Router::add()` 把每一段完整占位符编译为正则命名捕获；占位符必须独占一个路径段，不能嵌在段中间。内置约束：

| 占位符 | 正则约束 | 控制器收到的类型 |
| --- | --- | --- |
| `{id}` | `[1-9][0-9]*` | int |
| `{page}` | `[1-9][0-9]*` | int |
| `{slug}` | `[a-z0-9]+(?:-[a-z0-9]+)*` | string |
| `{year}` | `[0-9]{4}` | int |
| `{month}` | `0[1-9]\|1[0-2]` | int |
| `{archive}` | `[0-9]{4}_(?:0[1-9]\|1[0-2])` | string |
| `{scope}` | `[^/]+`（未注册专门约束） | string |

- 未注册的占位符名也按 `[^/]+` 匹配，并以 string 传入。
- 路径参数 `id`、`page`、`year`、`month` 会转成 int，其余保持 string。
- 请求路径以 `.html` 结尾时，Router 会先去掉这 5 个字符再匹配（用于旧版伪静态兼容）；HEAD 请求按 GET 查找路由；路径存在但方法不允许时返回 405，并带 `Allow` 头。
- 示例：`/category/php/page/2` 中 `slug=php`、`page=2`。

### 6.4 原生 PHP 模板变量

`View::partial($file, $data)` 执行 `extract($data, EXTR_SKIP)` 后 `require` 模板，所以 `$data` 的键会成为局部变量（如 `'post' => $post` 变成 `$post`）。`EXTR_SKIP` 意味着已存在的同名局部变量不会被覆盖；不要把数据键命名为 `file` 或 `data`。`View::render()` 还会在未提供时自动补入 `latestComments`；`View::admin()` 额外设置 `pageTitle`、`content` 与 `adminUser`。

- 输出普通文本/属性：`<?= e($value) ?>`（`htmlspecialchars`，ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5）。
- 文章正文：`$post['content']` 在写入前经 `HtmlSanitizer::clean()` 清洗，展示前还会再清洗一次，模板中用 `<?= $post['content'] ?>` 输出；不要将用户输入直接原始输出。
- 常用页面数据变量：

| 模板 | 主要变量 |
| --- | --- |
| 公共（`header.php` 读取） | `$pageTitle`、`$metaDescription`、`$metaKeywords`、`$canonical`、`$robots`、`$bodyClass`、`$latestComments`。`$pageTitle` 为空表示首页标题；header 会按设置自动补全 SEO 描述/关键词/规范地址。 |
| `article.php` | `$post`、`$tags`、`$comments`、`$neighbors`、`$related`。 |
| `listing.php` / `pagination.php` | `$posts`、`$pagination`、`$basePath`、`$pageQuery`、`$kicker`、`$heading`、`$description`、`$emptyTitle`、`$emptyText`、`$archives`。 |
| `post.php` | `$post`、`$detail`（bool：true 为详情、false 为卡片）、`$tags`。 |
| `links.php` | `$links`、`$friendLinkOld`、`$pageText`。 |
| `archives.php` | `$archives`（`year`、`month`、`total`）。 |
| `calendar-heatmap.php` | `$calendarYear`、`$calendarHeatmapCounts`。 |
| `calendar.php` | `$calendarYear`、`$calendarMonth`、`$calendarCounts` 等日历局部变量。 |
| `error.php` | `$status`、`$message`。 |
| `login.php` | `$loginCaptchaEnabled`。 |
| 后台 `layout.php` | `$content`、`$pageTitle`、`$adminUser`。 |
| 后台 `dashboard.php` | `$stats`、`$latestPosts`、`$environment`。 |
| 后台 `post-form.php` | `$post`（编辑时为数组，新建时为 null）、`$form`、`$errors`、`$categories`、`$allTags`、`$uploadUrl`。 |
| 后台 `posts.php` | `$posts`、`$pagination`、`$status`、`$search`、`$counts`。 |
| 后台 `comments.php` | `$comments`、`$pagination`、`$status`、`$counts`。 |
| 后台 `categories.php` / `tags.php` | `$categories`/`$tags`、`$editing`、`$form`、`$errors`。 |
| 后台 `links.php` | `$links`、`$counts`。 |
| 后台 `settings*.php` | `$settings`、`$errors`；基础设置还使用 `$adminUser`。 |
| 后台 `security.php` | `$settings`、`$errors`、`$passwordErrors`、`$currentRegion`。 |

### 6.5 运行时变量与常量

| 常量 | 来源/值 | 作用 |
| --- | --- | --- |
| `BANQIAO_ROOT` | `dirname(__DIR__)` | 项目根目录绝对路径。 |
| `BANQIAO_VERSION` | `VERSION` 文件内容 | 当前版本；若文件缺失或格式无效，bootstrap 回退为 `0.4.5`。 |
| `BANQIAO_TIPTAP_VERSION` | `3.35.3`（读取 `users/assets/vendor/tiptap/VERSION`） | 离线 Tiptap 编辑器版本徽章。 |
| `BANQIAO_SYSTEM` | `BANQIAO_ROOT . '/system'` | 系统目录。 |
| `BANQIAO_STORAGE` | `BANQIAO_ROOT . '/storage'` | 运行时目录。 |
| `BANQIAO_CONFIG` | `BANQIAO_SYSTEM . '/config.php'` | 配置文件路径。 |
| `BANQIAO_BASE` | 根据 `DOCUMENT_ROOT` 与项目根目录计算 | 子目录部署前缀（如 `/blog`），根目录部署为空字符串；无末尾 `/`。 |
| `BANQIAO_INSTALLED` | bool | 是否已完成安装。 |
| `BANQIAO_DEBUG` | `app.debug === true` | 是否显示 PHP 错误。 |
| `BANQIAO_KEY` | `app.key` | HMAC 密钥。 |
| `BANQIAO_SITE_URL` | `site.url`，空时回退 `http://localhost` | 站点绝对根 URL。 |

设置项统一保存在 `settings` 表并通过 `setting($key, $default)` 读取；写入后调用 `setting_refresh()` 清缓存。设置键分组定义在 `users/controllers/SettingAdminController.php` 的 `GENERAL_KEYS`、`FEATURE_KEYS`、`STYLE_KEYS`，安全设置键定义在 `SecurityAdminController`。

## 7. 页面路由

路由表定义于 `system/routes.php`，共 **61** 条。处理器列省略命名空间：`FrontController` 等属于 `Banqiao\System\Controllers`，后台控制器属于 `Banqiao\Users\Controllers`。除特别说明外，GET 页面返回 HTML；后台页面在未登录时会被 `Auth::requireAdmin()` 重定向到 `/login`。

| 方法 | 路径 | 处理器 | 作用 |
| --- | --- | --- | --- |
| GET | `/` | `FrontController::home` | 首页（第 1 页）。 |
| GET | `/page/{page}` | `FrontController::home` | 首页分页。 |
| GET | `/post/{slug}` | `FrontController::showPost` | 文章详情；自定义文章 URL 会先被 `PseudoStatic::resolvePostPath()` 解析到内部路径。 |
| GET | `/category/{slug}` | `FrontController::category` | 分类文章列表。 |
| GET | `/category/{slug}/page/{page}` | `FrontController::category` | 分类文章分页。 |
| GET | `/tag/{slug}` | `FrontController::tag` | 标签文章列表。 |
| GET | `/tag/{slug}/page/{page}` | `FrontController::tag` | 标签文章分页。 |
| GET | `/archive` | `FrontController::archive` | 按年/月分组的归档总览。 |
| GET | `/archive/{archive}` | `FrontController::archiveBySlug` | 月归档文章列表；`archive=YYYY_MM`。 |
| GET | `/archive/{archive}/page/{page}` | `FrontController::archiveBySlug` | 月归档分页。 |
| GET | `/archive/{year}/{month}` | `FrontController::archiveLegacy` | 旧版 `/archive/YYYY/MM` 地址，301 重定向到 `/archive/YYYY_MM`。 |
| GET | `/archive/{year}/{month}/page/{page}` | `FrontController::archiveLegacy` | 旧版月归档分页地址，301 重定向。 |
| GET | `/search` | `FrontController::search` | 站内搜索；查询参数 `q`（最多 80 字）与 `page`。 |
| GET | `/feed` | `FrontController::feed` | RSS 2.0，最近 20 篇已发布文章。 |
| GET | `/sitemap.xml` | `FrontController::sitemap` | 启用后输出标准 XML Sitemap（`application/xml`）；未启用返回 404。 |
| GET | `/links` | `FriendLinkController::index` | 友情链接展示与申请页。 |
| POST | `/links/apply` | `FriendLinkController::apply` | 提交友情链接申请。 |
| POST | `/post/{slug}/comment` | `CommentController::store` | 提交评论或回复。 |
| GET | `/captcha/{scope}` | `CaptchaController::show` | 输出会话图形验证码 PNG；`scope` 为 `login` 或 `comment`。 |
| GET | `/login` | `AuthController::showLogin` | 登录页；已登录时重定向 `/admin`。 |
| POST | `/login` | `AuthController::login` | 校验 CSRF、IP 限流、账号锁定、验证码、密码、地区限制并建立会话。 |
| POST | `/logout` | `AuthController::logout` | 校验 CSRF，销毁会话并退出。 |
| GET | `/admin` | `AdminController::dashboard` | 后台概览。 |
| GET | `/admin/posts` | `PostAdminController::index` | 后台文章列表；查询 `status`、`search`、`page`。 |
| GET | `/admin/posts/new` | `PostAdminController::create` | 新建文章表单。 |
| POST | `/admin/posts` | `PostAdminController::store` | 保存新文章。 |
| GET | `/admin/posts/{id}/edit` | `PostAdminController::edit` | 编辑文章表单。 |
| POST | `/admin/posts/{id}` | `PostAdminController::update` | 更新文章。 |
| POST | `/admin/posts/{id}/delete` | `PostAdminController::destroy` | 删除文章。 |
| GET | `/admin/categories` | `TermAdminController::categories` | 分类管理列表。 |
| GET | `/admin/categories/{id}/edit` | `TermAdminController::categories` | 编辑指定分类。 |
| POST | `/admin/categories` | `TermAdminController::storeCategory` | 创建分类。 |
| POST | `/admin/categories/{id}` | `TermAdminController::updateCategory` | 更新分类。 |
| POST | `/admin/categories/{id}/delete` | `TermAdminController::destroyCategory` | 删除分类。 |
| GET | `/admin/tags` | `TermAdminController::tags` | 标签管理列表。 |
| GET | `/admin/tags/{id}/edit` | `TermAdminController::tags` | 编辑指定标签。 |
| POST | `/admin/tags` | `TermAdminController::storeTag` | 创建标签。 |
| POST | `/admin/tags/{id}` | `TermAdminController::updateTag` | 更新标签。 |
| POST | `/admin/tags/{id}/delete` | `TermAdminController::destroyTag` | 删除标签。 |
| GET | `/admin/comments` | `CommentAdminController::index` | 评论审核列表；查询 `status`、`page`。 |
| POST | `/admin/comments/{id}/status` | `CommentAdminController::updateStatus` | 切换评论状态。 |
| POST | `/admin/comments/{id}/delete` | `CommentAdminController::destroy` | 删除评论。 |
| GET | `/admin/settings` | `SettingAdminController::edit` | 站点基础设置。 |
| POST | `/admin/settings` | `SettingAdminController::update` | 保存基础设置与账号邮箱。 |
| GET | `/admin/settings/features` | `SettingAdminController::features` | 功能设置；`tab=seo`、`avatar`、`links`、`comments`、`ai` 可直达分组。 |
| POST | `/admin/settings/features` | `SettingAdminController::updateFeatures` | 保存 SEO、Sitemap、伪静态、Gravatar、友链、评论安全、邮件回复与 AI 配图设置；可选写入服务器规则。 |
| POST | `/admin/settings/features/mail/test` | `SettingAdminController::testMailConnection` | 使用已保存配置测试 SMTP、POP3 或 IMAP 邮件连接。 |
| GET | `/admin/settings/features/links` | `FriendLinkAdminController::index` | 重定向到 `/admin/settings/features?tab=links#friend-links-manage`。 |
| POST | `/admin/settings/features/links/add` | `FriendLinkAdminController::add` | 手动添加已通过友链。 |
| POST | `/admin/settings/features/links/check-all` | `FriendLinkAdminController::checkAll` | 立即检测全部适用友链。 |
| POST | `/admin/settings/features/links/{id}/approve` | `FriendLinkAdminController::approve` | 通过指定友链。 |
| POST | `/admin/settings/features/links/{id}/reject` | `FriendLinkAdminController::reject` | 拒绝/下架指定友链。 |
| POST | `/admin/settings/features/links/{id}/check` | `FriendLinkAdminController::check` | 复查指定友链。 |
| POST | `/admin/settings/features/links/{id}/delete` | `FriendLinkAdminController::destroy` | 删除指定友链。 |
| GET | `/admin/settings/style` | `SettingAdminController::style` | 样式设置；`tab=calendar`、`brand`、`appearance` 可直达分组。 |
| POST | `/admin/settings/style` | `SettingAdminController::updateStyle` | 保存样式设置、Logo/背景并支持恢复默认。 |
| GET | `/admin/security` | `SecurityAdminController::index` | 安全中心。 |
| POST | `/admin/security` | `SecurityAdminController::update` | 保存验证码、后台 IP 地区限制与调试模式设置（调试模式写入 `system/config.php` 的 `app.debug`）。 |
| POST | `/admin/security/password` | `SecurityAdminController::password` | 校验当前密码并修改管理员密码。 |
| POST | `/admin/upload` | `UploadController::upload` | 管理员图片上传 JSON 接口。 |
| POST | `/admin/ai-image` | `AiImageController::generate` | 根据文章标题、摘要与正文调用已配置的 AI 接口，保存并返回 800×400 本地图片。 |

## 8. 接口列表

### 8.1 HTTP 接口约定

- 页面和后台表单使用 **PHP 会话 Cookie** 认证；没有 Bearer Token、JWT 或公开 REST CRUD。
- 所有状态变更接口使用 POST，并校验 CSRF。普通表单字段名为 `_csrf`，也可用请求头 `X-CSRF-Token`；上传接口从查询参数 `?csrf=<token>` 校验。
- `Auth::requireAdmin()` 允许 `admin` 和 `editor` 角色，未登录会重定向 `/login`。后台操作返回 303 重定向并写入 flash；部分表单校验失败返回 422 HTML。
- 公开提交接口的字段：

| 接口 | 主要字段 | 说明 |
| --- | --- | --- |
| `POST /login` | `_csrf`、`username`、`password`、可选 `captcha_code` | 连续失败 5 次锁定 15 分钟；IP 每 15 分钟最多 20 次登录尝试。 |
| `POST /logout` | `_csrf` | 注销并轮换会话。 |
| `POST /post/{slug}/comment` | `_csrf`、`parent_id`、`author_name`、`author_email`、`author_url`、`content`、可选 `captcha_code`、蜜罐 `website_confirm` | 登录用户使用站点作者名/邮箱；匿名访客需名称 2–40 字，评论 2–1500 字；每 IP 10 分钟最多 5 次。`parent_id` 必须指向同文章已通过评论。 |
| `POST /links/apply` | `_csrf`、`site_name`、`site_url`、`description`、`avatar_url`、`backlink_url`、蜜罐 `website_confirm` | 名称 1–80 字，简介最多 255 字；URL 仅接受标准 http(s)；每 IP 每小时最多 5 次申请。 |
| `POST /admin/upload` | 查询 `csrf`；multipart 字段 `file` | 仅登录管理员；JPG/PNG/WebP/GIF，最大 2 MB、5000 像素、1000 万像素；每管理员 10 分钟最多 30 次。 |
| `POST /admin/ai-image` | 查询 `csrf`；JSON `title`、`excerpt`、`content` | 仅登录管理员；需先在功能设置启用 AI 配图并保存 API 协议、地址、模型和密钥；每管理员 10 分钟最多 10 次。成功返回 `ok`、`url`、`path`、`width=800`、`height=400`、`alt`；失败返回 `ok=false` 与 `message`。 |

- **上传 JSON 返回**：成功 `200 {"ok":true,"url":"...","path":"content/uploads/YYYY/MM/<name>.<ext>","filename":"<name>.<ext>"}`；失败返回 `{"ok":false,"message":"..."}`，状态可能为 `401/403/405/419/422/429/500`，429 另带 `retry_after`。上传文件会校验真实 MIME 与像素限制，并用 GD 重新编码、随机命名；SVG 不在允许列表中。
- **AI 配图 JSON 返回**：成功 `200 {"ok":true,"url":"...","path":"content/uploads/YYYY/MM/<name>.jpg","width":800,"height":400,"alt":"..."}`；失败返回 `{"ok":false,"message":"..."}`。接口会把源图居中裁切并缩放为 800×400，再以 JPG 重新编码保存。
- **验证码接口**：`GET /captcha/login` 与 `GET /captcha/comment` 输出 150×48 PNG，绑定当前会话；成功提交后会失效。验证码是否启用由安全设置控制，管理员登录后评论不需要验证码。
- **RSS**：`GET /feed` 返回 RSS 2.0；文章标题、链接、日期、分类、作者和正文片段均按 XML 规则转义。
- **示例（登录）**：先 GET `/login` 并从表单取得 `_csrf`，保存 Cookie 后 POST：

```bash
curl -c cookies.txt http://127.0.0.1:8088/login -o login.html
# 从 login.html 的 <input type="hidden" name="_csrf" value="..."> 读取令牌
curl -b cookies.txt -c cookies.txt -X POST http://127.0.0.1:8088/login \
  --data-urlencode "_csrf=TOKEN" \
  --data-urlencode "username=admin" \
  --data-urlencode "password=你的密码"
```

- **示例（上传）**：登录后把页面中的 `data-upload-url`（即 `/admin/upload?csrf=<token>`）作为 URL：

```bash
curl -b cookies.txt -F "file=@photo.jpg" \
  "http://127.0.0.1:8088/admin/upload?csrf=TOKEN"
```

### 8.2 PHP 接口列表

项目**没有定义 PHP `interface` 或 `trait`**；对外能力通过 `final class` 的静态公共方法、Repository 方法和受控的控制器方法提供。以下列出 `system/classes` 中 28 个核心类的全部公共方法（参数与返回值来自当前源码；`Router` 为实例方法，其余服务/仓储方法为静态方法）。

| 类 | 职责 | 公共方法（参数与返回值） |
| --- | --- | --- |
| `AiImageGenerator` | AI 配图生成 | `isEnabled() -> bool` · `normalizeProtocol(string $protocol) -> string` · `defaultApiUrl(string $protocol) -> string` · `defaultModel(string $protocol) -> string` · `isValidApiUrl(string $url) -> bool` · `generateForPost(array $post) -> array` |
| `Appearance` | 外观设置值与安全 CSS 输出 | `values() -> array` · `logoUrl() -> string` · `logoMode() -> string` · `hasBackgroundImage() -> bool` · `styleTag() -> string` · `normalizeColor(string $value, string $default) -> string` |
| `Auth` | 登录态、角色和密码 | `user() -> ?array` · `check() -> bool` · `id() -> ?int` · `login(array $user) -> void` · `logout() -> void` · `requireLogin() -> array` · `requireAdmin() -> array` · `isAdminRole(?array $user) -> bool` · `hashPassword(string $password) -> string` · `verifyPassword(string $password, string $hash) -> bool` · `needsRehash(string $hash) -> bool` · `loginAttemptKey(string $username) -> string` |
| `Captcha` | 会话验证码 | `enabled(string $scope) -> bool` · `imageUrl(string $scope) -> string` · `issue(string $scope) -> string` · `verify(string $scope, string $input) -> bool` · `renderImage(string $scope) -> string` |
| `Client` | 访客 IP / IP 标识 | `ip() -> string` · `ipHash() -> string` |
| `CommentRepository` | 评论仓储 | `approvedForPost(int $postId) -> array` · `findById(int $id) -> ?array` · `findApprovedOnPost(int $id, int $postId) -> ?array` · `create(array $data) -> int` · `updateStatus(int $id, string $status) -> void` · `delete(int $id) -> void` · `counts() -> array` · `adminPaginate(string $status, int $limit, int $offset) -> array` · `adminCount(string $status) -> int` · `latestApproved(int $limit = 5, bool $topLevelOnly = false) -> array` |
| `CommentSafety` | 评论内容安全规则 | `blockReason(string $content) -> ?string` · `hasUnsafeCharacters(string $content) -> bool` · `keywords() -> array` · `grayKeywordScores() -> array` · `grayScore(string $content) -> int` · `grayThreshold() -> int` · `requiresReview(string $content) -> bool` · `normalizeGrayKeywords(string $raw) -> string` · `normalizeKeywords(string $raw) -> string` · `invalidRegexRules(string $raw, bool $gray = false) -> array` |
| `Csrf` | CSRF 防护 | `token() -> string` · `rotate() -> void` · `verify(?string $token) -> bool` · `requireValid(?string $token = null) -> void` |
| `Database` | PDO 连接容器 | `init(array $config, string $timezone) -> void` · `make(array $config, string $timezone = 'Asia/Shanghai') -> PDO` · `pdo() -> PDO` · `reset() -> void` |
| `FriendLinkRepository` | 友情链接仓储 | `all() -> array` · `approved() -> array` · `find(int $id) -> ?array` · `findActiveBySiteUrl(string $siteUrl) -> ?array` · `create(array $data) -> int` · `reorder(array $ids) -> void` · `approve(int $id) -> bool` · `reject(int $id) -> bool` · `delete(int $id) -> bool` |
| `FriendLinkService` | 友情链接申请/审核/定时复查 | `pageContent() -> array` · `submit(array $data) -> array` · `recheck(int $id, string $source = 'manual') -> ?array` · `runScheduledIfDue() -> ?int` · `runNow() -> ?int` · `normalizeSchedule(string $schedule) -> string` · `nextRecheckAt(DateTimeImmutable $now, string $schedule) -> DateTimeImmutable` · `nextRecheckValue(bool $enabled, string $schedule, ?DateTimeImmutable $now = null) -> string` · `resultLabel(string $result) -> string` |
| `HtmlSanitizer` | 富文本白名单清洗 | `clean(string $html) -> string` · `plainText(string $html) -> string` |
| `HttpException` | HTTP 状态异常 | `getStatusCode() -> int` · `defaultMessage(int $status) -> string` |
| `IpRegion` | IP 地区查询与授权 | `lookup(string $ip) -> array` · `label(array $location) -> string` · `keywords(string $value) -> array` · `authorize(string $ip, string $allowedRegions) -> array` |
| `LoginThrottle` | 登录失败锁定 | `isLocked(string $key) -> bool` · `fail(string $key) -> void` · `clear(string $key) -> void` |
| `PostRepository` | 文章仓储与统计 | `findPublishedBySlug(string $slug) -> ?array` · `findById(int $id) -> ?array` · `publishedCount() -> int` · `slugExists(string $slug, ?int $exceptId = null) -> bool` · `nextSlug() -> string` · `adminPaginate(string $status, string $search, int $limit, int $offset) -> array` · `adminCount(string $status, string $search) -> int` · `create(array $data) -> int` · `update(int $id, array $data) -> void` · `delete(int $id) -> void` · `incrementViews(int $id) -> void` · `neighbors(array $post) -> array` · `related(int $postId, ?int $categoryId, int $limit = 3) -> array` · `dailyCounts(int $year, int $month) -> array` · `dailyCountsForYear(int $year) -> array` · `monthlyArchives() -> array` |
| `PseudoStatic` | 自定义文章 URL / 伪静态规则 | `postPattern() -> string` · `normalizePostPattern(string $pattern) -> string` · `postPatternError(string $pattern) -> ?string` · `resolvePostPath(string $path) -> ?string` · `matchPostPath(string $path) -> ?array` · `postUrl(array $post, string $suffix = '') -> string` · `canonicalPostUrl(array $post) -> string` · `previewServerRule(string $server, string $pattern) -> array` · `writeServerRule(string $server, string $pattern) -> array` |
| `RateLimiter` | 固定窗口限流 | `hit(string $action, string $identifier, int $maxHits, int $windowSeconds) -> array` |
| `RemoteLinkChecker` | 远程回链检测 | `checkBacklink(string $pageUrl, string $siteUrl) -> array` · `isHttpUrl(string $url) -> bool` |
| `Router` | 路由注册与分发 | `get(string $pattern, callable\|array $handler) -> void` · `post(string $pattern, callable\|array $handler) -> void` · `add(string $method, string $pattern, callable\|array $handler) -> void` · `dispatch(string $method, string $path) -> void` |
| `Session` | 安全会话 | `start() -> void` |
| `SettingRepository` | 站点设置仓储 | `all() -> array` · `updateMany(array $values) -> void` |
| `SidebarCards` | 侧栏卡片注册表 | `definitions() -> array` · `defaultOrder() -> array` · `normalize(string $raw) -> array` · `currentOrder() -> array` |
| `Slug` | slug 生成与唯一性 | `isValid(string $slug) -> bool` · `make(string $text, string $fallbackPrefix = 'item') -> string` · `unique(PDO $pdo, string $table, string $base, ?int $exceptId = null) -> string` |
| `TermRepository` | 分类与标签仓储 | `categories() -> array` · `tags() -> array` · `categoryBySlug(string $slug) -> ?array` · `tagBySlug(string $slug) -> ?array` · `categoryById(int $id) -> ?array` · `tagById(int $id) -> ?array` · `slugExists(string $table, string $slug, ?int $exceptId = null) -> bool` · `nameExists(string $table, string $name, ?int $exceptId = null) -> bool` · `createCategory(string $name, string $slug, string $description, int $sortOrder) -> int` · `deleteCategory(int $id) -> void` · `createTag(string $name, string $slug) -> int` · `updateTag(int $id, string $name, string $slug) -> void` · `deleteTag(int $id) -> void` · `findOrCreateTag(string $name) -> int` · `syncPostTags(int $postId, array $tagIds) -> void` · `tagsForPost(int $postId) -> array` |
| `Uploader` | 图片校验与重编码 | `storeImage(array $file) -> array` · `storeGeneratedImage(string $bytes, int $targetWidth, int $targetHeight) -> array` |
| `UserRepository` | 用户仓储 | `findById(int $id) -> ?array` · `findByUsername(string $username) -> ?array` · `findAdmin() -> ?array` · `updateEmail(int $id, string $email) -> void` · `updatePassword(int $id, string $passwordHash) -> void` · `emailExists(string $email, int $exceptId) -> bool` |
| `View` | 模板渲染 | `render(string $template, array $data = []) -> string` · `admin(string $template, array $data = [], string $title = '') -> string` · `error(int $status, string $message = '') -> string` · `partial(string $file, array $data = []) -> string` |

补充说明：

- 所有核心类位于命名空间 `Banqiao\System`；控制器分别位于 `Banqiao\System\Controllers`（前台/认证等）和 `Banqiao\Users\Controllers`（后台）。
- `AdminBaseController` 的构造器自动调用 `Auth::requireAdmin()`；所有后台控制器都继承它。控制器方法与路由的对应关系见上一节。
- `HttpException` 继承 `RuntimeException`，其状态码由 `banqiao_handle_exception()` 转成对应 HTTP 响应。
- `Router` 通过 `get()`、`post()`、`add()` 注册，通过 `dispatch()` 分发；详细路由写法见 `system/routes.php`。

### 8.3 API 作用与用法示例

**读取设置并安全输出**

```php
$title = setting('site_title', 'Banqiao');
echo '<h1>' . e($title) . '</h1>';

SettingRepository::updateMany(['site_title' => '新标题']);
setting_refresh();
```

**查询文章与评论**

```php
$post = PostRepository::findPublishedBySlug($slug);
if ($post === null) {
    abort(404);
}
$comments = CommentRepository::approvedForPost((int) $post['id']);
$neighbors = PostRepository::neighbors($post);
$pagination = pagination(100, 6, 2);
```

**认证与 CSRF（控制器内）**

```php
$admin = Auth::requireAdmin();   // 未登录重定向 /login；无角色 403
Csrf::requireValid();             // 校验 POST._csrf 或 X-CSRF-Token
$user = Auth::user();             // 当前用户或 null
$ip = Client::ip();               // 只信任 REMOTE_ADDR
```

**限流与登录失败锁定**

```php
$limit = RateLimiter::hit('login-ip', Client::ipHash(), 20, 900);
if (!$limit['allowed']) {
    // 等待 $limit['retry_after'] 秒
}
$key = Auth::loginAttemptKey($username);
if (LoginThrottle::isLocked($key)) {
    // 连续失败 5 次，锁定 15 分钟
}
```

**自定义文章 URL**

```php
$post = ['id' => 12, 'slug' => 'post-12'];
$url = post_url($post);                  // 使用当前模板/默认规则生成文章地址
$canonical = post_canonical_url($post);  // 生成规范绝对地址
$result = PseudoStatic::previewServerRule('nginx', PseudoStatic::postPattern());
```

**远程回链检测**

```php
$result = RemoteLinkChecker::checkBacklink($backlinkUrl, absolute_url('/'));
if ($result['ok']) {
    // $result['result'] === 'ok'
} else {
    // invalid / unreachable / missing
}
```

**渲染视图**

```php
$html = View::render('error', ['status' => 404, 'message' => '这一页走丢了']);
$adminHtml = View::admin('dashboard', ['stats' => $stats, 'latestPosts' => $latestPosts], '后台概览');
```

## 9. 函数列表

### 9.1 运行时全局函数（`system/helpers.php`，45 个）

`system/bootstrap.php` 在注册自动加载器之前 `require_once` 本文件，因此这些函数在所有控制器、服务、Repository、模板和安装器中都可用。`never` 表示函数不会正常返回（重定向、输出 JSON 或抛出异常）。

| 函数（签名） | 作用 |
| --- | --- |
| `e(?string $value): string` | HTML 转义（文本节点与属性值通用）。 |
| `url(string $path = ''): string` | 生成站内 URL（考虑子目录部署）。 |
| `pseudo_static_path(string $path): string` | 旧版 HTML 后缀兼容：当 pseudo_static_style=html 时给文章/分类/标签/归档路径追加 .html。 |
| `asset(string $path): string` | 生成静态资源 URL。 |
| `gravatar_sources(): array` | 读取有效的 Gravatar 源地址列表；非法地址会被忽略，空配置回退官方源。 |
| `gravatar_urls(string $email, int $size = 240): array` | 生成按配置源顺序排列的 Gravatar URL 列表；无效邮箱返回空数组。 |
| `gravatar_url(string $email, int $size = 240): string` | 返回第一个 Gravatar URL；无效邮箱返回空字符串。 |
| `avatar_html(string $email, string $name, string $class = '', int $size = 64, int $pixelSize = 0): string` | 输出统一的 Gravatar 头像组件；无有效邮箱或图片加载失败时显示首字回退。 |
| `absolute_url(string $path = ''): string` | 生成基于安装时站点地址的绝对 URL，避免依赖 Host 请求头。 |
| `post_url(array $post, string $suffix = ''): string` | 生成文章详情链接；使用自定义文章 URL 模板时按模板生成完整地址。 |
| `post_canonical_url(array $post): string` | 生成文章详情的规范绝对地址。 |
| `config(string $key, mixed $default = null): mixed` | 读取配置值，支持 "app.debug" 点号路径。 |
| `setting(string $key, string $default = ''): string` | 读取站点设置（静态缓存，保存设置后调用 setting_refresh）。 |
| `setting_refresh(): void` | 清除站点设置缓存。 |
| `csrf_token(): string` | 当前会话 CSRF 令牌。 |
| `csrf_field(): string` | 输出 CSRF 隐藏字段。 |
| `flash(string $type, string $message): void` | 写入一条一次性提示。 |
| `take_flashes(): array` | 取出并清空全部提示。 |
| `form_error(string $key, string $message): void` | 保存一条显示在指定表单内的一次性错误提示。 |
| `take_form_error(string $key): string` | 取出并清空指定表单的错误提示。 |
| `form_notice(string $key, string $message): void` | 保存一条显示在指定表单内的一次性成功提示。 |
| `take_form_notice(string $key): string` | 取出并清空指定表单的成功提示。 |
| `post_str(string $key, string $default = ''): string` | 读取字符串型 POST 字段；数组或非标量输入按默认值处理。 |
| `post_raw(string $key, string $default = ''): string` | 读取原始字符串型 POST 字段（不裁剪，用于正文）。 |
| `query_str(string $key, string $default = ''): string` | 读取字符串型查询参数。 |
| `query_int(string $key, int $default = 1): int` | 读取正整数查询参数，非法时返回默认值。 |
| `post_int(string $key): ?int` | 读取正整数 POST 字段，非法时返回 null。 |
| `now(): string` | 当前数据库时间字符串。 |
| `redirect(string $path, int $status = 303): never` | 站内重定向。 |
| `safe_return_path(?string $candidate, string $fallback = '/'): string` | 校验后台表单中的返回地址，只允许站内绝对路径，防止开放重定向。 |
| `return_to(string $fallback = '/'): string` | 返回经校验的站内返回地址。 |
| `json_response(array $payload, int $status = 200): never` | 输出 JSON 并终止请求。 |
| `wants_json(): bool` | 请求是否期望 JSON 响应。 |
| `abort(int $status, string $message = ''): never` | 抛出 HTTP 异常。 |
| `banqiao_request_path(): string` | 解析入口路径并去除部署前缀。 |
| `banqiao_log(string $message): void` | 写入应用日志（不记录密码、Cookie 或完整正文）。 |
| `banqiao_handle_exception(Throwable $exception): void` | 统一异常输出：HTTP 异常保留状态与安全文案，其余只记录日志并显示 500。 |
| `icon(string $name, string $class = ''): string` | 输出站点图标 SVG。 |
| `format_date(?string $datetime, string $format = 'Y年n月j日'): string` | 格式化文章日期。 |
| `time_ago(string $datetime): string` | 相对时间（用于评论、列表）。 |
| `make_excerpt(string $html, int $length = 140): string` | 由文本生成摘要。 |
| `first_content_image(string $html): string` | 提取文章正文中的第一张图片地址，用于主页文章卡片缩略图。 |
| `make_card_excerpt(string $text, int $maxChars = 80, int $maxSentences = 3): string` | 生成主页文章卡片摘要：最多指定字数，并尽量截断在第三个句号后。 |
| `pagination(int $total, int $perPage, int $page): array` | 分页数据结构。 |
| `page_url(string $basePath, int $page, array $query = []): string` | 生成分页链接。 |

### 9.2 安装器全局函数（`install/index.php`，5 个）

| 函数（签名） | 作用 |
| --- | --- |
| `banqiao_install_log(string $message): void` | 追加安装日志；不记录密码和数据库连接串。 |
| `banqiao_install_checks(): array` | 返回 PHP 版本、扩展、目录可写性等环境检测结果。 |
| `banqiao_install_head(string $title): void` | 输出安装向导页头 HTML。 |
| `banqiao_install_foot(): void` | 输出安装向导页脚 HTML。 |
| `banqiao_seed_sample(PDO $pdo, int $adminId): void` | 从 `install/sample-data.php` 导入示例分类、标签、文章、评论与设置。 |

测试文件 `tests/unit.php` 另定义 `banqiao_test()`、`banqiao_assert()`、`banqiao_same()` 三个测试辅助函数；它们不随纯净安装包分发。

## 10. SQL 链式查询与 PDO 约定

### 10.1 项目没有 Query Builder

Banqiao **没有 ORM、Active Record、QueryBuilder、迁移 DSL，也没有 `table()->where()->orderBy()` 这类链式查询构造器**。所有 SQL 都集中在 `system/classes/*Repository.php`、服务类、安装器和迁移脚本中，通过 `Database::pdo()` 返回的 PDO 连接执行预处理语句。所谓“链式”仅指 PDO 自身的方法链，例如 `Database::pdo()->prepare(...)->execute([...])` 或 `$stmt->fetchAll()`。

`Database::make()` 建立的连接固定采用：

- `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`
- `PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC`
- `PDO::ATTR_EMULATE_PREPARES => false`（真实预处理）
- `PDO::ATTR_STRINGIFY_FETCHES => false`
- `PDO::MYSQL_ATTR_MULTI_STATEMENTS => false`（禁止多语句）
- 会话时区按 `app.timezone` 设置，`sql_mode` 设为严格模式组合。

### 10.2 预处理与链式调用示例

```php
$pdo = Database::pdo();

// prepare + execute 链式；数组参数默认按字符串绑定
$statement = $pdo->prepare(
    'SELECT id, title, slug, published_at FROM posts '
    . 'WHERE status = :status AND published_at <= :now '
    . 'ORDER BY published_at DESC, id DESC LIMIT :limit OFFSET :offset'
);
$statement->bindValue(':status', 'published');
$statement->bindValue(':now', now());
$statement->bindValue(':limit', 10, PDO::PARAM_INT);
$statement->bindValue(':offset', 0, PDO::PARAM_INT);
$statement->execute();
$posts = $statement->fetchAll();

// 单值：SELECT COUNT(*) 后 fetchColumn()
$count = (int) $pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn();

// 插入后取 ID；更新后可用 rowCount() 判断是否命中
$pdo->prepare('INSERT INTO tags (name, slug, created_at) VALUES (:name, :slug, :created_at)')
    ->execute(['name' => 'PHP', 'slug' => 'php', 'created_at' => now()]);
$tagId = (int) $pdo->lastInsertId();
```

- 表名/列名/排序方向如果必须动态拼接，只能来自代码内白名单；值一律用命名占位符或 `bindValue()`，不要把用户输入插入 SQL。
- `LIMIT`/`OFFSET` 必须按整数绑定（如 `PDO::PARAM_INT`）；`PostRepository::adminPaginate()` 也把 `limit`/`offset` 限制在安全范围内。
- 复杂过滤由 Repository 的私有方法返回 `['sql' => ..., 'params' => ...]`，调用方只拼接受控的 SQL 片段并绑定参数。

### 10.3 事务

```php
$pdo = Database::pdo();
$pdo->beginTransaction();
try {
    // 同一连接上的多条写操作
    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $exception;
}
```

`SettingRepository::updateMany()`、`LoginThrottle::fail()`、`FriendLinkRepository::reorder()`、安装器和迁移脚本都使用事务；迁移和安装脚本还会在失败时回滚。

### 10.4 数据表

初始结构见 `install/schema.sql`，共 10 张表，全部 InnoDB + `utf8mb4`，并用外键与 CHECK 约束保护关联和枚举。

| 表 | 作用 | 关键字段与关系 |
| --- | --- | --- |
| `users` | 管理员/编辑账号 | `username`、`email` 唯一；`role` 为 `admin`/`editor`；`password_hash`。 |
| `categories` | 文章分类 | `slug` 唯一、`name`、`description`、`sort_order`。 |
| `tags` | 文章标签 | `name`、`slug` 均唯一。 |
| `posts` | 文章 | `user_id` → users，`category_id` → categories（删除分类时置空）；`slug` 唯一；`status` 为 `draft`/`published`；`allow_comments`、`pin_scope`、`views`、`published_at`。 |
| `post_tags` | 文章-标签多对多 | 联合主键 `(post_id, tag_id)`；两端删除均级联。 |
| `comments` | 评论/回复 | `post_id` → posts（级联）、`user_id` → users（置空）、`parent_id` → comments（置空）；`status` 为 `pending`/`approved`/`spam`；`notify_reply`、`email_reply_sent_at`、`email_reply_error` 记录访客邮件回复选择与发送结果。 |
| `settings` | 站点设置键值 | 主键 `name`，值 `value`。 |
| `friend_links` | 友情链接申请与审核 | `site_name`、`site_url`、`avatar_url`、`backlink_url`、`status`（`pending`/`approved`/`rejected`）、`check_result`、排序与检测时间。 |
| `rate_limits` | 固定窗口限流计数 | 联合主键 `(action, identifier, window_start)`；`hits`。 |
| `login_attempts` | 登录失败锁定 | 主键 `attempt_key`；`attempts`、`locked_until`、`updated_at`。 |

## 11. 自定义数据类型

### 11.1 项目没有自定义文章类型或 PHP enum

内容类型固定为 `posts` 文章、`categories` 分类、`tags` 标签，不存在自定义文章类型（Custom Post Type）或自定义字段系统。项目也没有 PHP `enum`、DTO 类或自定义标量类型；数据库枚举通过 `VARCHAR + CHECK` 约束，业务层再按白名单校验；复合返回值用 PHPDoc `array{...}` 形状描述。

### 11.2 状态与枚举值

| 字段 | 允许值 | 说明 |
| --- | --- | --- |
| `users.role` | `admin`、`editor` | 两者均可进入后台；`Auth::isAdminRole()` 用于上传等管理员判断。 |
| `posts.status` | `draft`、`published` | 前台只查询 `published` 且 `published_at <= now` 的文章；新建文章默认 `published`，仍可手动改为草稿。状态为 `published` 但 `published_at` 晚于当前时间时，后台自动按“定时发送”显示，不新增数据库枚举。 |
| `posts.pin_scope` | `none`、`category`、`global` | `global` 在首页及分类、标签、归档与搜索结果中优先排序；`category` 仅在所属分类页优先排序。RSS 保持时间顺序。 |
| `comments.status` | `pending`、`approved`、`spam` | 最新留言只取 `approved` 且顶级（`parent_id IS NULL`）的评论。 |
| `comments.notify_reply` | `0`、`1` | 访客是否选择接收自动邮件回复；默认 `0`，只有邮箱有效、功能启用且为 `1` 时发送。 |
| `friend_links.status` | `pending`、`approved`、`rejected` | 手动添加直接 `approved`；申请可自动审核或待审。 |
| `friend_links.check_result` | `unchecked`、`ok`、`missing`、`unreachable`、`invalid` | 由 `FriendLinkService::resultLabel()` 转中文；未填写回链页面时跳过检测并保持 `unchecked`。 |
| 检测周期 | `three_days`、`weekly` | `off` 在设置保存时转换为 `links_auto_recheck=0`。 |
| 验证码 `scope` | `login`、`comment` | 分开保存在会话中，可分别启用。 |
| 登录角色判断 | `Auth::isAdminRole()` | `admin` 或 `editor` 返回 true。 |

### 11.3 主要 PHPDoc 数据形状

| 类型/方法 | 形状 | 含义 |
| --- | --- | --- |
| `pagination()` | `array{page: int, perPage: int, total: int, pages: int, offset: int}` | 分页结果；`pages` 至少为 1。 |
| `CommentRepository::counts()` | `array{pending: int, approved: int, spam: int}` | 评论状态计数。 |
| `PostRepository::neighbors()` | `array{previous: ?array, next: ?array}` | `previous` 为更早发布的文章，`next` 为更新发布的文章。 |
| `PostRepository::dailyCounts()` | `array<int, int>` | 指定月每天的文章数（按日号）。 |
| `PostRepository::dailyCountsForYear()` | `array<string, int>` | 指定年每天的发布数，键为 `Y-m-d`。 |
| `IpRegion::lookup()` | `array{ok: bool, country: string, region: string, city: string, local: bool, label: string, message: string}` | IP 地区查询结果；本机/内网会标记 `local=true`，公网结果缓存 24 小时。 |
| `IpRegion::authorize()` | `array{allowed: bool, label: string, message: string}` | 后台 IP 地区授权结果。 |
| `RateLimiter::hit()` | `array{allowed: bool, hits: int, retry_after: int}` | 当前窗口命中次数、是否允许、重试等待秒数。 |
| `RemoteLinkChecker::checkBacklink()` | `array{ok: bool, result: string, message: string}` | 回链检测结果，`result` 为 `ok`/`missing`/`unreachable`/`invalid`。 |
| `Uploader::storeImage()` | `array{path: string, url: string, width: int, height: int, mime: string}` | 上传结果：相对路径、公开 URL、尺寸和重编码后的 MIME。 |
| `FriendLinkService::submit()` | `array{id: int, status: string, message: string}` | 公开申请提交结果。 |
| `FriendLinkService::recheck()` | `array{ok: bool, result: string, message: string, status: string}` 或 `null` | 复查结果；链接不存在时返回 `null`。 |
| `PseudoStatic::previewServerRule()` | `array{ok: bool, message: string, file: string, path: string, content: string}` | 服务器规则预览结果（含完整文件内容）。 |
| `PseudoStatic::writeServerRule()` | `array{ok: bool, message: string, file: string}` | 规则写入/移除结果。 |
| `CommentSafety::grayKeywordScores()` | `array<string, int>` | 灰度词及单次命中分数。 |
| `CommentSafety::invalidRegexRules()` | `list<string>` | 写法无效的正则规则列表，供后台保存提示。 |

## 12. 网络组件

### 12.1 `Client`：访客 IP

`Client::ip()` 只读取 `$_SERVER['REMOTE_ADDR']`，不信任 `X-Forwarded-For`、`X-Real-IP` 等可伪造头；非法值回退 `0.0.0.0`。`Client::ipHash()` 使用 `hash_hmac('sha256', IP, BANQIAO_KEY)` 生成不可逆标识，用于评论限流、登录 IP 限流和评论 `ip_hash`。使用 CDN 或反向代理时，应在 Web 服务器层正确恢复 `REMOTE_ADDR`，而不是在应用层直接信任转发头。

### 12.2 `RateLimiter` 与 `LoginThrottle`

- `RateLimiter::hit($action, $identifier, $maxHits, $windowSeconds)`：固定时间窗口、数据库原子计数（`INSERT ... ON DUPLICATE KEY UPDATE hits = hits + 1`），返回 `allowed`、`hits`、`retry_after`；窗口最小 10 秒，最大值由调用方传入。标识会 HMAC 后存库，并低概率清理 24 小时前的旧桶。
- 典型调用：登录 IP 限流 `('login-ip', Client::ipHash(), 20, 900)`；评论 `('comment', Client::ipHash(), 5, 600)`；友链申请 `('friend-link', Client::ipHash(), 5, 3600)`；上传 `('upload', (string) $user['id'], 30, 600)`。
- `LoginThrottle`：按 `Auth::loginAttemptKey($username)` 生成“账号 + IP”键；连续失败 5 次锁定 15 分钟；成功登录或找回后清除。登录尝试表由安装器创建，不需要额外扩展。

### 12.3 `IpRegion`：IP 地区查询与后台授权

- `lookup($ip)`：本机/私有 IP 直接返回 `local=true`，不发外网请求；公网 IP 通过 cURL 请求 `https://ipwho.is/{ip}?lang=zh-CN`。连接超时 3 秒、总超时 5 秒、最多 2 次重定向；开启 TLS 证书验证，优先使用 `system/certs/cacert.pem`。
- 成功结果写入 `storage/cache/ip-region-<sha256>.json`，缓存 24 小时；查询失败返回 `ok=false` 和中文消息。
- `authorize($ip, $allowedRegions)`：把设置中的国家/省份/城市关键词按行、逗号等拆分；本机/内网始终允许。查询失败或不在允许范围时返回 `allowed=false`。
- 启用后台地区限制后，登录、进入后台时都会检查；不通过会注销会话并提示。地区查询依赖第三方网络服务，离线或 `curl` 不可用时限制功能不可用；不需要该功能时保持 `security_admin_region_enabled=0`。
- 调试模式可在后台“安全中心”开关，保存时更新 `system/config.php` 的 `app.debug` 并在下一请求生效；开启后 `BANQIAO_DEBUG` 为 `true` 且显示 PHP 错误与警告，可能暴露文件路径或配置细节，仅用于临时排障，完成后应关闭。`system/config.php` 只读时无法切换，后台会提示检查写权限。

### 12.4 `RemoteLinkChecker`：SSRF 安全的远程回链检测

- `isHttpUrl($url)`：只接受标准 `http://`/`https://` URL，拒绝用户名/密码、空格、引号等；用于友链申请和评论个人网站校验。
- `checkBacklink($pageUrl, $siteUrl)`：先验证公网目标，解析 DNS 并固定已验证的 IP（`CURLOPT_RESOLVE`）防 DNS 重绑定；仅允许 HTTP/HTTPS，禁止自动跟随，最多 3 次手工重定向；连接超时 4 秒、总超时 8 秒；响应正文最多 1 MiB；`CURLOPT_SSL_VERIFYPEER=true`、`CURLOPT_SSL_VERIFYHOST=2`；使用 `system/certs/cacert.pem` 校验证书。
- 结果：`ok`（找到本站链接）、`missing`（页面可访问但未找到）、`unreachable`（请求失败）、`invalid`（URL 无效）。检测会解析 HTML 的 `<a href>`，兼容相对链接；不跟随 `javascript:` 等协议。
- 调用入口：`FriendLinkService::submit()`（可自动审核）、`recheck()`（后台手动/单条复查）、`runNow()`、`runScheduledIfDue()`（定时复查），以及 `scripts/recheck-links.php` 的 CLI。定时复查使用 `storage/locks/friend-link-recheck.lock` 防止并发。
- `curl` 不可用时，远程检测不可用；`curl` 是环境要求中“自动检查友情链接”的可选扩展。

### 12.5 Gravatar 头像与浏览器侧网络请求

- 后台“站点设置 → 功能 → Gravatar 头像源”提供 **Gravatar 官方源**（`https://www.gravatar.com/avatar/`）、**Cravatar 国内镜像**（`https://cravatar.cn/avatar/`）和**自定义多源**三个选项；选择前两项时仅保存对应基础地址，选择自定义时按每行一个地址保存，已有单源或自定义多源配置会自动匹配到相应选项。
- `gravatar_sources()` 读取 `settings.gravatar_sources`（每行一个合法 `http(s)` 源，不能带 query/fragment/user/pass），忽略非法项，空配置回退 `https://www.gravatar.com/avatar/`。
- `gravatar_urls($email, $size)`：将邮箱小写后按 Gravatar 协议生成 MD5 哈希（仅用于公开头像地址，不用于密码/安全），`size` 限制 32–512，按配置顺序返回多个源；`gravatar_url()` 取第一个；无效邮箱返回空字符串/空数组。
- `avatar_html($email, $name, $class, $size, $pixelSize)` 输出头像组件：第一源 `<img src>`，其余源放在 `data-fallback-srcs`，由 `theme.js` 在加载失败时顺序回退；无邮箱、无网络或全部源失败时显示名称首字（`<span class="gravatar-fallback">`）。
- 头像图片由浏览器直接请求 Gravatar/自定义源，应用服务器不会代下载；因此访问者的浏览器需要能访问相应源。文章作者、管理员、评论者、最新留言使用同一组件。

### 12.6 评论自动邮件回复

- 后台在“站点设置 → 功能 → 评论安全与邮件”的“发信服务器配置（SMTP）”中配置服务器、端口、加密方式、用户名、密码、发件人邮箱与名称，在“收信服务器配置（POP3 / IMAP）”中配置可选收信服务器。访问 `POST /admin/settings/features/mail/test` 可使用已保存设置测试 SMTP、POP3 或 IMAP 连接，测试成功或失败提示直接显示在对应测试按钮旁，并自动滚动到该测试区域。
- 评论表单的“接收回复邮件通知”开关默认勾选；启用评论自动邮件回复后始终显示，不再要求访客先输入邮箱。`CommentMailer::sendForReply()` 只在博主（后台角色）回复一篇已通过审核的评论、该回复已发布且原评论填写了有效邮箱并勾选接收通知时发送邮件。普通评论提交和后台“审核通过”操作不会发送邮件；原评论未勾选或没有有效邮箱时不发送。发送记录在原评论的 `email_reply_sent_at`/`email_reply_error` 字段。`Mailer` 使用纯 PHP Socket，支持 SSL、STARTTLS、AUTH PLAIN/LOGIN，并添加 `Auto-Submitted: auto-replied` 与 `X-Auto-Response-Suppress: All`。
- 邮件主题与 HTML 模板可在后台编辑，默认主题为 `{reply_author} 回复了你的评论 - {site_title}`，默认正文是博主回复通知模板（包含原评论与博主回复，不再显示审核状态）。支持 `{site_title}`（站点名称）、`{site_url}`（站点首页地址）、`{post_title}`（文章标题）、`{post_url}`（文章地址）、`{comment_author}`（被回复的原评论者名称）、`{comment_content}`（博主的回复内容）、`{reply_author}`（回复者/博主名称）、`{original_comment}`（被回复的原评论内容）、`{comment_status}`（回复状态，通常为“已发布”）、`{year}`（当前年份）。HTML 中用户内容会转义后渲染，回复内容与原评论换行转为 `<br>`；后台占位符说明区逐项标注中文含义。模板旁的“预览模板”使用当前未保存内容和示例占位数据，在沙箱 iframe 中展示效果。`scripts/migrate.php` 只会把未修改的旧版默认模板替换为新版博主回复通知模板，自定义模板不会被覆盖。
- `MailboxClient` 提供 POP3 与 IMAP 收信连接测试（纯 Socket，不依赖 PHP `imap` 扩展）；自动回复发信始终通过 SMTP。SMTP 与收信密码保存在 `settings` 表，不在后台页面回显。

### 12.7 其他网络边界

- 除评论自动邮件回复的 SMTP 发信与 POP3/IMAP 连接测试外，没有内置短信、Webhook、OAuth、消息队列或第三方统计脚本。
- AI 配图由管理员主动触发，服务器通过 cURL 请求后台配置的第三方图片接口；API 地址、模型、密钥与调用费用由管理员自行选择的服务商决定。
- 站点 Logo/背景、文章图片上传均为本地文件；`Uploader` 只做 GD 解码/重编码，不发起网络请求。
- `Captcha` 用 GD 生成 PNG，依赖 PHP `gd` 扩展，不调用外部验证码服务。
- 所有出站请求都应设置明确超时、限制响应大小，并保持 TLS 证书验证开启；若服务器屏蔽 `ipwho.is` 或目标友链站点，相关功能会按各自失败路径返回中文提示，不会影响文章和评论主流程。

### 12.8 AI 配图

- 后台“站点设置 → 功能 → AI 配图”可启用功能并配置 API 协议、API 地址、模型名称与 API 密钥。支持 `OpenAI 兼容（Images API）`（默认 `https://api.openai.com/v1`、`gpt-image-1`）和 `Google Gemini（generateContent）`（默认 `https://generativelanguage.googleapis.com/v1beta`、`gemini-2.5-flash-image`）；切换协议会自动填入默认地址与模型，仍可按服务商文档修改。API 密钥保存后不回显，留空提交会保留旧密钥；与 SMTP 密码一样保存在 `settings` 表，请限制数据库与配置访问权限。
- `AiImageGenerator` 将文章标题、摘要和去除 HTML 后的正文片段拼成中文配图提示词，请求 `/images/generations`（OpenAI 兼容，携带 Bearer 密钥，兼容 `b64_json` 与图片 URL 响应）或 `/models/{model}:generateContent`（Gemini，携带 `x-goog-api-key`，读取 `inlineData`）。请求使用 cURL，保持 TLS 证书验证、连接/总超时、协议限制和响应大小上限；API 地址需为不含用户名、查询参数或片段的 `http(s)` 基础地址。
- 返回的图片会经 GD 解码、居中裁切并缩放为 **800×400** JPG，以随机文件名保存到 `content/uploads/YYYY/MM/`；编辑器工具栏的“AI配图”按钮会在当前光标位置插入该图片，替代文本使用文章标题。
- `POST /admin/ai-image` 仅登录后台角色可用，校验 CSRF 与同源请求，并限制每管理员 10 分钟最多 10 次。请求 JSON 为 `{title, excerpt, content}`（最大 2 MB），成功返回 `{ok,url,path,width,height,alt}`，失败返回 `{ok:false,message}`。

## 13. 安全设计摘要

- 全部 SQL 使用 PDO 预处理，关闭模拟预处理和多语句执行；表名/列名动态部分仅来自代码白名单。
- 所有页面输出经 `e()` 转义；文章正文在写入前经 `HtmlSanitizer::clean()` 的 DOM 白名单清洗，展示前再次清洗；脚本、事件属性和危险协议会被移除。
- 状态变更使用 POST + CSRF；上传额外校验会话、角色、同源 Origin/Referer（若存在）、频率和文件类型。
- 登录成功后 `session_regenerate_id(true)` 并轮换 CSRF；注销销毁会话和 Cookie。会话 Cookie 设置 `HttpOnly`、`SameSite=Lax`，HTTPS 下自动 `Secure`；会话文件独立存储在 `storage/sessions`。
- 登录连续失败 5 次锁定 15 分钟，按 IP 限流登录/评论/申请/上传；密码用 `PASSWORD_ARGON2ID`（不可用时回退 bcrypt），后台无注册入口。
- 上传只接受 JPG/PNG/WebP/GIF，验证真实 MIME 和像素后用 GD 重新编码为随机文件名，移除元数据和潜在尾随载荷；上传目录禁止执行脚本。
- 安装完成后安装入口返回 403；`system/config.php`、控制器、模板、日志、`storage/`、`scripts/`、`tests/`、`docs/` 均不可通过 Web 直接访问（Apache/IIS/开发路由分别有保护规则）。
- 安全响应头：CSP（`script-src 'self'`；图片允许 `self`/`data:`/http/https 以支持自定义 Gravatar 源和友链头像）、`X-Content-Type-Options: nosniff`、`X-Frame-Options: DENY`、`Referrer-Policy`、`Permissions-Policy`、`Cross-Origin-Opener-Policy` 等。
- 后台地区限制基于 `REMOTE_ADDR` 查询结果，不是访问控制替代品；部署在 CDN 后需在服务器层恢复真实访客 IP。
- 详细安全策略与已知边界只在源码仓库的 `SECURITY.md` 与 `docs/DEPLOYMENT.md` 中，不随纯净安装包分发。

## 14. CLI、迁移与应急工具

### 14.1 数据库迁移

```bash
php scripts/migrate.php
```

仅允许 CLI 执行（Web 访问 403）。脚本幂等：补充旧版本缺失的友情链接表/字段、评论回复字段、文章置顶范围字段与评论邮件回复字段，并将文章 slug 重编为顺序的 `post-1`、`post-2`……；重编会改变旧文章地址，执行前备份数据库。全新安装已包含完整结构和顺序地址，无需运行。

### 14.2 到期友情链接复查

```bash
php scripts/recheck-links.php
```

仅执行当前到期的定时复查，输出检查数量或“当前没有到期任务”。网页 GET 请求结束后也会在 shutdown 阶段按同一计划触发；系统计划任务可作为补充。建议由低权限 PHP CLI 用户执行，确保 `storage/` 可写。

### 14.3 源码测试与发布工具（不随纯净包）

- 单元测试：`php tests/unit.php`（无需数据库，36 项）。
- 浏览器 E2E：`node tests/e2e/smoke.mjs`（需 Node.js 20+、playwright-core 和 Chromium/Edge）。
- 安全测试：`python tests/security/pentest.py`（需 Python 3.10+、Pillow、lxml）。
- 发布构建：`python scripts/build-release.py`。
- 编辑器资源：在仓库根目录执行 `pnpm install`（或 `npm install`）后运行 `pnpm run build:editor`（或 `npm run build:editor`），重新生成 `users/assets/vendor/tiptap/` 下的离线 JS/CSS 与版本、许可证文件。
- 源码仓库不再附带带固定凭据的管理员密码重置文件；需要应急重置时，请使用仓库之外的私有运维脚本或数据库管理工具，并立即更换临时密码。

## 15. 版本与许可

- 当前版本：`0.4.31`（2026-12-22）；版本记录见 [CHANGELOG.md](CHANGELOG.md)。
- 项目代码采用 [MIT License](LICENSE)；Tiptap、ProseMirror 与 linkifyjs 的 MIT 许可证保留在 `users/assets/vendor/tiptap/`。
- `system/certs/cacert.pem` 是 Mozilla CA 证书包，按 MPL 2.0 再分发；许可声明保留在该文件头部（<https://mozilla.org/MPL/2.0/>）。
- 版本号由 `VERSION` 文件统一提供；`system/bootstrap.php` 读取并定义 `BANQIAO_VERSION`，前台页脚、后台、安装器和配置统一使用。
- 纯净安装包由运行时文件、`README.md`、`CHANGELOG.md`、`LICENSE` 与 `VERSION` 组成；源码仓库还包含 `docs/`、`tests/`、`phpcs.xml`、`SECURITY.md`、`CONTRIBUTING.md`、`CODE_OF_CONDUCT.md`、`.github/`、开发脚本与发布构建脚本。
