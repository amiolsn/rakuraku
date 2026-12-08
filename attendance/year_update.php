<?php
require_once 'db.php';
require_once 'auth.php';
require_once 'functions.php';
// 管理者以外はアクセス不可
if (empty($_SESSION['user']['is_admin'])) {
    http_response_code(403);
    exit('アクセス権限がありません。');
}

// CSRFトークンの発行
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// 更新前年度の取得
$fromFiscalYear = null;
$toFiscalYear = null;
$yearError = '';

if (isset($_GET['from_fiscal_year'])) {
    $inputYear = $_GET['from_fiscal_year'];

    if (
        is_string($inputYear) &&
        preg_match('/^\d{4}$/', $inputYear) &&
        (int)$inputYear >= 2000
    ) {
        $fromFiscalYear = (int)$inputYear;
        $toFiscalYear = $fromFiscalYear + 1;
    } else {
        $yearError = '年度は西暦4桁の数字で入力してください。';
    }
}


//在校生と学科ごとの最終学年を取得
$sql = "
    SELECT
        s.student_id,
        s.student_name,
        s.grade,
        s.student_group,
        s.department_id,
        s.status,
        d.department_name,
        cr.max_grade
    FROM students s
    JOIN department d
        ON s.department_id = d.department_id
    LEFT JOIN (
        SELECT 
            department_id,
            COUNT(*) AS max_grade
        FROM course_requirements
        GROUP BY department_id
    ) cr
        ON s.department_id = cr.department_id
    WHERE s.status = 1
    ORDER BY
        s.department_id ASC,
        s.grade ASC,
        s.student_id ASC
";

$stmt = $pdo->prepare($sql);
$stmt->execute();

$students = $stmt->fetchALL(PDO::FETCH_ASSOC);

//対象者を分類
$promotionStudents = [];
$graduationStudents = [];
$errorStudents = [];

foreach ($students as $student) {
    $grade = (int)$student['grade'];
    $maxGrade = $student['max_grade'] !== null
        ? (int)$student['max_grade']
        : null;

    //学校情報に不整合がある場合
    if (
        $maxGrade === null ||
        $grade < 1 ||
        $grade > $maxGrade
    ) {
        $errorStudents[] = $student;
        continue;
    }

    //最終学年なら修了対象
    if ($grade === $maxGrade) {
        $graduationStudents[] = $student;
    } else {
        $promotionStudents[] = $student;
    }
}

$canUpdate = (
    $fromFiscalYear !== null &&
    count($errorStudents) === 0
);
?>

<!DOCTYPE html>
<html lang="ja">

<head>
    <meta charset="UTF-8">
    <title>らくらく出席簿 - 年度更新</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/year_update.css">

</head>

<body>
    <?php require_once 'components/header.php'; ?>

    <main class="admin-body year-update-page">
        <h2>年度更新</h2>

        <section class="year-card">
            <h3>更新年度</h3>
            <form method="GET" action="year_update.php" class="year-form">
                <label for="from_fiscal_year">
                    更新前年度（西暦）
                </label>

                <input
                    type="number"
                    id="from_fiscal_year"
                    name="from_fiscal_year"
                    min="2000"
                    max="9999"
                    required
                    value="<?= htmlspecialchars(
                                (string)($fromFiscalYear ?? ''),
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>">

                <button type="submit">年度を確認</button>
            </form>

            <?php if ($yearError !== ''): ?>
                <p><?= htmlspecialchars($yearError) ?></p>
            <?php endif; ?>

            <?php if ($fromFiscalYear !== null): ?>
                <p>
                    更新前年度：
                    <strong><?= $fromFiscalYear ?>年度</strong>
                </p>

                <p>
                    更新先年度：
                    <strong><?= $toFiscalYear ?>年度</strong>
                </p>
            <?php endif; ?>
        </section>

        <section class="year-card">
            <h3>進級対象者（<?= count($promotionStudents) ?>名）</h3>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>学籍番号</th>
                            <th>氏名</th>
                            <th>学科</th>
                            <th>現在の学年</th>
                            <th>更新後の学年</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($promotionStudents)): ?>
                            <tr>
                                <td colspan="5">進級対象者はいません。</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($promotionStudents as $student): ?>
                                <tr>
                                    <td><?= htmlspecialchars($student['student_id']) ?></td>
                                    <td><?= htmlspecialchars($student['student_name']) ?></td>
                                    <td><?= htmlspecialchars($student['department_name']) ?></td>
                                    <td><?= (int)$student['grade'] ?>年</td>
                                    <td><?= (int)$student['grade'] + 1 ?>年</td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="year-card">
            <h3>卒業・退校対象者（<?= count($graduationStudents) ?>名）</h3>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>学籍番号</th>
                            <th>氏名</th>
                            <th>学科</th>
                            <th>現在の学年</th>
                            <th>更新後の状態</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($graduationStudents)): ?>
                            <tr>
                                <td colspan="5">卒業・退校対象者はいません。</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($graduationStudents as $student): ?>
                                <tr>
                                    <td><?= htmlspecialchars($student['student_id']) ?></td>
                                    <td><?= htmlspecialchars($student['student_name']) ?></td>
                                    <td><?= htmlspecialchars($student['department_name']) ?></td>
                                    <td><?= (int)$student['grade'] ?>年</td>
                                    <td>修了・卒業（在校 → 退校）</td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="year-card">
            <h3>要確認（<?= count($errorStudents) ?>名）</h3>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>学籍番号</th>
                            <th>氏名</th>
                            <th>学科</th>
                            <th>現在の学年</th>
                            <th>理由</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($errorStudents)): ?>
                            <tr>
                                <td colspan="5">要確認の生徒はいません。</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($errorStudents as $student): ?>
                                <tr>
                                    <td><?= htmlspecialchars($student['student_id']) ?></td>
                                    <td><?= htmlspecialchars($student['student_name']) ?></td>
                                    <td><?= htmlspecialchars($student['department_name']) ?></td>
                                    <td><?= (int)$student['grade'] ?>年</td>
                                    <td>終了要件または学年情報を確認してください。</td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if (!$canUpdate): ?>
                <p class="error-message">
                    要確認の生徒がいるため、年度更新を実行できません。
                    生徒情報と終了要件を確認してください。
                </p>
            <?php else: ?>
                <p>
                    対象者の確認が完了しました。
                    年度更新を実行できる状態です。
                </p>

                <form method="POST" action="execute_year_update.php" onsubmit="return confirm('本当に年度更新を実行しますか？\n\n実行すると、生徒の学年や在校状態が変更されます。\nこの処理は取り消せません。');">
                    <input
                        type="hidden"
                        name="from_fiscal_year"
                        value="<?= (int)$fromFiscalYear ?>">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars(
                                    $_SESSION['csrf_token'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>">

                    <button type="submit">
                        年度更新を実行する
                    </button>
                </form>
            <?php endif; ?>
        </section>
    </main>
</body>

</html>