<?php

/**
 * マスタ情報・生徒情報・科目データおよび検索関数
 */

/**
 * @param  PDO   $pdo
 * @param  int   $department_id
 * @return array
 */

// 指定学科の科目一覧を取得する
function getSubjectsByDepartment(PDO $pdo, ?int $department_id): array
{
    $stmt = $pdo->prepare("
        SELECT subject_id, subject_name, department_name
        FROM subjects s
        JOIN department d
            ON s.department_id = d.department_id
        WHERE d.department_id = ?
        ORDER BY subject_id ASC 
    ");
    $stmt->execute([$department_id]);
    return $stmt->fetchAll();
}

// 教員一覧を取得
function getTeachersByDepartment(PDO $pdo, ?int $department_id): array
{
    $stmt = $pdo->prepare("
        SELECT teacher_id, teacher_name, department_name
        FROM teachers t
        JOIN department d 
            ON t.department_id = d.department_id
        WHERE d.department_id = ?
        ORDER BY teacher_id ASC
    ");
    $stmt->execute([$department_id]);
    return $stmt->fetchAll();
}

// 修業年数の取得
function getDepartmentYears(PDO $pdo, ?int $department_id): int
{
    $stmt = $pdo->prepare("
        SELECT MAX(grade) AS term
        FROM course_requirements
        WHERE department_id = ?
    ");
    $stmt->execute([$department_id]);
    $result = $stmt->fetch();
    return (int)($result['term'] ?? 0);
}

// 班一覧の取得
function getStudentGroup(PDO $pdo, ?int $department_id): array
{
    $stmt = $pdo->prepare("
        SELECT DISTINCT student_group
        FROM students
        WHERE department_id = ?
        AND status = 1
        AND student_group IS NOT NULL
        AND student_group <> ''
        ORDER BY student_group ASC
    ");
    $stmt->execute([$department_id]);
    return $stmt->fetchAll();
}

// 学科IDから学科名を取得
function getDepartmentName(PDO $pdo, ?int $department_id): string
{
    $stmt = $pdo->prepare("
        SELECT department_name
        FROM department
        WHERE department_id = ?
    ");
    $stmt->execute([$department_id]);
    return (string)$stmt->fetchColumn();
}

/**
 * 出欠入力用の生徒一覧を取得する（在校生・学年/班の絞り込み対応)
 *
 * @param  PDO         $pdo
 * @param  int         $department_id
 * @param  int|null    $grade
 * @param  string|null $group
 * @return array
 */
// 生徒一覧の取得
function getAttendanceStudents(PDO $pdo, ?int $department_id, ?int $grade = null, ?string $group = null): array
{
    $sql = "
        SELECT
                s.student_id,
                s.student_name,
                s.grade,
                s.student_group,
                d.department_name
        FROM students s
        LEFT OUTER JOIN department d
            ON s.department_id = d.department_id
        WHERE s.status = 1
        AND d.department_id = ?
    ";

    $params = [$department_id];

    // 学年指定がある場合
    if ($grade !== null) {
        $sql .= " AND s.grade = ?";
        $params[] = $grade;
    }

    // 班指定がある場合
    if ($group !== null) {
        $sql .= " AND s.student_group = ?";
        $params[] = $group;
    }

    $sql .= " ORDER BY s.student_id ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

/**
 * 管理画面用の生徒一覧・検索結果を習得する
 *
 * @param  PDO   $pdo
 * @param  int   $department_id
 * @param  array $filters       検索条件連想配列[student_id, student_name, grade, student_group, status]
 * @return array
 */
function searchStudents(PDO $pdo, ?int $department_id, array $filters = []): array
{
    $sql = "
        SELECT
            s.student_id,
            s.student_name,
            s.grade,
            s.student_group,
            s.status,
            d.department_name
        FROM students s
        JOIN department d
            ON s.department_id = d.department_id
        WHERE 1=1    "; //変更11/27

    $params = []; //変更11/27

    // 学科IDが指定されている場合だけ学科を絞り込む //追加11/27
    if ($department_id !== null) {
        $sql .= " AND d.department_id = ?";
        $params[] = $department_id;
    }

    // 学籍番号が検索欄に入力されている場合だけ条件を追加
    if (!empty($filters['student_id'])) {
        $sql .= " AND s.student_id LIKE ?";
        $params[] = '%' . $filters['student_id'] . '%';
    }

    // 生徒氏名が検索欄に入力されている場合だけ条件を追加
    if (isset($filters['student_name']) && $filters['student_name'] !== '') {
        $sql .= " AND REPLACE(REPLACE(s.student_name, ' ', ''), '　', '') LIKE ?";

        $keyword = str_replace([' ', '　'], '', $filters['student_name']);
        $params[] = '%' . $keyword . '%';
    }

    // 学年が選択されている場合だけ条件を追加
    if (isset($filters['grade']) && $filters['grade'] !== '') {
        $sql .= " AND s.grade = ?";
        $params[] = (int)$filters['grade'];
    }

    // 班が選択されている場合だけ条件を追加
    if (isset($filters['student_group']) && $filters['student_group'] !== '') {
        $sql .= " AND s.student_group = ?";
        $params[] = $filters['student_group'];
    }

    // 在校状況が選択されている場合だけ条件を追加 
    if (isset($filters['status']) && $filters['status'] !== '') {
        $sql .= " AND s.status = ?";
        $params[] = (int)$filters['status'];
    }

    $sql .= " ORDER BY s.student_id ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

// 教員検索
function searchTeachers(PDO $pdo, ?int $department_id, array $filters = []): array
{
    $sql = "
        SELECT
            t.teacher_id,
            t.teacher_name,
             t.is_active,
            d.department_name
        FROM teachers t
        JOIN department d
            ON t.department_id = d.department_id
        WHERE 1 = 1
        AND t.is_active = ?
    ";

    $params = [
        $filters['teacher_status'] ?? '1'  //変更11/27
    ];


    // 学科IDが指定されている場合だけ学科を絞り込む //追加11/27
    if ($department_id !== null) {
        $sql .= " AND d.department_id = ?";
        $params[] = $department_id;
    }

    // 教員番号
    if (!empty($filters['teacher_id'])) {
        $sql .= " AND t.teacher_id LIKE ?";
        $params[] = '%' . $filters['teacher_id'] . '%';
    }

    // 教員氏名（半角・全角スペースを除去して検索） //変更11/27
    if (isset($filters['teacher_name']) && $filters['teacher_name'] !== '') {
        $sql .= " AND REPLACE(REPLACE(t.teacher_name, ' ', ''), '　', '') LIKE ?"; //変更11/27

        $keyword = str_replace([' ', '　'], '', $filters['teacher_name']); //変更11/27
        $params[] = '%' . $keyword . '%'; //変更11/27
    }

    $sql .= " ORDER BY t.teacher_id ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

// 科目検索
function searchSubjects(PDO $pdo, ?int $department_id, array $filters = []): array
{
    $sql = "
        SELECT
            s.subject_id,
            s.subject_name,
            s.is_active, -- 有効状態を取得
            d.department_name
        FROM subjects s
        JOIN department d
            ON s.department_id = d.department_id
        WHERE 1 = 1
        AND s.is_active = ? -- 状態を検索条件にする
    ";

    $params = [
        $filters['subject_status'] ?? '1' // 変更11/27
    ];

    // 学科IDが指定されている場合だけ学科を絞り込む //追加11/27
    if ($department_id !== null) {
        $sql .= " AND d.department_id = ?";
        $params[] = $department_id;
    }

    // 科目番号が検索欄に入力されている場合だけ条件を追加
    if (!empty($filters['subject_id'])) {
        $sql .= " AND s.subject_id LIKE ?";
        $params[] = '%' . $filters['subject_id'] . '%';
    }

    // 科目名が検索欄に入力されている場合だけ条件を追加
    if (isset($filters['subject_name']) && $filters['subject_name'] !== '') {
        $sql .= " AND REPLACE(REPLACE(s.subject_name, ' ', ''), '　', '') LIKE ?"; //変更11/27

        $keyword = str_replace([' ', '　'], '', $filters['subject_name']); //変更11/27
        $params[] = '%' . $keyword . '%'; //変更11/27
    }

    $sql .= " ORDER BY s.subject_id ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}


/**
 * 管理画面用の学科一覧・検索結果を取得する
 *
 * @param PDO $pdo
 * @param int|null $department_id 絞り込み用の学科ID
 * @param array $filters 検索条件連想配列
 * @return array
 */
function searchDepartments(PDO $pdo, ?int $department_id, array $filters = []): array
{
    $sql = "
        SELECT
            d.department_id,
            d.user_id,
            d.is_active,
            d.department_name,
            c.grade,
            c.total_training_hours,
            c.max_absence_hours
        FROM department d
        JOIN course_requirements c
            ON d.department_id = c.department_id
        WHERE 1 = 1
    ";

    $params = [];

    if (isset($filters['is_active']) && $filters['is_active'] !== '') {
        $sql .= " AND d.is_active = ?";
        $params[] = (int)$filters['is_active'];
    }

    // 学科IDによる絞り込み
    if ($department_id !== null) {
        $sql .= " AND d.department_id = ?";
        $params[] = $department_id;
    }

    // 学科番号による部分一致検索 //変更11/27
    if (isset($filters['department_number']) && $filters['department_number'] !== '') {
        $sql .= " AND CAST(d.department_id AS CHAR) LIKE ?"; //変更11/27
        $params[] = '%' . $filters['department_number'] . '%'; //変更11/27
    }

    // 学科名による絞り込み（学科ID）
    if (isset($filters['department_id']) && $filters['department_id'] !== '') { //変更11/27
        $sql .= " AND d.department_id = ?"; //変更11/27
        $params[] = (int)$filters['department_id']; //変更11/27
    }

    $sql .= " ORDER BY d.department_id, c.grade";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
// 管理者検索
function searchAdmins(PDO $pdo, ?int $department_id, array $filters = []): array
{
    $sql = "
        SELECT
            t.teacher_id,
            t.teacher_name,
            t.is_admin,
            u.login_id,
            d.department_name
        FROM teachers t
        JOIN department d
            ON t.department_id = d.department_id
        JOIN users u
            ON t.user_id = u.user_id
        WHERE u.usertype_id = 2
        AND t.is_active = 1
    ";

    // SQLに渡すパラメータ
    $params = [];

    // 管理者の表示状態で絞り込む //追加
    if (isset($filters['admin_status']) && $filters['admin_status'] !== '') {
        $sql .= " AND t.is_admin = ?";
        $params[] = (int)$filters['admin_status'];
    }

    // 教員番号
    if (isset($filters['teacher_id']) && $filters['teacher_id'] !== '') {
        $sql .= " AND t.teacher_id LIKE ?";
        $params[] = '%' . $filters['teacher_id'] . '%';
    }

    // 所属学科//変更11/27
    if ($department_id !== null) {
        $sql .= " AND d.department_id = ?";
        $params[] = $department_id;
    }

    // 教員氏名
    if (isset($filters['teacher_name']) && $filters['teacher_name'] !== '') {
        $sql .= " AND t.teacher_name LIKE ?";
        $params[] = '%' . $filters['teacher_name'] . '%';
    }

    // ログインID
    if (isset($filters['login_id']) && $filters['login_id'] !== '') {
        $sql .= " AND u.login_id LIKE ?";
        $params[] = '%' . $filters['login_id'] . '%';
    }

    $sql .= " ORDER BY t.teacher_id ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// 管理者に追加できる教員を検索（全学科）
function searchTeachersForAdmin(PDO $pdo, array $filters = []): array
{
    $sql = "
        SELECT
            t.teacher_id,
            t.teacher_name,
            d.department_name
        FROM teachers t
        JOIN department d
            ON t.department_id = d.department_id
        WHERE t.is_admin = 0
    ";

    $params = [];

    // 教員番号
    if (!empty($filters['teacher_id'])) {
        $sql .= " AND t.teacher_id LIKE ?";
        $params[] = '%' . $filters['teacher_id'] . '%';
    }

    // 教員氏名
    if (!empty($filters['teacher_name'])) {
        $sql .= " AND t.teacher_name LIKE ?";
        $params[] = '%' . $filters['teacher_name'] . '%';
    }

    $sql .= " ORDER BY t.teacher_id ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}
