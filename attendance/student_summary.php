<?php

// 共通設定・認証・関数
require_once 'db.php';
require_once 'auth.php';
require_once 'functions.php';

try {
    $user_type       = (int)($_SESSION['user']['usertype_id'] ?? 0);
    $is_student_user = ($user_type === 3);

    if ($is_student_user) {
        // 生徒の場合、自身のstudent_idを取得
        $student_id = (int)($_SESSION['user']['student_id'] ?? 0);
    } else {
        // 教員・管理者の場合はURLパラメータから取得
        $student_id = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;
    }

    // タブ判定
    $active_tab = $_GET['tab'] ?? 'monthly';
    if (!in_array($active_tab, ['monthly', 'total'], true)) {
        $active_tab = 'monthly';
    }

    $view_grade     = (isset($_GET['view_grade']) && $_GET['view_grade'] !== '') ? (int)$_GET['view_grade'] : null;
    $target_month   = !empty($_GET['month']) ? $_GET['month'] : date('Y-m');

    $student_detail  = null;
    $student_monthly = null;
    $target_dept_id  = null;

    if ($student_id > 0) {
        if ($active_tab === 'monthly') {
            $student_monthly = getStudentMonthlySummary($pdo, $student_id, $target_month);
            $target_dept_id  = $student_monthly['department_id'] ?? null;
        } else {
            $student_detail = getStudentTotalSummary($pdo, $student_id, $view_grade);
            $target_dept_id = $student_detail['department_id'] ?? null;
        }
    }

    // 教員アクセス時、自学科以外の生徒は閲覧不可にする
    $is_admin = (!empty($_SESSION['user']['is_admin']) && (int)$_SESSION['user']['is_admin'] === 1);
    if (!$is_student_user && !$is_admin && $target_dept_id !== null) {
        $user_dept_id = (int)($_SESSION['user']['department_id'] ?? 0);
        if ($target_dept_id !== $user_dept_id) {
            $student_detail  = null;
            $student_monthly = null;
        }
    }

    $has_data = ($student_detail !== null || $student_monthly !== null);
    $base_qs  = $is_student_user ? '' : "$student_id={$student_id}&";
} catch (PDOException $e) {
    die('データ取得エラー: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
}
?>

<!DOCTYPE html>
<html lang="ja">

<head>
    <meta charset="UTF-8">
    <title>らくらく出席簿 - 出席状況・勤怠推移</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/tab.css">
    <link rel="stylesheet" href="css/summary.css">
    <style>
        @media print {
            @page {
                size: A4 portrait;
                margin: 10mm;
            }

            body {
                background: #fff !important;
                margin: 0 !important;
                padding: 0 !important;
            }

            .app-header,
            .no-print {
                display: none !important;
            }

            .summary-container {
                margin: 0 !important;
                padding: 0 !important;
                max-width: 100% !important;
            }

            .tab-h,
            .tabbody-h,
            .table-container {
                border: none !important;
                padding: 0 !important;
                margin: 0 !important;
                box-shadow: none !important;
            }

            .student-detail-card {
                border: none !important;
                padding: 0 !important;
                max-width: 100% !important;
            }

            .student-detail-card>div:first-child {
                margin-bottom: 10px !important;
                padding-bottom: 6px !important;
            }

            .student-detail-card .table-box {
                margin-bottom: 10px !important;
            }

            .student-detail-card .summary-table th,
            .student-detail-card .summary-table td {
                padding: 4px 4px !important;
                font-size: 0.78rem !important;
                line-height: 1.25 !important;
            }
        }
    </style>
</head>

<body>
    <!-- 共通ヘッダー -->
    <?php require_once 'components/header.php'; ?>

    <div class="summary-container">
        <div class="summary-header no-print" style="max-width: 980px; margin: 0 auto 12px auto;">
            <h2>出席状況・勤怠推移</h2>
            <div style="display: flex; gap: 8px;">
                <?php if (!$is_student_user): ?>
                    <?php
                    $back_grade      = $student_detail['grade'] ?? $student_monthly['grade'] ?? 1;
                    $back_view_grade = $student_detail['view_grade'] ?? $back_grade;
                    ?>
                    <a href="summary.php?tab=<?= htmlspecialchars($active_tab, ENT_QUOTES, 'UTF-8') ?>&grade=<?= $back_grade ?>&view_grade=<?= $back_view_grade ?>" class="btn-nav">◀ 一覧へ戻る</a>
                <?php endif; ?>
                <?php if ($has_data): ?>
                    <button type="button" class="btn-nav" onclick="window.print()">印刷する</button>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!$has_data): ?>
            <div style="max-width: 980px; margin: 0 auto; background: #fff; border: 1px solid #cbd5e1; border-radius: 8px; padding: 32px; text-align: center;">
                <p>対象の生徒データが見つからないか、閲覧権限がありません。</p>
                <?php if (!$is_student_user): ?>
                    <a href="summary.php" class="btn-nav">集計画面に戻る</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div style="max-width: 980px; margin: 0 auto;">
                <!-- タブメニュー -->
                <div id="tab-h" class="tab-h">
                    <ul class="tab-contena no-print">
                        <li class="tab-elem" data-tabid="tab-page1" <?= $active_tab === 'monthly' ? 'active' : '' ?>>
                            <a href="student_summary.php?<?= $base_qs ?>tab=monthly">月間集計</a>
                        </li>
                        <li class="tab-elem" data-tabid="tab-page2" <?= $active_tab === 'total' ? 'active' : '' ?>>
                            <a href="student_summary.php?<?= $base_qs ?>tab=total">訓練全期間集計</a>
                        </li>
                    </ul>
                    <div class="tabbody-h" id="tabbody-h">
                        <div class="table-container">
                            <?php if ($active_tab === 'monthly'): ?>
                                <?php include 'components/_student_monthly.php'; ?>
                            <?php else: ?>
                                <!-- 2年生以上の場合は訓練全期間タブで年次切り替え表示 -->
                                <?php if ($student_detail !== null && $student_detail['grade'] >= 2): ?>
                                    <?php
                                    $st_grade      = $student_detail['grade'];
                                    $st_view_grade = $student_detail['view_grade'];
                                    $st_enroll_fy  = $student_detail['enrollment_fy'];
                                    ?>
                                    <div class="no-print" style="max-width: 820px; margin: 0 auto 12px auto; display: flex; align-items: center; gap: 8px;">
                                        <span style="font-size: 0.9rem; font-weight: bold; color: #334155;">表示年次:</span>
                                        <?php for ($g = 1; $g <= $st_grade; $g++): ?>
                                            <?php
                                            $fy_label     = $st_enroll_fy + ($g - 1);
                                            $is_active    = ($st_view_grade === $g);
                                            $link_url     = "student_summary.php?{$base_qs}tab=total&view_grade={$g}";
                                            ?>
                                            <a href="<?= $link_url ?>" class="btn-nav" style="<?= $is_active ? 'background-color: #334155; color: #fff; border-color: #334155; font-weight: bold; pointer-events: none;' : '' ?>">
                                                <?= $g ?>年次(<?= $fy_label ?>年度)
                                            </a>
                                        <?php endfor; ?>
                                    </div>
                                <?php endif; ?>
                                <?php include 'components/_student_attendance_detail.php'; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</body>
<script src="js/tab.js" defer></script>
<script src="js/summary-test.js" defer></script>

</html>