-- ユーザーテーブルにis_activeを追加
ALTER TABLE users
ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1;
-- 教員テーブルにis_activeを追加
ALTER TABLE teachers
ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1;
-- 科目テーブルにis_activeを追加
ALTER TABLE subjects
ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1;

ALTER TABLE department
ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1;

-- 監査ログNULL許可
ALTER TABLE audit_logs
MODIFY user_id INT NULL;