<?php

/**
 * 必要な変数:
 * @var String         $department_name          学科名
 */
?>


<div class="popup-wrapper"
    id="student-popup"
    data-department-id="<?= (int)($_SESSION['user']['department_id'] ?? 0) ?>">
    <div class="popup-inside">
        <div class="popup-close">x</div>
        <div id="message">
            <table class="management-table add-table">
                <thead>
                    <tr>
                        <th>入学年度</th>
                        <th>生徒氏名</th>
                        <th id="half-period-header" style="display: none;">入学時期</th>
                        <th>学科名</th>
                        <th>学年</th>
                        <th>班</th>
                        <th>在校状況</th>
                        <th></th>
                    </tr>
                </thead>

                <tbody>
                    <tr>
                        <!-- <td>
                            <div class="input-with-note">
                                <input type="text" id="student_id" name="student_id"
                                    data-input-type="number"
                                    inputmode="numeric" placeholder="例：2511" required>
                                <span class="tyuuigaki">※半角数字</span>
                            </div>
                        </td> -->
                        <td>
                            <input
                                type="number"
                                id="entry_year"
                                name="entry_year"
                                min="2026"
                                max="2099"
                                placeholder="例：2027"
                                required>
                        </td>
                        <td>
                            <input
                                type="text"
                                id="student_name"
                                name="student_name"
                                required>
                        </td>

                        <!-- 半年課程の入学時期 -->
                        <td id="half-period-cell" style="display: none;">
                            <select id="half_period" name="half_period">
                                <option value="">入学時期を選択</option>
                                <option value="first_half">前期</option>
                                <option value="second_half">後期</option>
                            </select>
                        </td>

                        <!-- 学科名 -->
                        <td>
                            <?php if ($_SESSION['user']['is_admin'] === 1): ?>
                                <!-- 管理者は学科を選択する //変更 -->
                                <select id="department_id" name="department_id" required>
                                    <?php
                                    // ポップアップ用の選択状態を一時的に保存
                                    $search_selected_department_id = $selected_department_id ?? null;
                                    // ポップアップでは未選択にする
                                    $selected_department_id = null;

                                    include 'components/_department_options.php';

                                    // 検索用の値を元に戻す
                                    $selected_department_id = $search_selected_department_id;
                                    ?>
                                </select>
                            <?php else: ?>
                                <span id="department_name">
                                    <?= htmlspecialchars($department_name, ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            <?php endif; ?>
                        </td>
                        <!-- 学年プルダウン -->
                        <td>
                            <select id="grade" name="grade">
                                <?php
                                $selected_grade = $_GET['grade'] ?? '';
                                include 'components/_grade_options.php';
                                ?>
                            </select>
                        </td>
                        <td>
                            <input type="text" id="student_group" name="student_group">
                        </td>
                        <!-- 在校状況ラジオボタン -->
                        <td>
                            <label>
                                <input type="radio" name="status" value="1" checked>
                                在校
                            </label>

                            <label>
                                <input type="radio" name="status" value="0">
                                退校・卒業
                            </label>
                        </td>

                        <td>
                            <button
                                type="button"
                                class="add-btn"
                                onclick="addStudent(this)">
                                登録
                            </button>
                        </td>

                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>