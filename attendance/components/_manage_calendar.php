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
    <button type="button" class="add-btn" data-popup-target="calendar-single-popup" onclick="openCalendar"></button>
 </div>
 <!-- ここから続き -->