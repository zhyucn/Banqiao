<?php

/**
 * 站点设置 → 功能 → AI 配图。
 *
 * @var array<string, string> $settings
 */

declare(strict_types=1);

$aiImageProtocol = \Banqiao\System\AiImageGenerator::normalizeProtocol((string) ($settings['ai_image_protocol'] ?? 'openai'));
$aiImageKeySet = !empty($settings['ai_image_api_key_set']);
?>

<header class="admin-card-head admin-card-head-compact">
    <div>
        <p class="admin-eyebrow">AI image</p>
        <h2>AI 配图</h2>
    </div>
</header>
<p class="settings-card-desc">启用并保存后，文章编辑页工具栏会出现“AI配图”按钮。点击后会根据文章标题、摘要和正文生成一张 800×400 的图片，保存到本站并插入正文光标处。</p>

<div class="feature-options">
    <div class="form-field form-field-wide">
        <div class="form-check feature-check">
            <input id="setting-ai-image-enabled" name="ai_image_enabled" type="checkbox" value="1"<?= ($settings['ai_image_enabled'] ?? '0') === '1' ? ' checked' : '' ?>>
            <label for="setting-ai-image-enabled">
                <strong>启用 AI 配图</strong>
                <small>文章编辑页只在启用后显示 AI配图按钮；每次生成会请求后台配置的 API。</small>
            </label>
        </div>
    </div>
</div>

<div class="ai-image-grid">
    <div class="form-field">
        <label for="setting-ai-image-protocol">API 协议</label>
        <select id="setting-ai-image-protocol" name="ai_image_protocol" data-ai-image-protocol>
            <?php foreach (\Banqiao\System\AiImageGenerator::PROTOCOLS as $protocolKey => $protocolLabel) : ?>
                <option value="<?= e($protocolKey) ?>" data-default-api-url="<?= e(\Banqiao\System\AiImageGenerator::defaultApiUrl($protocolKey)) ?>" data-default-model="<?= e(\Banqiao\System\AiImageGenerator::defaultModel($protocolKey)) ?>"<?= $aiImageProtocol === $protocolKey ? ' selected' : '' ?>><?= e($protocolLabel) ?></option>
            <?php endforeach; ?>
        </select>
        <small class="form-help">选择图片生成接口的请求格式。切换协议时会自动填入对应默认地址和模型，可按服务商文档修改。</small>
    </div>
    <div class="form-field">
        <label for="setting-ai-image-model">模型名称</label>
        <input id="setting-ai-image-model" name="ai_image_model" type="text" value="<?= e($settings['ai_image_model'] ?? '') ?>" maxlength="120" placeholder="<?= e(\Banqiao\System\AiImageGenerator::defaultModel($aiImageProtocol)) ?>" autocomplete="off" spellcheck="false" data-ai-image-model>
        <small class="form-help">OpenAI 兼容示例：<code>gpt-image-1</code>；Gemini 示例：<code>gemini-2.5-flash-image</code>。</small>
    </div>
    <div class="form-field form-field-wide">
        <label for="setting-ai-image-api-url">API 地址</label>
        <input id="setting-ai-image-api-url" name="ai_image_api_url" type="url" value="<?= e($settings['ai_image_api_url'] ?? '') ?>" maxlength="500" placeholder="<?= e(\Banqiao\System\AiImageGenerator::defaultApiUrl($aiImageProtocol)) ?>" autocomplete="off" spellcheck="false">
        <small class="form-help">OpenAI 兼容：填 Base URL（如 <code>https://api.openai.com/v1</code>），程序会调用 <code>/images/generations</code>；Gemini：填 Base URL（如 <code>https://generativelanguage.googleapis.com/v1beta</code>），程序会调用 <code>/models/{模型}:generateContent</code>。</small>
    </div>
    <div class="form-field form-field-wide">
        <label for="setting-ai-image-api-key">API 密钥</label>
        <input id="setting-ai-image-api-key" name="ai_image_api_key" type="password" value="" maxlength="500" placeholder="<?= $aiImageKeySet ? '已保存，留空保持不变' : '输入 API 密钥' ?>" autocomplete="new-password">
        <small class="form-help"><?= $aiImageKeySet ? '已保存密钥，留空不会覆盖。' : '保存后不会在后台回显密钥。' ?></small>
    </div>
</div>

<p class="ai-image-note">接口返回的图片会在服务器端居中裁切并缩放为 <strong>800×400</strong>，以 JPG 保存到 <code>content/uploads/</code> 后插入正文。API 密钥只在该服务器端用于请求，不会输出到前台。调用第三方接口产生的费用由对应账号承担。</p>
