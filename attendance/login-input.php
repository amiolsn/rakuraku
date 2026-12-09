<?php
session_start();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    //ログイン認証成功後を想定
    unset($_SESSION['user']);

    // 共通設定の読込
    require_once 'db.php';
    require_once 'functions/func_audit_log.php';

    $sql = $pdo->prepare('
     SELECT 
        users.*, 
        usertype.usertype_name, 
        students.student_id,
        COALESCE(teachers.department_id, department.department_id, students.department_id) AS department_id,
        COALESCE(department.department_name, teacher_department.department_name, student_department.department_name) AS department_name,
        COALESCE(teachers.teacher_name, department.department_name, students.student_name) AS user_name,
        teachers.is_admin
     FROM users 
     JOIN usertype 
        ON users.usertype_id = usertype.usertype_id
     LEFT JOIN department
        ON users.user_id = department.user_id
    LEFT JOIN teachers
    ON users.user_id = teachers.user_id

-- 教員の所属学科を取得
LEFT JOIN department AS teacher_department
    ON teachers.department_id = teacher_department.department_id

LEFT JOIN students
    ON users.user_id = students.user_id

LEFT JOIN department AS student_department
    ON students.department_id = student_department.department_id
     WHERE users.login_id = ? 
     AND users.password = ? 
     AND users.is_active = 1
     AND (
    users.usertype_id <> 3
    OR students.status = 1
)
     ');

    $sql->execute([
        $_POST['login'] ?? '',
        $_POST['password'] ?? ''
    ]);

    $row = $sql->fetch();


    if ($row) {
        $_SESSION['user'] = [
            'user_id'         => $row['user_id'],
            'password'        => $row['password'],
            'usertype_id'     => $row['usertype_id'],
            'usertype_name'   => $row['usertype_name'],
            'login_id'        => $row['login_id'],
            'student_id'      => $row['student_id'] !== null ? (int)$row['student_id'] : null,
            'department_id'   => $row['department_id'],
            'department_name' => $row['department_name'],
            'user_name'       => $row['user_name'],
            'is_admin'        => (int)($row['is_admin'] ?? '0'),
        ];

        // ログイン成功を監査ログに記録
        insertAuditLog(
            $pdo,
            (int)$row['user_id'],
            'LOGIN',
            'ログイン成功',
            json_encode(
                ['login_id' => $row['login_id']],
                JSON_UNESCAPED_UNICODE
            )
        );

        if ($row['usertype_id'] == 1 || $row['usertype_id'] == 2) {
            header('Location: input.php');
            exit;
        } elseif ($row['usertype_id'] == 3) {
            header('Location: student_summary.php');
            exit;
        }
    } else {

        // ログイン失敗を監査ログに記録
        insertAuditLog(
            $pdo,
            null,
            'LOGIN_FAILED',
            'ログイン失敗',
            json_encode(
                ['login_id' => $_POST['login'] ?? ''],
                JSON_UNESCAPED_UNICODE
            )
        );

        $error = 'ログインIDまたはパスワードが正しくありません。';
    }
}

?>


<?php
// データベース接続
require_once 'db.php';

?>
<!DOCTYPE html>
<html lang="ja">

<head>
    <meta charset="UTF-8">
    <title>らくらく出席簿 - 出欠入力</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/login.css">

</head>

<body>
    <?php require_once 'components/header.php'; ?>
    <div id="wrapper">

        <div id="today">
            <span>
                <?= date('Y/m/d') ?>
                （<?= ['日', '月', '火', '水', '木', '金', '土'][date('w')] ?>）
            </span>


        </div>

        <main>
            <div id="title-flex">
                <h1>ログイン</h1>

            </div>
            <?php if (isset($error)): ?>
                <p class="error">
                    <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                </p>
            <?php endif; ?>
            <form action="login-input.php" method="post">
                <p>ログインID<br><input type="text" name="login"></p><br>
                <p>パスワード<br><input type="password" name="password"></p><br>
                <input type="submit" value="ログイン" class="submit-btn">
            </form>
        </main>
    </div>
</body>

</html>