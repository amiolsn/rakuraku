
<?php

require_once __DIR__ . '/student_number_config.php';

/**
 * 学生番号を生成する
 *
 * @param PDO $pdo
 * @param int $departmentId 学科ID
 * @param int $entryYear 入学年度（西暦4桁）
 * @param string|null $halfPeriod 半年課程の入学時期
 * @return int 生成した学生番号
 */
function generateStudentId(
    PDO $pdo,
    int $departmentId,
    int $entryYear,
    ?string $halfPeriod = null
): int {

    global $departmentCourseTypes, $courseCodes;

    // 学科IDから課程種別を取得
    if (!isset($departmentCourseTypes[$departmentId])) {
        throw new RuntimeException('課程情報が設定されていません。');
    }

    $courseType = $departmentCourseTypes[$departmentId];

    // 課程コードを決定
    if ($courseType === 'half_year') {

        if (!in_array($halfPeriod, ['first_half', 'second_half'], true)) {
            throw new RuntimeException('半年課程の入学時期を選択してください。');
        }

        $courseCode = $courseCodes[$halfPeriod];
    } else {
        $courseCode = $courseCodes[$courseType];
    }

    // 入学年度（下2桁）と学科ID（3桁）
    $yearCode = sprintf('%02d', $entryYear % 100);
    $departmentCode = sprintf('%03d', $departmentId);

    // 年度・学科ごとの番号の範囲
    $prefix = $yearCode . $departmentCode;
    $rangeStart = (int)($prefix . '0000');
    $rangeEnd = (int)($prefix . '9999');

    // 同じ年度・学科の個人ナンバーの最大値を取得
    // 課程コードが異なっていても連番は共通
    $stmt = $pdo->prepare("
        SELECT MAX(MOD(student_id, 100))
        FROM students
        WHERE student_id BETWEEN :start AND :end
    ");

    $stmt->execute([
        ':start' => $rangeStart,
        ':end' => $rangeEnd
    ]);

    $maxNumber = $stmt->fetchColumn();

    // 次の個人ナンバー
    $nextNumber = ($maxNumber === null)
        ? 1
        : (int)$maxNumber + 1;

    // 1学科・1年度あたり最大20人
    if ($nextNumber > 20) {
        throw new RuntimeException('この学科の年度内登録人数が上限に達しています。');
    }

    // 9桁の学生番号を生成
    return (int)(
        $yearCode .
        $departmentCode .
        $courseCode .
        sprintf('%02d', $nextNumber)
    );
}
