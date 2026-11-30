<?php
// 選択した学科に対応した学年取得のためのファイル
require_once 'db.php';
require_once 'auth.php';
require_once 'functions.php';

// JSON形式で返す
header('Content-Type: application/json; charset=UTF-8');

// POSTされた学科IDを取得
$data = json_decode(file_get_contents('php://input'), true);
$department_id = (int)($data['department_id'] ?? 0);

// 学科IDの確認
if ($department_id <= 0) {
    echo json_encode([
        'success' => false,
        'message' => '学科を選択してください。'
    ]);
    exit;
}

// 修業年限を取得
$years = getDepartmentYears($pdo, $department_id);

echo json_encode([
    'success' => true,
    'years' => $years
]);
