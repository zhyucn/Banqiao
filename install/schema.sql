-- ============================================================
-- Banqiao 数据库结构（v0.1）
-- 字符集：utf8mb4 / utf8mb4_unicode_ci，兼容 MySQL 5.7+ 与 MariaDB 10.3+
-- 说明：安装程序按分号拆分逐条执行，语句内不要出现多余分号。
-- ============================================================

-- 管理员与作者表：保存登录账号、邮箱、密码哈希与显示名。
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(50) NOT NULL,
  `email` VARCHAR(120) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `display_name` VARCHAR(80) NOT NULL DEFAULT '',
  `role` VARCHAR(20) NOT NULL DEFAULT 'admin',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_users_username` (`username`),
  UNIQUE KEY `uniq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 分类表：每个分类拥有唯一 Slug，用于归档地址与导航。
CREATE TABLE IF NOT EXISTS `categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(80) NOT NULL,
  `slug` VARCHAR(100) NOT NULL,
  `description` VARCHAR(255) NOT NULL DEFAULT '',
  `sort_order` INT NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_categories_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 标签表：文章与标签通过 post_tags 建立多对多关系。
CREATE TABLE IF NOT EXISTS `tags` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(80) NOT NULL,
  `slug` VARCHAR(100) NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_tags_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 文章与独立页面表：type 区分 post/page，status 区分 publish 已发布 / draft 草稿 / scheduled 定时发送，pin_mode 区分置顶方式（none 不置顶 / category 分类页置顶 / global 全局置顶）。
CREATE TABLE IF NOT EXISTS `posts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `title` VARCHAR(200) NOT NULL,
  `slug` VARCHAR(200) NOT NULL,
  `excerpt` VARCHAR(500) NOT NULL DEFAULT '',
  `content_html` MEDIUMTEXT NOT NULL,
  `content_json` LONGTEXT NULL,
  `type` VARCHAR(20) NOT NULL DEFAULT 'post',
  `status` VARCHAR(20) NOT NULL DEFAULT 'publish',
  `category_id` INT UNSIGNED NULL DEFAULT NULL,
  `pin_mode` VARCHAR(16) NOT NULL DEFAULT 'none',
  `comment_status` TINYINT(1) NOT NULL DEFAULT 1,
  `views` INT UNSIGNED NOT NULL DEFAULT 0,
  `published_at` DATETIME NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_posts_slug` (`slug`),
  KEY `idx_posts_list` (`type`, `status`, `published_at`),
  KEY `idx_posts_category` (`category_id`),
  KEY `idx_posts_user` (`user_id`),
  KEY `idx_posts_pin` (`pin_mode`, `category_id`, `status`, `published_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 文章-标签关联表：联合主键避免重复关联。
CREATE TABLE IF NOT EXISTS `post_tags` (
  `post_id` INT UNSIGNED NOT NULL,
  `tag_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`post_id`, `tag_id`),
  KEY `idx_post_tags_tag` (`tag_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 评论表：支持一级回复（parent_id），status 为 pending/approved/spam；notify_reply 表示游客留言时是否勾选“有新回复时邮件通知我”（0 未勾选 / 1 勾选）。
CREATE TABLE IF NOT EXISTS `comments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `post_id` INT UNSIGNED NOT NULL,
  `parent_id` INT UNSIGNED NULL DEFAULT NULL,
  `author_name` VARCHAR(60) NOT NULL,
  `author_email` VARCHAR(120) NOT NULL DEFAULT '',
  `notify_reply` TINYINT(1) NOT NULL DEFAULT 0,
  `author_url` VARCHAR(200) NOT NULL DEFAULT '',
  `content` VARCHAR(2000) NOT NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'pending',
  `ip` VARCHAR(45) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_comments_post` (`post_id`, `status`),
  KEY `idx_comments_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 友情链接表：保存前台申请与后台人工添加的友情链接、审核状态与最近检测结果。
-- status 为审核状态（pending 待审核 / approved 已通过 / rejected 已拒绝）；
-- check_state 为最近检测结果（unchecked 未检测 / ok 检测通过 / missing 未找到本站链接 / error 检测异常）。
-- 检测异常时仅更新 check_state 并在后台标红，不修改 status，不自动撤下已通过链接。
CREATE TABLE IF NOT EXISTS `friend_links` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(60) NOT NULL,
  `url` VARCHAR(255) NOT NULL,
  `description` VARCHAR(200) NOT NULL DEFAULT '',
  `avatar_url` VARCHAR(255) NOT NULL DEFAULT '',
  `backlink_url` VARCHAR(255) NOT NULL DEFAULT '',
  `status` VARCHAR(20) NOT NULL DEFAULT 'pending',
  `check_state` VARCHAR(20) NOT NULL DEFAULT 'unchecked',
  `check_message` VARCHAR(255) NOT NULL DEFAULT '',
  `checked_at` DATETIME NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_friend_links_status` (`status`),
  KEY `idx_friend_links_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 站点设置表：键值对存储站点标题、作者信息、分页数量、链接模式等。
CREATE TABLE IF NOT EXISTS `settings` (
  `option_name` VARCHAR(80) NOT NULL,
  `option_value` TEXT NOT NULL,
  PRIMARY KEY (`option_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;