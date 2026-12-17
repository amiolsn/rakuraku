<?php

/**
 * 
 * @var int $departmentId
 * @var int $department_id
 */


require_once 'csv_helper.php';
require_once 'functions.php';
require_once 'student_number.php';


function importStudents(
    PDO $pdo,
    ?int $departmentId,
    bool $isAdminAccount,
    string $tmpPath
): string {

    global $departmentCourseTypes;

    // 文字コードをUTF-8に変換してCSVを開く
    $handle = openCsvAsUtf8($tmpPath);

    // 1行目の見出しを読み飛ばす
    try {
        // 1行目の見出しを読み込む
        $header = readCsvHeader($handle);

        // 生徒CSVの列名対応表
        $aliases = [
            'department_id' => ['department_id', '学科ID', '学科番号'],
            'entry_year' => ['entry_year', '入学年度'],
            'student_name' => ['student_name', '氏名', '生徒氏名'],
            'grade' => ['grade', '学年'],
            'half_period' => ['half_period', '入学時期'],
            'student_group' => ['student_group', 'クラス', '組'],
            'status' => ['status', '在校状況', '在籍状況']
        ];

        // 必須項目
        $requiredFields = [
            'department_id',
            'entry_year',
            'student_name',
            'grade',
            'half_period',
            'student_group',
            'status'
        ];

        // CSVの見出しと内部項目を対応付ける
        $headerMap = mapCsvHeader(
            $header,
            $aliases,
            $requiredFields
        );



        // CSV全行を読み込み、先に入力チェックする
        $students = [];
        // $studentIds = [];
        $lineNumber = 1;


        // 2行目以降を1行ずつ読み込む
        while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $lineNumber++;

            // 空行を読み飛ばす
            if ($row === [null] || $row === []) {
                continue;
            }

            //student_idに対応付けている別名をtrimするようにしている
            $department_id = trim($row[$headerMap['department_id']] ?? '');
            $entryYear = trim($row[$headerMap['entry_year']] ?? '');
            $studentName = trim($row[$headerMap['student_name']] ?? '');
            $grade = trim($row[$headerMap['grade']] ?? '');
            $halfPeriod = trim($row[$headerMap['half_period']] ?? '');
            $studentGroup = trim($row[$headerMap['student_group']] ?? '');
            $status = trim($row[$headerMap['status']] ?? '');

            // ここで入力チェックを行う
            // 問題がなければ登録処理を行う
            //必要項目の確認
            if (
                $department_id === '' ||
                !preg_match('/^\d{4}$/', $entryYear) ||
                (int)$entryYear < 2000 ||
                $studentName === '' ||
                !ctype_digit($grade) ||
                (int)$grade < 1 ||
                !in_array($status, ['0', '1'], true)
            ) {
                throw new RuntimeException(
                    "{$lineNumber}行目：入力内容を確認してください。"
                );
            }

            $entryYear = (int)$entryYear;

            // CSV内で学籍番号が重複していないか確認
            // if (isset($studentIds[$studentId])) {
            //     throw new RuntimeException(
            //         "{$lineNumber}行目：学籍番号が重複しています。"
            //     );
            // }


            $csvDepartmentId = $department_id;

            // CSVの学科IDが数字か確認
            if (!ctype_digit($csvDepartmentId) || (int)$csvDepartmentId <= 0) {
                throw new RuntimeException(
                    "{$lineNumber}行目：学科IDが正しくありません。"
                );
            }

            // 管理者の場合はセッションの学科IDを使用しない
            if ($isAdminAccount) {
                $sessionDepartmentId = null;
            } else {
                $sessionDepartmentId = $departmentId;
            }

            // CSVの学科IDとログイン中の学科IDを照合
            $resolvedDepartmentId = resolveDepartmentId(
                (int)$csvDepartmentId,
                $sessionDepartmentId,
                $isAdminAccount
            );




            if (!isset($departmentCourseTypes[$resolvedDepartmentId])) {
                throw new RuntimeException(
                    "{$lineNumber}行目：学科の課程情報が設定されていません。"
                );
            }

            $courseType = $departmentCourseTypes[$resolvedDepartmentId];



            // 半年課程の入学時期を確認
            if ($courseType === 'half_year') {

                // CSVに記載される入学時期の表記を内部コードに変換する
                // 日本語表記と英語表記の両方を受け付ける
                $halfPeriodMap = [
                    '前期' => 'first_half',
                    '後期' => 'second_half',
                    'first_half' => 'first_half',
                    'second_half' => 'second_half'
                ];

                // CSVの入学時期が対応表に存在するか確認
                // 対応していない値が入力されている場合はエラーにする
                if (!isset($halfPeriodMap[$halfPeriod])) {
                    throw new RuntimeException(
                        "{$lineNumber}行目：入学時期は「前期」または「後期」を指定してください。"
                    );
                }

                // CSVの表記を内部処理で使用する値に統一する
                // 例：「前期」→「first_half」、「後期」→「second_half」
                // これにより、既存の学籍番号生成処理を変更せずに利用できる
                $halfPeriod = $halfPeriodMap[$halfPeriod];
            } else {

                // 半年課程以外では入学時期を使用しないため、
                // CSVに値が入力されている場合はエラーにする
                if ($halfPeriod !== '') {
                    throw new RuntimeException(
                        "{$lineNumber}行目：半年課程以外では入学時期を指定できません。"
                    );
                }

                // 半年課程以外の入学時期はNULLとして扱う
                $halfPeriod = null;
            }

            // 確定した学科の修業年限を取得
            $years = getDepartmentYears($pdo, $resolvedDepartmentId);

            if ($years === 0) {
                throw new RuntimeException(
                    "{$lineNumber}行目：学科の修業年限を取得できません。"
                );
            }

            // 学年が修業年限の範囲内か確認
            if ((int)$grade > $years) {
                throw new RuntimeException(
                    "{$lineNumber}行目：学年が学科の修業年限を超えています。"
                );
            }

            // 解決した学科IDが正しいか確認
            if ($resolvedDepartmentId <= 0) {
                throw new RuntimeException(
                    "{$lineNumber}行目：学科IDが正しくありません。"
                );
            }


            // $studentIds[$studentId] = true;

            $students[] = [
                'department_id' => $resolvedDepartmentId,
                'entry_year' => $entryYear,
                'half_period' => $halfPeriod,
                'student_name' => $studentName,
                'grade' => (int)$grade,
                'student_group' => $studentGroup === ''
                    ? null
                    : $studentGroup,
                'status' => (int)$status
            ];
        }

        if (count($students) === 0) {
            throw new RuntimeException(
                '登録する生徒データがありません。'
            );
        }
    } finally {
        fclose($handle);
    }

    // 全行のチェックが終わってからDB登録を開始
    $pdo->beginTransaction();

    try {

        // 登録対象の学科IDを取得（重複を除く）
        $departmentIds = array_values(
            array_unique(array_column($students, 'department_id'))
        );

        // 学科ID順に並べる
        sort($departmentIds, SORT_NUMERIC);

        // 学科ごとにロック
        $stmtLock = $pdo->prepare("
    SELECT department_id
    FROM department
    WHERE department_id = ?
    FOR UPDATE
");

        foreach ($departmentIds as $id) {
            $stmtLock->execute([$id]);

            if ($stmtLock->fetchColumn() === false) {
                throw new RuntimeException('登録先の学科が見つかりません。');
            }
        }



        $stmtMax = $pdo->query("
        SELECT MAX(user_id)
        FROM users
    ");

        $maxUserId = $stmtMax->fetchColumn();

        $nextUserId = ($maxUserId === false || $maxUserId === null)
            ? 1
            : (int)$maxUserId + 1;

        $stmtUser = $pdo->prepare("
    INSERT INTO users
    (user_id, usertype_id, login_id, password)
        VALUES
        (:user_id, :usertype_id, :login_id, :password)
    ");

        $stmtStudent = $pdo->prepare("
    INSERT INTO students
    (student_id, department_id, user_id,
    student_name, grade, student_group, status)
    VALUES
    (:student_id, :department_id, :user_id,
    :student_name, :grade, :student_group, :status)
    ");

        foreach ($students as $student) {

            $studentId = generateStudentId(
                $pdo,
                $student['department_id'],
                $student['entry_year'],
                $student['half_period']
            );

            $password = 'password123';

            // usersに登録
            $stmtUser->execute([
                ':user_id' => $nextUserId,
                ':usertype_id' => 3,
                ':login_id' => $studentId,
                ':password' => $password
            ]);


            // studentsに登録
            $stmtStudent->execute([
                ':student_id' => $studentId,
                ':department_id' => $student['department_id'],
                ':user_id' => $nextUserId,
                ':student_name' => $student['student_name'],
                ':grade' => $student['grade'],
                ':student_group' => $student['student_group'],
                ':status' => $student['status']
            ]);

            $nextUserId++;
        }

        // 操作したユーザーIDを取得
        $operatorId = (int)$_SESSION['user']['user_id'];

        // 登録した生徒の学科IDを取得（重複を除外）
        $registeredDepartments = array_values(array_unique(
            array_column($students, 'department_id')
        ));

        // 生徒CSVの一括登録情報
        $queryParams = json_encode([
            'student_count' => count($students),
            'department_ids' => $registeredDepartments
        ], JSON_UNESCAPED_UNICODE);

        // 生徒CSVの一括登録を監査ログに記録
        insertAuditLog(
            $pdo,
            $operatorId,
            'INSERT',
            '生徒CSVを一括登録',
            $queryParams,
            count($students)
        );

        // 全員の登録に成功したら確定
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $e;
    }
    return count($students) . '人の生徒を登録しました。';
}
