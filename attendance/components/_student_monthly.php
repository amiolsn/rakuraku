<?php

/**
 *  個人別 月間集計コンポーネント（週別・時限別出欠表 ＋ 下部月間集計サマリー）
 *
 * @var array  $student_monthly getStudentMonthlySummary()の戻り値
 * @var string $target_month    対象年月
 * @var bool   $is_student_user
 * @var int    $student_id
 */

$st            = $student_monthly['student'];
$grade         = $student_monthly['grade'];
$summary       = $student_monthly['summary'];
$absence_limit = $student_monthly['absence_limit'];
$weeks         = $student_monthly['weeks'];
$max_period    = $student_monthly['max_period'];

$prev_month    = date('Y-m', strtotime('-1 month', strtotime("{$target_month}-01")));
$next_month    = date('Y-m', strtotime('+1 month', strtotime("{$target_month}-01")));
$current_month = date('Y-m');
$base_qs       = $is_student_user ? '' : "student_id={$student_id}&";
$month_label   = date('Y年n月', strtotime("{$target_month}-01"));
?>

<style>
.student-week-table {
    margin-bottom: 12px;
}
.student-week-table th {
    padding: 6px 2px !important;
    font-size: 0.8rem !important;
}
.student-week-table td {
    padding: 6px 2px !important;
    height: 28px;
    font-size: 0.82rem !important;
}
/* 対象月外（前月・翌月）のグレーアウト表示 */
.other-month-header {
    background-color: #d9dee4 !important;
    color: #868e96 !important;
}
.other-month-sub {
    background-color: #e9ecef !important;
    color: #adb5bd !important;
}
.other-month-cell {
    background-color: #e9ecef !important;
    color: #adb5bd !important;
    font-weight: normal !important;
}
</style>

<div class="student-detail-card" style="max-width: 960px; margin:0 auto; background: #fff; border: 1px solid #cbd5e1; border-radius: 8px; padding: 24px;">
    <!-- 生徒情報ヘッダー -->
    <div style="display: flex; justify-content: space-between; align-items: baseline; border-bottom: 2px solid #334155; padding-bottom: 8px; margin-bottom: 16px;">
        <h3 style="margin: 0; font-size: 1.2rem;">
            <?= htmlspecialchars($st['student_name'], ENT_QUOTES, 'UTF-8') ?>
            <span style="font-size: 0.95rem; font-weight: normal; color: #475569; margin-left: 8px;">
                (<?= htmlspecialchars($st['department_name'] ?? '', ENT_QUOTES, 'UTF-8') ?> <?= $grade ?>年生)
            </span>
        </h3>
        <span style="font-size: 0.85rem; color: #64748b;">
            修了要件：欠席上限 <?= number_format($absence_limit) ?>時間(出席率80％以上)
        </span>
    </div>

    <!-- 月移動ナビゲーション ＆ 凡例 -->
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 16px;">
        <form action="student_summary.php" method="GET" class="summary-filter no-print" style="margin: 0;">
            <?php if (!$is_student_user): ?>
                <input type="hidden" name="student_id" value="<?= $student_id ?>">
            <?php endif; ?>
            <input type="hidden" name="tab" value="monthly">

            <div class="month-navigation">
                <a href="student_summary.php?<?= $base_qs ?>tab=monthly&month=<?= $prev_month ?>" class="btn-nav" title="前月へ" onclick="saveStudentMonthlyScroll()">◀ 前月</a>
                <input type="month" name="month" value="<?= htmlspecialchars($target_month, ENT_QUOTES, 'UTF-8') ?>" onchange="saveStudentMonthlyScroll(); this.form.submit()">
                <a href="student_summary.php?<?= $base_qs ?>tab=monthly&month=<?= $next_month ?>" class="btn-nav" title="翌月へ" onclick="saveStudentMonthlyScroll()">翌月 ▶</a>
                <a href="student_summary.php?<?= $base_qs ?>tab=monthly&month=<?= $current_month ?>" class="btn-nav btn-today" onclick="saveStudentMonthlyScroll()">今月</a>
            </div>
        </form>

        <div style="font-size: 0.82rem; color: #475569;">
            凡例：〇 出席 / <strong class="text-absent">欠</strong> 欠席 / <strong class="text-late">遅</strong> 遅刻 / <span style="color: #389e0d; font-weight: bold;">公</span> 公欠 / <span style="background:#e9ecef; color:#868e96; padding:1px 6px; border-radius:3px;">グレー</span> 対象月外（集計外）
        </div>
    </div>

    <!-- 上部：1か月分の週別・時限別出欠記録 -->
    <div style="margin-bottom: 20px">
        <?php foreach ($weeks as $week_days): ?>
            <div class="weekly-table-wrapper">
                <table class="summary-table student-week-table">
                    <thead>
                        <!-- 1段目：日付（曜日） -->
                        <tr>
                            <?php foreach ($week_days as $idx => $day): ?>
                                <?php
                                    $is_late_col = ($idx === count($week_days) - 1);
                                $border_cls      = $is_late_col ? '' : 'border-day-end';
                                $th_cls          = $day['is_other_month'] ? 'other-month-header' : 'day-group-header';
                                ?>
                                <th colspan="<?= $max_period ?>" class="<?= $th_cls ?> <?= $border_cls ?>">
                                    <?= $day['month'] ?>月<?= $day['day'] ?>日 (<?= $day['week_day'] ?>)
                                    <?php if ($day['is_other_month']): ?>
                                        <span style="font-size: 0.7rem; font-weight: normal;">(対象外)</span>
                                    <?php endif; ?>
                                </th>
                            <?php endforeach; ?>
                        </tr>

                        <!-- 2段目：時限または休校理由 -->
                        <tr>
                            <?php foreach ($week_days as $idx => $day): ?>
                                <?php
                                    $is_last_col = ($idx === count($week_days) - 1);
                                $border_cls      = $is_last_col ? '' : 'border-day-end';
                                ?>
                                <?php if ($day['is_other_month']): ?>
                                    <?php for ($p = 1; $p <= $max_period; $p++): ?>
                                        <th class="other-month-sub <?= ($p === $max_period) ? $border_cls : '' ?>"><?= $p ?></th>
                                    <?php endfor; ?>
                                <?php elseif ($day['is_holiday'] || $day['start_period'] <= 0): ?>
                                    <th colspan="<?= $max_period ?>" class="holiday-th <?= $border_cls ?>">
                                        <?= $day['description'] !== '' ? htmlspecialchars($day['description'], ENT_QUOTES, 'UTF-8') : '休校'?>
                                    </th>
                                <?php else: ?>
                                    <?php for ($p = 1; $p <= $max_period; $p++):?>
                                        <th class="<?= ($p === $max_period) ? $border_cls : '' ?>"><?= $p ?></th>
                                    <?php endfor; ?>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </tr>
                    </thead>

                    <tbody>
                        <!-- 3段目：出欠ステータス -->
                        <tr>
                            <?php foreach ($week_days as $idx => $day): ?>
                                <?php
                                    $is_last_col = ($idx === count($week_days) - 1);
                                $border_cls      = $is_last_col ? '' : 'border-day-end';
                                ?>
                                <?php if ($day['is_other_month']): ?>
                                    <?php for ($p = 1; $p <= $max_period; $p++): ?>
                                        <td class="other-month-cell <?= ($p === $max_period) ? $border_cls : '' ?>">-</td>
                                    <?php endfor; ?>
                                <?php elseif ($day['is_holiday'] || $day['start_period'] <= 0): ?>
                                    <td colspan="<?= $max_period ?>" class="holiday-cell <?= $border_cls ?>">-</td>
                                <?php else: ?>
                                    <?php for ($p = 1; $p <= $max_period; $p++): ?>
                                        <?php
                                            $cell_border = ($p === $max_period) ? $border_cls : '';
                                        if ($p < $day['start_period'] || $p > $day['end_period']) {
                                            echo "<td class=\"holiday-cell {$cell_border}\">-</td>";
                                            continue;
                                        }

                                        $st_val = $day['periods'][$p] ?? null;
                                        $cls    = 'cell-period';
                                        $label  = '';
                                        if ($st_val === 1) {
                                            $label = '〇';
                                        } elseif ($st_val === 2) {
                                            $cls .= ' status-absent';
                                            $label = '欠';
                                        } elseif ($st_val === 3) {
                                            $cls .= ' status-late';
                                            $label = '遅';
                                        } elseif ($st_val === 4) {
                                            $cls .= ' status-leave';
                                            $label = '公';
                                        }
                                        ?>
                                        <td class="<?= $cls ?> <?= $cell_border ?>"><?= $label ?></td>
                                    <?php endfor; ?>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </tr>
                    </tbody>
                </table>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- 下部：月間集計 ＆ 年度累計サマリー -->
    <?php if ($summary === null): ?>
        <p style="padding: 16px; background: #f8fafc; border-radius: 6px; color: #64748b;">
            <?= htmlspecialchars($month_label, ENT_QUOTES, 'UTF-8') ?>の集計対象データはありません（入校前の年月です）。
        </p>
    <?php else: ?>
        <?php
        $month_rate_cls = '';
        if (($student_monthly['month_total_periods'] ?? 0) > 0) {
            if ($summary['month_rate'] <= 80.0) {
                $month_rate_cls = 'level-danger';
            } elseif ($summary['month_rate'] <= 85.0) {
                $month_rate_cls = 'level-warning';
            } elseif ($summary['month_rate'] < 90.0) {
                $month_rate_cls = 'level-caution';
            }
        }

        $cumul_rate_cls = '';
        if (($student_monthly['cumulative_total_periods'] ?? 0) > 0) {
            if ($summary['cumulative_rate'] <= 80.0) {
                $cumul_rate_cls = 'level-danger';
            } elseif ($summary['cumulative_rate'] <= 85.0) {
                $cumul_rate_cls = 'level-warning';
            } elseif ($summary['cumulative_rate'] < 90.0) {
                $cumul_rate_cls = 'level-caution';
            }
        }

        $remain_cls = '';
        if ($summary['remaining_absent_h'] <= 20) {
            $remain_cls = 'level-danger';
        } elseif ($summary['remaining_absent_h'] <= 70) {
            $remain_cls = 'level-warning';
        } elseif ($summary['remaining_absent_h'] <= 140) {
            $remain_cls = 'level-caution';
        }
        ?>
        <div class="table-box">
            <table class="summary-table">
                <thead>
                    <tr>
                        <th colspan="2" class="border-day-end">日数</th>
                        <th colspan="2" class="border-day-end">回数</th>
                        <th colspan="3" class="border-day-end">今月時間数</th>
                        <th colspan="3">年度累計（入校～当月）</th>
                    </tr>
                    <tr>
                        <th>出席</th>
                        <th class="border-day-end">欠席</th>
                        <th>遅刻</th>
                        <th class="border-day-end">早退</th>
                        <th>出席(h)</th>
                        <th>欠席(h)</th>
                        <th class="border-day-end">出席率</th>
                        <th>欠席(h)</th>
                        <th>通算出席率</th>
                        <th>残猶予時間</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><strong><?= $summary['present_days'] ?></strong></td>
                        <td class="border-day-end <?= $summary['absent_days'] > 0 ? 'text-absent' : '' ?>">
                            <strong><?= $summary['absent_days'] ?></strong>
                        </td>
                        <td class="<?= $summary['late_count'] > 0 ? 'text-late' : '' ?>">
                            <strong><?= $summary['late_count'] ?></strong>
                        </td>
                        <td class="border-day-end <?= $summary['early_count'] > 0 ? 'text-early' : '' ?>">
                            <strong><?= $summary['early_count'] ?></strong>
                        </td>
                        <td>
                            <strong><?= $summary['month_present_h'] ?></strong>
                        </td>
                        <td class="<?= $summary['month_absent_h'] > 0 ? 'text-absent' : '' ?>">
                            <strong><?= $summary['month_absent_h'] ?></strong>
                        </td>
                        <td class="border-day-end <?= $month_rate_cls ?>">
                            <strong><?= number_format($summary['month_rate'], 1) ?>%</strong>
                        </td>
                        <td class="<?= $summary['cumulative_absent_h'] > 0 ? 'text-absent' : '' ?>">
                            <strong><?= $summary['cumulative_absent_h'] ?></strong>
                        </td>
                        <td class="<?= $cumul_rate_cls ?>">
                            <strong><?= number_format($summary['cumulative_rate'], 1) ?>%</strong>
                        </td>
                        <td class="<?= $remain_cls ?>">
                            <strong><?= $summary['remaining_absent_h'] ?></strong>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<script>
    function saveStudentMonthlyScroll() {
        sessionStorage.setItem('studentMonthlyScrollY', String(window.scrollY));
    }
    (function () {
        const saveY = sessionStorage.getItem('studentMonthlyScrollY');
        if (saveY !== null) {
            sessionStorage.removeItem('studentMonthlyScrollY');
            window.scrollTo(0, parseInt(saveY, 10));
        }
    })();
</script>