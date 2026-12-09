<?php
// audit_log_detail.php

/**
 * 監査ログ詳細画面
 *
 * 【関数一覧】
 * h()                  : HTML出力用に文字列をエスケープする
 * getFieldLabel()      : 項目名を日本語に変換する
 * getActionLabel()     : 操作種別を日本語に変換する
 * renderQueryParams()  : 操作パラメータを表形式で表示する
 *
 * 【主な処理】
 * 1. データベース・認証関連ファイルの読み込み
 * 2. URLから監査ログIDを取得
 * 3. 指定された監査ログを取得
 * 4. query_paramsをJSONとして読み込む
 * 5. 監査ログの基本情報・操作内容・対象データを表示
 * 6. 実行結果を表示
 */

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

function getFieldLabel(string $field): string
{
    $labels = [
        'student_id' => '学籍番号',
        'student_name' => '生徒名',
        'student_group' => '班',
        'grade' => '学年',
        'status' => '在校状態',
        'department_id' => '学科ID',
        'department_name' => '学科名',
        'teacher_id' => '教員番号',
        'teacher_name' => '教員名',
        'subject_id' => '科目ID',
        'subject_name' => '科目名',
        'user_id' => 'ユーザーID',
        'login_id' => 'ログインID',
        'is_admin' => '管理者フラグ',
        'password_changed' => 'パスワード変更',
        'target_date' => '対象日',
        'record_count' => '対象件数',
        'student_ids' => '対象生徒ID一覧',
        'total_training_hours' => '総訓練時間',
        'max_absence_hours' => '最大欠席時間',
        'from_fiscal_year' => '更新前年度',
        'to_fiscal_year'   => '更新後年度',
        'promotion_count'  => '進級人数',
        'graduation_count' => '卒業・退校人数',
        'target_date'       => '対象日',
        'target_dept'       => '対象学科ID',
        'is_holiday'        => '休校設定',
        'start_period'      => '開始時限',
        'end_period'        => '終了時限',
        'default_max_period' => '初期時限数',
        'new_max_period'    => '変更後の時限数',
        'description'       => '設定理由',
        'start_date'        => '開始日',
        'end_date'          => '終了日',
        'record_count'      => '処理件数',
        'subject_count' => '登録件数',
        'student_count' => '登録人数',
        'student_count' => '登録人数',
        'department_ids' => '登録対象学科ID',
        'department_count' => '登録学科数',
        'requirement_count' => '登録修了要件数',
    ];
    return $labels[$field] ?? $field;
}

// 操作種別を日本語に変換する
function getActionLabel(string $action): string
{
    $labels = [
        'INSERT' => '新規登録',
        'UPDATE' => '更新',
        'DELETE' => '削除',
        'SELECT' => '参照',
        'UPSERT' => '登録・更新',
        'LOGIN' => 'ログイン',
        'LOGOUT' => 'ログアウト',
        'LOGIN_FAILED' => 'ログイン失敗'
    ];

    return $labels[$action] ?? $action;
}

// query_paramsを表形式で表示する
function renderQueryParams(array $params, string $logActionType): void
{
    // ログイン・ログアウト・ログイン失敗の場合
    if (in_array($logActionType, ['LOGIN', 'LOGOUT', 'LOGIN_FAILED'], true)) {

        echo '<table class="query-params-table">';
        echo '<tr><th>項目</th><th>内容</th></tr>';

        echo '<tr>';
        echo '<td>ログインID</td>';
        echo '<td>' . h($params['login_id'] ?? '不明') . '</td>';
        echo '</tr>';

        echo '</table>';

        return;
    }

    // 更新処理の場合
    if (
        isset($params['changes']) ||
        isset($params['course_requirements'])
    ) {

        // 対象データの情報
        foreach ($params as $key => $value) {

            if (in_array($key, ['changes', 'course_requirements'], true)) {
                continue;
            }

            echo '<p class="target-meta">';
            echo '<strong>' . h(getFieldLabel($key)) . '：</strong>';
            echo h(is_array($value)
                ? json_encode($value, JSON_UNESCAPED_UNICODE)
                : $value);
            echo '</p>';
        }

        // 通常の変更項目
        if (!empty($params['changes']) && is_array($params['changes'])) {

            echo '<h4>基本情報の変更</h4>';

            echo '<table class="query-params-table changes-table">';
            echo '<tr>';
            echo '<th>変更項目</th>';
            echo '<th>変更前</th>';
            echo '<th>変更後</th>';
            echo '</tr>';

            foreach ($params['changes'] as $field => $change) {

                echo '<tr>';
                echo '<td>' . h(getFieldLabel($field)) . '</td>';
                echo '<td>' . h($change['before'] ?? '') . '</td>';
                echo '<td>' . h($change['after'] ?? '') . '</td>';
                echo '</tr>';
            }

            echo '</table>';
        }

        // 終了要件の変更
        if (
            !empty($params['course_requirements']) &&
            is_array($params['course_requirements'])
        ) {

            echo '<h4>終了要件の変更</h4>';

            echo '<table class="query-params-table changes-table requirement-changes-table">';
            echo '<tr>';
            echo '<th>学年</th>';
            echo '<th>変更項目</th>';
            echo '<th>変更前</th>';
            echo '<th>変更後</th>';
            echo '</tr>';

            foreach ($params['course_requirements'] as $grade => $changes) {

                if (!is_array($changes)) {
                    continue;
                }

                foreach ($changes as $field => $change) {

                    echo '<tr>';
                    echo '<td>' . h($grade) . '年</td>';
                    echo '<td>' . h(getFieldLabel($field)) . '</td>';
                    echo '<td>' . h($change['before'] ?? '') . '</td>';
                    echo '<td>' . h($change['after'] ?? '') . '</td>';
                    echo '</tr>';
                }
            }

            echo '</table>';
        }
    } else {

        // 新規登録などの場合
        echo '<table class="query-params-table">';
        echo '<tr>';
        echo '<th>項目</th>';
        echo '<th>内容</th>';
        echo '</tr>';

        foreach ($params as $key => $value) {

            echo '<tr>';
            echo '<td>' . h(getFieldLabel($key)) . '</td>';

            if (is_array($value)) {
                $value = json_encode(
                    $value,
                    JSON_UNESCAPED_UNICODE
                );
            }

            echo '<td>' . h($value) . '</td>';
            echo '</tr>';
        }

        echo '</table>';
    }
}

// query_paramsをJSONとして読み込む
$params = json_decode($log['query_params'], true);

// JSONとして正常に読み込めなかった場合
if (!is_array($params)) {
    $params = [];
}
?>


<!DOCTYPE html>
<html lang="ja">

<head>
    <meta charset="UTF-8">
    <title>らくらく出席簿 - 監査ログ詳細</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/audit_log_detail.css">
</head>

<body class="audit-detail-page">

    <?php require_once 'components/header.php'; ?>

    <main class="audit-detail-container">

        <div class="audit-detail-heading">
            <div>
                <h2>監査ログ詳細</h2>
                <p>操作履歴の詳細情報を確認できます。</p>
            </div>
            <span class="log-id">ログID：<?= h($log['id']) ?></span>
        </div>

        <!-- 基本情報 -->
        <section class="audit-detail-card">
            <h3>基本情報</h3>

            <div class="audit-info-grid">
                <div class="audit-info-item">
                    <span>実行日時</span>
                    <strong><?= h($log['timestamp']) ?></strong>
                </div>

                <div class="audit-info-item">
                    <span>実行者</span>
                    <strong><?= h($log['login_id'] ?? '不明') ?></strong>
                </div>

                <div class="audit-info-item">
                    <span>操作種別</span>
                    <strong><?= h(getActionLabel($log['action_type'])) ?></strong>
                </div>
            </div>
        </section>

        <!-- 操作内容 -->
        <section class="audit-detail-card">
            <h3>操作内容</h3>
            <p class="operation-description">
                <?= h($log['query_text']) ?>
            </p>
        </section>

        <!-- 対象データ -->
        <section class="audit-detail-card">
            <h3>対象データ</h3>

            <div class="query-params-area">
                <?php renderQueryParams($params, $log['action_type']); ?>
            </div>
        </section>

        <!-- 実行結果 -->
        <section class="audit-detail-card">
            <h3>実行結果</h3>

            <div class="audit-info-grid">
                <div class="audit-info-item">
                    <span>処理件数</span>
                    <strong><?= h($log['affected_rows']) ?> 件</strong>
                </div>

                <div class="audit-info-item">
                    <span>IPアドレス</span>
                    <strong><?= h($log['ip_address']) ?></strong>
                </div>
            </div>
        </section>

        <!-- 戻るボタン -->
        <div class="audit-detail-actions">
            <a href="audit_log.php" class="back-button">
                一覧に戻る
            </a>
        </div>

    </main>

</body>

</html>