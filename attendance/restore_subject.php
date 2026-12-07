
<?php
// restore_subject.php 科目再有効化API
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
$subjectId = $data['id'] ?? '';

if (
    (!is_string($subjectId) && !is_int($subjectId))
    || !ctype_digit((string)$subjectId)
    || (int)$subjectId <= 0
) {
    sendResponse(false, '科目番号が正しくありません。', 400);
}

try {

    // トランザクション開始
    $pdo->beginTransaction();

    // 無効化対象の科目情報を取得
    $selectSql = $pdo->prepare("
        SELECT subject_id, subject_name
        FROM subjects
        WHERE subject_id = :subject_id
          AND is_active = 1
        FOR UPDATE
    ");

    $selectSql->execute([
        ':subject_id' => $subjectId
    ]);

    $subject = $selectSql->fetch(PDO::FETCH_ASSOC);

    // 対象の科目が見つからない場合
    if (!$subject) {
        $pdo->rollBack();

        sendResponse(
            false,
            '対象の科目が見つからないか、すでに無効化されています。',
            404
        );
    }


    // 科目を再有効化
    $sql = "
        UPDATE subjects
        SET is_active = 1
        WHERE subject_id = :subject_id
          AND is_active = 0
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':subject_id' => $subjectId
    ]);

    // 実際に変更された行数を取得
    $affectedRows = $stmt->rowCount();

    // 操作したユーザーIDを取得
    $operatorId = (int)$_SESSION['user']['user_id'];

    $params = [
        'subject_id' => $subjectId,
        'subject_name' => $subject['subject_name']
    ];

    // 科目の再有効化を監査ログに記録
    insertAuditLog(
        $pdo,
        $operatorId,
        'UPDATE',
        '科目を再有効化',
        json_encode($params, JSON_UNESCAPED_UNICODE),
        $affectedRows
    );

    $pdo->commit();

    sendResponse(true, '科目を再有効化しました。');
} catch (PDOException $e) {

    error_log('科目再有効化エラー：' . $e->getMessage());

    sendResponse(
        false,
        '科目の再有効化に失敗しました。',
        500
    );
}
