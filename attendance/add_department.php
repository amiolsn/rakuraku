
<?php

header('Content-Type: application/json; charset=UTF-8');

require_once 'db.php';
require_once 'auth.php';
require_once 'functions.php';

try {

    // JavaScriptから送られてきたJSONデータを受信
    $rawInput = file_get_contents('php://input');
    $data = json_decode($rawInput, true);

    // データの存在チェック
    if (!is_array($data)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => '送信データが不正です。'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 入力値を取得
    $departmentId = trim((string)($data['department_id'] ?? ''));
    $departmentName = trim($data['department_name'] ?? '');
    //filter_var()PHPに用意されている関数で、値が指定した形式に合っているか検証できる
    $gradeCount = filter_var(
        $data['grade_count'] ?? null,
        FILTER_VALIDATE_INT
    );
    $courseRequirements = $data['course_requirements'] ?? null;

    // 基本項目の入力チェック
    if (
        $departmentId === '' ||
        !ctype_digit($departmentId) ||
        $departmentName === '' ||
        $gradeCount === false ||
        $gradeCount === null ||
        $gradeCount < 0 ||
        $gradeCount > 2
    ) {
        throw new InvalidArgumentException('入力内容を確認してください。');
    }

    // 終了要件の必要件数
    $expectedCount = ($gradeCount === 0) ? 1 : $gradeCount;

    // 終了要件の入力チェック
    if (
        !is_array($courseRequirements) ||
        count($courseRequirements) !== $expectedCount
    ) {
        throw new InvalidArgumentException('終了要件の入力内容が不正です。');
    }

    foreach ($courseRequirements as $index => $requirement) {

        if (!is_array($requirement)) {
            throw new InvalidArgumentException('終了要件の形式が不正です。');
        }

        $grade = filter_var(
            $requirement['grade'] ?? null,
            FILTER_VALIDATE_INT
        );

        $totalHours = filter_var(
            $requirement['total_training_hours'] ?? null,
            FILTER_VALIDATE_INT
        );

        $maxAbsenceHours = filter_var(
            $requirement['max_absence_hours'] ?? null,
            FILTER_VALIDATE_INT
        );

        // 正しいgradeを設定
        $expectedGrade = ($gradeCount === 0) ? 1 : $index + 1;

        if (
            $grade !== $expectedGrade  ||
            $totalHours === false ||
            $totalHours === null ||
            $totalHours < 1 ||
            $maxAbsenceHours === false ||
            $maxAbsenceHours === null ||
            $maxAbsenceHours < 0 ||
            $maxAbsenceHours > $totalHours
        ) {
            throw new InvalidArgumentException('終了要件の数値を確認してください。');
        }

        // 検証済みの数値に統一
        $courseRequirements[$index] = [
            'grade' => $grade,
            'total_training_hours' => $totalHours,
            'max_absence_hours' => $maxAbsenceHours
        ];
    }

    // 学科アカウントのユーザータイプID
    $departmentUsertypeId = 1;

    // 初期パスワードをランダムに生成
    $initialPassword = bin2hex(random_bytes(8));
    $passwordHash = 'password';

    // usersとdepartmentへの登録をまとめる
    $pdo->beginTransaction();

    /*
     * users.user_idを採番
     * 現在の最大IDに1を加える
     */
    $stmtMax = $pdo->query("
        SELECT user_id
        FROM users
        ORDER BY user_id DESC
        LIMIT 1
        FOR UPDATE
    ");

    $maxUserId = $stmtMax->fetchColumn();
    $userId = ($maxUserId === false) ? 1 : (int)$maxUserId + 1;

    // usersへ登録
    $stmtUser = $pdo->prepare("
        INSERT INTO users
            (user_id, usertype_id, login_id, password)
        VALUES
            (:user_id, :usertype_id, :login_id, :password)
    ");

    $loginId = 'dept' . $departmentId;

    $stmtUser->execute([
        ':user_id' => $userId,
        ':usertype_id' => $departmentUsertypeId,
        ':login_id' => $loginId,
        ':password' => $passwordHash
    ]);


    // departmentへ登録
    $stmtDepartment = $pdo->prepare("
        INSERT INTO department
            (department_id, user_id, department_name)
        VALUES
            (:department_id, :user_id, :department_name)
    ");

    $stmtDepartment->execute([
        ':department_id' => $departmentId,
        ':user_id' => $userId,
        ':department_name' => $departmentName
    ]);

    // course_requirementsへ登録
    $stmtRequirement = $pdo->prepare("
        INSERT INTO course_requirements
            (department_id, grade, total_training_hours, max_absence_hours)
        VALUES
            (:department_id, :grade, :total_training_hours, :max_absence_hours)
    ");

    foreach ($courseRequirements as $requirement) {

        $stmtRequirement->execute([
            ':department_id' => $departmentId,
            ':grade' => $requirement['grade'],
            ':total_training_hours' => $requirement['total_training_hours'],
            ':max_absence_hours' => $requirement['max_absence_hours']
        ]);
    }

    // 操作したユーザーIDを取得
    $operatorId = (int)$_SESSION['user']['user_id'];

    $params = [
        'department_id' => $departmentId,
        'user_id' => $userId,
        'department_name' => $departmentName
    ];

    // 学科情報の新規登録を監査ログに記録
    insertAuditLog(
        $pdo,
        $operatorId,
        'INSERT',
        '学科情報を新規登録',
        json_encode($params, JSON_UNESCAPED_UNICODE),
        2 + count($courseRequirements)
    );

    // 登録を確定
    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => '学科情報と終了要件を新規登録しました。'
    ], JSON_UNESCAPED_UNICODE);
} catch (InvalidArgumentException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('学科登録エラー：' . $e->getMessage());

    if ($e->getCode() === '23000') {
        http_response_code(409);
        $message = '学科番号またはアカウント情報が重複しています。';
    } else {
        http_response_code(500);
        $message = 'データベースへの登録に失敗しました。';
    }

    echo json_encode([
        'success' => false,
        'message' => $message
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('学科登録処理エラー：' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => '学科登録処理中にエラーが発生しました。'
    ], JSON_UNESCAPED_UNICODE);
}
