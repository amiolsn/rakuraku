<?php
// audit_log_detail.php
// 監査ログの詳細表示

require_once 'db.php';
require_once 'auth.php';
require_once 'functions.php';

//URLから監査ログIDを取得
$logId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$logId || $logId <= 0) {
    exit('不正なアクセスです');
}

//監査ログを1件取得
$sql = "
    SELECT
        audit_logs.*,
        users.login_id
    FROM audit_logs
    LEFT JOIN users
        ON audit_logs.user_id = users.user_id
    WHERE audit_logs.id = :id
";

$stmt = $pdo->prepare($sql);
$stmt->execute([
    ':id' => $logId
]);

$log = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$log) {
    exit('指定された監査ログが見つかりません');
}

//HTML出力用のエスケープ関数
function h($value): string
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

//query_paramsをJSONとして整形
$params = json_decode($log['query_params'], true);

if (json_last_error() === JSON_ERROR_NONE && is_array($params)) {
    $queryParams = json_encode(
        $params,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
    );
} else {
    $queryParams = $log['query_params'];
}
?>

<!DOCTYPE html>
<html lang="ja">

<head>
    <meta charset="UTF-8">
    <title>監査ログ詳細</title>
</head>

<body>

    <h2>監査ログ詳細</h2>

    <table border="1">
        <tr>
            <th>ログID</th>
            <td><?= h($log['id']) ?></td>
        </tr>
        <tr>
            <th>実行日時</th>
            <td><?= h($log['timestamp']) ?></td>
        </tr>
        <tr>
            <th>実行者</th>
            <td><?= h($log['login_id'] ?? '不明') ?></td>
        </tr>
        <tr>
            <th>操作種別</th>
            <td><?= h($log['action_type']) ?></td>
        </tr>
        <tr>
            <th>操作内容</th>
            <td><?= h($log['query_text']) ?></td>
        </tr>
        <tr>
            <th>対象データ</th>
            <td>
                <pre><?= h($queryParams) ?></pre>
            </td>
        </tr>
        <tr>
            <th>処理件数</th>
            <td><?= h($log['affected_rows']) ?> 件</td>
        </tr>
        <tr>
            <th>IPアドレス</th>
            <td><?= h($log['ip_address']) ?></td>
        </tr>
    </table>

    <a href="audit_log.php">監査ログ一覧に戻る</a>
</body>

</html>