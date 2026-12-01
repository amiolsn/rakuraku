<?php

/**
 * 必要な変数:
 * @var String         $department_name          学科名
 */
?>


<div class="popup-wrapper" id="teacher-popup">
    <div class="popup-inside">
        <div class="popup-close">x</div>
        <div id="message">
            <table class="management-table add-table">
                <thead>
                    <tr>
                        <th>教員番号</th>
                        <th>教員名</th>
                        <th>学科名</th>
                        <th></th>
                    </tr>
                </thead>

                <tbody>
                    <tr>
                        <td>
                            <div class="input-with-note">
                                <input type="text" id="teacher_id" name="teacher_id" data-input-type="number"
                                    inputmode="numeric"
                                    placeholder="例：1234"
                                    required>
                                <span class="tyuuigaki">※半角数字</span>
                            </div>
                        </td>

                        <td><input type="text" id="teacher_name" name="teacher_name"
                                placeholder="例：山田　太郎" required></td>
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


                        <td>
                            <button
                                type="button"
                                class="add-btn"
                                onclick="addTeacher(this)">
                                登録
                            </button>
                        </td>

                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>