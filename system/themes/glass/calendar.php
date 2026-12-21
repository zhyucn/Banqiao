<?php

/**
 * 日历：由 calendar.php 控制日历区域，可按 ?cal=YYYY-MM 切换月份。
 */

declare(strict_types=1);

$calendarFirst = new DateTimeImmutable(sprintf('%04d-%02d-01', $calendarYear, $calendarMonth));
$calendarDays = (int) $calendarFirst->format('t');
$calendarStartWeek = (int) $calendarFirst->format('N');
$calendarWeeks = (int) ceil(($calendarStartWeek - 1 + $calendarDays) / 7);
$calendarPrev = $calendarFirst->modify('-1 month');
$calendarNext = $calendarFirst->modify('+1 month');

$calendarQueryPrev = $_GET;
$calendarQueryPrev['cal'] = $calendarPrev->format('Y-m');
$calendarQueryNext = $_GET;
$calendarQueryNext['cal'] = $calendarNext->format('Y-m');
$calendarPrevHref = '?' . http_build_query($calendarQueryPrev);
$calendarNextHref = '?' . http_build_query($calendarQueryNext);
$calendarTodayYear = (int) date('Y');
$calendarTodayMonth = (int) date('n');
$calendarTodayDay = (int) date('j');
$calendarWeekLabels = [
    1 => ['一', '星期一'],
    2 => ['二', '星期二'],
    3 => ['三', '星期三'],
    4 => ['四', '星期四'],
    5 => ['五', '星期五'],
    6 => ['六', '星期六'],
    7 => ['日', '星期日'],
];
?>
<section class="sidebar-card glass-panel calendar-card" aria-labelledby="sidebar-calendar-title">
    <div class="calendar-head">
        <h2 id="sidebar-calendar-title"><?= icon('calendar') ?><span>日历</span></h2>
        <nav class="calendar-nav" aria-label="切换月份">
            <a href="<?= e($calendarPrevHref) ?>" aria-label="上一个月"><?= icon('chevron-left') ?></a>
            <a href="<?= e($calendarNextHref) ?>" aria-label="下一个月"><?= icon('chevron-right') ?></a>
        </nav>
    </div>
    <p class="calendar-month">
        <strong><?= $calendarYear ?>年<?= $calendarMonth ?>月</strong>
        <a href="<?= e(url(sprintf('/archive/%04d_%02d', $calendarYear, $calendarMonth))) ?>">查看本月归档</a>
    </p>
    <table class="calendar-table">
        <caption class="sr-only"><?= $calendarYear ?>年<?= $calendarMonth ?>月日历，带圆点的日期有文章</caption>
        <thead>
            <tr>
                <?php foreach ($calendarWeekLabels as $short => $label) : ?>
                    <th scope="col"><abbr title="<?= e($label[1]) ?>"><?= e($label[0]) ?></abbr></th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
            <?php for ($calendarWeek = 0; $calendarWeek < $calendarWeeks; $calendarWeek++) : ?>
                <tr>
                    <?php for ($calendarWeekday = 1; $calendarWeekday <= 7; $calendarWeekday++) : ?>
                        <?php
                        $calendarCell = $calendarWeek * 7 + $calendarWeekday;
                        $calendarDay = $calendarCell - $calendarStartWeek + 1;
                        ?>
                        <?php if ($calendarDay < 1 || $calendarDay > $calendarDays) : ?>
                            <td class="calendar-day is-empty" aria-hidden="true"></td>
                        <?php else : ?>
                            <?php
                            $calendarPostCount = (int) ($calendarCounts[$calendarDay] ?? 0);
                            $calendarIsToday = $calendarYear === $calendarTodayYear
                                && $calendarMonth === $calendarTodayMonth
                                && $calendarDay === $calendarTodayDay;
                            $calendarArchiveUrl = url(sprintf('/archive/%04d_%02d', $calendarYear, $calendarMonth));
                            ?>
                            <td class="calendar-day<?= $calendarPostCount > 0 ? ' has-posts' : '' ?><?= $calendarIsToday ? ' is-today' : '' ?>">
                                <?php if ($calendarPostCount > 0) : ?>
                                    <a
                                        href="<?= e($calendarArchiveUrl) ?>"
                                        title="<?= $calendarYear ?>年<?= $calendarMonth ?>月<?= $calendarDay ?>日：<?= $calendarPostCount ?> 篇文章"
                                        aria-label="<?= $calendarYear ?>年<?= $calendarMonth ?>月<?= $calendarDay ?>日，<?= $calendarPostCount ?> 篇文章"
                                        <?= $calendarIsToday ? 'aria-current="date"' : '' ?>
                                    ><?= $calendarDay ?><span class="calendar-dot" aria-hidden="true"></span></a>
                                <?php else : ?>
                                    <span<?= $calendarIsToday ? ' aria-current="date"' : '' ?>><?= $calendarDay ?></span>
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                    <?php endfor; ?>
                </tr>
            <?php endfor; ?>
        </tbody>
    </table>
    <p class="calendar-legend"><span aria-hidden="true"></span>圆点表示当天有文章发布</p>
</section>
