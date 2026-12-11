<?php

require_once 'db.php';
require_once 'auth.php';
require_once 'functions.php';
require_once 'student_number_config.php';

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

//半年課程の学科IDを取得
$halfYearDepartmentIds = array_keys(
    array_filter(
        $departmentCourseTypes,
        fn($type) => $type === 'half_year'
    )
);

$lockAcquired = false;
$message = '';
$success = false;
$graduationCount = 0;

try {
    if (empty($halfYearDepartmentIds)) {
        throw new RuntimeException(
            '半年課程の学科が設定されていません'
        );
    }

    // 同時実行を防止するためのMySQLロック
    $stmt = $pdo->query(
        "SELECT GET_LOCK('rakuraku_half_year_graduation', 10)"
    );

    if ((int)$stmt->fetchColumn() !== 1) {
        throw new RuntimeException(
            '修了処理を開始できませんでした。時間をおいて再度お試しください。'
        );
    }

    $lockAcquired = true;

    // トランザクション開始
    $pdo->beginTransaction();

    //プレースホルダを学科数分作成
    $placeholders = implode(
        ', ',
        array_fill(0, count($halfYearDepartmentIds), '?')
    );

    //修了対象者を再取得
    //更新直前のデータを確認する
    $sql = "
        SELECT
            s.student_id,
            s.department_id
        FROM students s
        WHERE s.status = 1
          AND s.department_id IN ($placeholders)
          AND SUBSTRING(
                LPAD(CAST(s.student_id AS CHAR), 9, '0'),
                6,
                2
          ) = '01'
        ORDER BY s.department_id, s.student_id
        FOR UPDATE
    ";

    //FOR UPDATEとは
    //対象者を取得するときにレコードをロックする。トランザクション中に対象者の状態が変更されることを防ぐための処理

    $stmt = $pdo->prepare($sql);
    $stmt->execute($halfYearDepartmentIds);

    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($students)) {
        throw new RuntimeException(
            '修了対象者がいません。対象者の状態を確認してください。'
        );
    }

    //修了処理
    $graduationStmt = $pdo->prepare("
    UPDATE students
    SET status = 0
    WHERE student_id = :student_id
      AND department_id = :department_id
      AND status = 1
      AND SUBSTRING(
            LPAD(CAST(student_id AS CHAR), 9, '0'),
            6,
            2
          ) = '01'
    ");

    foreach ($students as $student) {
        $graduationStmt->execute([
            ':student_id' => $student['student_id'],
            ':department_id' => $student['department_id']
        ]);

        if ($graduationStmt->rowCount() !== 1) {
            throw new RuntimeException(
                '修了処理中にデータの不整合が発生しました。'
            );
        }
    }

    //更新件数
    $graduationCount = count($students);

    //監査ログ用データ
    $queryParams = json_encode([
        'department_ids' => $halfYearDepartmentIds,
        'course_code' => '01',
        'graduation_count' => $graduationCount,
        'target_student_ids' => array_column($students, 'student_id')
    ], JSON_UNESCAPED_UNICODE);

    if ($queryParams === false) {
        throw new RuntimeException(
            '監査ログの作成に失敗しました。'
        );
    }

    //監査ログ登録
    $userId = isset($_SESSION['user']['user_id'])
        ? (int)$_SESSION['user']['user_id']
        : null;

    insertAuditLog(
        $pdo,
        $userId,
        'UPDATE',
        '半年課程修了処理',
        $queryParams,
        $graduationCount
    );

    //全処理成功
    $pdo->commit();

    $success = true;
    $message = '半年課程の修了処理が正常に完了しました。';
} catch (RuntimeException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $message = $e->getMessage();
} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    $message = '修了処理中にエラーが発生しました。処理は取り消されました。';
} finally {
    // MySQLロックを解放
    if ($lockAcquired) {
        $pdo->query(
            "SELECT RELEASE_LOCK('rakuraku_half_year_graduation')"
        );
    }
}

?>

<!DOCTYPE html>
<html lang="ja">

<head>
    <meta charset="UTF-8">
    <title>らくらく出席簿 - 半年課程修了処理結果</title>
    <link rel="stylesheet" href="css/style.css">
</head>

<body>

    <?php require_once 'components/header.php'; ?>

    <main class="admin-body">
        <h2>半年課程修了処理結果</h2>

        <p>
            <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
        </p>

        <?php if ($success): ?>
            <p>
                修了人数：<?= $graduationCount ?>名
            </p>
        <?php endif; ?>

        <a href="half_year_graduation.php">
            半年課程修了処理画面へ戻る
        </a>
    </main>

</body>

</html>