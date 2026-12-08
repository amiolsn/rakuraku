
<?php
session_start();

header('Content-Type: application/json; charset=UTF-8');

require_once 'db.php';
require_once 'auth.php';
require_once 'functions.php';

// JavaScriptから送られてきたJSONデータを受信
$rawInput = file_get_contents('php://input');
$data = json_decode($rawInput, true);

// エラー応答用
function sendError(int $status, string $message): void
{
    http_response_code($status);
    echo json_encode([
        'success' => false,
        'message' => $message
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// JSONデータの確認
if (!is_array($data)) {
    sendError(400, '送信データが不正です。');
}

// 学科番号の確認
$department_id = filter_var(
    $data['department_id'] ?? null,
    FILTER_VALIDATE_INT
);

if ($department_id === false || $department_id <= 0) {
    sendError(400, '学科番号が不正です。');
}

// 学科情報の変更内容
$changes = $data['changes'] ?? [];

// 終了要件の変更内容
$courseRequirements = $data['course_requirements'] ?? [];

if (!is_array($changes) || !is_array($courseRequirements)) {
    sendError(400, '送信データが不正です。');
}

// 変更可能な学科情報
$allowedFields = [
    'department_name'
];

$updateData = [];

// 学科情報の入力チェック
foreach ($changes as $field => $value) {

    if (!in_array($field, $allowedFields, true)) {
        sendError(400, '更新できない項目が含まれています。');
    }

    if ($field === 'department_name') {
        $value = trim((string)$value);

        if ($value === '') {
            sendError(400, '学科名を入力してください。');
        }
    }

    $updateData[$field] = $value;
}

// 終了要件の入力チェック
$requirementData = [];
$allowedRequirementFields = [
    'total_training_hours',
    'max_absence_hours'
];

foreach ($courseRequirements as $requirement) {

    if (!is_array($requirement)) {
        sendError(400, '終了要件の送信データが不正です。');
    }

    $grade = filter_var(
        $requirement['grade'] ?? null,
        FILTER_VALIDATE_INT
    );

    if ($grade === false || $grade <= 0) {
        sendError(400, '学年が不正です。');
    }

    // 同じ学年が重複していないか確認
    if (isset($requirementData[$grade])) {
        sendError(400, '同じ学年の終了要件が重複しています。');
    }

    $gradeChanges = [];

    foreach ($requirement as $field => $value) {

        // grade以外の項目をチェック
        if ($field === 'grade') {
            continue;
        }

        if (!in_array($field, $allowedRequirementFields, true)) {
            sendError(400, '更新できない終了要件が含まれています。');
        }

        // 0以上の整数か確認
        $number = filter_var(
            $value,
            FILTER_VALIDATE_INT
        );

        if ($number === false || $number < 0) {
            sendError(400, '終了要件には0以上の整数を入力してください。');
        }

        $gradeChanges[$field] = $number;
    }

    if (empty($gradeChanges)) {
        sendError(400, '更新する終了要件がありません。');
    }

    $requirementData[$grade] = $gradeChanges;
}

// 何も変更されていない場合
if (empty($updateData) && empty($requirementData)) {
    sendError(400, '更新する項目がありません。');
}

try {

    $pdo->beginTransaction();

    // 更新前の学科情報を取得
    $stmtBefore = $pdo->prepare("
        SELECT department_name
        FROM department
        WHERE department_id = :department_id
        FOR UPDATE
    ");

    $stmtBefore->execute([
        ':department_id' => $department_id
    ]);

    $beforeData = $stmtBefore->fetch(PDO::FETCH_ASSOC);

    if (!$beforeData) {
        throw new Exception('更新対象の学科が見つかりません。');
    }

    // 監査ログ用の変更内容
    $changesForLog = [];

    // 学科情報を更新
    $affectedRows = 0;

    if (!empty($updateData)) {

        $setParts = [];

        foreach ($updateData as $field => $value) {
            $setParts[] = "$field = :$field";
        }

        $sql = "
            UPDATE department
            SET " . implode(', ', $setParts) . "
            WHERE department_id = :department_id
        ";

        $stmt = $pdo->prepare($sql);

        foreach ($updateData as $field => $value) {
            $stmt->bindValue(":$field", $value, PDO::PARAM_STR);
        }

        $stmt->bindValue(':department_id', $department_id, PDO::PARAM_INT);
        $stmt->execute();

        $affectedRows += $stmt->rowCount();

        foreach ($updateData as $field => $afterValue) {
            $changesForLog[$field] = [
                'before' => $beforeData[$field],
                'after' => $afterValue
            ];
        }
    }

    // 終了要件を更新
    $requirementChangesForLog = [];

    foreach ($requirementData as $grade => $gradeChanges) {

        // 更新前の終了要件を取得
        $stmtBeforeRequirement = $pdo->prepare("
            SELECT
                total_training_hours,
                max_absence_hours
            FROM course_requirements
            WHERE department_id = :department_id
              AND grade = :grade
            FOR UPDATE
        ");

        $stmtBeforeRequirement->execute([
            ':department_id' => $department_id,
            ':grade' => $grade
        ]);

        $beforeRequirement = $stmtBeforeRequirement->fetch(PDO::FETCH_ASSOC);

        if (!$beforeRequirement) {
            throw new Exception("{$grade}年の終了要件が見つかりません。");
        }

        // 変更後の値を組み立てる
        $afterRequirement = [
            'total_training_hours' =>
            (int)$beforeRequirement['total_training_hours'],
            'max_absence_hours' =>
            (int)$beforeRequirement['max_absence_hours']
        ];

        foreach ($gradeChanges as $field => $value) {
            $afterRequirement[$field] = $value;
        }

        // 最大欠席時間が総訓練時間を超えていないか確認
        if (
            $afterRequirement['max_absence_hours']
            > $afterRequirement['total_training_hours']
        ) {
            throw new InvalidArgumentException(
                "{$grade}年の最大欠席時間は総訓練時間以下にしてください。"
            );
        }

        // 更新する項目と値を組み立てる
        $setParts = [];

        foreach ($gradeChanges as $field => $value) {
            $setParts[] = "$field = :$field";
        }

        $sql = "
            UPDATE course_requirements
            SET " . implode(', ', $setParts) . "
            WHERE department_id = :department_id
              AND grade = :grade
        ";

        $stmt = $pdo->prepare($sql);

        foreach ($gradeChanges as $field => $value) {
            $stmt->bindValue(":$field", $value, PDO::PARAM_INT);
        }

        $stmt->bindValue(':department_id', $department_id, PDO::PARAM_INT);
        $stmt->bindValue(':grade', $grade, PDO::PARAM_INT);

        $stmt->execute();

        $affectedRows += $stmt->rowCount();

        // 終了要件の変更前・変更後を記録
        foreach ($gradeChanges as $field => $afterValue) {

            $requirementChangesForLog[$grade][$field] = [
                'before' => $beforeRequirement[$field],
                'after' => $afterValue
            ];
        }
    }

    // 操作したユーザーID
    $operatorId = (int)$_SESSION['user']['user_id'];

    // 監査ログに記録するデータ
    $params = [
        'department_id' => $department_id,
        'department_name' => $beforeData['department_name'],
        'changes' => $changesForLog,
        'course_requirements' => $requirementChangesForLog
    ];

    insertAuditLog(
        $pdo,
        $operatorId,
        'UPDATE',
        '学科情報・終了要件を更新',
        json_encode($params, JSON_UNESCAPED_UNICODE),
        $affectedRows
    );

    // トランザクションを確定
    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => '学科情報を更新しました。'
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    if ($e instanceof InvalidArgumentException) {
        sendError(400, $e->getMessage());
    }

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'データベースの更新に失敗しました。'
    ], JSON_UNESCAPED_UNICODE);
}
