<?php
/**
 * 学校カレンダー・特殊日程管理
 *
 * @var array $calendar_results
 * @var array $cal_filters
 * @var array $department_options
 */

$cal_month   = $cal_filters['month'];
$cal_dept_id = (int)$cal_filters['department_id'];
$cal_type    = $cal_filters['type'];

$prev_cal_month = date('Y-m', strtotime('-1 month', strtotime("{$cal_month}-01")));
$next_cal_month = date('Y-m', strtotime('+1 month', strtotime("{$cal_month}-01")));
$week_name      = ['日', '月', '火', '水', '木', '金', '土'];

// 選択中学科名の特定（表示バッチ）
$selected_dept_label = '全学科共通';
foreach ($department_options as $dp) {
    if ((int)$dp['department_id'] === $cal_dept_id) {
        $selected_dept_label = $dp['department_name'];
        break;
    }
}

$flash_msg = $_SESSION['calendar_flash'] ?? null;
unset($_SESSION['calendar_flash']);
?>

<?php if ($flash_msg !== null): ?>
    <div style="background: #ecfdf5; border: 1px solid #6ee7b7; color: #065f46; padding: 10px 14px; border-radius: 6px; margin-bottom: 12px; font-weight: bold;">
        <?= htmlspecialchars($flash_msg, ENT_QUOTES, 'UTF-8') ?>
    </div>
<?php endif; ?>

<!-- 上部アクションボタン -->
<div class="table-actions-top">
   <button type="button" class="add-btn" data-popup-target="calendar-single-popup" onclick="openCalendarSingleModal()">単日の日程設定・変更</button>
   <button type="button" class="add-btn" data-popup-target="calendar-range-popup">期間一括変更（休暇・時限変更）</button>
   <button type="button" class="bulkAdd-btn" data-popup-target="calendar-bulk-popup" onclick="openCalendarSingleModal()">年度ベース一括生成</button>
</div>

<!-- 検索フィルター -->
<div class="table-actions-top">
    <form action="manage_admin.php" method="GET" class="period-header select" id="calendar-search-form">
        <input type="hidden" name="tab" value="calendar">

        <table class="management-table" search-table>
            <tr>
                <td>
                    <div class="form-group">
                        <label for="cal_month">対象年月</label>
                        <div style="display: flex; align-items: center; gap: 4px;">
                            <a href="manage_admin.php?tab=calendar&cal_month=<?= $prev_cal_month ?>&cal_dept=<?= $cal_dept_id ?>&cal_type=<?= urlencode($cal_type) ?>" class="clear-btn" style="text-decoration: none; padding: 5px 8pc;">◀</a>
                            <input type="month" id="cal_month" name="cal_month" value="<?= htmlspecialchars($cal_month, ENT_QUOTES, 'UTF-8') ?>" onchange="this.form.submit()">
                            <a href="manage_admin.php?tab=calendar&cal_month=<?= $next_cal_month ?>&cal_dept=<?= $cal_dept_id ?>&cal_type=<?= urlencode($cal_type) ?>" class="clear-btn" style="text-decoration: none; padding: 5px 8pc;">▶</a>
                        </div>
                    </div>
                </td>
                <td>
                    <div class="form-group">
                        <label for="cal_dept_id">対象学科</label>
                        <select name="cal_dept_id" id="ca_dept_id" onchange="this.form.submit()">
                            <option value="0" <?= $cal_dept_id === 0 ? 'selected' : '' ?>>全学科共通（ベース）</option>
                            <?php foreach ($department_options as $dp): ?>
                                <?php $dp_id = (int)$dp['department_id']; ?>
                                <option value="<?= $dp_id ?>" <?= $cal_dept_id === $dp_id ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($dp['department_name'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </td>
                <td>
                    <div class="form-group">
                        <label for="cal_type">日程区分</label>
                        <select id="cal_type" name="cal_type" onchange="this.form.submit()">
                            <option value="custom_holiday" <?= $cal_type === 'custom_holiday' ? 'selected' : '' ?>>訓練校独自の休校のみ</option>
                            <option value="special" <?= $cal_type === 'special' ? 'selected' : '' ?>>独自設定すべて（時限変更含む）</option>
                            <option value="holiday" <?= $cal_type === 'holiday' ? 'selected' : '' ?>>すべての休校日（土日祝含む）</option>
                            <option value="all" <?= $cal_type === 'all' ? 'selected' : '' ?>>すべての学校カレンダー</option>
                            <option value="class" <?= $cal_type === 'class' ? 'selected' : '' ?>>授業日のみ</option>
                        </select>
                    </div>
                </td>
                <td>
                    <div class="table-actions">
                        <button type="submit" class="search-btn">表示</button>
                        <a href="manage_admin.php?tab=calendar" class="clear-btn" style="text-decoration: none; display: inline-flex; align-items: center;">今月へ戻る</a>
                    </div>
                </td>
            </tr>
        </table>
    </form>
</div>

<?php
    $cal_count = count($calendar_results);
$total_hours   = 0;
$school_days   = 0;
foreach ($calendar_results as $r) {
    if ((int)$r['is_holiday'] === 0 && (int)$r['start_period'] > 0) {
        $school_days++;
        $total_hours += ((int)$r['end_period'] - (int)$r['start_period'] + 1);
    }
}
?>
<div class="result-count">
    対象: <strong><?= htmlspecialchars($selected_dept_label, ENT_QUOTES, 'UTF-8') ?></strong> / 表示件数: <?= $cal_count ?>日
    <?php if ($cal_type === 'all' || $cal_type === 'class'): ?>
        (授業日 <?= $school_days ?>日・合計 <strong><?= $total_hours ?></strong>時間)
    <?php endif; ?>
</div>