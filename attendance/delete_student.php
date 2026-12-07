
<?php


header('Content-Type: application/json; charset=UTF-8');

require_once 'db.php';
require_once 'auth.php';
require_once 'functions.php';

// JSONレスポンスを返す共通関数
function sendResponse($success, $message, $statusCode = 200)
{
    http_response_code($statusCode);

    echo json_encode([
        'success' => $success,
        'message' => $message
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

// POST以外は受け付けない
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, '不正なリクエストです。', 405);
}


// JSONデータを受信
$data = json_decode(file_get_contents('php://input'), true);

if (!is_array($data)) {
    sendResponse(false, '送信データが不正です。', 400);
}

// 生徒IDを取得
$studentId = $data['id'] ?? '';

if (
    (!is_string($studentId) && !is_int($studentId))
    || !ctype_digit((string)$studentId)
    || (int)$studentId <= 0
) {
    sendResponse(false, '生徒IDが正しくありません。', 400);
}

$studentId = (string)$studentId;
try {
    // トランザクション開始
    $pdo->beginTransaction();

    // 更新対象の生徒情報を取得
    $selectSql = $pdo->prepare("
    SELECT student_id, student_name
    FROM students
    WHERE student_id = :student_id
      AND status = 1
    FOR UPDATE
");

    $selectSql->execute([
        ':student_id' => $studentId
    ]);

    $student = $selectSql->fetch(PDO::FETCH_ASSOC);

    // 対象の生徒が見つからない場合
    if (!$student) {
        $pdo->rollBack();

        sendResponse(
            false,
            '対象の生徒が見つからないか、すでに退校・卒業しています。',
            404
        );
    }

    // 生徒を退校状態に変更する
    $sql = "
        UPDATE students
        SET status = 0
        WHERE student_id = :student_id
          AND status = 1
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':student_id' => $studentId
    ]);

    // 実際に変更された行数を取得
    $affectedRows = $stmt->rowCount();


    // 更新対象がなかった場合
    if ($affectedRows === 0) {
        $pdo->rollBack();

        sendResponse(
            false,
            '対象の生徒が見つからないか、すでに退校・卒業しています。',
            404
        );
    }

    // 操作したユーザーIDを取得
    $operatorId = (int)$_SESSION['user']['user_id'];

    $params = [
        'student_id' => $studentId,
        'student_name' => $student['student_name']
    ];

    // 生徒の無効化を監査ログに記録
    insertAuditLog(
        $pdo,
        $operatorId,
        'UPDATE',
        '生徒を無効化',
        json_encode($params, JSON_UNESCAPED_UNICODE),
        $affectedRows
    );

    // 更新と監査ログを確定
    $pdo->commit();

    sendResponse(true, '生徒を退校にしました。');
} catch (PDOException $e) {

    error_log('生徒退校エラー：' . $e->getMessage());

    sendResponse(
        false,
        '生徒の退校処理に失敗しました。',
        500
    );
}
