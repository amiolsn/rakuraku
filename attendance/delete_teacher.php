
<?php
// delete_teacher.php 教員無効化API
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

// 教員IDを取得
$teacherId = $data['id'] ?? '';

if (
    (!is_string($teacherId) && !is_int($teacherId))
    || !ctype_digit((string)$teacherId)
    || (int)$teacherId <= 0
) {
    sendResponse(false, '教員IDが正しくありません。', 400);
}

try {
    // トランザクション開始
    $pdo->beginTransaction();

    // 無効化対象の教員情報を取得
    $selectSql = $pdo->prepare("
        SELECT teacher_id, teacher_name
        FROM teachers
        WHERE teacher_id = :teacher_id
          AND is_active = 1
          AND is_admin = 0
        FOR UPDATE
    ");

    $selectSql->execute([
        ':teacher_id' => $teacherId
    ]);

    $teacher = $selectSql->fetch(PDO::FETCH_ASSOC);

    // 対象の教員が見つからない場合
    if (!$teacher) {
        $pdo->rollBack();

        sendResponse(
            false,
            '対象の教員が見つからないか、すでに無効化されています。または管理者のため対象外です。',
            404
        );
    }

    // 教員を無効化
    $sql = "
        UPDATE teachers
        SET is_active = 0
        WHERE teacher_id = :teacher_id
          AND is_active = 1
          AND is_admin = 0
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':teacher_id' => $teacherId
    ]);

    // 実際に変更された行数を取得
    $affectedRows = $stmt->rowCount();

    // 操作したユーザーIDを取得
    $operatorId = (int)$_SESSION['user']['user_id'];

    $params = [
        'teacher_id' => $teacherId,
        'teacher_name' => $teacher['teacher_name']
    ];

    // 教員の無効化を監査ログに記録
    insertAuditLog(
        $pdo,
        $operatorId,
        'UPDATE',
        '教員を無効化',
        json_encode($params, JSON_UNESCAPED_UNICODE),
        $affectedRows
    );

    // 更新と監査ログを確定
    $pdo->commit();

    sendResponse(true, '教員を無効化しました。');
} catch (PDOException $e) {

    error_log('教員無効化エラー：' . $e->getMessage());

    sendResponse(
        false,
        '教員の無効化に失敗しました。',
        500
    );
}
