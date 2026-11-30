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

    $student_detail = ($student_id > 0) ? getStudentTotalSummary($pdo, $student_id) : null;

    // 教員アクセス時、自学科以外の生徒は閲覧不可にする
    $is_admin = (!empty($_SESSION['user']['is_admin']) && (int)$_SESSION['user']['is_admin'] === 1);
    if (!$is_student_user && !$is_admin && $student_detail !== null) {
        $user_dept_id = (int)($_SESSION['user']['department_id'] ?? 0);
        if ($student_detail['department_id'] !== $user_dept_id) {
            $student_detail = null;
        }
    }

} catch (PDOException $e) {
    die('データ取得エラー: ' . htmlspecialchars($e -> getMessage(), ENT_QUOTES, 'UTF-8'));
}
?>

<!DOCTYPE html>
<html lang="ja">
    <head>
        <meta charset="UTF-8">
        <title>らくらく出席簿 - 個人別勤怠推移表</title>
        <link rel="stylesheet" href="css/style.css">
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
                .student-detail-card {
                    border: none !important;
                    padding: 0 !important;
                    max-width: 100% !important;
                }
                .student-detail-card > div:first-child {
                    margin-bottom: 10px !important;
                    padding-bottom: 6px !important;
                }
                .student-detail-card .table-box {
                    margin-bottom: 12px !important;
                }
                .student-detail-card .summary-table th,
                .student-detail-card .summary-table td {
                    padding: 5px 8px !important;
                    font-size: 0.85rem !important;
                    line-height: 1.3 !important;
                }
            }
        </style>
    </head>

    <body>
        <!-- 共通ヘッダー -->
        <?php require_once 'components/header.php'; ?>

        <div class="summary-container">
            <div class="summary-header no-print" style="max-width: 820px; margin: 0 auto 16px auto;">
                <h2>個人別勤怠推移表</h2>
                <div style="display: flex; gap: 8px;">
                    <?php if (!$is_student_user): ?>
                        <?php $back_grade = $student_detail['grade'] ?? 1; ?>
                        <a href="summary.php?tab=total&grade=<?= $back_grade ?>" class="btn-nav">◀ 全期間集計一覧へ戻る</a>
                    <?php endif; ?>
                    <?php if ($student_detail !== null): ?>
                        <button type="button" class="btn-nav" onclick="window.print()">印刷する</button>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($student_detail === null): ?>
                <div style="max-width: 820px; margin: 0 auto; background: #fff; border: 1px solid #cbd5e1; border-radius: 8px; padding: 32px; text-align: center;">
                    <p>対象の生徒データが見つからないか、閲覧権限がありません。</p>
                    <?php if (!$is_student_user): ?>
                        <a href="summary.php?tab=total" class="btn-nav">集計画面へ戻る</a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <?php include 'components/_student_attendance_detail.php'; ?>
            <?php endif; ?>
        </div>
    </body>
</html>
