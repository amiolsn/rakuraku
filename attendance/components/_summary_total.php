<?php
/**
 * 訓練全期間集計（クラス通算一覧）
 *
 * @var array $total_summary
 * @var int   $selected_grade
 */

$students                 = $total_summary['students'] ?? [];
$view_grade               = $total_summary['view_grade'] ?? $selected_grade;
$enrollment_fy            = $total_summary['enrollment_fy'] ?? (int)date('Y');
$absence_limit            = $total_summary['absence_limit'] ?? 280;
$total_elapsed_periods    = $total_summary['total_elapsed_periods'] ?? 0;
$total_scheduled_periods  = $total_summary['total_scheduled_periods'] ?? 1400;
$class_avg_total          = $total_summary['class_avg_total'] ?? 0.0;
$danger_count             = $total_summary['danger_count'] ?? 0;
$has_prev_year            = ($view_grade >= 2);

// 4月～3月の月ラベル一覧
$month_labels = ['4月', '5月', '6月', '7月', '8月', '9月', '10月', '11月', '12月', '1月', '2月', '3月'];
$total_cols   = 2 + ($has_prev_year ? 3 : 0) + (12 * 3) + 4;
?>

<div class="total-summary-wrapper">
    <!-- 2年生以上の場合は表示年次（1年次/2年次）の切り替えバーを表示 -->
    <?php if ($selected_grade >= 2): ?>
        <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 12px;">
            <span style="font-size: 0.9rem; font-weight: bold; color: #334155;">表示年次</span>
            <?php for ($g = 1; $g <= $selected_grade; $g++): ?>
                <?php
                    $fy_label = $enrollment_fy + ($g - 1);
                $is_active    = ($view_grade === $g);
                ?>
                <a href="summary.php?tab=total&grade=<?= $selected_grade ?>&view_grade=<?= $g ?>" class="btn-nav" style="<?= $is_active ? 'background-color: #334155; color: #fff; border-color: #334155; font-weight: bold; pointer-events: none' : '' ?>">
                    <?= $g ?>年次 (<?= $fy_label ?>年度)
                </a>
            <?php endfor; ?>
        </div>
    <?php endif; ?>

    <!-- クラス全体サマリーバー -->
    <div class="summary-info-bar">
        <span>消化済み総訓練時間: <strong><?= number_format($total_elapsed_periods) ?></strong> / <?= number_format($total_scheduled_periods) ?>時間</span>
        <span>修了要件(欠席上限): <strong><?= number_format($absence_limit) ?></strong>時間(出席率80％以上)</span>
        <span>クラス平均通算出席率: <strong><?= number_format($class_avg_total, 1) ?></strong>%</span>
        <span>要注意生徒数: <strong class="<?= $danger_count > 0 ? 'text-absent' : '' ?>"><?= $danger_count ?></strong>名</span>
    </div>
    
    <!-- クラス全員の通算一覧テーブル -->
    <div class="table-box total-matrix-scroll">
        <table class="summary-table total-matrix-table">
            <thead>
                <!-- １段目ヘッダー 番号・氏名・前年通算・４月～３月・全期間通算 -->
                <tr>
                    <th rowspan="2" class="sticky-col-num">番号</th>
                    <th rowspan="2" class="sticky-col-name border-day-end">氏名</th>
                    <?php if ($has_prev_year): ?>
                        <th colspan="3" class="border-day-end prev-year-th">1年次通算</th>
                    <?php endif; ?>
                    <?php foreach ($month_labels as $m_label): ?>
                        <th colspan="3" class="border-day-end"><?= $m_label ?></th>
                    <?php endforeach; ?>
                    <th colspan="3" class="border-day-end total-summary-th">
                        <?= ($view_grade < $selected_grade) ? "$view_grade 年次通算" : "全期間通算" ?>
                    </th>
                    <th rowspan="2" class="vertical-th">個人帳票</th>
                </tr>
                <!-- ２段目ヘッダー 各区分の縦書き項目 -->
                <tr>
                    <?php if ($has_prev_year): ?>
                        <th class="vertical-th prev-year-th">出席時間</th>
                        <th class="vertical-th prev-year-th">欠席時間</th>
                        <th class="vertical-th prev-year-th border-day-end">出席率</th>
                    <?php endif; ?>

                    <?php foreach ($month_labels as $m_label): ?>
                        <th class="vertical-th">出席時間</th>
                        <th class="vertical-th">欠席時間</th>
                        <th class="vertical-th border-day-end">出席率</th>
                    <?php endforeach; ?>
                    
                    <th class="vertical-th total-summary-th">欠席時間累計</th>
                    <th class="vertical-th total-summary-th">累計出席率</th>
                    <th class="vertical-th total-summary-th border-day-end">残猶予時間</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($students)): ?>
                    <tr>
                        <td colspan="<?= $total_cols ?>" class="text-center py-4">対象の生徒データが存在しません。</td>
                    </tr>
                <?php else: ?>
                    <?php $no = 1; ?>
                    <?php foreach ($students as $st): ?>
                        <?php
                        // 累計出席率の3段階判定
                        $total_rate_cls = '';
                        if ($total_elapsed_periods > 0) {
                            if ($st['total_rate'] <= 80.0) {
                                $total_rate_cls = 'level-danger';
                            } elseif ($st['total_rate'] <= 85.0) {
                                $total_rate_cls = 'level-warning';
                            } elseif ($st['total_rate'] < 90.0) {
                                $total_rate_cls = 'level-caution';
                            }
                        }

                        // 残猶予時間の3段階判定
                        $remain_cls = '';
                        if ($st['tremaining_absent_h'] <= 20) {
                            $remain_cls = 'level-danger';
                        } elseif ($st['remaining_absent_h'] <= 70) {
                            $remain_cls = 'level-warning';
                        } elseif ($st['remaining_absent_h'] <= 140) {
                            $remain_cls = 'level-caution';
                        }
                        ?>
                        <tr>
                            <!-- 左側固定列：番号・氏名 -->
                            <td class="text-center sticky-col-num"><?= $no++ ?></td>
                            <td class="name-cell sticky-col-name border-day-end"><?= htmlspecialchars($st['student_name'], ENT_QUOTES, 'UTF-8') ?></td>

                            <!-- 前年度通算（ある場合） -->
                            <?php if ($has_prev_year): ?>
                                <?php
                                $prev_rate_cls = '';
                                if ($st['prev_scheduled_h'] > 0) {
                                    if ($st['prev_rate'] <= 80.0) {
                                        $prev_rate_cls = 'level-danger';
                                    } elseif ($st['prev_rate'] <= 85.0) {
                                        $prev_rate_cls = 'level-warning';
                                    } elseif ($st['prev_rate'] < 90.0) {
                                        $prev_rate_cls = 'level-caution';
                                    }
                                }
                        ?>
                                <td class="text-center prev-year-cell"><?= number_format($st['prev_present_h']) ?></td>
                                <td class="text-center prev-year-cell <?= $st['prev_absent_h'] > 0 ? 'text-absent' : '' ?>"><?= number_format($st['prev_absent_h']) ?></td>
                                <td class="text-center prev-year-cell border-day-end <?= $prev_rate_cls ?>"><?= number_format($st['prev_rate'], 1) ?>%</td>
                            <?php endif; ?>

                            <!-- 当該年度４月～３月の各月データ -->
                            <?php foreach ($st['monthly_breakdown'] as $mb): ?>
                                <?php if ($mb['elapsed_h'] === 0): ?>
                                    <!-- 未実施の未来月はハイフン表示 -->
                                    <td class="text-center text-muted">-</td>
                                    <td class="text-center text-muted">-</td>
                                    <td class="text-center text-muted border-day-end">-</td>
                                <?php else: ?>
                                    <?php
                                $m_rate_cls = '';
                                    if ($st['rate'] <= 80.0) {
                                        $m_rate_cls = 'level-danger';
                                    } elseif ($st['rate'] <= 85.0) {
                                        $m_rate_cls = 'level-warning';
                                    } elseif ($st['rate'] < 90.0) {
                                        $m_rate_cls = 'level-caution';
                                    }
                                    ?>
                                    <?php $is_m_low = ($mb['rate'] < 80.0); ?>
                                        <td class="text-center"><?= $mb['present_h'] ?></td>
                                        <td class="text-center <?= $mb['absent_h'] > 0 ? 'text-absent' : '' ?>"><?= $mb['absent_h'] ?></td>
                                        <td class="text-center border-day-end <?= $m_rate_cls ?>"><?= number_format($mb['rate'], 1) ?>%</td>
                                <?php endif; ?>
                            <?php endforeach; ?>

                            <!-- 全期間通算 -->
                            <td class="text-center <?= $st['total_absent_h'] > 0 ? 'text-absent' : '' ?>"><strong><?= number_format($st['total_absent_h']) ?></strong></td>
                            <td class="text-center rate-cell <?= $total_rate_cls ?>">
                                <strong><?= number_format($st['total_rate'], 1) ?>%</strong>
                            </td>
                            <td class="text-center border-day-end remain-cell <?= $remain_cls ? 'alert-remain' : '' ?>">
                                <strong><?= number_format($st['remaining_absent_h']) ?></strong>
                            </td>

                            <!-- 個人帳票リンク -->
                            <td class="text-center">
                                <a href="student_summary.php?student_id=<?= $st['student_id'] ?>&view_grade=<?= $view_grade ?>" class="btn-nav" style="padding: 3px 8px; font-size: 0.8rem; white-space: nowrap;">詳細</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>