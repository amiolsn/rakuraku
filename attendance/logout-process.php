
<?php
session_start();
// データベース接続
require_once 'db.php';
require_once 'functions/func_audit_log.php';


// POST以外からのアクセスを拒否
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: login-input.php');
    exit;
}

// ログインしていない場合
if (!isset($_SESSION['user'])) {
    header('Location: login-input.php');
    exit;
}

// ログインユーザーIDを取得
$userId = (int)$_SESSION['user']['user_id'];

// ログアウトを監査ログに記録
insertAuditLog(
    $pdo,
    $userId,
    'LOGOUT',
    'ログアウト',
    json_encode(
        ['login_id' => $_SESSION['user']['login_id']],
        JSON_UNESCAPED_UNICODE
    )
);


// セッション情報を破棄
$_SESSION = [];
session_destroy();

// ログイン画面へ移動
header('Location: login-input.php');
exit;
?>