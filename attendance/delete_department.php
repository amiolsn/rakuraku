
<?php
// delete_department.php 学科無効化API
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

// 科目IDを取得
$departmentId = $data['id'] ?? '';

if (
    (!is_string($departmentId) && !is_int($departmentId))
    || !ctype_digit((string)$departmentId)
    || (int)$departmentId <= 0
) {
    sendResponse(false, '学科IDが正しくありません。', 400);
}

try {
    // トランザクション開始
    $pdo->beginTransaction();

    // 無効化対象の学科情報を取得
    $selectSql = $pdo->prepare("
        SELECT department_id, department_name
        FROM department
        WHERE department_id = :department_id
          AND is_active = 1
        FOR UPDATE
    ");

    $selectSql->execute([
        ':department_id' => $departmentId
    ]);

    $department = $selectSql->fetch(PDO::FETCH_ASSOC);

    // 対象の学科が見つからない場合
    if (!$department) {
        $pdo->rollBack();

        sendResponse(
            false,
            '対象の学科が見つからないか、すでに無効化されています。',
            404
        );
    }

    // 学科を無効化
    $sql = "
        UPDATE department
        SET is_active = 0
        WHERE department_id = :department_id
          AND is_active = 1
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':department_id' => $departmentId
    ]);

    // 実際に変更された行数を取得
    $affectedRows = $stmt->rowCount();

    // 操作したユーザーIDを取得
    $operatorId = (int)$_SESSION['user']['user_id'];

    $params = [
        'department_id' => $departmentId,
        'department_name' => $department['department_name']
    ];

    // 学科の無効化を監査ログに記録
    insertAuditLog(
        $pdo,
        $operatorId,
        'UPDATE',
        '学科を無効化',
        json_encode($params, JSON_UNESCAPED_UNICODE),
        $affectedRows
    );

    // 更新と監査ログを確定
    $pdo->commit();

    sendResponse(true, '学科を無効化しました。');
} catch (PDOException $e) {

    error_log('学科無効化エラー：' . $e->getMessage());

    sendResponse(
        false,
        '学科の無効化に失敗しました。',
        500
    );
}
