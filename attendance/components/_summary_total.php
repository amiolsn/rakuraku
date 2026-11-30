<?php
/**
 * 訓練全期間集計（クラス通算一覧）
 *
 * @var array $total_summary
 * @var int   $selected_grade
 */

$students                 = $total_summary['students'] ?? [];
$absence_limit            = $total_summary['absence_limit'] ?? 280;
$total_elapsed_periods    = $total_summary['total_elapsed_periods'] ?? 0;
$total_scheduled_periods  = $total_summary['total_scheduled_periods'] ?? 1400;
$class_avg_total          = $total_summary['class_avg_total'] ?? 0.0;
$danger_count             = $total_summary['danger_count'] ?? 0;
$has_prev_year            = ($selected_grade >= 2);
?>

<div class="total-summary-wrapper">
    <!-- クラス全体サマリーバー -->
    <div class="summary-info-bar">
        <span>消化済み総訓練時間: <strong><?= number_format($total_elapsed_periods) ?></strong> / <?= number_format($total_scheduled_periods) ?>時間</span>
        <span>修了要件(欠席上限): <strong><?= number_format($absence_limit) ?></strong>時間(出席率80％以上)</span>
        <span>クラス平均通算出席率: <strong><?= number_format($class_avg_total, 1) ?></strong>%</span>
        <span>要注意生徒数: <strong class="<?= $danger_count > 0 ? 'text-absent' : '' ?>"><?= $danger_count ?></strong>名</span>
    </div>
    
    <!-- クラス全員の通算一覧テーブル -->
    <div class="table-box">
        <table class="summary-table monthly-table">
            <thead>
                <tr>
                    <th rowspan="2" class="col-num">出席番号</th>
                    <th rowspan="2" class="col-name border-col-end">氏名</th>
                    <?php if ($has_prev_year): ?>
                        <th colspan="3" class="border-day-end">1年次実績(前年度)</th>
                    <?php endif; ?>
                    <th colspan="3" class="border-day-end"><?= $selected_grade ?>年次実績(今年度)</th>
                    <th colspan="4" class="border-day-end">全期間通算</th>
                    <th rowspan="2">個人帳票</th>
                </tr>
                <tr>
                    <?php if ($has_prev_year): ?>
                        <th>出席(h)</th>
                        <th>欠席(h)</th>
                        <th class="border-day-end">出席率</th>
                    <?php endif; ?>
                    <th>出席(h)</th>
                    <th>欠席(h)</th>
                    <th class="border-day-end">出席率</th>
                    <th>出席(h)</th>
                    <th>欠席(h)</th>
                    <th>通算出席率</th>
                    <th class="border-day-end">残猶予時間</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($students)): ?>
                    <tr>
                        <td colspan="<?= $has_prev_year ? 13 : 10 ?>" class="text-center py-4">対象の生徒データが存在しません。</td>
                    </tr>
                <?php else: ?>
                    <?php $no = 1; ?>
                    <?php foreach ($students as $st): ?>
                        <?php
                            $is_low_rate  = ($st['total_rate'] < 80.0);
                        $is_danger_remain = ($st['remaining_absent_h'] <= 20);
                        ?>
                        <tr>
                            <td class="text-center col-num"><?= $no++ ?></td>
                            <td class="name-cell border-day-end"><?= htmlspecialchars($st['student_name'], ENT_QUOTES, 'UTF-8') ?></td>

                            <?php if ($has_prev_year): ?>
                                <td class="text-center"><?= number_format($st['prev_present_h']) ?></td>
                                <td class="text-center <?= $st['prev_absent_h'] > 0 ? 'text-absent' : '' ?>"><?= number_format($st['prev_absent_h']) ?></td>
                                <td class="text-center border-day-end"><?= number_format($st['prev_rate'], 1) ?>%</td>
                            <?php endif; ?>

                            <td class="text-center"><?= number_format($st['curr_present_h']) ?></td>
                            <td class="text-center <?= $st['curr_absent_h'] > 0 ? 'text-absent' : '' ?>"><?= number_format($st['curr_absent_h']) ?></td>
                            <td class="text-center border-day-end"><?= number_format($st['curr_rate'], 1) ?>%</td>

                            <td class="text-center"><strong><?= number_format($st['total_present_h']) ?></strong></td>
                            <td class="text-center <?= $st['total_absent_h'] > 0 ? 'text-absent' : '' ?>"><strong><?= number_format($st['total_absent_h']) ?></strong></td>
                            <td class="text-center rate-cell <?= $is_low_rate ? 'alert-rate' : '' ?>">
                                <strong><?= number_format($st['total_rate'], 1) ?>%</strong>
                            </td>
                            <td class="text-center border-day-end remain-cell <?= $is_danger_remain ? 'alert-remain' : '' ?>">
                                <strong><?= number_format($st['remaining_absent_h']) ?></strong>
                            </td>
                            <td class="text-center">
                                <a href="student_summary.php?student_id=<?= $st['student_id'] ?>" class="btn-nav">詳細表示</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>