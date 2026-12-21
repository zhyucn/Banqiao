<?php

/**
 * 文章发布热力图：按年显示，作为日历卡片的热力图样式。
 *
 * @var int $calendarYear
 * @var array<string, int> $calendarHeatmapCounts
 */

declare(strict_types=1);

$heatmapYear = $calendarYear;
$heatmapStart = new DateTimeImmutable(sprintf('%04d-01-01', $heatmapYear));
$heatmapEnd = new DateTimeImmutable(sprintf('%04d-12-31', $heatmapYear));
$heatmapGridStart = $heatmapStart->modify(
    '-' . ((int) $heatmapStart->format('N') - 1) . ' days'
);
$heatmapGridEnd = $heatmapEnd->modify(
    '+' . (7 - (int) $heatmapEnd->format('N')) . ' days'
);
$heatmapWeeks = intdiv((int) $heatmapGridStart->diff($heatmapGridEnd)->days + 1, 7);
$heatmapTotal = array_sum($calendarHeatmapCounts);
$heatmapToday = date('Y-m-d');
$heatmapQueryPrev = $_GET;
$heatmapQueryPrev['cal'] = sprintf('%04d-01', $heatmapYear - 1);
$heatmapQueryNext = $_GET;
$heatmapQueryNext['cal'] = sprintf('%04d-01', $heatmapYear + 1);
$heatmapPrevHref = '?' . http_build_query($heatmapQueryPrev);
$heatmapNextHref = '?' . http_build_query($heatmapQueryNext);
$heatmapMonthLabels = [];
$heatmapLastMonth = 0;
for ($heatmapWeek = 0; $heatmapWeek < $heatmapWeeks; $heatmapWeek++) {
    $heatmapWeekStart = $heatmapGridStart->modify('+' . ($heatmapWeek * 7) . ' days');
    $heatmapFirstInYear = $heatmapWeekStart < $heatmapStart ? $heatmapStart : $heatmapWeekStart;
    $heatmapMonthLabels[$heatmapWeek] = '';
    if ($heatmapFirstInYear > $heatmapEnd) {
        continue;
    }
    $heatmapMonth = (int) $heatmapFirstInYear->format('n');
    if ($heatmapMonth !== $heatmapLastMonth) {
        $heatmapMonthLabels[$heatmapWeek] = $heatmapMonth . '月';
        $heatmapLastMonth = $heatmapMonth;
    }
}
$heatmapWeekdayLabels = [0 => '一', 2 => '三', 4 => '五'];
?>
<section class="sidebar-card glass-panel calendar-card calendar-card-heatmap" aria-labelledby="sidebar-calendar-title">
    <div class="calendar-head">
        <h2 id="sidebar-calendar-title"><?= icon('calendar') ?><span>文章热力图</span></h2>
        <nav class="calendar-nav" aria-label="切换年份">
            <a href="<?= e($heatmapPrevHref) ?>" aria-label="上一年"><?= icon('chevron-left') ?></a>
            <a href="<?= e($heatmapNextHref) ?>" aria-label="下一年"><?= icon('chevron-right') ?></a>
        </nav>
    </div>
    <p class="calendar-month">
        <strong><?= $heatmapYear ?> 年</strong>
        <a href="<?= e(url('/archive')) ?>">查看归档</a>
    </p>
    <div class="heatmap-layout">
        <div class="heatmap-weekdays" aria-hidden="true">
            <?php for ($heatmapWeekday = 0; $heatmapWeekday < 7; $heatmapWeekday++) : ?>
                <span><?= e($heatmapWeekdayLabels[$heatmapWeekday] ?? '') ?></span>
            <?php endfor; ?>
        </div>
        <div class="heatmap-scroll" tabindex="0" aria-label="<?= $heatmapYear ?> 年文章发布热力图，共 <?= (int) $heatmapTotal ?> 篇文章" style="--heatmap-weeks: <?= $heatmapWeeks ?>">
            <div class="heatmap-months" aria-hidden="true">
                <?php for ($heatmapWeek = 0; $heatmapWeek < $heatmapWeeks; $heatmapWeek++) : ?>
                    <span><?= e($heatmapMonthLabels[$heatmapWeek]) ?></span>
                <?php endfor; ?>
            </div>
            <div class="heatmap-grid">
                <?php for ($heatmapWeek = 0; $heatmapWeek < $heatmapWeeks; $heatmapWeek++) : ?>
                    <?php $heatmapWeekStart = $heatmapGridStart->modify('+' . ($heatmapWeek * 7) . ' days'); ?>
                    <?php for ($heatmapWeekday = 0; $heatmapWeekday < 7; $heatmapWeekday++) : ?>
                        <?php
                        $heatmapDate = $heatmapWeekStart->modify('+' . $heatmapWeekday . ' days');
                        if ($heatmapDate < $heatmapStart || $heatmapDate > $heatmapEnd) {
                            echo '<span class="heatmap-cell is-outside" aria-hidden="true"></span>';
                            continue;
                        }
                        $heatmapKey = $heatmapDate->format('Y-m-d');
                        $heatmapCount = (int) ($calendarHeatmapCounts[$heatmapKey] ?? 0);
                        $heatmapLevel = max(0, min(4, $heatmapCount));
                        $heatmapIsToday = $heatmapKey === $heatmapToday;
                        $heatmapDateLabel = $heatmapDate->format('Y年n月j日');
                        $heatmapSummary = $heatmapCount > 0 ? $heatmapCount . ' 篇文章' : '没有文章';
                        $heatmapClasses = 'heatmap-cell heatmap-level-' . $heatmapLevel . ($heatmapIsToday ? ' is-today' : '');
                        ?>
                        <?php if ($heatmapCount > 0) : ?>
                            <a
                                class="<?= e($heatmapClasses) ?>"
                                href="<?= e(url('/archive/' . $heatmapDate->format('Y_m'))) ?>"
                                title="<?= e($heatmapDateLabel . '：' . $heatmapSummary) ?>"
                                aria-label="<?= e($heatmapDateLabel . '，' . $heatmapSummary) ?>"
                                <?= $heatmapIsToday ? 'aria-current="date"' : '' ?>
                            ></a>
                        <?php else : ?>
                            <span
                                class="<?= e($heatmapClasses) ?>"
                                title="<?= e($heatmapDateLabel . '：' . $heatmapSummary) ?>"
                                aria-label="<?= e($heatmapDateLabel . '，' . $heatmapSummary) ?>"
                                <?= $heatmapIsToday ? 'aria-current="date"' : '' ?>
                            ></span>
                        <?php endif; ?>
                    <?php endfor; ?>
                <?php endfor; ?>
            </div>
        </div>
    </div>
    <div class="heatmap-legend">
        <span>少</span>
        <span class="heatmap-cell heatmap-level-0" aria-hidden="true"></span>
        <span class="heatmap-cell heatmap-level-1" aria-hidden="true"></span>
        <span class="heatmap-cell heatmap-level-2" aria-hidden="true"></span>
        <span class="heatmap-cell heatmap-level-3" aria-hidden="true"></span>
        <span class="heatmap-cell heatmap-level-4" aria-hidden="true"></span>
        <span>多</span>
        <span class="heatmap-total">共 <?= (int) $heatmapTotal ?> 篇</span>
    </div>
</section>
