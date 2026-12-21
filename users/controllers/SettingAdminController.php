<?php

declare(strict_types=1);

namespace Banqiao\Users\Controllers;

use Throwable;
use Banqiao\System\AiImageGenerator;
use Banqiao\System\Appearance;
use Banqiao\System\CommentMailer;
use Banqiao\System\CommentSafety;
use Banqiao\System\Controllers\AdminBaseController;
use Banqiao\System\Csrf;
use Banqiao\System\FriendLinkRepository;
use Banqiao\System\FriendLinkService;
use Banqiao\System\HttpException;
use Banqiao\System\MailboxClient;
use Banqiao\System\Mailer;
use Banqiao\System\PseudoStatic;
use Banqiao\System\SettingRepository;
use Banqiao\System\SidebarCards;
use Banqiao\System\Uploader;
use Banqiao\System\UserRepository;

/**
 * 站点设置：基础设置、功能（SEO）、样式（日历）。
 */
final class SettingAdminController extends AdminBaseController
{
    private const GENERAL_KEYS = [
        'site_title',
        'site_tagline',
        'site_description',
        'author_name',
        'author_bio',
        'show_author_bio',
        'avatar_shape',
        'posts_per_page',
        'comment_moderation',
        'footer_left',
        'footer_middle',
        'footer_right',
    ];

    private const FEATURE_KEYS = [
        'seo_keywords',
        'seo_auto_description',
        'seo_auto_keywords',
        'seo_canonical',
        'seo_open_graph',
        'seo_index',
        'sitemap_enabled',
        'pseudo_static_style',
        'pseudo_static_server',
        'pseudo_static_post_pattern',
        'gravatar_sources',
        'links_auto_review',
        'links_auto_recheck',
        'links_recheck_schedule',
        'links_page_eyebrow',
        'links_page_title',
        'links_page_subtitle',
        'links_list_eyebrow',
        'links_list_title',
        'links_apply_eyebrow',
        'links_apply_title',
        'links_apply_note',
        'links_apply_foot',
        'links_empty_text',
        'comment_safety_enabled',
        'comment_blocked_keywords',
        'comment_gray_keywords',
        'comment_gray_threshold',
        'mail_reply_enabled',
        'mail_reply_subject',
        'mail_reply_body',
        'mail_from_email',
        'mail_from_name',
        'mail_smtp_host',
        'mail_smtp_port',
        'mail_smtp_encryption',
        'mail_smtp_username',
        'mail_smtp_password',
        'mail_inbox_protocol',
        'mail_inbox_host',
        'mail_inbox_port',
        'mail_inbox_encryption',
        'mail_inbox_username',
        'mail_inbox_password',
        'ai_image_enabled',
        'ai_image_protocol',
        'ai_image_api_url',
        'ai_image_api_key',
        'ai_image_model',
    ];

    private const STYLE_KEYS = [
        'calendar_style',
        'tag_style',
        'site_logo_mode',
        'theme_bg_color',
        'theme_color_text',
        'theme_color_muted',
        'theme_color_primary',
        'theme_color_primary_dark',
        'theme_color_accent',
        'theme_card_opacity',
        'theme_glass_blur',
        'theme_card_radius',
        'sidebar_card_order',
    ];

    private const FOOTER_DEFAULTS = [
        'footer_left' => '由 Banqiao {version} 驱动',
        'footer_middle' => '用心记录每一段日常',
        'footer_right' => '© {year} 保留所有权利',
    ];

    private const GRAVATAR_OFFICIAL_SOURCE = 'https://www.gravatar.com/avatar/';
    private const GRAVATAR_CRAVATAR_SOURCE = 'https://cravatar.cn/avatar/';

    public function edit(): string
    {
        $settings = $this->currentSettings(self::GENERAL_KEYS);
        $user = UserRepository::findById((int) $this->adminUser['id']);
        $settings['account_username'] = (string) ($user['username'] ?? $this->adminUser['username'] ?? '');
        $settings['account_email'] = (string) ($user['email'] ?? $this->adminUser['email'] ?? '');

        return $this->renderGroup('settings', '站点设置', $settings, [], 200);
    }

    public function update(): string
    {
        Csrf::requireValid();
        $input = $this->collect(self::GENERAL_KEYS);
        $accountEmail = strtolower(post_str('account_email'));
        foreach (['footer_left', 'footer_middle', 'footer_right'] as $footerKey) {
            $input[$footerKey] = str_replace(["\r\n", "\r"], "\n", $input[$footerKey]);
        }
        $input['site_title'] = trim((string) preg_replace('/\s+/u', ' ', $input['site_title']));
        $input['author_name'] = trim((string) preg_replace('/\s+/u', ' ', $input['author_name']));
        $input['show_author_bio'] = $input['show_author_bio'] === '1' ? '1' : '0';

        $errors = [];
        $limits = [
            'site_title' => [1, 60, '站点名称'],
            'site_tagline' => [0, 120, '站点副标题'],
            'site_description' => [0, 255, '站点描述'],
            'author_name' => [1, 40, '作者名称'],
            'author_bio' => [0, 300, '作者简介'],
            'footer_left' => [0, 200, '页脚左侧文字'],
            'footer_middle' => [0, 200, '页脚中间文字'],
            'footer_right' => [0, 200, '页脚右侧文字'],
        ];
        foreach ($limits as $key => [$min, $max, $label]) {
            $length = mb_strlen($input[$key]);
            if ($length < $min || $length > $max) {
                $errors[] = $min > 0
                    ? sprintf('%s长度需为 %d–%d 个字符。', $label, $min, $max)
                    : sprintf('%s不能超过 %d 个字符。', $label, $max);
            }
        }

        $perPage = filter_var($input['posts_per_page'], FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 20],
        ]);
        if ($perPage === false) {
            $errors[] = '每页文章数需为 1–20 之间的整数。';
        }
        if (!in_array($input['comment_moderation'], ['0', '1'], true)) {
            $errors[] = '评论审核选项无效。';
        }
        if (!in_array($input['avatar_shape'], ['circle', 'square'], true)) {
            $errors[] = '作者头像形状选项无效。';
        }
        if (
            $accountEmail !== ''
            && (filter_var($accountEmail, FILTER_VALIDATE_EMAIL) === false || strlen($accountEmail) > 190)
        ) {
            $errors[] = '电子邮箱格式不正确；不填写时可以留空。';
        } elseif ($accountEmail !== '' && UserRepository::emailExists($accountEmail, (int) $this->adminUser['id'])) {
            $errors[] = '该邮箱已被其他账号使用。';
        }

        if ($errors !== []) {
            $input['posts_per_page'] = (string) $perPage;
            $input['account_username'] = (string) $this->adminUser['username'];
            $input['account_email'] = $accountEmail;

            return $this->renderGroup('settings', '站点设置', $input, $errors, 422);
        }

        SettingRepository::updateMany($input);
        UserRepository::updateEmail((int) $this->adminUser['id'], $accountEmail);
        flash('success', '站点设置已保存。');
        redirect('/admin/settings');
    }

    public function features(): string
    {
        $settings = $this->currentSettings(self::FEATURE_KEYS);
        $settings['gravatar_source_mode'] = self::gravatarSourceMode($settings['gravatar_sources']);
        $settings['mail_smtp_password_set'] = setting('mail_smtp_password', '') !== '';
        $settings['mail_inbox_password_set'] = setting('mail_inbox_password', '') !== '';
        $settings['mail_smtp_password'] = '';
        $settings['mail_inbox_password'] = '';
        $settings['ai_image_api_key_set'] = setting('ai_image_api_key', '') !== '';
        $settings['ai_image_api_key'] = '';

        return $this->renderGroup('settings-features', '功能', $settings, [], 200);
    }

    public function updateFeatures(): string
    {
        Csrf::requireValid();
        $input = $this->collect(self::FEATURE_KEYS);
        $smtpPasswordInput = post_str('mail_smtp_password');
        $inboxPasswordInput = post_str('mail_inbox_password');
        $input['mail_smtp_password'] = $smtpPasswordInput === ''
            ? setting('mail_smtp_password', '')
            : $smtpPasswordInput;
        $input['mail_inbox_password'] = $inboxPasswordInput === ''
            ? setting('mail_inbox_password', '')
            : $inboxPasswordInput;
        $aiImageKeyInput = post_str('ai_image_api_key');
        $input['ai_image_api_key'] = $aiImageKeyInput === ''
            ? setting('ai_image_api_key', '')
            : $aiImageKeyInput;
        $gravatarMode = post_str('gravatar_source_mode');
        if (!in_array($gravatarMode, ['official', 'cravatar', 'custom'], true)) {
            $gravatarMode = self::gravatarSourceMode($input['gravatar_sources']);
        }
        $input['seo_keywords'] = trim((string) preg_replace('/\s+/u', ' ', $input['seo_keywords']));
        $input['pseudo_static_style'] = in_array($input['pseudo_static_style'], ['default', 'recommended'], true)
            ? $input['pseudo_static_style']
            : 'default';
        $input['pseudo_static_server'] = in_array(
            $input['pseudo_static_server'],
            ['apache', 'iis', 'nginx', 'lighttpd'],
            true
        )
            ? $input['pseudo_static_server']
            : 'apache';
        $input['pseudo_static_post_pattern'] = PseudoStatic::normalizePostPattern($input['pseudo_static_post_pattern']);
        $input['gravatar_sources'] = str_replace(["\r\n", "\r"], "\n", $input['gravatar_sources']);
        $scheduleInput = $input['links_recheck_schedule'];
        $input['links_auto_recheck'] = $scheduleInput === 'off' ? '0' : '1';
        $input['links_recheck_schedule'] = FriendLinkService::normalizeSchedule($scheduleInput);
        foreach (
            [
                'links_page_eyebrow',
                'links_page_title',
                'links_page_subtitle',
                'links_list_eyebrow',
                'links_list_title',
                'links_apply_eyebrow',
                'links_apply_title',
                'links_apply_foot',
                'links_empty_text',
            ] as $textKey
        ) {
            $input[$textKey] = trim((string) preg_replace('/\s+/u', ' ', $input[$textKey]));
        }
        $input['links_apply_note'] = trim(str_replace(["\r\n", "\r"], "\n", $input['links_apply_note']));
        $input['comment_blocked_keywords'] = CommentSafety::normalizeKeywords($input['comment_blocked_keywords']);
        $input['comment_gray_keywords'] = CommentSafety::normalizeGrayKeywords($input['comment_gray_keywords']);
        $input['comment_gray_threshold'] = trim($input['comment_gray_threshold']);
        $input['mail_reply_subject'] = trim((string) preg_replace('/[\r\n]+/', ' ', $input['mail_reply_subject']));
        $input['mail_reply_body'] = trim(str_replace(["\r\n", "\r"], "\n", $input['mail_reply_body']));
        $input['mail_from_name'] = trim((string) preg_replace('/\s+/u', ' ', $input['mail_from_name']));
        foreach (
            [
                'mail_from_email',
                'mail_smtp_host',
                'mail_smtp_port',
                'mail_smtp_encryption',
                'mail_smtp_username',
                'mail_inbox_protocol',
                'mail_inbox_host',
                'mail_inbox_port',
                'mail_inbox_encryption',
                'mail_inbox_username',
            ] as $mailTextKey
        ) {
            $input[$mailTextKey] = trim($input[$mailTextKey]);
        }
        if (!in_array($input['mail_smtp_encryption'], ['ssl', 'tls', 'none'], true)) {
            $input['mail_smtp_encryption'] = 'ssl';
        }
        if (!in_array($input['mail_inbox_encryption'], ['ssl', 'tls', 'none'], true)) {
            $input['mail_inbox_encryption'] = 'ssl';
        }
        if (!in_array($input['mail_inbox_protocol'], ['none', 'pop3', 'imap'], true)) {
            $input['mail_inbox_protocol'] = 'none';
        }
        $input['ai_image_protocol'] = AiImageGenerator::normalizeProtocol($input['ai_image_protocol']);
        $input['ai_image_api_url'] = trim($input['ai_image_api_url']);
        $input['ai_image_model'] = trim($input['ai_image_model']);
        $flagKeys = [
            'seo_auto_description',
            'seo_auto_keywords',
            'seo_canonical',
            'seo_open_graph',
            'seo_index',
            'links_auto_review',
            'links_auto_recheck',
            'comment_safety_enabled',
            'sitemap_enabled',
            'mail_reply_enabled',
            'ai_image_enabled',
        ];
        foreach ($flagKeys as $flagKey) {
            $input[$flagKey] = $input[$flagKey] === '1' ? '1' : '0';
        }

        $errors = [];
        $postPatternError = PseudoStatic::postPatternError($input['pseudo_static_post_pattern']);
        if ($postPatternError !== null) {
            $errors[] = $postPatternError;
        }
        foreach (
            [
                'comment_blocked_keywords' => ['绝对屏蔽关键词', ''],
                'comment_gray_keywords' => ['灰度屏蔽关键词', 'gray'],
            ] as $regexKey => [$regexLabel, $regexMode]
        ) {
            $invalidRegexes = CommentSafety::invalidRegexRules($input[$regexKey], $regexMode === 'gray');
            if ($invalidRegexes !== []) {
                $errors[] = $regexLabel . '包含无效正则表达式：'
                    . implode('、', array_slice($invalidRegexes, 0, 3)) . '。';
            }
        }
        if (
            preg_match('/^\d{1,3}$/', $input['comment_gray_threshold']) !== 1
            || (int) $input['comment_gray_threshold'] > 100
        ) {
            $errors[] = '灰度审核分数需为 0–100 的整数。';
        } else {
            $input['comment_gray_threshold'] = (string) (int) $input['comment_gray_threshold'];
        }
        $limits = [
            'seo_keywords' => [0, 200, 'SEO 关键词'],
            'links_page_eyebrow' => [0, 40, '友情链接页面小标题'],
            'links_page_title' => [0, 80, '友情链接页面标题'],
            'links_page_subtitle' => [0, 200, '友情链接页面副标题'],
            'links_list_eyebrow' => [0, 40, '友链列表小标题'],
            'links_list_title' => [0, 80, '友链列表标题'],
            'links_apply_eyebrow' => [0, 40, '申请区小标题'],
            'links_apply_title' => [0, 80, '申请区标题'],
            'links_apply_note' => [0, 800, '申请说明'],
            'links_apply_foot' => [0, 300, '申请区底部说明'],
            'links_empty_text' => [0, 200, '空列表提示'],
            'comment_blocked_keywords' => [0, 10000, '评论屏蔽关键词'],
            'comment_gray_keywords' => [0, 10000, '灰度屏蔽关键词'],
            'mail_reply_subject' => [0, 200, '回复邮件主题'],
            'mail_reply_body' => [0, 16000, '回复邮件正文'],
            'mail_from_name' => [0, 80, '发件人名称'],
            'mail_smtp_username' => [0, 190, '发信用户名'],
            'mail_inbox_username' => [0, 190, '收信用户名'],
            'ai_image_api_url' => [0, 500, 'AI 配图 API 地址'],
            'ai_image_model' => [0, 120, 'AI 配图模型名称'],
            'ai_image_api_key' => [0, 500, 'AI 配图 API 密钥'],
        ];
        foreach ($limits as $key => [$min, $max, $label]) {
            $length = mb_strlen($input[$key]);
            if ($length < $min || $length > $max) {
                $errors[] = sprintf('%s不能超过 %d 个字符。', $label, $max);
            }
        }
        $validMailHost = static function (string $host): bool {
            if ($host === '' || mb_strlen($host) > 255) {
                return false;
            }
            if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false) {
                return true;
            }

            return preg_match(
                '/^(?=.{1,253}$)(?:[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)*$/',
                $host
            ) === 1;
        };
        foreach (['mail_smtp_port' => '发信端口', 'mail_inbox_port' => '收信端口'] as $portKey => $portLabel) {
            $portValue = filter_var($input[$portKey], FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => 65535],
            ]);
            if ($portValue === false) {
                $errors[] = $portLabel . '需为 1–65535 的整数。';
            } else {
                $input[$portKey] = (string) $portValue;
            }
        }
        foreach (['mail_smtp_host' => '发信服务器', 'mail_inbox_host' => '收信服务器'] as $hostKey => $hostLabel) {
            if ($input[$hostKey] !== '' && !$validMailHost($input[$hostKey])) {
                $errors[] = $hostLabel . '格式不正确。';
            }
        }
        if (
            $input['mail_from_email'] !== ''
            && (filter_var($input['mail_from_email'], FILTER_VALIDATE_EMAIL) === false
                || mb_strlen($input['mail_from_email']) > 190)
        ) {
            $errors[] = '发件人邮箱格式不正确。';
        }
        if ($input['mail_reply_enabled'] === '1') {
            if ($input['mail_smtp_host'] === '') {
                $errors[] = '启用评论自动邮件回复前请填写发信服务器（SMTP）。';
            }
            if ($input['mail_from_email'] === '') {
                $errors[] = '启用评论自动邮件回复前请填写发件人邮箱。';
            }
            if ($input['mail_reply_subject'] === '') {
                $errors[] = '启用评论自动邮件回复前请填写回复邮件主题。';
            }
            if ($input['mail_reply_body'] === '') {
                $errors[] = '启用评论自动邮件回复前请填写回复邮件正文模板。';
            }
        }
        if ($input['mail_inbox_protocol'] !== 'none') {
            if ($input['mail_inbox_host'] === '') {
                $errors[] = '选择 POP3/IMAP 收信协议后请填写收信服务器。';
            }
            if ($input['mail_inbox_username'] === '') {
                $errors[] = '选择 POP3/IMAP 收信协议后请填写收信用户名。';
            }
        }
        if ($input['ai_image_api_url'] !== '' && !AiImageGenerator::isValidApiUrl($input['ai_image_api_url'])) {
            $errors[] = 'AI 配图 API 地址需为有效的 http(s) 地址，且不能包含用户名、查询参数或片段。';
        }
        if ($input['ai_image_enabled'] === '1') {
            if ($input['ai_image_api_url'] === '') {
                $errors[] = '启用 AI 配图前请填写 API 地址。';
            }
            if ($input['ai_image_model'] === '') {
                $errors[] = '启用 AI 配图前请填写模型名称。';
            }
            if ($input['ai_image_api_key'] === '') {
                $errors[] = '启用 AI 配图前请填写 API 密钥。';
            }
        }
        if ($gravatarMode === 'official') {
            $input['gravatar_sources'] = self::GRAVATAR_OFFICIAL_SOURCE;
        } elseif ($gravatarMode === 'cravatar') {
            $input['gravatar_sources'] = self::GRAVATAR_CRAVATAR_SOURCE;
        } else {
            $sources = [];
            foreach (explode("\n", $input['gravatar_sources']) as $line) {
                $source = trim($line);
                if ($source === '') {
                    continue;
                }
                $parts = parse_url($source);
                if (
                    filter_var($source, FILTER_VALIDATE_URL) === false
                    || !is_array($parts)
                    || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
                    || empty($parts['host'])
                    || isset($parts['user'])
                    || isset($parts['pass'])
                    || isset($parts['query'])
                    || isset($parts['fragment'])
                    || mb_strlen($source) > 500
                ) {
                    $errors[] = 'Gravatar 源地址需为不含查询参数的 http(s) 基础地址，例如 https://www.gravatar.com/avatar/。';
                    continue;
                }
                $sources[] = rtrim($source, '/') . '/';
            }
            $input['gravatar_sources'] = $sources === []
                ? self::GRAVATAR_OFFICIAL_SOURCE
                : implode("\n", array_values(array_unique($sources)));
        }

        $wasRecheck = setting('links_auto_recheck', '0') === '1';
        $oldSchedule = FriendLinkService::normalizeSchedule(setting('links_recheck_schedule', 'three_days'));
        $oldNext = setting('links_next_recheck_at', '');
        if ($input['links_auto_recheck'] === '1') {
            if (
                !$wasRecheck
                || $oldSchedule !== $input['links_recheck_schedule']
                || $oldNext === ''
                || strtotime($oldNext) === false
            ) {
                $input['links_next_recheck_at'] = FriendLinkService::nextRecheckValue(
                    true,
                    $input['links_recheck_schedule']
                );
            } else {
                $input['links_next_recheck_at'] = $oldNext;
            }
        } else {
            $input['links_next_recheck_at'] = '';
        }
        if ($errors !== []) {
            $input['gravatar_source_mode'] = $gravatarMode;
            $input['mail_smtp_password'] = '';
            $input['mail_inbox_password'] = '';
            $input['mail_smtp_password_set'] = setting('mail_smtp_password', '') !== '';
            $input['mail_inbox_password_set'] = setting('mail_inbox_password', '') !== '';
            $input['ai_image_api_key'] = '';
            $input['ai_image_api_key_set'] = setting('ai_image_api_key', '') !== '';
            return $this->renderGroup('settings-features', '功能', $input, $errors, 422);
        }

        SettingRepository::updateMany($input);
        $linkOrder = post_str('link_order');
        if ($linkOrder !== '') {
            $linkIds = [];
            foreach (explode(',', $linkOrder) as $linkId) {
                $linkId = (int) trim($linkId);
                if ($linkId > 0) {
                    $linkIds[] = $linkId;
                }
            }
            if ($linkIds !== []) {
                FriendLinkRepository::reorder($linkIds);
            }
        }
        if (post_str('write_pseudo_static_rules') === '1') {
            $writeResult = PseudoStatic::writeServerRule(
                $input['pseudo_static_server'],
                $input['pseudo_static_post_pattern']
            );
            if ($writeResult['ok']) {
                flash('success', '功能设置已保存。' . $writeResult['message']);
            } else {
                flash('error', '功能设置已保存，但' . $writeResult['message']);
            }
        } else {
            flash('success', '功能设置已保存。');
        }
        redirect($this->tabbedPath('/admin/settings/features', ['seo', 'avatar', 'links', 'comments', 'ai']));
    }

    public function testMailConnection(): string
    {
        Csrf::requireValid();
        $protocol = post_str('mail_test_protocol');
        if ($protocol === 'smtp') {
            $label = 'SMTP';
            $result = Mailer::testConnection(CommentMailer::smtpConfig());
        } elseif ($protocol === 'pop3' || $protocol === 'imap') {
            $label = strtoupper($protocol);
            $result = MailboxClient::test($protocol, CommentMailer::inboxConfig());
        } else {
            flash('error', '未知的邮件连接测试协议。');
            redirect('/admin/settings/features?tab=comments');
        }
        if (($result['ok'] ?? false) === true) {
            flash('success', $label . ' 邮件连接测试成功。', 'mail-test-' . $protocol);
        } else {
            flash('error', $label . ' 邮件连接测试失败：' . (string) ($result['error'] ?? '未知错误'), 'mail-test-' . $protocol);
        }
        redirect('/admin/settings/features?tab=comments#' . ($protocol === 'smtp' ? 'mail-test-smtp' : 'mail-test-inbox'));
    }

    public function style(): string
    {
        $settings = array_merge(Appearance::values(), $this->currentSettings(self::STYLE_KEYS));

        return $this->renderGroup('settings-style', '样式', $settings, [], 200);
    }

    public function updateStyle(): string
    {
        Csrf::requireValid();
        $input = $this->collect(self::STYLE_KEYS);
        $current = Appearance::values();
        $input['site_logo'] = $current['site_logo'];
        $input['theme_bg_image'] = $current['theme_bg_image'];

        if (post_str('reset_theme') === '1') {
            foreach (Appearance::DEFAULTS as $key => $default) {
                $input[$key] = $default;
            }
            $input['calendar_style'] = setting('calendar_style', 'month') === 'heatmap' ? 'heatmap' : 'month';
            $input['tag_style'] = 'colorful';
            SettingRepository::updateMany($input);
            flash('success', '样式已恢复默认。');
            redirect($this->tabbedPath('/admin/settings/style', ['calendar', 'brand', 'appearance']));
        }

        $input['calendar_style'] = $input['calendar_style'] === 'heatmap' ? 'heatmap' : 'month';
        $input['tag_style'] = $input['tag_style'] === 'default' ? 'default' : 'colorful';
        if (!in_array($input['site_logo_mode'], ['logo', 'title', 'both'], true)) {
            $input['site_logo_mode'] = 'both';
        }
        $colorKeys = [
            'theme_bg_color',
            'theme_color_text',
            'theme_color_muted',
            'theme_color_primary',
            'theme_color_primary_dark',
            'theme_color_accent',
        ];
        foreach ($colorKeys as $colorKey) {
            $input[$colorKey] = Appearance::normalizeColor($input[$colorKey], Appearance::DEFAULTS[$colorKey]);
        }

        $errors = [];
        $opacity = filter_var($input['theme_card_opacity'], FILTER_VALIDATE_FLOAT);
        if ($opacity === false || $opacity < 0.2 || $opacity > 0.95) {
            $errors[] = '卡片透明度需为 0.20–0.95 之间的数字。';
            $opacity = 0.58;
        }
        $blur = filter_var($input['theme_glass_blur'], FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0, 'max_range' => 60],
        ]);
        if ($blur === false) {
            $errors[] = '磨砂玻璃效果需为 0–60 之间的整数。';
            $blur = 26;
        }
        $radius = filter_var($input['theme_card_radius'], FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0, 'max_range' => 48],
        ]);
        if ($radius === false) {
            $errors[] = '卡片圆角需为 0–48 之间的整数。';
            $radius = 28;
        }
        $input['theme_card_opacity'] = number_format((float) $opacity, 2, '.', '');
        $input['theme_glass_blur'] = (string) $blur;
        $input['theme_card_radius'] = (string) $radius;
        $input['sidebar_card_order'] = implode(',', SidebarCards::normalize($input['sidebar_card_order']));
        if ($errors !== []) {
            return $this->renderGroup('settings-style', '样式', $input, $errors, 422);
        }

        if (post_str('remove_site_logo') === '1') {
            $input['site_logo'] = '';
        } elseif ($this->hasUploadedFile('site_logo_file')) {
            try {
                $stored = Uploader::storeImage($_FILES['site_logo_file']);
                $input['site_logo'] = $stored['url'];
            } catch (HttpException $exception) {
                $errors[] = 'Logo 上传失败：' . $exception->getMessage();
            } catch (Throwable $exception) {
                banqiao_log('Logo upload failed: ' . $exception->getMessage());
                $errors[] = 'Logo 上传失败，请稍后重试。';
            }
        }
        if (post_str('remove_theme_bg_image') === '1') {
            $input['theme_bg_image'] = '';
        } elseif ($this->hasUploadedFile('theme_bg_image_file')) {
            try {
                $stored = Uploader::storeImage($_FILES['theme_bg_image_file']);
                $input['theme_bg_image'] = $stored['url'];
            } catch (HttpException $exception) {
                $errors[] = '背景图片上传失败：' . $exception->getMessage();
            } catch (Throwable $exception) {
                banqiao_log('Background upload failed: ' . $exception->getMessage());
                $errors[] = '背景图片上传失败，请稍后重试。';
            }
        }
        if ($errors !== []) {
            return $this->renderGroup('settings-style', '样式', $input, $errors, 422);
        }

        SettingRepository::updateMany($input);
        flash('success', '样式设置已保存。');
        redirect($this->tabbedPath('/admin/settings/style', ['calendar', 'brand', 'appearance']));
    }

    /**
     * 回到设置页时保留当前选项卡。
     *
     * @param list<string> $allowedTabs
     */
    private function tabbedPath(string $path, array $allowedTabs): string
    {
        $tab = post_str('active_tab');

        return in_array($tab, $allowedTabs, true) ? $path . '?tab=' . rawurlencode($tab) : $path;
    }

    private function hasUploadedFile(string $key): bool
    {
        return isset($_FILES[$key]) && is_array($_FILES[$key])
            && (int) ($_FILES[$key]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    }

    /**
     * 根据已保存的源地址判断后台选项；旧的自定义多源配置自动归入 custom。
     */
    private static function gravatarSourceMode(string $sources): string
    {
        $normalized = [];
        foreach (preg_split('/\R/u', $sources) ?: [] as $line) {
            $source = trim($line);
            if ($source !== '') {
                $normalized[] = strtolower(rtrim($source, '/') . '/');
            }
        }
        if ($normalized === [self::GRAVATAR_OFFICIAL_SOURCE]) {
            return 'official';
        }
        if ($normalized === [self::GRAVATAR_CRAVATAR_SOURCE]) {
            return 'cravatar';
        }

        return 'custom';
    }

    /**
     * @param list<string> $keys
     * @return array<string, string>
     */
    private function collect(array $keys): array
    {
        $input = [];
        foreach ($keys as $key) {
            $input[$key] = post_str($key);
        }

        return $input;
    }

    /**
     * @param list<string> $keys
     * @return array<string, string>
     */
    private function currentSettings(array $keys): array
    {
        $defaults = array_merge(
            Appearance::DEFAULTS,
            self::FOOTER_DEFAULTS,
            FriendLinkService::PAGE_DEFAULTS,
            CommentMailer::DEFAULTS,
            AiImageGenerator::DEFAULTS,
            [
            'posts_per_page' => '6',
            'comment_moderation' => '1',
            'avatar_shape' => 'circle',
            'show_author_bio' => '1',
            'seo_auto_description' => '1',
            'seo_auto_keywords' => '1',
            'seo_canonical' => '1',
            'seo_open_graph' => '1',
            'seo_index' => '1',
            'sitemap_enabled' => '0',
            'pseudo_static_style' => 'default',
            'pseudo_static_server' => 'apache',
            'pseudo_static_post_pattern' => '',
            'gravatar_sources' => self::GRAVATAR_OFFICIAL_SOURCE,
            'links_auto_review' => '1',
            'links_auto_recheck' => '0',
            'links_recheck_schedule' => 'three_days',
            'comment_safety_enabled' => '1',
            'comment_blocked_keywords' => '',
            'comment_gray_keywords' => '',
            'comment_gray_threshold' => '3',
            'calendar_style' => 'month',
            'tag_style' => 'colorful',
            ]
        );
        $settings = [];
        foreach ($keys as $key) {
            $settings[$key] = setting($key, $defaults[$key] ?? '');
        }

        return $settings;
    }

    /**
     * @param array<string, string> $settings
     * @param list<string> $errors
     */
    private function renderGroup(string $template, string $title, array $settings, array $errors, int $status): string
    {
        if ($status === 422) {
            http_response_code(422);
        }

        return $this->render($template, [
            'settings' => $settings,
            'errors' => $errors,
            'flashes' => take_flashes(),
        ], $title);
    }
}
