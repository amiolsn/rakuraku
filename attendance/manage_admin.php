<?php
// データベース接続
require_once 'db.php';
require_once 'auth.php';
require_once 'functions.php';

// 初期表示するタブを取得
$activeTab = $_GET['tab'] ?? '';

if (!in_array($activeTab, ['department', 'admin', 'calendar'], true)) {
    $activeTab = '';
}

// URLで指定されていない場合は初期値を学科管理にする
$initialTab = $activeTab !== '' ? $activeTab : 'department';

if ($initialTab === 'admin') {
    $activeTabId = 'tab-page2';
} elseif ($initialTab === 'calendar') {
    $activeTabId = 'tab-page3';
} else {
    $activeTabId = 'tab-page1';
}

// ログインユーザーの権限を取得 //変更11/27
$is_admin = (int)$_SESSION['user']['is_admin'] === 1;

// ログインユーザーの所属学科ID
$user_department_id = (int)$_SESSION['user']['department_id']; //追加11/27

// カレンダー登録・更新POST処理（PRGパターン）
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['calendar_action'])) {
    $action         = $_POST['calendar_action'];
    $redirect_mode  = $_POST['redirect_mode'] ?? 'year';
    $redirect_fy    = (int)$_POST['redirect_fy'] ?? getSchoolYear(date('Y-m-d'));
    $redirect_month = $_POST['redirect_month'] ?? date('Y-m');
    $redirect_dept  = (int)($_POST['redirect_dept'] ?? 0);
    $redirect_type  = 'custom';

    try {
        if ($action === 'save_single') {
            $target_date  = $_POST['target_date'] ?? '';
            $target_dept  = (int)($_POST['target_dept_id'] ?? 0);
            $is_holiday   = isset($_POST['is_holiday']) && $_POST['is_holiday'] === '1';
            $start_period = isset($_POST['start_period']) ? (int)$_POST['start_period'] : 1;
            $end_period   = isset($_POST['end_period']) ? (int)$_POST['end_period'] : 7;
            $description  = trim($_POST['description'] ?? '');

            if ($target_date !== '') {
                $result = setSpecialCalendarDate($pdo, $target_date, $is_holiday, $end_period, $description, $target_dept, $start_period, $end_period);

                if ($result) {
                    $queryParams = json_encode([
                        'target_date' => $target_date,
                        'target_dept' => $target_dept,
                        'is_holiday' => $is_holiday,
                        'start_period' => $start_period,
                        'end_period' => $end_period,
                        'description' => $description
                    ], JSON_UNESCAPED_UNICODE);

                    insertAuditLog(
                        $pdo,
                        (int)$_SESSION['user']['user_id'],
                        'UPDATE',
                        '学校カレンダー：日別設定',
                        $queryParams,
                        1
                    );
                }

                $_SESSION['calendar_flash']  = "{$target_date}の日程設定を保存しました。";
                $redirect_fy                 = getSchoolYear($target_date);
                $redirect_month              = substr($target_date, 0, 7);
                $redirect_dept               = $target_dept;
            }
        } elseif ($action === 'save_range') {
            $range_start = $_POST['range_start'] ?? '';
            $range_end   = $_POST['range_end'] ?? '';
            $target_dept = (int)($_POST['target_dept_id'] ?? 0);
            $range_mode  = $_POST['range_mode'] ?? 'holiday';
            $new_periods = (int)($_POST['new_max_period'] ?? 7);
            $description = trim($_POST['description'] ?? '');

            if ($range_start !== '' && $range_end !== '' && $range_start <= $range_end) {
                if ($range_mode === 'holiday') {
                    $cnt                        = setRangeHolidayCalendar($pdo, $range_start, $range_end, $description, $target_dept);
                    $_SESSION['calendar_flash'] = "{$range_start} ～ {$range_end} の休校設定を登録しました ({$cnt}日分)。";

                    $queryParams = json_encode([
                        'start_date' => $range_start,
                        'end_date' => $range_end,
                        'department_id' => $target_dept,
                        'description' => $description,
                        'record_count' => $cnt
                    ], JSON_UNESCAPED_UNICODE);

                    insertAuditLog(
                        $pdo,
                        (int)$_SESSION['user']['user_id'],
                        'UPDATE',
                        '学校カレンダー：期間休校設定',
                        $queryParams,
                        $cnt
                    );
                } else {
                    $cnt                        = updatePeriodForDateRange($pdo, $range_start, $range_end, $new_periods, $description, $target_dept);

                    $queryParams = json_encode([
                        'start_date' => $range_start,
                        'end_date' => $range_end,
                        'department_id' => $target_dept,
                        'new_max_period' => $new_periods,
                        'description' => $description,
                        'record_count' => $cnt
                    ], JSON_UNESCAPED_UNICODE);

                    insertAuditLog(
                        $pdo,
                        (int)$_SESSION['user']['user_id'],
                        'UPDATE',
                        '学校カレンダー：期間時限変更',
                        $queryParams,
                        $cnt
                    );

                    $_SESSION['calendar_flash'] = "{$range_start} ～ {$range_end} の授業時限を{$new_periods}限に更新しました ({$cnt}日分)。";
                }
                $redirect_fy    = getSchoolYear($range_start);
                $redirect_month = substr($range_start, 0, 7);
                $redirect_dept  = $target_dept;
            }
        } elseif ($action === 'generate_base') {
            $gen_start   = $_POST['gen_start'] ?? '';
            $gen_end     = $_POST['gen_end'] ?? '';
            $gen_periods = (int)($_POST['gen_max_period'] ?? 7);
            $target_dept = (int)($_POST['target_dept_id'] ?? 0);

            if ($gen_start !== '' && $gen_end !== '' && $gen_start <= $gen_end) {
                $cnt                        = generateBaseSchoolCalendar($pdo, $gen_start, $gen_end, $gen_periods, $target_dept);

                $queryParams = json_encode([
                    'start_date' => $gen_start,
                    'end_date' => $gen_end,
                    'department_id' => $target_dept,
                    'default_max_period' => $gen_periods,
                    'record_count' => $cnt
                ], JSON_UNESCAPED_UNICODE);

                insertAuditLog(
                    $pdo,
                    (int)$_SESSION['user']['user_id'],
                    'INSERT',
                    '学校カレンダー：ベースカレンダー生成',
                    $queryParams,
                    $cnt
                );

                $_SESSION['calendar_flash'] = "ベースカレンダーを生成しました ({$gen_start} ～ {$gen_end} : {$cnt}日分)。";
                $redirect_fy                = getSchoolYear($gen_start);
                $redirect_month             = substr($gen_start, 0, 7);
                $redirect_dept              = $target_dept;
                $redirect_type              = 'holiday'; // 生成した土日をすぐに確認できるようにする
            }
        } elseif ($action === 'delete_dept_override') {
            $target_date = $_POST['target_date'] ?? '';
            $target_dept = (int)($_POST['target_dept_id'] ?? 0);

            if ($target_date !== '' && $target_dept > 0) {
                $result = deleteDepartmentCalendarDate($pdo, $target_date, $target_dept);

                if ($result) {
                    $queryParams = json_encode([
                        'target_date' => $target_date,
                        'department_id' => $target_dept
                    ], JSON_UNESCAPED_UNICODE);

                    insertAuditLog(
                        $pdo,
                        (int)$_SESSION['user']['user_id'],
                        'DELETE',
                        '学校カレンダー：学科個別設定解除',
                        $queryParams,
                        1
                    );

                    $_SESSION['calendar_flash'] = "{$target_date} の学科個別設定を解除し、全学科共通に戻しました。";
                }
            }
        }
    } catch (PDOException $e) {
        $_SESSION['calendar_flash'] = 'エラー: ' . $e->getMessage();
    }

    header("Location: manage_admin.php?tab=calendar&cal_period_mode={$redirect_mode}&cal_fy={$redirect_fy}&cal_month={$redirect_month}&cal_dept_id={$redirect_dept}&cal_type={$redirect_type}");
    exit;
}

// 管理者はGETで選択した学科ID、未指定なら全学科 //追加11/27
$selected_department_id = null;

//もし管理者かつ学科を選択しているなら　//追加11/27
if ($is_admin && isset($_GET['department_id']) && $_GET['department_id'] !== '') {
    //selected_department_id(選択した学科ID)に選択した学科のIDを代入
    $selected_department_id = (int)$_GET['department_id'];
} elseif (!$is_admin) {
    //管理者でなければユーザーの学科IDを使用
    $selected_department_id = $user_department_id;
}

// 学科一覧を取得 //追加11/27
$stmt = $pdo->query("
    SELECT department_id, department_name
    FROM department
    ORDER BY department_id ASC
");
$department_options = $stmt->fetchAll();

// 管理者が選択した学科IDが実在するか確認 //変更11/27
if ($is_admin && $selected_department_id !== null) {
    $department_ids = array_column($department_options, 'department_id'); //変更11/27

    if (!in_array($selected_department_id, array_map('intval', $department_ids), true)) {
        $selected_department_id = null;
    }
}

// 検索関数に渡す学科ID //変更11/27
$department_id = $selected_department_id;

// 学科管理の検索条件 //変更11/27
$department_filters = [
    'department_number' => $_GET['department_id'] ?? '', //変更11/27
    'department_id'     => $_GET['department_filter_id'] ?? '', //変更11/27
    'is_active'         => $_GET['is_active'] ?? '1'
];

$department_results = searchDepartments($pdo, null, $department_filters);
// 検索条件の取得と教員一覧の取得
$admin_filters = [
    'teacher_id'   => $_GET['teacher_id'] ?? '',
    'teacher_name' => $_GET['teacher_name'] ?? '',
    'login_id'     => $_GET['login_id'] ?? '',
    'admin_status' => $_GET['admin_status'] ?? '1'
];

// 管理者管理で検索条件が指定されているか //追加11/27
$has_admin_search = (
    !empty($_GET['teacher_id']) ||
    !empty($_GET['teacher_name']) ||
    !empty($_GET['login_id']) ||
    !empty($_GET['department_id'])
);

$admins = searchAdmins($pdo, $department_id, $admin_filters);


$teacher_filters = [
    'teacher_id'   => $_GET['add_teacher_id'] ?? '',
    'teacher_name' => $_GET['add_teacher_name'] ?? ''
];

$teachers = searchTeachersForAdmin($pdo, $teacher_filters);

// 学校カレンダーの検索条件とデータ取得
$current_school_year = getSchoolYear(date('Y-m-d'));
$cal_filters         = [
    'period_mode'   => $_GET['cal_period_mode'] ?? 'year',
    'fiscal_year'   => isset($_GET['cal_fy']) && $_GET['cal_fy'] !== '' ? (int)$_GET['cal_fy'] : $current_school_year,
    'month'         => !empty($_GET['cal_month']) ? $_GET['cal_month'] : date('Y-m'),
    'department_id' => isset($_GET['cal_dept_id']) ? (int)$_GET['cal_dept_id'] : 0,
    'type'          => $_GET['cal_type'] ?? 'custom',
];
$calendar_results = searchSchoolCalendar($pdo, $cal_filters);
?>


<!DOCTYPE html>
<html lang="ja">

<head>
    <meta charset="UTF-8">
    <title>らくらく出席簿 - 学科・管理者・カレンダー管理</title>

    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/tab.css">
    <link rel="stylesheet" href="css/popup.css">
    <link rel="stylesheet" href="css/delete-popup.css">
    <link rel="stylesheet" href="css/import-popup.css">
    <link rel="stylesheet" href="css/admin-menu.css">
</head>

<body data-page="manage-admin">
    <?php require_once 'components/header.php'; ?>

    <!-- タブグループ -->
    <div class="tab-h" id="tab-h">

        <!-- タブメニュー -->
        <ul class="tab-contena">
            <li class="tab-elem <?= $activeTabId === 'tab-page1' ? 'active' : '' ?>"
                data-tabid="tab-page1">
                学科管理
            </li>

            <li class="tab-elem <?= $activeTabId === 'tab-page2' ? 'active' : '' ?>"
                data-tabid="tab-page2">
                管理者管理
            </li>

            <li class="tab-elem <?= $activeTabId === 'tab-page3' ? 'active' : '' ?>"
                data-tabid="tab-page3">
                学校カレンダー
            </li>
        </ul>

        <!-- タブ内コンテンツ -->
        <div class="tabbody-h" id="tabbody-h">
            <div class="table-container">

                <!-- 学科管理 -->
                <div class="tabbody-elem <?= $activeTabId === 'tab-page1' ? 'active' : '' ?>"
                    id="tab-page1">
                    <?php include 'components/_manage_departments.php'; ?>

                </div>

                <!-- 管理者管理 -->
                <div class="tabbody-elem <?= $activeTabId === 'tab-page2' ? 'active' : '' ?>"
                    id="tab-page2">
                    <?php include 'components/_manage_admin.php'; ?>
                </div>

                <!-- 学校カレンダー管理 -->
                <div class="tabbody-elem <?= $activeTabId === 'tab-page3' ? 'active' : '' ?>"
                    id="tab-page3">
                    <?php include 'components/_manage_calendar.php'; ?>
                </div>

            </div>
        </div>
    </div>
    <?php include 'components/_delete_popup.php'; ?>

    <script src="js/common.js" defer></script>
    <script src="js/manage_department.js" defer></script>
    <script src="js/manage_teacher.js" defer></script>
    <script src="js/manage_admin.js" defer></script>
    <script src="js/tab.js" defer></script>
    <script src="js/delete-popup.js" defer></script>
    <script src="js/popup.js" defer></script>
    <script src="js/import_popup_csv.js" defer></script>
    <script>
        document.getElementById('grade_count').addEventListener('change', function() {
            const gradeCount = Number(this.value);
            const list = document.getElementById('course-requirements-list');
            const reference = document.getElementById('course-requirements-reference');

            list.innerHTML = '';
            reference.innerHTML = '';

            if (this.value === '') {
                return;
            }

            if (!Number.isInteger(gradeCount) || gradeCount < 0 || gradeCount > 2) {
                return;
            }

            // 半年課程の場合
            if (gradeCount === 0) {
                const section = document.createElement('div');
                section.className = 'course-requirement-item';

                section.innerHTML = `
            <h4>半年課程</h4>

            <div>
                <label>総訓練時間</label>
                <input type="number" name="total_training_hours[]" min="1" required>
                <span>時間</span>
            </div>

            <div>
                <label>最大欠席時間</label>
                <input type="number" name="max_absence_hours[]" min="0" required>
                <span>時間</span>
            </div>
        `;

                list.appendChild(section);
            } else {
                // 1年制以上の場合
                for (let grade = 1; grade <= gradeCount; grade++) {
                    const section = document.createElement('div');
                    section.className = 'course-requirement-item';

                    section.innerHTML = `
                <h4>${grade}年次</h4>

                <div>
                    <label>総訓練時間</label>
                    <input type="number" name="total_training_hours[]" min="1" required>
                    <span>時間</span>
                </div>

                <div>
                    <label>最大欠席時間</label>
                    <input type="number" name="max_absence_hours[]" min="0" required>
                    <span>時間</span>
                </div>
            `;

                    list.appendChild(section);
                }
            }

            // ここで同じ課程期間の参考情報を取得する
            loadCourseRequirementReference(gradeCount);
        });

        async function loadCourseRequirementReference(gradeCount) {
            const reference = document.getElementById('course-requirements-reference');

            try {
                const response = await fetch(
                    `get_course_requirement_reference.php?grade_count=${gradeCount}`
                );

                const result = await response.json();

                if (!result.success) {
                    throw new Error(result.message);
                }

                if (result.references.length === 0) {
                    reference.textContent = '参考にできるデータはありません';
                    return;
                }

                const heading = document.createElement('h4');
                heading.textContent = '参考：既存学科の終了要件';
                reference.appendChild(heading);

                for (const item of result.references) {
                    const p = document.createElement('p');

                    const courseName = gradeCount === 0 ?
                        '半年課程' :
                        `${item.grade}年`;

                    p.textContent =
                        `${courseName}の${item.department_name}：` +
                        `総訓練時間${item.total_training_hours}時間、` +
                        `最大欠席時間${item.max_absence_hours}時間`;

                    reference.appendChild(p);
                }
            } catch (error) {
                console.error('参考情報取得エラー：', error);
                reference.textContent = '参考情報を取得できませんでした。';
            }
        }
    </script>
</body>

</html>