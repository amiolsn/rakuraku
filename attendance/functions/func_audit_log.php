<?php

/**
 * @param  PDO   $pdo
 * @return array
 */

// 
function getAuditLogs(
    PDO $pdo
): array {

    $userId = $_GET['user'] ?? '';
    $actionType = $_GET['action_type'] ?? '';
    $startDate = $_GET['start_date'] ?? '';
    $endDate = $_GET['end_date'] ?? '';

    //SQL文の組み立て
    $where = [];
    $params = [];

    // ユーザーID（ログインIDで検索）
    if ($userId !== '') {
        $where[] = 'users.login_id LIKE :user_id';
        $params[':user_id'] = '%' . $userId . '%';
    }

    // 操作種別
    if ($actionType !== '') {
        $where[] = 'action_type = :action_type';
        $params[':action_type'] = $actionType;
    }

    // 開始日時
    if ($startDate !== '') {
        $where[] = '`timestamp` >= :start_date';
        $params[':start_date'] = str_replace('T', ' ', $startDate);
    }

    // 終了日時
    if ($endDate !== '') {
        $where[] = '`timestamp` <= :end_date';
        $params[':end_date'] = str_replace('T', ' ', $endDate) . ':59';
    }


    // SQLを組み立てる
    $sql = '
    SELECT 
        audit_logs.*,
        users.login_id
    FROM audit_logs
    LEFT JOIN users
        ON audit_logs.user_id = users.user_id
';

    if (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }

    $sql .= ' ORDER BY `timestamp` DESC';

    // SQL実行
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    // 取得結果
    $audit_log = $stmt->fetchAll(PDO::FETCH_ASSOC);


    // 操作対象を追加
    foreach ($audit_log as &$log) {
        $log['operation_target'] = getAuditTarget(
            $log['query_params'] ?? ''
        );
    }
    unset($log);

    return $audit_log;
}


/**
 * 監査ログを登録する
 *
 * @param PDO $pdo
 * @param int $userId 操作ユーザーID
 * @param string $actionType 操作種別
 * @param string $queryText 操作内容
 * @return void
 */

function insertAuditLog(
    PDO $pdo,
    ?int $userId,
    string $actionType,
    string $queryText,
    string $queryParams = '',
    int $affectedRows = 0
): void {
    $sql = $pdo->prepare("
        INSERT INTO audit_logs (
            user_id,
            timestamp,
            ip_address,
            action_type,
            query_text,
            query_params,
            affected_rows
        ) VALUES (
            :user_id,
            NOW(),
            :ip_address,
            :action_type,
            :query_text,
            :query_params,
            :affected_rows 
        )
    ");

    // REMOTE_ADDR：アクセス元のIPアドレスを取得
    $sql->execute([
        ':user_id' => $userId,
        ':ip_address' => $_SERVER['REMOTE_ADDR'] ?? '不明',
        ':action_type' => $actionType,
        ':query_text' => $queryText,
        ':query_params' => $queryParams,
        ':affected_rows' => $affectedRows
    ]);
}


/**
 * 監査ログの操作対象を取得する
 *
 * @param string $queryParams JSON形式の操作パラメータ
 * @return string
 */
function getAuditTarget(string $queryParams): string
{
    $params = json_decode($queryParams, true);

    if (!is_array($params)) {
        return '-';
    }

    // 対象の名前として優先して表示する項目
    $targetFields = [
        'student_name'    => '生徒',
        'department_name' => '学科',
        'teacher_name'    => '教員',
        'subject_name'    => '科目',
        'login_id'        => 'アカウント',
    ];

    // 年度更新の場合
    if (
        isset($params['from_fiscal_year']) &&
        isset($params['to_fiscal_year'])
    ) {
        return '生徒';
    }

    // 出欠関連の場合
    $attendanceFields = [
        'target_date',
        'record_count',
        'student_ids',
    ];

    foreach ($attendanceFields as $field) {
        if (array_key_exists($field, $params)) {
            return '出欠';
        }
    }

    foreach ($targetFields as $field => $label) {
        if (!empty($params[$field])) {
            return $label;
        }
    }

    // 名前がない場合はIDを表示する
    $idFields = [
        'student_id'    => '生徒',
        'department_id' => '学科',
        'teacher_id'    => '教員',
        'subject_id'    => '科目',
        'user_id'       => 'ユーザー',
    ];

    foreach ($idFields as $field => $label) {
        if (!empty($params[$field])) {
            return $label;
        }
    }

    return '-';
}
