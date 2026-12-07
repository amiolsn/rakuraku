
<?php
// restore_admin.php 管理者再有効化API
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

    $pdo->beginTransaction();

    // 対象管理者を取得
    $sql = "
        SELECT teacher_id, teacher_name, user_id
        FROM teachers
        WHERE teacher_id = :teacher_id
          AND is_admin = 1
          AND is_active = 1
        FOR UPDATE
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':teacher_id' => $teacherId]);

    $admin = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$admin) {
        throw new Exception('対象の管理者が見つからないか、すでに無効化されています。');
    }


    // 管理者を再有効化
    $sql = "
        UPDATE teachers
        SET is_admin = 1
        WHERE teacher_id = :teacher_id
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
        'teacher_name' => $admin['teacher_name']
    ];

    // 管理者の再有効化を監査ログに記録
    insertAuditLog(
        $pdo,
        $operatorId,
        'UPDATE',
        '管理者を再有効化',
        json_encode($params, JSON_UNESCAPED_UNICODE),
        $affectedRows
    );

    $pdo->commit();
    sendResponse(true, '管理者を再有効化しました。');
} catch (PDOException $e) {

    error_log('管理者再有効化エラー：' . $e->getMessage());

    sendResponse(
        false,
        '管理者の再有効化に失敗しました。',
        500
    );
}
