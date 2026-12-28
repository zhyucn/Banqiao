<?php
/**
 * 日历 / 热力侧边栏组件（calendar.php）。
 *
 * 默认样式：按月表格展示，有文章的日期可点击进入日期归档（/archive/年-月-日，兼容模式为 ?r=archive/年-月-日），
 * 顶部可切换上一个月/下一个月（cal=YYYY-MM，仅影响日历自身展示月份）。
 * 热力样式：后台“样式与功能”开启“热力样式”后，改为类似 GitHub 的近 26 周方格热力图，
 * 每个方格代表一天，颜色随当天发布的文章数量由浅到深变化，有文章的方格可点击进入日期归档。
 *
 * @package Banqiao\Theme
 */

declare(strict_types=1);
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

use Banqiao\Blog;

// 读取后台“热力样式”开关：开启时走下方的 GitHub 风格热力图分支，关闭时保持原有月历。
if (setting('heat_style', '0') === '1') {
    // 以服务器当前日期为基准，取包含本周在内的最近 26 周（每周一为一列的第一格）。
    $today = new DateTimeImmutable('today');
    $todayStr = $today->format('Y-m-d');
    $weekday = (int) $today->format('N'); // ISO 星期：1=周一，7=周日
    // 起始日：先回到本周一，再往前推 25 周，使总列数正好为 26 列。
    $heatStart = $today->modify('-' . ($weekday - 1) . ' days')->modify('-25 weeks');
    // 结束日：本周日；本周内今天之后的日期会渲染为空白占位格，避免出现未来热力。
    $heatEnd = $today->modify('+' . (7 - $weekday) . ' days');
    $counts = Blog::dailyCounts($heatStart->format('Y-m-d'), $heatEnd->format('Y-m-d'));
    $totalPosts = array_sum($counts);
    $maxCount = $totalPosts > 0 ? max($counts) : 0;
    $weekdayNames = ['一', '二', '三', '四', '五', '六', '日'];
    $monthLabels = [];
    $cells = [];
    $prevMonth = '';
    // 按列组织：每一列 7 天，从周一排到周日。
    for ($w = 0; $w < 26; $w++) {
        $weekStart = $heatStart->modify('+' . $w . ' weeks');
        $weekEnd = $weekStart->modify('+6 days');
        // 若某一周跨月，则把这一列归到新月份（即该周包含月初），避免月初前一列与新月列标签挨得太近而重叠。
        $labelMonth = $weekStart->format('n') !== $weekEnd->format('n')
            ? (int) $weekEnd->format('n')
            : (int) $weekStart->format('n');
        // 仅在月份变化或第一列时显示月份文字；统一用字符串严格比较，避免 int 与 string 恒不相等导致重复。
        $monthKey = (string) $labelMonth;
        $monthLabels[] = ($w === 0 || $monthKey !== $prevMonth) ? $labelMonth . '月' : '';
        $prevMonth = $monthKey;
        for ($d = 0; $d < 7; $d++) {
            $day = $weekStart->modify('+' . $d . ' days');
            $dayStr = $day->format('Y-m-d');
            $count = (int) ($counts[$dayStr] ?? 0);
            $isFuture = $dayStr > $todayStr;
            // 热力等级 0–4：今天及以前无文章为 0；有文章时按相对最高发文量分为 1–4 级，最少也点亮为 1 级。
            $level = 0;
            if (!$isFuture && $count > 0 && $maxCount > 0) {
                $level = max(1, min(4, (int) ceil($count / $maxCount * 4)));
            }
            $cells[] = [
                'day' => $day,
                'str' => $dayStr,
                'count' => $count,
                'future' => $isFuture,
                'today' => $dayStr === $todayStr,
                'level' => $level,
            ];
        }
    }
    ?>
<section class="widget glass-card heat-widget" aria-labelledby="widget-heat-title">
  <?php // 热力卡片标题区：标题保持“热力”，右侧注明统计范围。 ?>
  <div class="widget-head">
    <h2 class="widget-title" id="widget-heat-title">热力</h2>
    <span class="heat-range">近 26 周</span>
  </div>
  <?php // 热力图主体：左侧星期标记，上方月份标记，右侧 26 列 × 7 行方格。 ?>
  <div class="heat-body">
    <div class="heat-months" aria-hidden="true">
      <?php foreach ($monthLabels as $ml): ?>
        <span class="heat-month"><?php echo e($ml); ?></span>
      <?php endforeach; ?>
    </div>
    <div class="heat-weekdays" aria-hidden="true">
      <?php // 只显示周一、周三、周五，与 GitHub 热力图的星期标记习惯一致，避免侧边栏过于拥挤。 ?>
      <?php foreach ($weekdayNames as $wi => $wn): ?>
        <span class="heat-weekday"><?php echo in_array($wi, [0, 2, 4], true) ? e($wn) : ''; ?></span>
      <?php endforeach; ?>
    </div>
    <div class="heat-grid" role="img" aria-label="<?php echo e('近 26 周文章发布热力图，共 ' . $totalPosts . ' 篇文章'); ?>">
      <?php foreach ($cells as $cell): ?>
        <?php
        // 每个方格的类名：等级 + 今天描边 + 未来占位。
        $class = 'heat-cell is-l' . $cell['level'];
        if ($cell['today']) {
            $class .= ' is-today';
        }
        if ($cell['future']) {
            $class .= ' is-future';
        }
        // 悬停/读屏提示文字：写明具体日期与当天文章数。
        $label = $cell['day']->format('Y年n月j日') . '，' . ($cell['count'] > 0 ? '共 ' . $cell['count'] . ' 篇文章' : '暂无文章');
        ?>
        <?php if (!$cell['future'] && $cell['count'] > 0): ?>
          <?php // 有文章的日期：方格作为链接进入该日归档，链接本身无可见文字，因此用 aria-label 提供完整说明。 ?>
          <a class="<?php echo e($class . ' is-link'); ?>" href="<?php echo e(url('archive/' . $cell['str'])); ?>" title="<?php echo e($label); ?>" aria-label="<?php echo e($label); ?>"></a>
        <?php elseif ($cell['future']): ?>
          <?php // 未来日期：空白透明占位，不参与读屏与悬停提示。 ?>
          <span class="<?php echo e($class); ?>" aria-hidden="true"></span>
        <?php else: ?>
          <?php // 今天及以前但没有文章的日期：只读方格，悬停显示日期与“暂无文章”。 ?>
          <span class="<?php echo e($class); ?>" title="<?php echo e($label); ?>"></span>
        <?php endif; ?>
      <?php endforeach; ?>
    </div>
  </div>
  <?php // 热力图底部：左侧说明统计总数，右侧为“少 → 多”五级色阶图例。 ?>
  <div class="heat-foot">
    <span class="heat-total">共 <?php echo $totalPosts; ?> 篇</span>
    <span class="heat-legend" aria-label="颜色越深表示当天发布文章越多">
      <span class="heat-legend-text">少</span>
      <span class="heat-swatch is-l0" aria-hidden="true"></span>
      <span class="heat-swatch is-l1" aria-hidden="true"></span>
      <span class="heat-swatch is-l2" aria-hidden="true"></span>
      <span class="heat-swatch is-l3" aria-hidden="true"></span>
      <span class="heat-swatch is-l4" aria-hidden="true"></span>
      <span class="heat-legend-text">多</span>
    </span>
  </div>
</section>
    <?php
    return;
}

// 当前显示的年份与月份：默认本月，支持 ?cal=YYYY-MM 切换。
$year = (int) date('Y');
$month = (int) date('n');
$calRaw = get_str('cal');
if (preg_match('/^(\d{4})-(\d{1,2})$/', $calRaw, $cm) === 1) {
    $cy = (int) $cm[1];
    $cmo = (int) $cm[2];
    if ($cy >= 2000 && $cy <= 2100 && $cmo >= 1 && $cmo <= 12) {
        $year = $cy;
        $month = $cmo;
    }
}

$counts = Blog::calendarCounts($year, $month);
$firstTs = mktime(0, 0, 0, $month, 1, $year);
$daysInMonth = (int) date('t', $firstTs);
$firstWeekday = (int) date('w', $firstTs);
$prevCal = date('Y-m', (int) mktime(0, 0, 0, $month - 1, 1, $year));
$nextCal = date('Y-m', (int) mktime(0, 0, 0, $month + 1, 1, $year));
$today = date('Y-n-j');
$weekNames = ['日', '一', '二', '三', '四', '五', '六'];
?>
<section class="widget glass-card" aria-labelledby="widget-calendar-title">
  <div class="widget-head">
    <h2 class="widget-title" id="widget-calendar-title">日历</h2>
    <div class="calendar-nav" aria-label="切换日历月份">
      <a class="calendar-nav-btn" href="<?php echo e(url('', ['cal' => $prevCal])); ?>" aria-label="上一个月">‹</a>
      <span class="calendar-current"><?php echo $year; ?>年<?php echo $month; ?>月</span>
      <a class="calendar-nav-btn" href="<?php echo e(url('', ['cal' => $nextCal])); ?>" aria-label="下一个月">›</a>
    </div>
  </div>
  <table class="calendar-table">
    <thead>
      <tr>
        <?php foreach ($weekNames as $wn): ?>
          <th scope="col"><?php echo e($wn); ?></th>
        <?php endforeach; ?>
      </tr>
    </thead>
    <tbody>
      <tr>
        <?php
        // 月初前的空白单元格，用于对齐星期列。
        for ($i = 0; $i < $firstWeekday; $i++) {
            echo '<td class="cal-empty"></td>';
        }
        $cellIndex = $firstWeekday;
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $class = 'cal-day';
            if ($today === $year . '-' . $month . '-' . $day) {
                $class .= ' is-today';
            }
            if (isset($counts[$day])) {
                $class .= ' has-post';
            }
            echo '<td class="' . $class . '">';
            if (isset($counts[$day])) {
                $link = url('archive/' . sprintf('%04d-%02d-%02d', $year, $month, $day));
                echo '<a class="cal-link" href="' . e($link) . '" title="' . e($year . '年' . $month . '月' . $day . '日，共 ' . $counts[$day] . ' 篇文章') . '">' . $day . '</a>';
            } else {
                echo '<span class="cal-plain">' . $day . '</span>';
            }
            echo '</td>';
            $cellIndex++;
            // 每满 7 天换行，保持表格为 7 列。
            if ($cellIndex % 7 === 0 && $day < $daysInMonth) {
                echo '</tr><tr>';
            }
        }
        // 月末后补齐空白单元格，使表格边界完整。
        while ($cellIndex % 7 !== 0) {
            echo '<td class="cal-empty"></td>';
            $cellIndex++;
        }
        ?>
      </tr>
    </tbody>
  </table>
</section>