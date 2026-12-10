<?php

//add_student.php
header('Content-Type: application/json; charset=UTF-8');

require_once 'db.php';
require_once 'auth.php';
require_once 'functions.php';
require_once 'student_number.php';

try {

    // JavaScriptから送られてきたJSONデータを受信
    $rawInput = file_get_contents('php://input');

    $data = json_decode($rawInput, true);

    // データの存在チェック
    if (!is_array($data)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => '送信データが不正です。']);
        exit;
    }



    // ※ 実際の管理者判定用セッション項目に置き換える
    $isLoggedInAdmin =
        (int)($_SESSION['user']['is_admin'] ?? 0) === 1;

    // 学科アカウントはログイン中の学科IDを使用する
    // 管理者は登録対象の学科IDを指定する
    if ($isLoggedInAdmin) {
        $departmentId = $data['department_id'] ?? null;
    } else {
        $departmentId = $_SESSION['user']['department_id'] ?? null;
    }


    // 学科IDの確認 //追加
    if (
        $departmentId === null ||
        $departmentId === '' ||
        !ctype_digit((string)$departmentId) ||
        (int)$departmentId <= 0
    ) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => '学科を選択してください。'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $departmentId = (int)$departmentId;


    //入力値を取得
    $entryYear = trim((string)($data['entry_year'] ?? ''));
    $studentName = trim($data['student_name'] ?? '');
    $grade = trim((string)($data['grade'] ?? ''));
    $studentGroup = trim((string)($data['student_group'] ?? ''));
    $status = (string)($data['status'] ?? '');
    $halfPeriod = $data['half_period'] ?? null;

    //必要項目の確認
    if (
        !preg_match('/^\d{4}$/', $entryYear) ||
        (int)$entryYear < 2000 ||
        $studentName === '' ||
        !ctype_digit($grade) ||
        (int)$grade < 1 ||
        !in_array($status, ['0', '1'], true)
    ) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => '入力内容を確認してください。'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $entryYear = (int)$entryYear;

    global $departmentCourseTypes;

    if (!isset($departmentCourseTypes[$departmentId])) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => '学科の課程情報が設定されていません。'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $courseType = $departmentCourseTypes[$departmentId];

    // 半年課程の場合は前期・後期を必須にする
    if ($courseType === 'half_year') {

        if (!in_array($halfPeriod, ['first_half', 'second_half'], true)) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => '入学時期を選択してください。'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
    } else {
        // 半年課程以外では入学時期を使用しない
        $halfPeriod = null;
    }


    // 学科の修業年限を取得し、学年を検証
    $stmtYears = $pdo->prepare("
        SELECT MAX(grade)
        FROM course_requirements
        WHERE department_id = ?
    ");
    $stmtYears->execute([$departmentId]);
    $years = (int)$stmtYears->fetchColumn();

    if ((int)$grade > $years || $years === 0) {
        http_response_code(400);
        throw new RuntimeException('学年が正しくありません。');
    }


    $studentUsertypeId = 3;

    // 初期パスワード（仮）：生徒ごとにランダムに生成
    $initialPassword = bin2hex(random_bytes(8));
    // $passwordHash = password_hash($initialPassword, PASSWORD_DEFAULT);
    $passwordHash = 'password123';

    //usersとstudentsへの登録をまとめる
    $pdo->beginTransaction();

    // 同じ学科への同時登録による番号重複を防ぐため、学科行をロック
    $stmtLock = $pdo->prepare("
    SELECT department_id
    FROM department
    WHERE department_id = ?
    FOR UPDATE
");
    $stmtLock->execute([$departmentId]);

    if (!$stmtLock->fetchColumn()) {
        throw new RuntimeException('登録対象の学科が存在しません。');
    }

    // 学籍番号を自動生成
    $studentId = generateStudentId(
        $pdo,
        $departmentId,
        $entryYear,
        $halfPeriod
    );

    // user_idの次の番号を取得
    $stmtMax = $pdo->query("
    SELECT MAX(user_id)
    FROM users
");

    $maxUserId = $stmtMax->fetchColumn();

    $nextUserId = ($maxUserId === false || $maxUserId === null)
        ? 1
        : (int)$maxUserId + 1;

    // usersへ登録
    $stmtUser = $pdo->prepare("
    INSERT INTO users
        (user_id, usertype_id, login_id, password)
    VALUES
        (:user_id, :usertype_id, :login_id, :password)
");

    $stmtUser->execute([
        ':user_id' => $nextUserId,
        ':usertype_id' => $studentUsertypeId,
        ':login_id' => $studentId,
        ':password' => $passwordHash
    ]);

    // 登録したuser_idを取得
    $userId = $nextUserId;


    //studentsへ登録
    $stmtStudent = $pdo->prepare("
    INSERT into students
        (student_id,  department_id, user_id, student_name, grade, student_group, status)
    VALUES
        (:student_id, :department_id, :user_id, :student_name, :grade, :student_group, :status)
");

    $stmtStudent->execute([
        ':student_id' => $studentId,
        ':department_id' => $departmentId,
        ':user_id' => $userId,
        ':student_name' => $studentName,
        ':grade' => (int)$grade,
        ':student_group' => $studentGroup === '' ? null : $studentGroup,
        ':status' => (int)$status
    ]);

    // 実際に変更された行数を取得
    $affectedRows = $stmtStudent->rowCount();

    // 操作したユーザーIDを取得
    $operatorId = (int)$_SESSION['user']['user_id'];

    $params = [
        'student_id' => $studentId,
        'department_id' => $departmentId,
        'user_id' => $userId,
        'entry_year' => $entryYear,       // 追加
        'half_period' => $halfPeriod,     // 追加
        'student_name' => $studentName,
        'grade' => (int)$grade,
        'student_group' => $studentGroup === '' ? null : $studentGroup,
        'status' => (int)$status
    ];

    // 生徒情報の新規登録を監査ログに記録
    insertAuditLog(
        $pdo,
        $operatorId,
        'INSERT',
        '生徒情報を新規登録',
        json_encode($params, JSON_UNESCAPED_UNICODE),
        $affectedRows
    );

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => '生徒情報を新規登録しました。'
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('生徒登録エラー：' . $e->getMessage());

    if ($e->getCode() === '23000') {
        http_response_code(409);
        $message = '学籍番号が重複しているか、登録内容に規約違反があります。';
    } else {
        http_response_code(500);
        $message = 'データベースへの登録に失敗しました。';
    }

    echo json_encode([
        'success' => false,
        'message' => $message
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable   $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('生徒登録エラー：' . $e->getMessage());


    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => '生徒登録処理中にエラーが発生しました。'
    ], JSON_UNESCAPED_UNICODE);
}
