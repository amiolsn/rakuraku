<?php
/**
 * 学校カレンダー・特殊日程管理
 *
 * @var array $calendar_results
 * @var array $cal_filters
 * @var array $department_options
 */

$cal_period_mode = $cal_filters['period_mode'] ?? 'year';
$cal_fy          = (int)($cal_filters['fiscal_year'] ?? getSchoolYear(date('Y-m-d')));
$cal_month       = $cal_filters['month'];
$cal_dept_id     = (int)$cal_filters['department_id'];
$cal_type        = $cal_filters['type'];

$current_fy      = getSchoolYear(date('Y-m-d'));
$current_month   = date('Y-m');
$prev_cal_month  = date('Y-m', strtotime('-1 month', strtotime("{$cal_month}-01")));
$next_cal_month  = date('Y-m', strtotime('+1 month', strtotime("{$cal_month}-01")));
$week_names      = ['日', '月', '火', '水', '木', '金', '土'];

// 選択中学科名の特定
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

<style>
/* 集計画面と統一した月・年度ナビゲーションボタンスタイル */
.cal-month-nav {
    display: flex;
    align-items: center;
    flex-wrap: nowrap;
    gap: 8px;
}
.cal-month-nav input[type="month"],
.cal-month-nav select {
    width: auto !important;
    padding: 7px 10px;
    border: 1px solid #ced4da;
    border-radius: 5px;
    background-color: #ffffff;
    color: var(--color-primary, #334155);
    font-size: 14px;
    line-height: 1.4;
}
.cal-btn-nav {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 8px 12px;
    background-color: #ffffff;
    color: var(--color-primary, #334155);
    border: 1px solid #ced4da;
    border-radius: 5px;
    font-size: 13px;
    font-weight: 500;
    text-decoration: none;
    white-space: nowrap;
    cursor: pointer;
    transition: background-color 0.2s;
}
.cal-btn-nav:hover {
    background-color: #f1f3f5;
}
.cal-btn-today {
    background-color: var(--color-primary, #334155);
    color: #ffffff;
    border-color: var(--color-primary, #334155);
}
.cal-btn-today:hover {
    opacity: 0.85;
    background-color: var(--color-primary, #334155);
}

/* ポップアップ内の縦型フォームテーブル調整 */
.cal-popup-box {
    width: 92% !important;
    max-width: 640px !important;
    max-height: 90vh;
    overflow-y: auto;
    box-sizing: border-box;
    padding: 24px 28px !important;
}
.cal-form-table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 16px;
}
.cal-form-table th {
    width: 160px;
    background-color: #f8fafc;
    color: #334155;
    font-weight: 600;
    text-align: left;
    padding: 10px 14px;
    border: 1px solid #e2e8f0;
    white-space: nowrap;
}
.cal-form-table td {
    padding: 10px 14px;
    border: 1px solid #e2e8f0;
    text-align: left;
}
.cal-form-table input[type="date"],
.cal-form-table input[type="text"],
.cal-form-table select {
    padding: 6px 10px;
    border: 1px solid #cbd5e1;
    border-radius: 4px;
    font-size: 0.9rem;
}
.cal-form-table input[type="text"] {
    width: 100%;
    box-sizing: border-box;
}
.cal-form-actions {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
}
</style>

<?php if ($flash_msg !== null): ?>
    <div style="background: #ecfdf5; border: 1px solid #6ee7b7; color: #065f46; padding: 10px 14px; border-radius: 6px; margin-bottom: 12px; font-weight: bold;">
        <?= htmlspecialchars($flash_msg, ENT_QUOTES, 'UTF-8') ?>
    </div>
<?php endif; ?>

<!-- 上部アクションボタン -->
<div class="table-actions-top">
   <button type="button" class="add-btn" onclick="openCalendarSingleModal()">単日の日程設定・変更</button>
   <button type="button" class="add-btn" data-popup-target="calendar-range-popup">期間一括変更（休暇・時限変更）</button>
   <button type="button" class="bulkAdd-btn" data-popup-target="calendar-bulk-popup">年度ベース一括生成</button>
</div>

<!-- 検索フィルター -->
<div class="table-actions-top">
    <form action="manage_admin.php" method="GET" class="period-header select" id="calendar-search-form">
        <input type="hidden" name="tab" value="calendar">

        <table class="management-table search-table">
            <tr>
                <td>
                    <div class="form-group">
                        <label for="cal_period_mode">表示単位</label>
                        <select name="cal_period_mode" id="cal_period_mode" onchange="this.form.submit()">
                            <option value="year" <?= $cal_period_mode === 'year' ? 'selected' : '' ?>>年度全体(4月～3月)</option>
                            <option value="month" <?= $cal_period_mode === 'month' ? 'selected' : '' ?>>月別表示</option>
                        </select>
                    </div>
                </td>
                <td>
                    <?php if ($cal_period_mode === 'month'): ?>
                        <div class="form-group">
                            <label for="cal_month">対象年月</label>
                            <div class="cal-month-nav">
                                <button type="button" class="cal-btn-nav" onclick="moveCalMonth(-1)" title="前月へ">◀ 前月</button>
                                <input type="month" id="cal_month" name="cal_month" value="<?= htmlspecialchars($cal_month, ENT_QUOTES, 'UTF-8') ?>" onchange="this.form.submit()">
                                <button type="button" class="cal-btn-nav" onclick="moveCalMonth(1)" title="翌月へ">翌月 ▶</button>
                                <button type="button" class="cal-btn-nav cal-btn-today" onclick="goCurrentCalMonth()">今月</button>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="form-group">
                            <label for="cal_fy">対象年度</label>
                            <div class="cal-month-nav">
                                <select name="cal_fy" id="cal_fy" onchange="this.form.submit()">
                                    <?php for ($y = $current_fy - 1; $y <= $current_fy + 2; $y++): ?>
                                        <option value="<?= $y ?>" <?= $cal_fy === $y ? 'selected' : '' ?>>
                                            <?= $y ?>年度 ( <?= $y ?>/04 ～ <?= $y + 1 ?>/03 )
                                        </option>
                                    <?php endfor; ?>
                                </select>
                                <a href="manage_admin.php?tab=calendar&cal_period_mode=year&cal_fy=<?= $current_fy ?>&cal_dept_id=<?= $cal_dept_id ?>&cal_type=<?= urlencode($cal_type) ?>" class="cal-btn-nav cal-btn-today">今年度</a>
                            </div>
                        </div>
                    <?php endif; ?>
                </td>
                <td>
                    <div class="form-group">
                        <label for="cal_dept_id">対象学科</label>
                        <select name="cal_dept_id" id="cal_dept_id" onchange="this.form.submit()">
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
                        <label for="cal_type">表示内容</label>
                        <select id="cal_type" name="cal_type" onchange="this.form.submit()">
                            <option value="custom" <?= $cal_type === 'custom' ? 'selected' : '' ?>>訓練校独自の設定（休校・時限変更・補講）</option>
                            <option value="holiday" <?= $cal_type === 'holiday' ? 'selected' : '' ?>>すべての休校日（土日祝含む）</option>
                            <option value="all" <?= $cal_type === 'all' ? 'selected' : '' ?>>すべての学校カレンダー（全日）</option>
                        </select>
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
$period_label = ($cal_period_mode === 'month') ? $cal_month : "{$cal_fy}年度";
?>
<div class="result-count">
    期間：<strong><?= htmlspecialchars($period_label, ENT_QUOTES, 'UTF-8') ?></strong>
    対象: <strong><?= htmlspecialchars($selected_dept_label, ENT_QUOTES, 'UTF-8') ?></strong> / 表示件数: <?= $cal_count ?>日
    <?php if ($cal_type === 'all'): ?>
        (授業日 <?= $school_days ?>日・合計 <strong><?= number_format($total_hours) ?></strong>時間)
    <?php endif; ?>
</div>

<!-- カレンダー一覧テーブル -->
<div class="table_box">
    <?php if ($cal_count === 0): ?>
        <?php if ($cal_type === 'custom'): ?>
            <p>
                指定期間には訓練校独自の設定は登録されていません。<br>
                <span style="font-size: 0.9rem; color: #64748b;">
                    ※土日・祝日の登録状況を確認する場合は、上の「表示内容」を「すべての休校日（土日祝含む）」または「すべての学校カレンダー（全日）」に切り替えてください。
                </span>
            </p>
        <?php else: ?>
            <p>該当するカレンダーデータがありません。「年度ベース一括生成」からカレンダーを作成してください。</p>
        <?php endif; ?>
    <?php else: ?>
        <table class="management-table">
            <thead>
                <tr>
                    <th class="sticky">日付</th>
                    <th class="sticky">曜日</th>
                    <th class="sticky">適用区分</th>
                    <th class="sticky">授業 / 休校</th>
                    <th class="sticky">授業時限</th>
                    <th class="sticky">行事・備考</th>
                    <th class="sticky">操作</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($calendar_results as $row): ?>
                    <?php
                        $c_date = $row['calendar_date'];
                    $ts         = strtotime($c_date);
                    $w_idx      = (int)date('w', $ts);
                    $w_label    = $week_names[$w_idx];
                    $is_holiday = (int)$row['is_holiday'] === 1;
                    $start_p    = (int)$row['start_period'];
                    $end_p      = (int)$row['end_period'];
                    $row_dept   = (int)$row['department_id'];
                    $desc       = $row['description'] ?? '';

                    $row_style = $is_holiday ? 'background-color: #f8fafc; color: #64748b;' : '';
                    if ($w_idx === 0) {
                        $row_style = 'background-color: #fef2f2; color: #991b1b;';
                    } elseif ($w_idx === 6) {
                        $row_style = 'background-color: #eff6ff; color: #1e40af;';
                    }

                    $modal_payload = htmlspecialchars(json_encode([
                        'date'         => $c_date,
                        'dept_id'      => $cal_dept_id,
                        'is_holiday'   => $is_holiday ? 1 : 0,
                        'start_period' => $start_p > 0 ? $start_p : 1,
                        'end_period'   => $end_p > 0 ? $end_p : 7,
                        'description'  => $desc,
                    ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                    ?>
                    <tr style="<?= $row_style ?>">
                        <td><?= htmlspecialchars($c_date, ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= $w_label ?></td>
                        <td>
                            <?php if ($row_dept > 0): ?>
                                <span style="background: #dbeafe; color: #1e40af; padding: 2px 6px; border-radius: 4px; font-size: 0.8rem; font-weight: bold;">
                                    <?= htmlspecialchars($row['department_name'] ?? '学科専用', ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            <?php else: ?>
                                <span style="color: #64748b; font-size: 0.85rem;">全学科共通</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($is_holiday): ?>
                                <strong style="color: #dc2626;">休校</strong>
                            <?php else: ?>
                                <strong style="color: #059669;">授業日</strong>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($is_holiday || $start_p <= 0): ?>
                                -
                            <?php else: ?>
                                <?= $start_p ?>~<?= $end_p ?>限 (<?= ($end_p - $start_p + 1) ?>時間)
                            <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="table-actions">
                            <button type="button" class="edit-btn" onclick="openCalendarSingleModal(<?= $modal_payload ?>)">編集</button>
                            
                            <?php if ($cal_dept_id > 0 && $row_dept === $cal_dept_id): ?>
                                <form action="manage_admin.php" method="POST" style="display: inline;" onsubmit="return confirm('この日の学科個別設定を解除し、全学科共通設定に戻しますか？');">
                                    <input type="hidden" name="calendar_action" value="delete_dept_override">
                                    <input type="hidden" name="target_date" value="<?= htmlspecialchars($c_date, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="target_dept_id" value="<?= $cal_dept_id ?>">
                                    <input type="hidden" name="redirect_mode" value="<?= htmlspecialchars($cal_period_mode, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="redirect_fy" value="<?= $cal_fy ?>">
                                    <input type="hidden" name="redirect_month" value="<?= htmlspecialchars($cal_month, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="redirect_dept" value="<?= $cal_dept_id ?>">
                                    <button type="submit" class="delete-btn">共通に戻す</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<!-- =========================================================
     ポップアップ①：単日の日程設定・変更（休校・部分休校・振替）
     ========================================================= -->
<div class="popup-wrapper" id="calendar-single-popup">
    <div class="popup-inside cal-popup-box">
        <div class="popup-close">×</div>

        <div id="message">
            <h3 id="single_popup_title" style="margin-top:0; margin-bottom: 12px;">単日の日程設定・変更</h3>
            <form action="manage_admin.php" method="POST">
                <input type="hidden" name="calendar_action" value="save_single">
                <input type="hidden" name="redirect_mode" value="<?= htmlspecialchars($cal_period_mode, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="redirect_fy" value="<?= $cal_fy ?>">
                <input type="hidden" name="redirect_month" value="<?= htmlspecialchars($cal_month, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="redirect_dept" value="<?= $cal_dept_id ?>">

                <table class="cal-form-table">
                    <tr>
                        <th>対象日付</th>
                        <td>
                            <input type="date" id="single_target_date" name="target_date" value="<?= date('Y-m-d') ?>" onchange="onSingleDateChange()" required>
                        </td>
                    </tr>
                    <tr>
                        <th>適用期間</th>
                        <td>
                            <select name="target_dept_id" id="single_target_dept">
                                <option value="0" <?= $cal_dept_id === 0 ? 'selected' : '' ?>>全学科共通</option>
                                <?php foreach ($department_options as $dp): ?>
                                    <option value="<?= (int)$dp['department_id'] ?>" <?= $cal_dept_id === (int)$dp['department_id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($dp['department_name'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th>休日設定</th>
                        <td>
                            <label style="display: inline-flex; align-items: center; cursor: pointer; gap: 6px;">
                                <input type="checkbox" id="single_is_holiday" name="is_holiday" value="1" onchange="toggleSinglePeriodInputs()">全日休校にする
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th>授業時間</th>
                        <td>
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <input type="number" id="single_start_period" name="start_period" min="1" max="8" value="1" style="width: 64px; padding: 6px;">
                                <span>限～</span>
                                <input type="number" id="single_end_period" name="end_period" min="1" max="8" value="7" style="width: 64px; padding: 6px;">
                                <span>限</span>
                            </div>
                            <div style="font-size: 0.8rem; color: #64748b; margin-top: 4px;">
                                ※午前休校・午後のみ再開する場合は「5限～7限」と指定してください
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <th>行事・備考</th>
                        <td>
                            <input type="text" id="single_description" name="description" placeholder="例：台風休校 / 振替授業">
                        </td>
                    </tr>
                </table>

                <div class="cal-form-actions">
                    <button type="submit" class="add-btn">保存する</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- =========================================================
     ポップアップ②：期間一括変更（長期休暇・時限変更）
     ========================================================= -->
<div class="popup-wrapper" id="calendar-range-popup">
    <div class="popup-inside cal-popup-box">
        <div class="popup-close">×</div>

        <div id="message">
            <h3 style="margin-top: 0; margin-bottom: 16px;">期間一括変更(長期休暇・時限変更)</h3>
            <form action="manage_admin.php" method="POST">
                <input type="hidden" name="calendar_action" value="save_range">
                <input type="hidden" name="redirect_mode" value="<?= htmlspecialchars($cal_period_mode, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="redirect_fy" value="<?= $cal_fy ?>">
                <input type="hidden" name="redirect_month" value="<?= htmlspecialchars($cal_month, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="redirect_dept" value="<?= $cal_dept_id ?>">

                <table class="cal-form-table">
                    <tr>
                        <th>対象期間</th>
                        <td>
                            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                    <input type="date" name="range_start" required>
                                    <span>～</span>
                                    <input type="date" name="range_end" required>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <th>適用対象</th>
                        <td>
                            <select name="target_dept_id">
                                <option value="0" <?= $cal_dept_id === 0 ? 'selected' : '' ?>>全学科共通</option>
                                <?php foreach ($department_options as $dp): ?>
                                    <option value="<?= (int)$dp['department_id'] ?>" <?= $cal_dept_id === (int)$dp['department_id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($dp['department_name'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th>変更内容</th>
                        <td>
                            <select name="range_mode" id="range_mode_select" onchange="toggleRangePeriodInput()">
                                <option value="holiday">期間すべてを休校にする（夏休み・冬休み等）</option>
                                <option value="period">期間内の授業日の最大時限を変更する</option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th>変更後の最大時限</th>
                        <td>
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <input type="number" id="range_max_period" name="new_max_period" min="1" max="8" value="7" style="width: 64px; padding: 6px;" disabled>
                                <span>限まで</span>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <th>行事・備考</th>
                        <td>
                            <input type="text" name="description" placeholder="例：夏季休暇 / 冬休み / 台風振替授業">
                        </td>
                    </tr>
                </table>

                <div class="cal-form-actions">
                    <button type="submit" class="add-btn">一括更新する</button>
                </div>
            </form>
        </div>
    </div>
</div>
<!-- =========================================================
     ポップアップ③：年度ベース一括生成（土日・祝日自動判定）
     ========================================================= -->
<div class="popup-wrapper" id="calendar-bulk-popup">
    <div class="popup-inside cal-popup-box">
        <div class="popup-close">×</div>
        <div id="message">
            <h3 style="margin-top: 0; margin-bottom: 8px;">年度ベースカレンダー一括生成</h3>
            <p style="font-size: 0.85rem; color: #475569; margin-bottom: 16px;">
                指定した期間の平日を通常授業日、土日および日本の祝日（振替休日・国民の休日・慰霊の日を含む）を休校日として一括生成します。
            </p>
            <form action="manage_admin.php" method="POST" onsubmit="return confirm('指定期間のカレンダーをベース状態（平日授業・土日祝休校）で生成・上書きします。よろしいですか？');">
                <input type="hidden" name="calendar_action" value="generate_base">
                <input type="hidden" name="redirect_mode" value="<?= htmlspecialchars($cal_period_mode, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="redirect_fy" value="<?= $cal_fy ?>">
                <input type="hidden" name="redirect_month" value="<?= htmlspecialchars($cal_month, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="redirect_dept" value="<?= $cal_dept_id ?>">

                <table class="cal-form-table">
                    <tr>
                        <th>生成期間</th>
                        <td>
                            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                <input type="date" name="gen_start" value="<?= $cal_fy ?>-04-01" required>
                                <span>～</span>
                                <input type="date" name="gen_end" value="<?= $cal_fy + 1 ?>-03-31" required>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <th>適用対象</th>
                        <td>
                            <select name="target_dept_id">
                                <option value="0">全学科共通</option>
                                <?php foreach ($department_options as $dp): ?>
                                    <option value="<?= (int)$dp['department_id'] ?>">
                                        <?= htmlspecialchars($dp['department_name'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th>標準時間数</th>
                        <td>
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <input type="number" name="gen_max_period" min="1" max="8" value="7" style="width: 64px; padding: 6px;" required>
                                <span>限まで</span>
                            </div>
                        </td>
                    </tr>
                </table>

                <div class="cal-form-actions">
                    <button type="submit" class="add-btn">生成を実行する</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
$calendar_map_for_js = [];
foreach ($calendar_results as $r) {
    $calendar_map_for_js[$r['calendar_date']] = [
        'date'         => $r['calendar_date'],
        'dept_id'      => $cal_dept_id,
        'is_holiday'   => (int)$r['is_holiday'] === 1 ? 1 : 0,
        'start_period' => (int)$r['start_period'] > 0 ? (int)$r['start_period'] : 1,
        'end_period'   => (int)$r['end_period'] > 0 ? (int)$r['end_period'] : 7,
        'description'  => $r['description'] ?? '',
    ];
}
?>
<script>
    const existingCalendarMap = <?= json_encode($calendar_map_for_js, JSON_UNESCAPED_UNICODE) ?>;

    function toggleSinglePeriodInputs() {
        const isHoliday = document.getElementById('single_is_holiday').checked;
        document.getElementById('single_start_period').disabled = isHoliday;
        document.getElementById('single_end_period').disabled = isHoliday;
    }

    function toggleRangePeriodInput() {
        const mode = document.getElementById('range_mode_select').value;
        document.getElementById('range_max_period').disabled = (mode !== 'period');
    }

    function applySingleModalValues(targetDate, deptId, isHoliday, startPeriod, endPeriod, description, isEditMode) {
        const titleEl    = document.getElementById('single_popup_title');
        const dateInput  = document.getElementById('single_target_date');
        const deptSelect = document.getElementById('single_target_dept');
        const holCheck   = document.getElementById('single_is_holiday');
        const startInput = document.getElementById('single_start_period');
        const endInput   = document.getElementById('single_end_period');
        const descInput  = document.getElementById('single_description');

        if (titleEl) {
            titleEl.textContent = isEditMode
                ? `日程の変更（${targetDate}）`
                : '単日の日程設定・変更';
        }

        dateInput.value        = targetDate;
        dateInput.defaultValue = targetDate;

        const deptStr = String(deptId);
        deptSelect.value = deptStr;
        Array.from(deptSelect.options).forEach(opt => {
            opt.defaultSelected = (opt.value === deptStr);
        });

        const holBool = Boolean(isHoliday);
        holCheck.checked        = holBool;
        holCheck.defaultChecked = holBool;

        startInput.value        = startPeriod;
        startInput.defaultValue = String(startPeriod);

        endInput.value        = endPeriod;
        endInput.defaultValue = String(endPeriod);

        descInput.value        = description;
        descInput.defaultValue = description;

        toggleSinglePeriodInputs();
    }

    function openCalendarSingleModal(data = null) {
        const apply = () => {
            if (data) {
                applySingleModalValues(
                    data.date,
                    data.dept_id,
                    data.is_holiday === 1,
                    data.start_period,
                    data.end_period,
                    data.description,
                    true
                );
            } else {
                const today = '<?= date('Y-m-d') ?>';
                const existing = existingCalendarMap[today];
                if (existing) {
                    applySingleModalValues(
                        existing.date,
                        existing.dept_id,
                        existing.is_holiday === 1,
                        existing.start_period,
                        existing.end_period,
                        existing.description,
                        true
                    );
                } else {
                    applySingleModalValues(today, '<?= $cal_dept_id ?>', false, 1, 7, '', false);
                }
            }
        };

        apply();
        setTimeout(apply, 0);
    }

    function onSingleDateChange() {
        const selectedDate = document.getElementById('single_target_date').value;
        const existing = existingCalendarMap[selectedDate];
        if (existing) {
            applySingleModalValues(
                existing.date,
                existing.dept_id,
                existing.is_holiday === 1,
                existing.start_period,
                existing.end_period,
                existing.description,
                true
            );
        } else {
            document.getElementById('single_popup_title').textContent = '単日の日程設定・変更';
        }
    }

    function moveCalMonth(diff) {
        const input = document.getElementById('cal_month');
        const [yearStr, monthStr] = (input.value || '<?= date('Y-m') ?>').split('-');
        const d = new Date(Number(yearStr), Number(monthStr) - 1 + diff, 1);
        const y = d.getFullYear();
        const m = String(d.getMonth() + 1).padStart(2, '0');
        input.value = `${y}-${m}`;
        input.form.submit();
    }

    function goCurrentCalMonth() {
        const input = document.getElementById('cal_month');
        const now = new Date();
        const y = now.getFullYear();
        const m = String(now.getMonth() + 1).padStart(2, '0');
        input.value = `${y}-${m}`;
        input.form.submit();
    }

    function openCalendarSingleModal(data = null) {
        if (data) {
            applySingleModalValues(
                data.date,
                data.dept_id,
                data.is_holiday === 1,
                data.start_period,
                data.end_period,
                data.description,
                true
            );
        } else {
            const today = '<?= date('Y-m-d') ?>';
            const existing = existingCalendarMap[today];
            if (existing) {
                applySingleModalValues(
                    existing.date,
                    existing.dept_id,
                    existing.is_holiday === 1,
                    existing.start_period,
                    existing.end_period,
                    existing.description,
                    true
                );
            } else {
                applySingleModalValues(today, '<?= $cal_dept_id ?>', false, 1, 7, '', false);
            }
        }

        const popup = document.getElementById('calendar-single-popup');
        if (popup) {
            popup.style.display = 'flex';
        }
    }
</script>