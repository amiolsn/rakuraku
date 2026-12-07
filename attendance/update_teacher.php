<?php
session_start();


header('Content-Type: application/json; charset=UTF-8');

require_once 'db.php';
require_once 'functions.php';
// JavaScriptから送られてきたJSONデータを受信
$rawInput = file_get_contents('php://input');

error_log('update_teacher.php に到達しました');
error_log('受信データ: ' . $rawInput);

$data = json_decode($rawInput, true);

// データの存在チェック
if (
    !is_array($data) ||
    empty($data['teacher_id']) ||
    empty($data['changes']) ||
    !is_array($data['changes'])
) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => '送信データが不正です。']);
    exit;
}


$teacher_id = $data['teacher_id']; //学籍番号
$changes = $data['changes'];

$allowdFields = [
    'teacher_name'
];

//変更内容をチェック
$updateData = [];

foreach ($changes as $field => $value) {
    if (!in_array($field, $allowdFields, true)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => '更新できない項目が含まれています。'
        ]);
        exit;
    }

    //名前はNOTNULL
    if ($field === 'teacher_name') {
        $value = trim((string)$value);

        if ($value === '') {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => '教員名を入力してください。'
            ]);
            exit;
        }
    }

    $updateData[$field] = $value;
}

error_log(
    'updateData: ' . var_export($updateData, true)
);

if (empty($updateData)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => '更新する項目がありません。'
    ]);
    exit;
}


try {
    $pdo->beginTransaction();

    // 更新前の教員情報を取得
    $stmtBefore = $pdo->prepare("
        SELECT teacher_name
        FROM teachers
        WHERE teacher_id = :teacher_id
        FOR UPDATE
    ");

    $stmtBefore->execute([
        ':teacher_id' => $teacher_id
    ]);

    $beforeData = $stmtBefore->fetch(PDO::FETCH_ASSOC);

    if (!$beforeData) {
        throw new Exception('更新対象の生徒が見つかりません。');
    }

    //更新する項目と値を組み立てる
    $setParts = [];
    foreach ($updateData as $field => $value) {
        $setParts[] = "$field = :$field";
    }


    $sql = "
        UPDATE teachers
        SET " . implode(', ', $setParts) . "
        WHERE teacher_id = :teacher_id
    ";

    $stmt  = $pdo->prepare($sql);

    //更新する項目の値を設定
    foreach ($updateData as $field => $value) {
        if ($value === null) {
            $stmt->bindValue(":$field", null, PDO::PARAM_NULL);
        } else {
            $stmt->bindValue(":$field", $value, PDO::PARAM_STR);
        }
    }

    $stmt->bindValue(':teacher_id', $teacher_id);
    $stmt->execute();

    // 実際に変更された行数を取得
    $affectedRows = $stmt->rowCount();

    // 変更前・変更後の値をまとめる
    $changesForLog = [];

    foreach ($updateData as $field => $afterValue) {
        $changesForLog[$field] = [
            'before' => $beforeData[$field],
            'after' => $afterValue
        ];
    }

    // 操作したユーザーIDを取得
    $operatorId = (int)$_SESSION['user']['user_id'];

    $params = [
        'teacher_id' => $teacher_id,
        'teacher_name' => $beforeData['teacher_name'],
        'changes' => $changesForLog
    ];

    // 教員の更新を監査ログに記録
    insertAuditLog(
        $pdo,
        $operatorId,
        'UPDATE',
        '教員情報を更新',
        json_encode($params, JSON_UNESCAPED_UNICODE),
        $affectedRows
    );

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => '教員情報を更新しました。'
    ]);
} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(500);

    error_log($e->getMessage());

    echo json_encode([
        'success' => false,
        'message' => 'データベースの更新に失敗しました。'
    ], JSON_UNESCAPED_UNICODE);
}
