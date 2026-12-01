<?php

//セッションを開始し、ログイン状態を確認して未ログインの場合はログイン画面へ遷移させる認証処理
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

//ログインしていなければログイン画面へ
if (!isset($_SESSION['user'])) {
    header('Location: login-input.php');
    exit;
}

// 生徒アカウント(usertype_id === 3)のアクセス制御
$usertype_id = (int)($_SESSION['user']['usertype_id'] ?? 0);
if ($usertype_id === 3) {
    $current_page = basename($_SERVER['PHP_SELF']);

    // 生徒が閲覧可能なページ一覧
    $student_allowed_pages = [
        'student_summary.php',
        'logout.php',
        'account_settings.php',
    ];

    if (!in_array($current_page, $student_allowed_pages, true)) {
        header('Location: student_summary.php');
        exit;
    }
}
