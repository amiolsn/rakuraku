<?php

require_once 'db.php';
require_once 'auth.php';
require_once 'functions.php';

// 管理者以外はアクセス不可
if (empty($_SESSION['user']['is_admin'])) {
    http_response_code(403);
    exit('アクセス権限がありません。');
}

// POST以外は拒否
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('不正なアクセスです。');
}

// CSRFトークンの検証
if (
    !isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
    !is_string($_POST['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    http_response_code(403);
    exit('不正なリクエストです。');
}

// 更新前年度の検証
$inputYear = $_POST['from_fiscal_year'] ?? '';

if (
    !is_string($inputYear) ||
    !preg_match('/^\d{4}$/', $inputYear) ||
    (int)$inputYear < 2000 ||
    (int)$inputYear >= 9999
) {
    exit('年度の指定が正しくありません。');
}

$fromFiscalYear = (int)$inputYear;
$toFiscalYear = $fromFiscalYear + 1;

// 現在の学校年度を取得（4月始まり）
$today = new DateTimeImmutable(
    'now',
    new DateTimeZone('Asia/Tokyo')
);

$currentFiscalYear = (int)$today->format('Y');

if ((int)$today->format('n') < 4) {
    $currentFiscalYear--;
}

//入力された年度が現在の学校年度と一致するか確認する
// 入力された年度が現在の学校年度と一致するか確認する
if ($fromFiscalYear !== $currentFiscalYear) {
    http_response_code(400);
?>
    <!DOCTYPE html>
    <html lang="ja">

    <head>
        <meta charset="UTF-8">
        <title>年度更新エラー</title>
        <link rel="stylesheet" href="css/style.css">
    </head>

    <body>
        <?php require_once 'components/header.php'; ?>

        <main class="admin-body">
            <h2>年度更新エラー</h2>

            <p class="error-message">
                現在の学校年度と入力された年度が一致しないため、
                年度更新を実行できません。
            </p>

            <a href="year_update.php">年度更新ページに戻る</a>
        </main>
    </body>

    </html>
<?php
    exit;
}

$lockAcquired = false;
$message = '';
$success = false;

$promotionCount = 0;
$graduationCount = 0;
try {

    // 同時実行を防止するためのMySQLロック
    $stmt = $pdo->query(
        "SELECT GET_LOCK('rakuraku_year_update', 10)"
    );

    if ((int)$stmt->fetchColumn() !== 1) {
        throw new RuntimeException(
            '年度更新処理を開始できませんでした。時間をおいて再度お試しください。'
        );
    }

    $lockAcquired = true;

    // トランザクション開始
    $pdo->beginTransaction();

    // 同じ年度更新が実行済みか確認
    $stmt = $pdo->prepare("
        SELECT query_params
        FROM audit_logs
        WHERE action_type = 'UPDATE'
          AND query_text = '年度更新'
    ");
    $stmt->execute();

    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $logParams) {

        $logData = json_decode($logParams, true);

        if (
            is_array($logData) &&
            isset($logData['from_fiscal_year']) &&
            (int)$logData['from_fiscal_year'] === $fromFiscalYear
        ) {
            throw new RuntimeException(
                'この年度更新はすでに実行されています。'
            );
        }
    }

    // 在校生と学科ごとの終了要件を再取得
    $sql = "
        SELECT
            s.student_id,
            s.grade,
            s.department_id,
            cr.grade_count,
            cr.min_grade,
            cr.max_grade
        FROM students s
        LEFT JOIN (
            SELECT
                department_id,
                COUNT(DISTINCT grade) AS grade_count,
                MIN(grade) AS min_grade,
                MAX(grade) AS max_grade
            FROM course_requirements
            GROUP BY department_id
        ) cr
            ON s.department_id = cr.department_id
        WHERE s.status = 1
        ORDER BY s.department_id, s.grade, s.student_id
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute();

    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 対象者の再判定
    $promotionStudents = [];
    $graduationStudents = [];

    foreach ($students as $student) {

        $grade = (int)$student['grade'];

        if (
            $student['grade_count'] === null ||
            $student['min_grade'] === null ||
            (int)$student['min_grade'] !== 1
        ) {
            throw new RuntimeException(
                '終了要件が正しく登録されていない学科があります。'
            );
        }

        $maxGrade = (int)$student['max_grade'];
        $gradeCount = (int)$student['grade_count'];

        // 学年の登録に不整合がある場合
        if (
            $maxGrade !== $gradeCount ||
            $grade < 1 ||
            $grade > $maxGrade
        ) {
            throw new RuntimeException(
                '生徒の学年情報に不整合があります。年度更新を中止しました。'
            );
        }

        // 最終学年なら卒業対象
        if ($grade === $maxGrade) {
            $graduationStudents[] = $student;
        } else {
            $promotionStudents[] = $student;
        }
    }

    // 進級処理
    $promotionStmt = $pdo->prepare("
        UPDATE students
        SET grade = :new_grade
        WHERE student_id = :student_id
          AND status = 1
          AND grade = :current_grade
    ");

    foreach ($promotionStudents as $student) {

        $promotionStmt->execute([
            ':new_grade' => (int)$student['grade'] + 1,
            ':student_id' => $student['student_id'],
            ':current_grade' => (int)$student['grade']
        ]);

        if ($promotionStmt->rowCount() !== 1) {
            throw new RuntimeException(
                '進級処理中にデータの不整合が発生しました。'
            );
        }
    }

    // 卒業・退校処理
    $graduationStmt = $pdo->prepare("
        UPDATE students
        SET status = 0
        WHERE student_id = :student_id
          AND status = 1
          AND grade = :current_grade
    ");

    foreach ($graduationStudents as $student) {

        $graduationStmt->execute([
            ':student_id' => $student['student_id'],
            ':current_grade' => (int)$student['grade']
        ]);

        if ($graduationStmt->rowCount() !== 1) {
            throw new RuntimeException(
                '卒業・退校処理中にデータの不整合が発生しました。'
            );
        }
    }

    // 更新件数
    $promotionCount = count($promotionStudents);
    $graduationCount = count($graduationStudents);
    $affectedRows = $promotionCount + $graduationCount;

    // 監査ログ用データ
    $queryParams = json_encode([
        'from_fiscal_year' => $fromFiscalYear,
        'to_fiscal_year' => $toFiscalYear,
        'promotion_count' => $promotionCount,
        'graduation_count' => $graduationCount
    ], JSON_UNESCAPED_UNICODE);

    if ($queryParams === false) {
        throw new RuntimeException(
            '監査ログの作成に失敗しました。'
        );
    }

    // 監査ログ登録
    $userId = isset($_SESSION['user']['user_id'])
        ? (int)$_SESSION['user']['user_id']
        : null;

    insertAuditLog(
        $pdo,
        $userId,
        'UPDATE',
        '年度更新',
        $queryParams,
        $affectedRows
    );

    // 全処理成功
    $pdo->commit();

    $success = true;
    $message = '年度更新が正常に完了しました。';
} catch (RuntimeException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $message = $e->getMessage();
} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // 詳細はサーバー側のエラーログに記録
    error_log($e->getMessage());

    $message = '年度更新中にエラーが発生しました。処理は取り消されました。';
} finally {

    // MySQLロックを解放
    if ($lockAcquired) {
        $pdo->query(
            "SELECT RELEASE_LOCK('rakuraku_year_update')"
        );
    }
}

?>

<!DOCTYPE html>
<html lang="ja">

<head>
    <meta charset="UTF-8">
    <title>らくらく出席簿 - 年度更新処理結果</title>
    <link rel="stylesheet" href="css/style.css">
</head>

<body>

    <?php require_once 'components/header.php'; ?>

    <main class="admin-body">

        <h2>年度更新結果</h2>

        <p>
            <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
        </p>

        <?php if ($success): ?>

            <p>
                更新年度：
                <?= $fromFiscalYear ?>年度 →
                <?= $toFiscalYear ?>年度
            </p>

            <p>
                進級人数：<?= $promotionCount ?>名
            </p>

            <p>
                卒業・退校人数：<?= $graduationCount ?>名
            </p>

        <?php endif; ?>

        <a href="administrator_menu.php">
            管理者メニューへ戻る
        </a>

    </main>

</body>

</html>