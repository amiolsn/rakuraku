
<?php

header('Content-Type: application/json; charset=UTF-8');

require_once 'db.php';
require_once 'auth.php';
require_once 'student_number_config.php';

try {
    $gradeCount = filter_input(
        INPUT_GET,
        'grade_count',
        FILTER_VALIDATE_INT
    );

    if (
        $gradeCount === false ||
        $gradeCount === null ||
        $gradeCount < 0 ||
        $gradeCount > 2
    ) {
        throw new InvalidArgumentException('課程期間が不正です。');
    }

    $sql = "
        SELECT
            d.department_id,
            d.department_name,
            c.grade,
            c.total_training_hours,
            c.max_absence_hours
        FROM department d
        JOIN course_requirements c
            ON d.department_id = c.department_id
        WHERE d.is_active = 1
    ";

    $params = [];

    // 半年課程の学科IDを取得
    $halfYearDepartmentIds = array_keys(
        array_filter(
            $departmentCourseTypes,
            fn($type) => $type === 'half_year'
        )
    );

    if (empty($halfYearDepartmentIds)) {
        throw new RuntimeException('半年課程の学科が設定されていません。');
    }

    if ($gradeCount === 0) {

        // 半年課程
        $placeholders = implode(
            ',',
            array_fill(0, count($halfYearDepartmentIds), '?')
        );

        $sql .= "
        AND d.department_id IN ($placeholders)
        AND c.grade = 1
    ";

        $params = $halfYearDepartmentIds;
    } else {

        // 1年制・2年制
        $sql .= "
        AND d.department_id NOT IN (
            " . implode(',', array_fill(0, count($halfYearDepartmentIds), '?')) . "
        )
        AND d.department_id IN (
            SELECT department_id
            FROM course_requirements
            GROUP BY department_id
            HAVING COUNT(*) = ?
               AND MIN(grade) = 1
               AND MAX(grade) = ?
        )
        AND c.grade >= 1
    ";

        $params = array_merge(
            $halfYearDepartmentIds,
            [$gradeCount, $gradeCount]
        );
    }

    $sql .= " ORDER BY d.department_id, c.grade";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $references = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'references' => $references
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
