<?php
// half_year_graduation.php
// 半年課程の修了対象者一覧
require_once 'auth.php';
require_once 'db.php';
require_once 'student_number_config.php';
// 管理者以外はアクセス不可
if (empty($_SESSION['user']['is_admin'])) {
    http_response_code(403);
    exit('アクセス権限がありません。');
}

// 半年課程の学科IDを取得
$halfYearDepartmentIds = array_keys(
    array_filter(
        $departmentCourseTypes,
        fn($type) => $type === 'half_year'
    )
);
// CSRFトークンの発行
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$students = [];

if (!empty($halfYearDepartmentIds)) {
    //プレースホルダを学科数分作成
    $placeholders = implode(
        ', ',
        array_fill(0, count($halfYearDepartmentIds), '?')
    );

    //修了対象者を取得
    $sql = "
    SELECT
        s.student_id,
        s.student_name,
        s.grade,
        s.student_group,
        s.department_id,
        d.department_name
    FROM students s
    JOIN department d
        ON s.department_id = d.department_id
    WHERE s.status = 1
      AND s.department_id IN ($placeholders)
      AND SUBSTRING(
            LPAD(CAST(s.student_id AS CHAR), 9, '0'),
            6,
            2  
    ) = '01'
    ORDER BY s.department_id,
             s.student_id
";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($halfYearDepartmentIds);

    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$studentCount  = count($students);
?>

<!DOCTYPE html>
<html lang="ja">

<head>
    <meta charset="UTF-8">
    <title>らくらく出席簿 - 半年課程修了処理</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/year_update.css">

</head>

<body>
    <?php require_once 'components/header.php'; ?>

    <main class="admin-body year-update-page">
        <h2>半年課程修了処理</h2>

        <section class="year-card">
            <h3>修了対象者(<?= $studentCount  ?>名)</h3>

            <p>半年課程の前期入校者のうち、
                現在在校中の生徒を修了対象者として表示しています。
            </p>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>学籍番号</th>
                            <th>氏名</th>
                            <th>学科</th>
                            <th>現在の学年</th>
                            <th>クラス</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($students)): ?>
                            <tr>
                                <td colspan="5">
                                    修了者はいません。
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($students as $student): ?>
                                <tr>
                                    <td><?= htmlspecialchars($student['student_id']) ?></td>
                                    <td><?= htmlspecialchars($student['student_name']) ?></td>
                                    <td><?= htmlspecialchars($student['department_name']) ?></td>
                                    <td><?= (int)$student['grade'] ?>年</td>
                                    <td><?= htmlspecialchars($student['student_group'] ?? '') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($studentCount  > 0): ?>
                <p>
                    対象者の確認が完了したら、修了処理を実行してください。
                </p>

                <form method="POST" action="execute_half_year_graduation.php" onsubmit="return confirm('本当に半年課程の修了処理を実行しますか？\n\n対象者<?= $studentCount  ?>名の在校状態が変更されます。\nこの処理は取り消せません。');">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars(
                                    $_SESSION['csrf_token'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>">

                    <button type="submit">
                        修了処理を実行する
                    </button>
                </form>
            <?php endif; ?>
        </section>
    </main>
</body>

</html>