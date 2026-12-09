<?php

/**
 * 
 * @var int $departmentId
 * @var int $department_id
 */


require_once 'csv_helper.php';
require_once 'functions.php';
function importDepartments(
    PDO $pdo,
    ?int $departmentId,
    bool $isAdminAccount,
    string $tmpPath
): string {

    // 文字コードをUTF-8に変換してCSVを開く
    $handle = openCsvAsUtf8($tmpPath);

    // 1行目の見出しを読み飛ばす
    try {
        // 1行目の見出しを読み込む
        $header = readCsvHeader($handle);

        // 学科CSVの列名対応表
        $aliases = [
            'department_id' => ['department_id', '学科ID', '学科番号'],
            'department_name' => ['department_name', '学科名'],
            'grade' => ['grade', '学年'],
            'total_training_hours' => ['total_training_hours', '総訓練時間'],
            'max_absence_hours' => ['max_absence_hours', '最大欠席時間']
        ];

        // 必須項目
        $requiredFields = [
            'department_id',
            'department_name',
            'grade'
        ];

        // CSVの見出しと内部項目を対応付ける
        $headerMap = mapCsvHeader(
            $header,
            $aliases,
            $requiredFields
        );



        // CSV全行を読み込み、先に入力チェックする
        $departments = [];
        $requirements = [];
        $departmentGrades = [];
        $lineNumber = 1;

        // 2行目以降を1行ずつ読み込む
        while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $lineNumber++;

            // 空行を読み飛ばす
            if ($row === [null] || $row === []) {
                continue;
            }

            // CSVの各項目を取得
            $departmentId = trim($row[$headerMap['department_id']] ?? '');
            $departmentName = trim($row[$headerMap['department_name']] ?? '');
            $grade = trim($row[$headerMap['grade']] ?? '');

            $totalTrainingHours = trim(
                $row[$headerMap['total_training_hours']] ?? ''
            );

            $maxAbsenceHours = trim(
                $row[$headerMap['max_absence_hours']] ?? ''
            );

            // 必須項目の確認
            if (
                $departmentId === '' ||
                $departmentName === '' ||
                $grade === ''
            ) {
                throw new RuntimeException(
                    "{$lineNumber}行目：入力内容を確認してください。"
                );
            }

            // 学科IDが数字か確認
            if (!ctype_digit($departmentId) || (int)$departmentId <= 0) {
                throw new RuntimeException(
                    "{$lineNumber}行目：学科IDが正しくありません。"
                );
            }

            // 学年が数字か確認
            if (!ctype_digit($grade) || (int)$grade <= 0) {
                throw new RuntimeException(
                    "{$lineNumber}行目：学年が正しくありません。"
                );
            }

            $departmentId = (int)$departmentId;
            $grade = (int)$grade;

            // 学科IDが初めて登場した場合だけ学科情報を登録対象にする
            if (!isset($departments[$departmentId])) {
                $departments[$departmentId] = [
                    'department_id' => $departmentId,
                    'department_name' => $departmentName
                ];
            } else {
                // 同じ学科IDなのに学科名が異なる場合はエラー
                if ($departments[$departmentId]['department_name'] !== $departmentName) {
                    throw new RuntimeException(
                        "{$lineNumber}行目：同じ学科IDに異なる学科名が指定されています。"
                    );
                }
            }

            // 同じ学科内で学年が重複していないか確認
            if (isset($departmentGrades[$departmentId][$grade])) {
                throw new RuntimeException(
                    "{$lineNumber}行目：同じ学科の学年が重複しています。"
                );
            }

            $departmentGrades[$departmentId][$grade] = true;

            // 修了要件の時間が両方空欄なら登録しない
            if ($totalTrainingHours === '' && $maxAbsenceHours === '') {
                continue;
            }

            // 片方だけ入力されている場合はエラー
            if ($totalTrainingHours === '' || $maxAbsenceHours === '') {
                throw new RuntimeException(
                    "{$lineNumber}行目：総訓練時間と最大欠席時間は両方入力してください。"
                );
            }

            // 総訓練時間の確認
            if (!ctype_digit($totalTrainingHours) || (int)$totalTrainingHours <= 0) {
                throw new RuntimeException(
                    "{$lineNumber}行目：総訓練時間が正しくありません。"
                );
            }

            // 最大欠席時間の確認
            if (!ctype_digit($maxAbsenceHours)) {
                throw new RuntimeException(
                    "{$lineNumber}行目：最大欠席時間が正しくありません。"
                );
            }

            // 修了要件の登録対象
            $requirements[] = [
                'department_id' => $departmentId,
                'grade' => $grade,
                'total_training_hours' => (int)$totalTrainingHours,
                'max_absence_hours' => (int)$maxAbsenceHours
            ];
        }

        // 学科データが存在するか確認
        if (count($departments) === 0) {
            throw new RuntimeException(
                '登録する学科データがありません。'
            );
        }

        // 添字配列に変換
        $departments = array_values($departments);
    } finally {
        fclose($handle);
    }

    // 全行のチェックが終わってからDB登録を開始
    $pdo->beginTransaction();

    try {

        // usersの最大IDを取得
        $stmtMax = $pdo->query("
    SELECT MAX(user_id)
    FROM users
");

        $maxUserId = $stmtMax->fetchColumn();

        $nextUserId = ($maxUserId === false || $maxUserId === null)
            ? 1
            : (int)$maxUserId + 1;

        // usersへの登録
        $stmtUser = $pdo->prepare("
    INSERT INTO users
        (user_id, usertype_id, login_id, password)
    VALUES
        (:user_id, :usertype_id, :login_id, :password)
");

        // departmentへの登録
        $stmtDepartment = $pdo->prepare("
    INSERT INTO department
        (department_id, user_id, department_name)
    VALUES
        (:department_id, :user_id, :department_name)
");

        // 修了要件登録用SQL
        $stmtRequirement = $pdo->prepare("
    INSERT INTO course_requirements
        (department_id, grade, total_training_hours, max_absence_hours)
    VALUES
        (:department_id, :grade, :total_training_hours, :max_absence_hours)
");

        foreach ($departments as $department) {

            $initialPassword = bin2hex(random_bytes(8));

            $passwordHash = password_hash(
                $initialPassword,
                PASSWORD_DEFAULT
            );

            // usersに登録
            $stmtUser->execute([
                ':user_id' => $nextUserId,
                ':usertype_id' => 1,
                ':login_id' => 'dept' . $department['department_id'],
                ':password' => $passwordHash
            ]);

            // departmentに登録
            $stmtDepartment->execute([
                ':department_id' => $department['department_id'],
                ':user_id' => $nextUserId,
                ':department_name' => $department['department_name']
            ]);

            $nextUserId++;
        }

        // 修了要件を登録
        foreach ($requirements as $requirement) {
            $stmtRequirement->execute([
                ':department_id' => $requirement['department_id'],
                ':grade' => $requirement['grade'],
                ':total_training_hours' => $requirement['total_training_hours'],
                ':max_absence_hours' => $requirement['max_absence_hours']
            ]);
        }

        // 操作したユーザーIDを取得
        $operatorId = (int)$_SESSION['user']['user_id'];

        // 学科CSVの一括登録情報
        $queryParams = json_encode([
            'department_count' => count($departments),
            'requirement_count' => count($requirements)
        ], JSON_UNESCAPED_UNICODE);

        // 学科CSVの一括登録を監査ログに記録
        insertAuditLog(
            $pdo,
            $operatorId,
            'INSERT',
            '学科CSVを一括登録',
            $queryParams,
            count($departments) + count($requirements)
        );

        // 全件成功したら確定
        $pdo->commit();
    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $e;
    }

    return count($departments) . '件の学科を登録しました。';
}
