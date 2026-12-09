<?php

/**
 * 学校カレンダー生成・祝日計算・時間数管理関数
 */

/**
 * 対象日のカレンダー情報(休校日判定、理由、最大時限数)を取得する
 *
 * @param  PDO    $pdo
 * @param  string $target_date
 * @param  int    $department_id
 * @return array  ['is_holiday' => bool, 'description' => string, 'max_period' => int]
 */
function getCalendarInfo(PDO $pdo, string $target_date, int $department_id = 0): array
{
    // カレンダーテーブルから対象日の情報を取得
    $stmt = $pdo->prepare("
        SELECT
            calendar_date,
            department_id,
            is_holiday,
            start_period,
            end_period,
            max_period,
            description
        FROM school_calendar
        WHERE calendar_date = :target_date
            AND department_id IN (:dept_id, 0)
        ORDER BY department_id DESC
        LIMIT 1
    ");
    $stmt->execute([
        ':target_date' => $target_date,
        ':dept_id'     => $department_id,
    ]);
    $row = $stmt -> fetch(PDO::FETCH_ASSOC);

    if ($row) {
        return [
            'calendar_date' => $row['calendar_date'],
            'department_id' => (int)$row['department_id'],
            'is_holiday'    => (int)$row['is_holiday'],
            'start_period'  => (int)$row['start_period'],
            'end_period'    => (int)$row['end_period'],
            'max_period'    => (int)$row['max_period'],
            'description'   => $row['description'] ?? '',
        ];
    }

    // カレンダー未登録のフォールバック
    return [
        'calendar_date'     => $target_date,
            'department_id' => 0,
            'is_holiday'    => 0,
            'start_period'  => 1,
            'end_period'    => 7,
            'max_period'    => 7,
            'description'   => '',
    ];
}

/**
 * 指定年の日本の祝日一覧を取得する
 *
 * @param  int   $year
 * @return array ['YYYY-MM-DD' => '祝日名', ...]
 */
function getJapaneseHolidays(int $year): array
{
    $holidays = [];

    // 固定祝日
    $holidays["{$year}-01-01"] = '元旦';
    $holidays["{$year}-02-11"] = '建国記念の日';
    $holidays["{$year}-02-23"] = '天皇誕生日';
    $holidays["{$year}-04-29"] = '昭和の日';
    $holidays["{$year}-05-03"] = '憲法記念日';
    $holidays["{$year}-05-04"] = 'みどりの日';
    $holidays["{$year}-05-05"] = 'こどもの日';
    $holidays["{$year}-06-23"] = '慰霊の日';
    $holidays["{$year}-08-11"] = '山の日';
    $holidays["{$year}-11-03"] = '文化の日';
    $holidays["{$year}-11-23"] = '勤労感謝の日';

    // ハッピーマンデー（成人の日:1月第2月曜 / 海の日: 7月第3月曜 / 敬老の日: 9月第3月曜 / スポーツの日: 10月第2月曜）
    $holidays[date('Y-m-d', strtotime("second monday of january {$year}"))]  = '成人の日';
    $holidays[date('Y-m-d', strtotime("third monday of july {$year}"))]      = '海の日';
    $holidays[date('Y-m-d', strtotime("third monday of september {$year}"))] = '敬老の日';
    $holidays[date('Y-m-d', strtotime("second monday of october {$year}"))]  = '体育の日';

    // 春分の日・秋分の日
    $spring_equinox_day                                            = floor(20.8431 + 0.242194 * ($year - 1980) - floor(($year - 1980) / 4));
    $autumn_equinox_day                                            = floor(23.2488 + 0.242194 * ($year - 1980) - floor(($year - 1980) / 4));
    $holidays[sprintf('%04d-03-%02d', $year, $spring_equinox_day)] = '春分の日';
    $holidays[sprintf('%04d-09-%02d', $year, $autumn_equinox_day)] = '秋分の日';

    // 国民の休日の判定（祝日に挟まれた平日）
    $citizen_holidays = [];
    foreach ($holidays as $date => $name) {
        $two_days_later = date('Y-m-d', strtotime('+2 days', strtotime($date)));
        $between_day    = date('Y-m-d', strtotime('+1 day', strtotime($date)));

        // 2日後も祝日であり、かつ間の日が祝日でもない場合
        if (isset($holidays[$two_days_later]) && !isset($holidays[$between_day])) {
            if ((int)date('w', strtotime($between_day)) !== 0) {
                $citizen_holidays[$between_day] = '国民の休日';
            }
        }
    }
    $holidays = array_merge($holidays, $citizen_holidays);

    // 振替休日の判定
    $substitute_holidays = [];
    foreach ($holidays as $date => $name) {
        if ((int)date('w', strtotime($date)) === 0) {
            $next_day = date('Y-m-d', strtotime('+1 day', strtotime($date)));
            while (isset($holidays[$next_day]) || isset($substitute_holidays[$next_day])) {
                $next_day = date('Y-m-d', strtotime('+1 day', strtotime($next_day)));
            }
            $substitute_holidays[$next_day] = '振替休日';
        }
    }

    $all_holidays = array_merge($holidays, $substitute_holidays);
    ksort($all_holidays);

    return $all_holidays;
}

/**
 * 指定期間のベースカレンダーを自動生成・初期化する（平日/土日/祝日自動判定)
 *
 * @param  PDO    $pdo
 * @param  string $start_date         開始日 (Y-m-d)
 * @param  string $end_date           終了日 (Y-m-d)
 * @param  int    $default_max_period (初期値7)
 * @param  int    $department_id
 * @return int    登録・更新件数
 */
function generateBaseSchoolCalendar(PDO $pdo, string $start_date, string $end_date, int $default_max_period = 7, int $department_id = 0): int
{
    $start_year = (int)date('Y', strtotime($start_date));
    $end_year   = (int)date('Y', strtotime($end_date));

    // 対象年度の祝日を取得
    $holidays = [];
    for ($y = $start_year; $y <= $end_year; $y++) {
        $holidays = array_merge($holidays, getJapaneseHolidays($y));
    }

    $stmt = $pdo->prepare("
        INSERT INTO school_calendar (
            calendar_date,
            department_id,
            is_holiday,
            start_period,
            end_period,
            max_period,
            description
        )
        VALUE (
            :calendar_date,
            :department_id,
            :is_holiday,
            :start_period,
            :end_period,
            :max_period,
            :description
        )
        ON DUPLICATE KEY UPDATE
            is_holiday = VALUES(is_holiday),
            start_period = VALUES(start_period),
            end_period = VALUES(end_period),
            max_period = VALUES(max_period),
            description = VALUES(description)
    ");

    $start = new DateTime($start_date);
    $end   = new DateTime($end_date);
    $end->modify('+1 day');   // 終了日も含める
    $interval = new DateInterval('P1D');
    $period   = new DatePeriod($start, $interval, $end);

    $count = 0;
    foreach ($period as $dt) {
        $date_str = $dt->format('Y-m-d');
        $w        = (int)$dt->format('w');

        if (isset($holidays[$date_str])) {
            // 祝日（振替休日・国民の休日を含む）
            $is_holiday   = 1;
            $start_period = 0;
            $end_period   = 0;
            $max_period   = 0;
            $desc         = $holidays[$date_str];
        } elseif ($w === 0) {
            // 日曜
            $is_holiday   = 1;
            $start_period = 0;
            $end_period   = 0;
            $max_period   = 0;
            $desc         = '日曜日';
        } elseif ($w === 6) {
            // 土曜
            $is_holiday   = 1;
            $start_period = 0;
            $end_period   = 0;
            $max_period   = 0;
            $desc         = '土曜日';
        } else {
            // 平日授業日
            $is_holiday   = 0;
            $start_period = 1;
            $end_period   = $default_max_period;
            $max_period   = $default_max_period;
            $desc         = '';
        }

        $stmt->execute([
            ':calendar_date'   => $date_str,
            ':department_id'   => $department_id,
            ':is_holiday'      => $is_holiday,
            ':start_period'    => $start_period,
            ':end_period'      => $end_period,
            ':max_period'      => $max_period,
            ':description'     => $desc,
        ]);
        $count++;
    }

    return $count;
}

/**
 * 特定期間の時限数を一括変更する
 *
 * @param  PDO    $pdo
 * @param  string $start_date     開始日 (Y-m-d)
 * @param  string $end_date       終了日 (Y-m-d)
 * @param  int    $new_max_period 新しい時限数
 * @param  string $description    概要・変更理由
 * @param  int    $department_id
 * @return int    登録・更新件数
 */
function updatePeriodForDateRange(PDO $pdo, string $start_date, string $end_date, int $new_max_period, string $description = '', int $department_id = 0): int
{
    $sql = "
        UPDATE school_calendar
        SET start_period = 1,
            end_period = :end_period,
            max_period = :max_period,
            description = COALESCE(NULLIF(:desc, ''), description)
        WHERE calendar_date BETWEEN :start_date AND :end_date
        AND department_id = :dept_id
        AND is_holiday = 0    
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':end_period' => $new_max_period,
        ':max_period' => $new_max_period,
        ':desc'       => $description,
        ':start_date' => $start_date,
        ':end_date'   => $end_date,
        ':dept_id'    => $department_id,
    ]);

    return $stmt->rowCount();
}

/**
 * 特定の日付を休校日（または授業日）に個別変更する
 *
 * @param  PDO    $pdo
 * @param  string $target_date 対象日 ('Y-m-d')
 * @param  bool   $is_holiday  休校にするかどうか
 * @param  int    $max_period
 * @param  string $description 理由
 * @return bool
 */
function setSpecialCalendarDate(PDO $pdo, string $target_date, bool $is_holiday, int $max_period, string $description = '', int $department_id = 0, ?int $start_period = null, ?int $end_period = null): bool
{
    if ($is_holiday) {
        $start_period = 0;
        $end_period   = 0;
        $max_period   = 0;
    } else {
        $start_period = $start_period ?? 1;
        $end_period   = $end_period ?? $max_period;
        $max_period   = max($max_period, $end_period);
    }

    $stmt = $pdo->prepare("
        INSERT INTO school_calendar (
            calendar_date,
            department_id,
            is_holiday,
            start_period,
            end_period,
            max_period,
            description
        )
        VALUES (
            :calendar_date,
            :department_id,
            :is_holiday,
            :start_period,
            :end_period,
            :max_period,
            :description
        )
        ON DUPLICATE KEY UPDATE
            is_holiday = VALUES(is_holiday),
            start_period = VALUES(start_period),
            end_period = VALUES(end_period),
            max_period = VALUES(max_period),
            description = VALUES(description)
    ");

    return $stmt->execute([
        ':calendar_date'   => $target_date,
        ':department_id'   => $department_id,
        ':is_holiday'      => $is_holiday ? 1 : 0,
        ':start_period'    => $start_period,
        ':end_period'      => $end_period,
        ':max_period'      => $max_period,
        ':description'     => $description,
    ]);
}

/**
 * 指定年度または年月・学科の学校カレンダー一覧を取得（学科個別があれば共通設定を上書き）
 *
 * @param  PDO   $pdo
 * @param  array $filters [
 *                        'period_mode' => 'year'|'month',
 *                        'fiscal_year' => int,
 *                        'month' => 'YYYY-MM',
 *                        'department_id' => int,
 *                        'type' => 'custom'|'holiday'|'all',
 *                        ]
 * @return array
 */
function searchSchoolCalendar(PDO $pdo, array $filters): array
{
    $period_mode = $filters['period_mode'] ?? 'year';
    $fiscal_year = isset($filters['fiscal_year']) ? (int)$filters['fiscal_year'] : (int)date('Y');
    $month       = !empty($filters['month']) ? $filters['month'] : date('Y-m');
    $dept_id     = isset($filters['department_id']) ? (int)$filters['department_id'] : 0;
    $type        = $filters['type'] ?? 'custom';

    if ($period_mode === 'month') {
        $start_date = "{$month}-01";
        $end_date   = date('Y-m-t', strtotime($start_date));
    } else {
        // 年度全体
        $start_date = "{$fiscal_year}-04-01";
        $end_date   = ($fiscal_year + 1) . "-03-31";
    }



    if ($dept_id > 0) {
        $stmt = $pdo -> prepare("
            SELECT
                sc.calendar_date,
                sc.department_id,
                sc.is_holiday,
                sc.start_period,
                sc.end_period,
                sc.max_period,
                sc.description,
                d.department_name
            FROM school_calendar sc
            LEFT JOIN department d ON sc.department_id = d.department_id
            WHERE sc.calendar_date BETWEEN :start_date AND :end_date
            AND sc.department_id IN (:dept_id, 0)
            ORDER BY sc.calendar_date ASC, sc.department_id ASC
        ");
        $stmt -> execute([
            ':start_date' => $start_date,
            ':end_date'   => $end_date,
            ':dept_id'    => $dept_id,
        ]);
    } else {
        $stmt = $pdo -> prepare("
            SELECT
                sc.calendar_date,
                sc.department_id,
                sc.is_holiday,
                sc.start_period,
                sc.end_period,
                sc.max_period,
                sc.description,
                d.department_name
            FROM school_calendar sc
            LEFT JOIN department d ON sc.department_id = d.department_id
            WHERE sc.calendar_date BETWEEN :start_date AND :end_date
            AND sc.department_id = 0
            ORDER BY sc.calendar_date ASC
        ");
        $stmt -> execute([
            ':start_date' => $start_date,
            ':end_date'   => $end_date,
        ]);
    }

    $rows   = $stmt -> fetchAll(PDO::FETCH_ASSOC);
    $merged = [];
    foreach ($rows as $r) {
        $merged[$r['calendar_date']] = $r;
    }

    // 自動生成される一般的な土日・祝日の名称一覧
    $standard_holidays = [
        '日曜日', '土曜日',
        '元旦', '成人の日', '建国記念の日', '天皇誕生日', '春分の日',
        '昭和の日', '憲法記念日', 'みどりの日', 'こどもの日', '慰霊の日',
        '海の日', '山の日', '敬老の日', '秋分の日', '体育の日', 'スポーツの日',
        '文化の日', '勤労感謝の日', '国民の休日', '振替休日',
    ];

    // 区分フィルターの適用
    $results = [];
    foreach ($merged as $row) {
        $is_holiday = (int)$row['is_holiday'];
        $row_dept   = (int)$row['department_id'];
        $desc       = trim($row['description'] ?? '');

        // 通常の土日祝かどうか
        $is_standard_holiday = ($is_holiday === 1 && $row_dept === 0 && in_array($desc, $standard_holidays, true));

        // 通常の平日かどうか
        $is_standard_weekday = ($is_holiday === 0 && $row_dept === 0 && $desc === '');

        // デフォルト（訓練校独自の設定）：通常の平日と通常の土日祝を除外し、独自休校・時限変更・補講などをすべて表示
        if ($type === 'custom' && ($is_standard_holiday || $is_standard_weekday)) {
            continue;
        }
        // すべての休校日
        if ($type === 'holiday' && $is_holiday === 0) {
            continue;
        }


        $results[] = $row;
    }

    return $results;
}

/**
 * 期間指定で休校日（長期休暇など）を一括登録更新する
 *
 * @param  PDO    $pdo
 * @param  string $start_date
 * @param  string $end_date
 * @param  string $description
 * @param  int    $department_id
 * @return int    更新件数
 */
function setRangeHolidayCalendar(PDO $pdo, string $start_date, string $end_date, string $description, int $department_id): int
{
    $start = new DateTime($start_date);
    $end   = new DateTime($end_date);
    $end -> modify('+1 day');
    $period = new DatePeriod($start, new DateInterval('P1D'), $end);

    $count = 0;
    foreach ($period as $dt) {
        if (setSpecialCalendarDate($pdo, $dt->format('Y-m-d'), true, 0, $description, $department_id)) {
            $count++;
        }
    }
    return $count;
}

/**
 * 学科専用の個別カレンダー設定を削除し、全学科共通設定に戻す
 */
function deleteDepartmentCalendarDate(PDO $pdo, string $target_date, int $department_id): bool
{
    if ($department_id <= 0) {
        return false;
    }
    $stmt = $pdo -> prepare("
        DELETE FROM school_calendar
        WHERE calendar_date = :target_date
        AND department_id = :dept_id
    ");
    return $stmt -> execute([
        ':target_date' => $target_date,
        ':dept_id'     => $department_id,
    ]);
}
