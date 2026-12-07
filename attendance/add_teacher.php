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


    if (
        $departmentId === null ||
        !is_numeric($departmentId) ||
        (int)$departmentId <= 0
    ) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => '学科情報を取得できません。'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }


    //入力値を取得
    $teacherId = trim($data['teacher_id'] ?? '');
    $teacherName = trim($data['teacher_name'] ?? '');
    $isAdmin = (int)($data['is_admin'] ?? 0);


    // 管理者フラグの値をチェック
    if (!in_array($isAdmin, [0, 1], true)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => '管理者フラグが不正です。'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    //必要項目の確認
    if (
        $teacherId === '' ||
        $teacherName === ''
    ) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => '入力内容を確認してください。'
        ]);
        exit;
    }


    // 学科アカウントから管理者は作成できない
    if (!$isLoggedInAdmin && $isAdmin === 1) {
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'message' => '管理者を登録する権限がありません。'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }






    $pdo->beginTransaction();


    // 一般教員はusersに登録しない
    // 管理者教員のみusersにも登録する
    $userId = null;

    //管理者フラグが1なら管理者として登録するためusersにもusertype=2として登録しなければならないが、学科アカウントでは管理者を作成することはできない。このコードを部品として管理者アカウントで教員を作る場合に管理者フラグについてが必要になる

    if ($isAdmin === 1) {

        //変更：管理者共通の初期パスワード（平文で保存）
        $initialPassword = 'password123';

        $stmtUser = $pdo->prepare("
        INSERT INTO users
            (usertype_id, login_id, password)
        VALUES
            (:usertype_id, :login_id, :password)
    ");

        $stmtUser->execute([
            //変更：管理者のユーザー種別ID
            ':usertype_id' => 2,
            ':login_id' => $teacherId,
            ':password' => $initialPassword
        ]);

        // 自動採番されたuser_idを取得
        $userId = $pdo->lastInsertId();
    }



    //studentsへ登録
    $stmtTeacher  = $pdo->prepare("
    INSERT into teachers
        (teacher_id,  teacher_name, is_admin, user_id, department_id)
    VALUES
        (:teacher_id, :teacher_name, :is_admin, :user_id, :department_id)
");

    $stmtTeacher->execute([
        ':teacher_id' => $teacherId,
        ':teacher_name' => $teacherName,
        ':is_admin' => $isAdmin,
        ':user_id' => $userId,
        ':department_id' => $departmentId
    ]);

    // 実際に変更された行数を取得
    $affectedRows = $stmtTeacher->rowCount();

    // 操作したユーザーIDを取得
    $operatorId = (int)$_SESSION['user']['user_id'];

    $params = [
        'teacher_id' => $teacherId,
        'teacher_name' => $teacherName,
        'is_admin' => $isAdmin,
        'user_id' => $userId,
        'department_id' => (int)$departmentId
    ];

    // 教員情報の新規登録を監査ログに記録
    insertAuditLog(
        $pdo,
        $operatorId,
        'INSERT',
        '教員情報を新規登録',
        json_encode($params, JSON_UNESCAPED_UNICODE),
        $affectedRows
    );

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => '教員情報を新規登録しました。'
    ], JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('教員登録エラー：' . $e->getMessage());

    if ($e->getCode() === '23000') {
        http_response_code(409);
        $message = '教員番号が重複しているか、登録内容に規約違反があります。';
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
    error_log('教員登録エラー：' . $e->getMessage());


    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => '教員登録処理中にエラーが発生しました。'
    ], JSON_UNESCAPED_UNICODE);
}
