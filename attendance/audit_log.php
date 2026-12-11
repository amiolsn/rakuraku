<?php

/**
 * 監査ログ一覧画面
 *
 * 【処理一覧】
 * 1. データベース・認証関連ファイルの読み込み
 * 2. 管理者権限の取得
 * 3. 監査ログの取得
 * 4. 検索条件の表示
 * 5. 監査ログ一覧の表示
 * 6. 監査ログ詳細画面へのリンク表示
 */


// データベース接続
require_once 'db.php';
require_once 'auth.php';
require_once 'functions.php';

// 管理者かどうかを取得 //追加
$is_admin = (int)$_SESSION['user']['is_admin'] === 1;

$audit_log = getAuditLogs($pdo);


?>

<!DOCTYPE html>
<html lang="ja">

<head>
    <meta charset="UTF-8">
    <title>らくらく出席簿 - 監査ログ</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/audit_log.css">
</head>

<body class="audit-log-page">
    <!-- ヘッダー -->
    <?php require_once 'components/header.php'; ?>

    <div class="audit-log-search">
        <form method="GET" action="audit_log.php">
            <table class="management-table search-table" id="audit-log-table">
                <tbody>
                    <tr>
                        <th>実行者</th>
                        <td>
                            <input
                                type="text"
                                name="user"
                                placeholder="ユーザー名・ユーザーID"
                                value="<?= htmlspecialchars($_GET['user'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                        </td>


                        <th>操作対象</th>
                        <td>
                            <input
                                type="text"
                                name="target"
                                placeholder="操作対象を入力"
                                value="<?= htmlspecialchars($_GET['target'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                        </td>

                        <th>操作内容</th>
                        <td>
                            <input
                                type="text"
                                name="operation"
                                placeholder="操作内容を入力"
                                value="<?= htmlspecialchars($_GET['operation'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                        </td>


                        <th>操作種別</th>
                        <td>
                            <select name="action_type">
                                <option value="">すべて</option>
                                <option value="INSERT" <?= ($_GET['action_type'] ?? '') === 'INSERT' ? 'selected' : '' ?>>INSERT</option>
                                <option value="UPDATE" <?= ($_GET['action_type'] ?? '') === 'UPDATE' ? 'selected' : '' ?>>UPDATE</option>
                                <option value="UPSERT" <?= ($_GET['action_type'] ?? '') === 'UPSERT' ? 'selected' : '' ?>>UPSERT</option>
                                <option value="DELETE" <?= ($_GET['action_type'] ?? '') === 'DELETE' ? 'selected' : '' ?>>DELETE</option>
                                <option value="SELECT" <?= ($_GET['action_type'] ?? '') === 'SELECT' ? 'selected' : '' ?>>SELECT</option>
                                <option value="LOGIN" <?= ($_GET['action_type'] ?? '') === 'LOGIN' ? 'selected' : '' ?>>ログイン</option>
                                <option value="LOGOUT" <?= ($_GET['action_type'] ?? '') === 'LOGOUT' ? 'selected' : '' ?>>ログアウト</option>
                                <option value="LOGIN_FAILED" <?= ($_GET['action_type'] ?? '') === 'LOGIN_FAILED' ? 'selected' : '' ?>>ログイン失敗</option>
                            </select>
                        </td>
                    </tr>

                    <tr>
                        <th>開始日時</th>
                        <td>
                            <input
                                type="datetime-local"
                                name="start_date"
                                class="audit-date-input"
                                value="<?= htmlspecialchars($_GET['start_date'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                        </td>

                        <th>終了日時</th>
                        <td>
                            <input
                                type="datetime-local"
                                name="end_date"
                                class="audit-date-input"
                                value="<?= htmlspecialchars($_GET['end_date'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                        </td>

                        <th>IPアドレス</th>
                        <td>
                            <input
                                type="text"
                                name="ip_address"
                                placeholder="IPアドレスを入力"
                                value="<?= htmlspecialchars($_GET['ip_address'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                        </td>

                        <!-- 移動したいけどCSSが崩れる -->
                        <!-- 検索ボタン -->
                        <th></th>
                        <td>
                            <div class="table-actions search-actions">
                                <button type="submit">検索</button>
                                <button type="button" id="clear-btn" class="clear-btn">
                                    クリア
                                </button>
                            </div>
                        </td>

                    </tr>
                </tbody>
            </table>

            <!-- <div class="table-actions search-actions" id="serch-btn">
                <button type="submit">検索</button>
                <button type="button" id="clear-btn" class="clear-btn">クリア</button>
            </div> -->
        </form>
    </div>

    <?php $logCount = count($audit_log); ?>
    <div class="result-count">
        検索結果：<?= $logCount ?>件
    </div>
    <div class="audit-log-heading">
        <h2>監査ログ一覧</h2>

        <div id="today">
            <span>
                <?= date('Y/m/d') ?>
                （<?= ['日', '月', '火', '水', '木', '金', '土'][date('w')] ?>）
            </span>
        </div>
    </div>
    <div class="table_box">

        <?php if ($logCount === 0): ?>
            <p>該当するログは存在しません。</p>

        <?php else: ?>


            <table class="audit-log-table">
                <thead>
                    <tr>
                        <th>実行日時</th>
                        <th>実行者</th>
                        <th>操作対象</th>
                        <th>操作内容</th>
                        <th>操作種別</th>
                        <th>IPアドレス</th>
                        <th>処理件数</th>
                        <th>詳細</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($audit_log as $log): ?>
                        <tr>
                            <!-- //日時 -->
                            <td>
                                <?= htmlspecialchars($log['timestamp'], ENT_QUOTES, 'UTF-8') ?>
                            </td>
                            <td>
                                <?= htmlspecialchars($log['login_id'] ?? '不明', ENT_QUOTES, 'UTF-8') ?>
                            </td>
                            <td>
                                <?= htmlspecialchars($log['operation_target'], ENT_QUOTES, 'UTF-8') ?>
                            </td>
                            <td>
                                <?= htmlspecialchars($log['query_text'], ENT_QUOTES, 'UTF-8') ?>
                            </td>
                            <td>
                                <?= htmlspecialchars($log['action_type'], ENT_QUOTES, 'UTF-8') ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($log['ip_address'], ENT_QUOTES, 'UTF-8') ?>
                            </td>
                            <td>
                                <?= (int)$log['affected_rows'] ?>
                            </td>
                            <td>
                                <a href="audit_log_detail.php?id=<?= urlencode($log['id']) ?>">
                                    詳細
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <script src="js/common.js" defer></script>
    <script>
        document.querySelectorAll('.audit-date-input').forEach(input => {
            input.addEventListener('click', () => {
                if (typeof input.showPicker === 'function') {
                    input.showPicker();
                }
            });
        });
    </script>
</body>

</html>