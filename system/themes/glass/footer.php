<?php

/**
 * 页脚：由 footer.php 控制页脚样式与内容。
 *
 * 主站 Logo 与导航统一由顶部页头承担；页脚平均分成三栏，文字均可在后台编辑。
 */

declare(strict_types=1);

$footerTokens = ['{version}' => BANQIAO_VERSION, '{year}' => date('Y')];
$footerDefaults = [
    'footer_left' => '由 Banqiao {version} 驱动',
    'footer_middle' => '用心记录每一段日常',
    'footer_right' => '© {year} 保留所有权利',
];
$footerSegments = [];
foreach ($footerDefaults as $footerKey => $footerDefault) {
    $footerSegments[$footerKey] = trim(
        str_replace(array_keys($footerTokens), array_values($footerTokens), setting($footerKey, $footerDefault))
    );
}
$showSitemapLink = setting('sitemap_enabled', '0') === '1';
$hasFooter = implode('', $footerSegments) !== '' || $showSitemapLink;
?>
        </main>
    </div>

    <?php if ($hasFooter) : ?>
        <footer class="site-footer glass-panel">
            <p class="footer-segment footer-segment-left"><?= footer_html($footerSegments['footer_left']) ?></p>
            <p class="footer-segment footer-segment-middle"><?= footer_html($footerSegments['footer_middle']) ?></p>
            <p class="footer-segment footer-segment-right"><?= footer_html($footerSegments['footer_right']) ?><?php if ($showSitemapLink) : ?><?= $footerSegments['footer_right'] !== '' ? ' · ' : '' ?><a class="footer-sitemap" href="<?= e(url('/sitemap.xml')) ?>" rel="sitemap" type="application/xml">Sitemap</a><?php endif; ?></p>
        </footer>
    <?php endif; ?>
</div>

<script src="<?= e(asset('system/assets/js/theme.js')) ?>" defer></script>
</body>
</html>
