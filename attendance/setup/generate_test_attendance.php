<?php

/**
 * 情報システム科 1年生(2026/04/01 ～ 2026/12/22) および 2年生(2025/04/01 ～ 2026/12/22)の
 * 出欠テストデータ生成スクリプト
 *
 * 【生成パターン（各学年）】
 * ・上限超過（手遅れ）：1名（出席率 70%前後・赤色警告・残猶予 0h）
 * ・ギリギリ注意ライン：1～2名（出席率 81%～84%台）
 * ・無遅刻無欠席（皆勤）：1名（出席率 100.0%）
 * ・一般生徒：その他全員（出席率 91%～97%前後）
 */
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php';

set_time_limit(300); // 処理タイムアウト防止

try {
    $pdo->beginTransaction();

    echo "<h3>出欠テストデータ生成開始</h3>";

    // 1. マスタデータ取得（学科・科目・教員・生徒）
    $dept_stmt = $pdo->query("
        SELECT department_id
        FROM department
        WHERE department_name LIKE '%情報システム科%'
        LIMIT 1
    ");
    $dept_id = (int)($dept_stmt->fetchColumn() ?: 1);

    $subject_stmt = $pdo->prepare("
        SELECT subject_id
        FROM subjects
        WHERE department_id = :dept_id
    ");
    $subject_stmt->execute([':dept_id' => $dept_id]);
    $subject_ids = $subject_stmt->fetchAll(PDO::FETCH_COLUMN);

    $teacher_stmt = $pdo->prepare("
        SELECT teacher_id
        FROM teachers
        WHERE department_id = :dept_id
    ");
    $teacher_stmt->execute([':dept_id' => $dept_id]);
    $teacher_ids = $teacher_stmt->fetchAll(PDO::FETCH_COLUMN);

    if (empty($subject_ids) || empty($teacher_ids)) {
        throw new Exception("科目または教員マスタが見つかりません。マスタデータを先に登録してください。");
    }

    $students_stmt = $pdo->prepare("
        SELECT student_id, student_name, grade
        FROM students
        WHERE department_id = :dept_id
          AND status = 1
        ORDER BY grade ASC, student_id ASC
    ");
    $students_stmt->execute([':dept_id' => $dept_id]);
    $all_students = $students_stmt->fetchAll(PDO::FETCH_ASSOC);

    $students_grade1 = array_values(array_filter($all_students, fn ($s) => (int)$s['grade'] === 1));
    $students_grade2 = array_values(array_filter($all_students, fn ($s) => (int)$s['grade'] === 2));

    echo "・対象生徒: 1年生 " . count($students_grade1) . "名 / 2年生 " . count($students_grade2) . "名<br>";

    // 既存テストデータのクリーンアップ
    if (!empty($all_students)) {
        $target_ids   = array_column($all_students, 'student_id');
        $placeholders = implode(',', array_fill(0, count($target_ids), '?'));
        $del_stmt     = $pdo->prepare("DELETE FROM attendance WHERE student_id IN ({$placeholders})");
        $del_stmt->execute($target_ids);
        echo "・既存の出欠データをリセットしました（削除件数: " . $del_stmt->rowCount() . "件）<br>";
    }

    // 2. カレンダーから授業日を取得（学科個別設定優先）
    $get_school_days = function (PDO $pdo, string $start, string $end, int $dept_id) {
        $stmt = $pdo->prepare("
            SELECT calendar_date, department_id, is_holiday, start_period, end_period
            FROM school_calendar
            WHERE calendar_date BETWEEN :start AND :end
              AND department_id IN (:dept_id, 0)
            ORDER BY calendar_date ASC, department_id ASC
        ");
        $stmt->execute([
            ':start'   => $start,
            ':end'     => $end,
            ':dept_id' => $dept_id,
        ]);

        $merged = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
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

    $days_grade1 = $get_school_days($pdo, '2026-04-01', '2026-12-22', $dept_id);
    $days_grade2 = $get_school_days($pdo, '2025-04-01', '2026-12-22', $dept_id);

    if (empty($days_grade1) || empty($days_grade2)) {
        throw new Exception("授業データが見つかりません。先に学校カレンダー（2025/04/01 ～ 2026/12/22）を生成してください。");
    }

    echo "・授業日数: 1年生=" . count($days_grade1) . "日 / 2年生=" . count($days_grade2) . "日<br>";

    // 3. 指定した目標欠席時間ぴったりになるよう、授業日リストに欠席コマを自然分散させるヘルパー関数
    $allocate_absences = function (array $day_list, int $target_hours): array {
        $map = []; // ['YYYY-MM-DD' => [period => true]]
        if ($target_hours <= 0 || empty($day_list)) {
            return $map;
        }

        $shuffled = $day_list;
        shuffle($shuffled);

        $remain = $target_hours;
        foreach ($shuffled as $day) {
            if ($remain <= 0) {
                break;
            }
            $d       = $day['calendar_date'];
            $start_p = $day['start_period'];
            $end_p   = $day['end_period'];
            $day_len = $end_p - $start_p + 1;

            // 終日欠席・午後欠席・午前一部欠席から自然なパターンを選択
            $pat = mt_rand(1, 10);
            if ($pat <= 5 && $remain >= $day_len) {
                $s = $start_p;
                $e = $end_p;
            } elseif ($pat <= 8 && $remain >= 3) {
                $e = $end_p;
                $s = max($start_p, $end_p - min(2, $remain - 1));
            } else {
                $len = min($remain, $day_len, mt_rand(1, 2));
                $s   = $start_p;
                $e   = $start_p + $len - 1;
            }

            for ($p = $s; $p <= $e; $p++) {
                if ($remain <= 0) {
                    break;
                }
                $map[$d][$p] = true;
                $remain--;
            }
        }

        return $map;
    };

    // 出欠ステータス定数
    $STATUS_PRESENT = 1;
    $STATUS_ABSENT  = 2;
    $STATUS_LATE    = 3;
    $STATUS_EXCUSED = 4;

    // 交通渋滞・バス遅延日（1限複数人遅刻）を事前決定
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

    $insert_stmt = $pdo->prepare("
        INSERT INTO attendance (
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

    // 4. 学年ごとの生成処理
    $insert_for_grade = function (array $students, array $days, int $grade) use (
        $pdo,
        $dept_id,
        &$insert_stmt,
        &$total_records,
        $subject_ids,
        $teacher_ids,
        $traffic_jam_dates,
        $allocate_absences,
        $STATUS_PRESENT,
        $STATUS_ABSENT,
        $STATUS_LATE,
        $STATUS_EXCUSED
    ) {
        $st_count = count($students);
        if ($st_count === 0) {
            return;
        }

        $today_str     = date('Y-m-d');
        $absence_limit = getAbsenceLimitHours($pdo, $dept_id, $grade);

        // 「今日以前」と「明日～12/22」に日程を分割
        $past_days   = array_values(array_filter($days, fn ($d) => $d['calendar_date'] <= $today_str));
        $future_days = array_values(array_filter($days, fn ($d) => $d['calendar_date'] > $today_str));

        $calc_periods = function (array $d_list): int {
            $sum = 0;
            foreach ($d_list as $d) {
                $sum += ($d['end_period'] - $d['start_period'] + 1);
            }
            return $sum;
        };

        $past_periods   = $calc_periods($past_days);
        $future_periods = $calc_periods($future_days);
        $all_periods    = $past_periods + $future_periods;

        // 各生徒の役割・目標欠席時間・欠席スケジュールマップを事前構築
        $student_plans   = [];
        $non_perfect_ids = []; // 皆勤以外の生徒IDリスト（渋滞遅刻対象用）

        foreach ($students as $s_idx => $student) {
            $st_id = (int)$student['student_id'];

            // 役割の割り当て
            if ($s_idx === 0) {
                // 【1】絶望的に手遅れ（欠席上限超過＆出席率80%未満）
                $role       = 'hopeless';
                $role_label = '上限超過（手遅れ・赤警告）';
                $past_abs   = $absence_limit + mt_rand(25, 45);
                $future_abs = min($future_periods, mt_rand(7, 14));
            } elseif ($s_idx === 1 && $st_count >= 3) {
                // 【2】ギリギリ注意ライン①（出席率 81.8%前後）
                $role       = 'borderline_1';
                $role_label = '注意ライン①（出席率 81〜82%台）';
                $past_abs   = (int)round($past_periods * 0.182);
                $future_abs = (int)round($future_periods * 0.182);
                if ($past_abs + $future_abs >= $absence_limit) {
                    $past_abs   = max(1, $absence_limit - 18);
                    $future_abs = 6;
                }
            } elseif ($s_idx === 2 && $st_count >= 5) {
                // 【3】ギリギリ注意ライン②（出席率 84.2%前後）
                $role       = 'borderline_2';
                $role_label = '注意ライン②（出席率 83〜84%台）';
                $past_abs   = (int)round($past_periods * 0.158);
                $future_abs = (int)round($future_periods * 0.158);
                if ($past_abs + $future_abs >= $absence_limit) {
                    $past_abs   = max(1, $absence_limit - 25);
                    $future_abs = 6;
                }
            } elseif ($s_idx === $st_count - 1 && $st_count >= 2) {
                // 【4】無遅刻・無欠席（皆勤）
                $role       = 'perfect';
                $role_label = '無遅刻・無欠席（皆勤）';
                $past_abs   = 0;
                $future_abs = 0;
            } else {
                // 【5】一般生徒（出席率 91%～97%前後）
                $role        = 'normal';
                $role_label  = '一般（そこそこ欠席あり）';
                $rate_permil = mt_rand(30, 135); // 欠席率 3.0% ～ 13.5%
                $past_abs    = (int)round($past_periods * ($rate_permil / 1000));
                $future_abs  = (int)round($future_periods * ($rate_permil / 1000));
            }

            if ($role !== 'perfect') {
                $non_perfect_ids[] = $st_id;
            }

            $absent_map = array_replace_recursive(
                $allocate_absences($past_days, $past_abs),
                $allocate_absences($future_days, $future_abs)
            );

            $student_plans[$st_id] = [
                'role'          => $role,
                'role_label'    => $role_label,
                'absent_map'    => $absent_map,
                'is_late_habit' => ($role === 'normal' && ($s_idx % 4 === 3)),
                'past_abs_cnt'  => 0,
                'total_abs_cnt' => 0,
            ];
        }

        // 日付ループで全コマを登録
        foreach ($days as $day) {
            $date         = $day['calendar_date'];
            $start_period = $day['start_period'];
            $end_period   = $day['end_period'];
            $is_past      = ($date <= $today_str);

            // 交通渋滞日なら皆勤生徒以外から2～3名を1限遅刻に選出
            $jam_late_students = [];
            if (isset($traffic_jam_dates[$date]) && !empty($non_perfect_ids)) {
                $pick_count = min(mt_rand(2, 3), count($non_perfect_ids));
                $picked_key = (array)array_rand($non_perfect_ids, $pick_count);
                foreach ($picked_key as $k) {
                    $jam_late_students[] = $non_perfect_ids[$k];
                }
            }

            foreach ($students as $student) {
                $st_id = (int)$student['student_id'];
                $plan  = &$student_plans[$st_id];
                $role  = $plan['role'];

                // 公欠判定（一般生徒のみ低確率で発生）
                $excused_start = null;
                $excused_end   = null;
                $has_day_abs   = !empty($plan['absent_map'][$date]);

                if ($role === 'normal' && !$has_day_abs && mt_rand(1, 1000) <= 18) {
                    $ex_pat = mt_rand(1, 3);
                    if ($ex_pat === 1) {
                        $excused_start = $start_period;
                        $excused_end   = min($start_period + 3, $end_period);
                    } elseif ($ex_pat === 2) {
                        $excused_start = min(5, $end_period);
                        $excused_end   = $end_period;
                    } else {
                        $excused_start = $start_period;
                        $excused_end   = $end_period;
                    }
                }

                // 1限遅刻判定（皆勤生徒は絶対に遅刻しない）
                $is_late_1st    = false;
                $is_1st_blocked = ($excused_start !== null && $excused_start <= $start_period)
                               || isset($plan['absent_map'][$date][$start_period]);

                if ($role !== 'perfect' && !$is_1st_blocked) {
                    if ($plan['is_late_habit'] && mt_rand(1, 100) <= 45) {
                        $is_late_1st = true;
                    } elseif (in_array($st_id, $jam_late_students, true)) {
                        $is_late_1st = true;
                    } elseif ($role === 'normal' && mt_rand(1, 100) <= 4) {
                        $is_late_1st = true;
                    }
                }

                for ($p = $start_period; $p <= $end_period; $p++) {
                    $sub_idx = ($p + (int)date('N', strtotime($date))) % count($subject_ids);
                    $tch_idx = ($p + (int)date('w', strtotime($date))) % count($teacher_ids);

                    if ($excused_start !== null && $p >= $excused_start && $p <= $excused_end) {
                        $status = $STATUS_EXCUSED;
                    } elseif (isset($plan['absent_map'][$date][$p])) {
                        $status = $STATUS_ABSENT;
                        $plan['total_abs_cnt']++;
                        if ($is_past) {
                            $plan['past_abs_cnt']++;
                        }
                    } elseif ($p === $start_period && $is_late_1st) {
                        $status = $STATUS_LATE;
                    } else {
                        $status = $STATUS_PRESENT;
                    }

                    $insert_stmt->execute([
                        ':student_id'      => $st_id,
                        ':attendance_date' => $date,
                        ':period'          => $p,
                        ':subject_id'      => $subject_ids[$sub_idx],
                        ':teacher_id'      => $teacher_ids[$tch_idx],
                        ':status_id'       => $status,
                    ]);
                    $total_records++;
                }
                unset($plan);
            }
        }

        // 生成結果サマリー（出席率・欠席時間・残猶予）を表示
        echo "<h4>【{$grade}年生 生成結果（欠席上限: {$absence_limit}時間）】</h4><ul>";
        foreach ($students as $student) {
            $st_id    = (int)$student['student_id'];
            $p_info   = $student_plans[$st_id];
            $rate_now = $past_periods > 0 ? round((($past_periods - $p_info['past_abs_cnt']) / $past_periods) * 100, 1) : 100.0;
            $rate_end = $all_periods > 0 ? round((($all_periods - $p_info['total_abs_cnt']) / $all_periods) * 100, 1) : 100.0;
            $rem_now  = max(0, $absence_limit - $p_info['past_abs_cnt']);
            $rem_end  = max(0, $absence_limit - $p_info['total_abs_cnt']);

            echo "<li><strong>{$student['student_name']}</strong> [{$p_info['role_label']}] ： "
               . "今日時点 出席率 <strong>{$rate_now}%</strong>（欠席 {$p_info['past_abs_cnt']}h / 残猶予 {$rem_now}h） ／ "
               . "12/22時点 出席率 <strong>{$rate_end}%</strong>（欠席 {$p_info['total_abs_cnt']}h / 残猶予 {$rem_end}h）</li>";
        }
        echo "</ul>";
    };

    $insert_for_grade($students_grade1, $days_grade1, 1);
    $insert_for_grade($students_grade2, $days_grade2, 2);

    $pdo->commit();
    echo "<p style='color: green; font-weight: bold;'>出欠データの登録完了 （合計: {$total_records} 件）</p>";
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    die("<p style='color:red;'>エラー: " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "</p>");
}
