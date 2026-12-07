<?php
require_once 'db.php';
require_once 'auth.php';
require_once 'functions.php';

//追加：JSON形式で返す
header('Content-Type: application/json; charset=UTF-8');

try {
    $userId = $_SESSION['user']['user_id'] ?? null;

    // ログイン確認
    if (!$userId) {
        http_response_code(401);
        echo json_encode([
            'success' => false,
            'message' => 'ユーザー情報を取得できませんでした。再度ログインしてください。'
        ]);
        exit;
    }

    // フォームから送信されたパスワードを取得
    $password = $_POST['new-password'] ?? '';
    $currentPassword = $_POST['current-password'] ?? '';

    // 未入力チェック
    if (empty($currentPassword) || empty($password)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => '現在のパスワードと新しいパスワードを入力してください。'
        ]);
        exit;
    }

    // 現在のパスワードをDBから取得
    $stmtCheck = $pdo->prepare('
        SELECT password
        FROM users
        WHERE user_id = :user_id
    ');
    $stmtCheck->execute([':user_id' => $userId]);
    $user = $stmtCheck->fetch(PDO::FETCH_ASSOC);


    // 現在のパスワードが正しいか確認
    if (!$user || $user['password'] !== $currentPassword) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => '現在のパスワードが正しくありません。'
        ]);
        exit;
    }
    $pdo->beginTransaction();

    // 新しいパスワードに更新
    $stmtUser = $pdo->prepare('
        UPDATE users
        SET password = :password
        WHERE user_id = :user_id
    ');
    $stmtUser->execute([
        ':user_id' => $userId,
        ':password' => $password
    ]);

    // 実際に変更された行数を取得
    $affectedRows = $stmtUser->rowCount();



    // 操作したユーザーIDを取得
    $operatorId = (int)$_SESSION['user']['user_id'];

    $params = [
        'user_id' => $userId,
        'password_changed' => true
    ];

    // 生徒の更新を監査ログに記録
    insertAuditLog(
        $pdo,
        $operatorId,
        'UPDATE',
        'パスワードを更新',
        json_encode($params, JSON_UNESCAPED_UNICODE),
        $affectedRows
    );

    $pdo->commit();

    // 更新成功
    echo json_encode([
        'success' => true
    ]);
    exit;
} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('パスワード変更エラー：' . $e->getMessage());

    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'パスワードの変更に失敗しました。時間をおいて再度お試しください。'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
