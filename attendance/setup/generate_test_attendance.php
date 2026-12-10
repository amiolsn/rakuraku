<?php

/**
 * 情報システム科 1年生(2026/04/01 ～ 2026/12/22) および 2年生(2025/04/01 ～ 2026/12/22)の
 * 出欠テストデータ生成スクリプト（危険信号アラート確認用データ含む）
 * ※事前に学校カレンダー（2025/04/01 ～ 2026/12/22）の登録が必要
 */
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php';

set_time_limit(300);    // 処理タイムアウト防止

try {
    $pdo->beginTransaction();

    echo "<h3>出欠テストデータ生成開始</h3>";

    // 1. マスタデータ取得(生徒・科目・教員）
    $dept_stmt = $pdo -> query("
        SELECT department_id
        FROM department
        WHERE department_name LIKE '%情報システム科%'
        LIMIT 1
    ");
    $dept_id = $dept_stmt -> fetchColumn() ?: 1;

    $subject_stmt = $pdo -> prepare("
        SELECT subject_id
        FROM subjects
        WHERE department_id = :dept_id
    ");
    $subject_stmt -> execute([':dept_id' => $dept_id]);
    $subject_ids = $subject_stmt -> fetchAll(PDO::FETCH_COLUMN);

    $teacher_stmt = $pdo -> prepare("
        SELECT teacher_id
        FROM teachers
        WHERE department_id = :dept_id
    ");
    $teacher_stmt -> execute([':dept_id' => $dept_id]);
    $teacher_ids = $teacher_stmt -> fetchAll(PDO::FETCH_COLUMN);

    if (empty($subject_ids) || empty($teacher_ids)) {
        throw new Exception("科目または教員マスタが見つかりません。マスタデータを先に登録してください");
    }

    $students_stmt = $pdo -> prepare("
        SELECT student_id, student_name, grade
        FROM students
        WHERE department_id = :dept_id
            AND status = 1
        ORDER BY grade ASC, student_id ASC 
    ");
    $students_stmt -> execute([':dept_id' => $dept_id]);
    $all_students = $students_stmt -> fetchAll(PDO::FETCH_ASSOC);

    $students_grade1 = array_values(array_filter($all_students, fn ($s) => (int)$s['grade'] == 1));
    $students_grade2 = array_values(array_filter($all_students, fn ($s) => (int)$s['grade'] == 2));

    echo "・対象生徒: 1年生 " . count($students_grade1) . "名 / 2年生 " . count($students_grade2) . "名<br>";

    // 既存テストデータのクリーンアップ
    if (!empty($all_students)) {
        $target_ids   = array_column($all_students, 'student_id');
        $placeholders = implode(',', array_fill(0, count($target_ids), '?'));
        $del_stmt     = $pdo -> prepare("DELETE FROM attendance WHERE student_id IN ({$placeholders})");
        $del_stmt -> execute($target_ids);
        echo "既存の出欠データをリセットしました。（削除件数: " . $del_stmt -> rowCount(). "件<br>";
    }

    // 2. カレンダーから授業日を取得
    $get_school_days = function (PDO $pdo, string $start, string $end, int $dept_id) {
        $stmt = $pdo -> prepare("
            SELECT calendar_date, department_id, is_holiday, start_period, end_period
            FROM school_calendar
            WHERE calendar_date
                BETWEEN :start AND :end
            AND department_id IN (:dept_id, 0)
            ORDER BY calendar_date ASC, department_id ASC
        ");
        $stmt -> execute([
            ':start'   => $start,
            ':end'     => $end,
            ':dept_id' => $dept_id,
        ]);

        $merged = [];
        foreach ($stmt -> fetchAll(PDO::FETCH_ASSOC) as $row) {
            $merged[$row['calendar_date']] = $row;
        }

        $days = [];
        foreach ($merged as $c_date => $cal) {
            if ((int)$cal['is_holiday'] === 0 && (int)$cal['start_period'] > 0 && (int)$cal['end_period'] >= (int)$cal['start_period']) {
                $days[] = [
                    'calendar_date' => $c_date,
                    'start_period'  => (int)$cal['start_period'],
                    'end_period'    => (int)$cal['end_period'],
                ];
            }
        }
        return $days;
    };

    // 1年生: 2026年4月1日 ～ 12月22日
    $days_grade1 = $get_school_days($pdo, '2026-04-01', '2026-12-22', $dept_id);
    // 2年生: 2025年4月1日 ～ 2026年12月22日
    $days_grade2 = $get_school_days($pdo, '2025-04-01', '2026-12-22', $dept_id);

    if (empty($days_grade1) || empty($days_grade2)) {
        throw new Exception("授業データが見つかりません。先に setup_calendar.php を実行してください。");
    }

    echo "・授業日数: 1年生=" .count($days_grade1) . "日 / 2年生=" . count($days_grade2) . "日<br>";

    // 3. 出欠パターン定義と投入処理

    // 出欠ステータスID(1:出席, 2:欠席, 3:遅刻, 4:公欠)
    $STATUS_PRESENT = 1;
    $STATUS_ABSENT  = 2;
    $STATUS_LATE    = 3;
    $STATUS_EXCUSED = 4;

    // 学校全体の交通渋滞・バス遅延日（1限複数人遅刻）を事前に決定
    // 約1.5％の確率（2～3か月に1回）で朝の交通渋滞が発生
    $traffic_jam_dates = [];
    $all_unique_dates  = array_unique(array_merge(
        array_column($days_grade1, 'calendar_date'),
        array_column($days_grade2, 'calendar_date')
    ));
    foreach ($all_unique_dates as $d) {
        if (mt_rand(1, 1000) <= 15) {
            $traffic_jam_dates[$d] = true;
        }
    }

    // DB登録用プリペアドステイトメント(既存データがあれば上書き更新）
    $insert_stmt = $pdo -> prepare("
        INSERT INTO attendance(
            student_id,
            attendance_date,
            period,
            subject_id,
            teacher_id,
            attendance_status_id 
        ) VALUES (
            :student_id,
            :attendance_date,
            :period,
            :subject_id,
            :teacher_id,
            :status_id 
        ) ON DUPLICATE KEY UPDATE
            subject_id = VALUES(subject_id),
            teacher_id = VALUES(teacher_id),
            attendance_status_id = VALUES(attendance_status_id)
    ");

    $total_records = 0;

    // 学年ごとの生徒・授業日ループ処理
    $insert_for_grade = function (array $students, array $days, int $grade) use ($pdo, $dept_id, &$insert_stmt, &$total_records, $subject_ids, $teacher_ids, $traffic_jam_dates, $STATUS_PRESENT, $STATUS_ABSENT, $STATUS_LATE, $STATUS_EXCUSED) {
        if (empty($students)) {
            return;
        }

        $all_student_ids = array_column($students, 'student_id');

        // 欠席時間の上限時間を取得し、危険信号生徒($s_id === 0)の目標欠席時間を設定(残猶予12時間前後)
        $absence_limit     = getAbsenceLimitHours($pdo, $dept_id, $grade);
        $target_alert_abs  = max(1, $absence_limit - 12);
        $alert_absent_used = 0;
        $today_str         = date('Y-m-d');


        foreach ($days as $day) {
            if ($day['calendar_date'] <= $today_str) {
                $past_periods += ($day['end_period'] - $day['start_period'] + 1);
            }
        }

        // 今日時点で確実に残猶予時間20時間以下＆出席率80％未満になる目標値
        $past_target_abs = max($target_alert_abs - 4, (int)ceil($past_periods * 0.23));
        $past_target_abs += min($past_target_abs, $absence_limit - 8);

        foreach ($days as $day_idx => $day) {
            $date         = $day['calendar_date'];
            $start_period = (int)$day['start_period'];
            $end_period   = (int)$day['end_period'];

            // この日が交通渋滞日なら、クラスからランダムに2～4名を1限遅刻対象に選出
            $jam_late_students = [];
            if (isset($traffic_jam_dates[$date])) {
                $pick_count = min(mt_rand(2, 4), count($all_student_ids));
                $picked_key = (array)array_rand($all_student_ids, $pick_count);
                foreach ($picked_key as $k) {
                    $jam_late_students[] = (int)$all_student_ids[$k];
                }
            }

            foreach ($students as $s_idx => $student) {
                $student_id = (int)$student['student_id'];

                // 初期化：その日の連続ブロック範囲
                $absent_start  = null;
                $absent_end    = null;
                $excused_start = null;
                $excused_end   = null;
                $is_late_1st   = false;

                // 公欠ブロック判定
                if ($s_idx !== 0) {
                    $excused_permil = ($grade === 2 || $s_idx === 2) ? 15 : 0;

                    if (mt_rand(1, 1000) <= $excused_permil) {
                        $ex_pat = mt_rand(1, 4);
                        if ($ex_pat === 1) {
                            // 午前公欠
                            $excused_start = $start_period;
                            $excused_end   = min($start_period, $end_period);
                        } elseif ($ex_pat === 2) {
                            // 午後公欠
                            $excused_start = min(5, $end_period);
                            $excused_end   = $end_period;
                        } elseif ($ex_pat === 3) {
                            // 午後の一部公欠
                            $excused_start = min(5, $end_period);
                            $excused_end   = min(6, $end_period);
                        } else {
                            // 終日公欠
                            $excused_start = $start_period;
                            $excused_end   = $end_period;
                        }
                    }
                }

                // 欠席ブロック判定
                if ($s_idx === 0) {
                    // 【危険信号アラート生徒】目標欠席時間に達するまで計画的に欠席を発生させる
                    $current_goal = ($date <= $today_str) ? $past_target_abs : $target_alert_abs;
                    $remain_need  = $current_goal - $alert_absent_used;

                    if ($remain_need > 0 && $day_idx % 3 !== 0) {
                        $ab_pat = mt_rand(1, 10);
                        if ($ab_pat <= 6 && $remain_need >= ($end_period - $start_period + 1)) {
                            // 終日欠席
                            $absent_start = $start_period;
                            $absent_end   = $end_period;
                        } elseif ($ab_pat <= 9 && $remain_need >= 3) {
                            // 午後欠席・早退
                            $absent_start = min(5, $end_period);
                            $absent_end   = $end_period;
                        } else {
                            // 午後一部欠席
                            $absent_start = $start_period;
                            $absent_end   = min($start_period + min(1, $remain_need - 1), $end_period);
                        }
                        $alert_absent_used += ($absent_end - $absent_start + 1);
                    }
                } elseif ($excused_start === null) {
                    // 一般生徒・遅刻常習犯の欠席判定

                    $absent_permil = ($s_idx === 1) ? 40 : 15;

                    if (mt_rand(1, 1000) <= $absent_permil) {
                        $ab_pat = mt_rand(1, 10);
                        if ($ab_pat <= 5) {
                            // 終日欠席
                            $absent_start = $start_period;
                            $absent_end   = $end_period;
                        } elseif ($ab_pat <= 8) {
                            // 午後欠席・早退
                            $absent_start = min(5, $end_period);
                            $absent_end   = $end_period;
                        } else {
                            // 午前一部欠席
                            $absent_start = $start_period;
                            $absent_end   = min($start_period + 1, $end_period);
                        }
                    }
                }

                // 一限目の遅刻判定
                $is_1st_blocked = ($excused_start !== null && $excused_start <= $start_period) || ($absent_start !== null && $absent_start <= $start_period);

                if (!$is_1st_blocked) {
                    if ($s_idx === 1 && mt_rand(1, 100) <= 65) {
                        // 常習遅刻生徒：登校日の65%で1限遅刻
                        $is_late_1st = true;
                    } elseif (in_array($student_id, $jam_late_students, true)) {
                        $is_late_1st = true;
                    }
                }

                // コマごとのデータ生成
                for ($p = $start_period; $p <= $end_period; $p++) {
                    // 曜日と時限から科目・単葉教員を分散して割り当て
                    $sub_idx = ($p + (int)date('N', strtotime($date))) % count($subject_ids);
                    $tch_idx = ($p + (int)date('w', strtotime($date))) % count($teacher_ids);

                    if ($excused_start !== null && $p >= $excused_start && $p <= $excused_end) {
                        $status = $STATUS_EXCUSED;
                    } elseif ($absent_start !== null && $p >= $absent_start && $p <= $absent_end) {
                        $status = $STATUS_ABSENT;
                    } elseif ($p === $start_period && $is_late_1st) {
                        $status = $STATUS_LATE;
                    } else {
                        $status = $STATUS_PRESENT;
                    }

                    $insert_stmt -> execute([
                        ':student_id'             => $student_id,
                        ':attendance_date'        => $date,
                        ':period'                 => $p,
                        ':subject_id'             => $subject_ids[$sub_idx],
                        ':teacher_id'             => $teacher_ids[$tch_idx],
                        ':status_id'              => $status,
                    ]);
                    $total_records++;
                }
            }
        }


        echo " → {$grade}年生 アラート対象生徒（{$students[0]['student_name']}）の累計欠席: {$alert_absent_used}時間 / 上限 {$absence_limit}時間（残猶予: " . max(0, $absence_limit - $alert_absent_used) . "時間）<br>";
    };

    echo "・1年生データ投入中(2026/04/01 ～ 2026/12/22) ... <br>";
    $insert_for_grade($students_grade1, $days_grade1, 1);

    echo "・2年生データ投入中(2025/04/01 ～ 2026/12/22) ... <br>";
    $insert_for_grade($students_grade2, $days_grade2, 2);

    $pdo->commit();
    echo "<p style='color: green, font-weight: bold;'>出欠データの登録完了 （合計: {$total_records} 件）</p>";

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    die("<p style='color:red;'>エラー: " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "</p>");
}
