<div class="popup-wrapper" id="admin-popup">
    <div class="popup-inside">
        <div class="popup-close">x</div>

        <!-- 追加方法の選択画面 -->
        <div id="admin-menu">
            <h3>管理者の新規追加</h3>

            <p>管理者の追加方法を選択してください。</p>

            <div class="admin-add-options">

                <div class="admin-add-option">
                    <h4>教員一覧から追加</h4>
                    <p>
                        登録済みの教員を一覧から選択し、
                        管理者権限を付与します。
                    </p>

                    <button
                        type="button"
                        class="add-btn"
                        onclick="showTeacherList()">
                        教員一覧から選択
                    </button>
                </div>

                <div class="admin-add-option">
                    <h4>新規登録</h4>
                    <p>
                        新しい教員情報とログインアカウントを
                        登録します。
                    </p>

                    <button
                        type="button"
                        class="add-btn"
                        onclick="showAdminRegister()">
                        新規登録へ進む
                    </button>
                </div>

            </div>
        </div>

        <!-- 教員一覧画面 -->
        <?php include 'components/_add_admin_teacher_list.php'; ?>

        <!--追加：管理者として登録するフラグ-->
        <input type="hidden" id="admin_is_admin" value="1">
        <!-- 新規管理者登録画面 //変更 -->
        <div id="admin-register" style="display: none;">
            <h3>新しい管理者を登録</h3>

            <table class="management-table add-table">
                <thead>
                    <tr>
                        <th>教員番号</th>
                        <th>教員名</th>
                        <th>学科</th>
                        <th></th>
                    </tr>
                </thead>

                <tbody>
                    <tr>
                        <td>
                            <div class="input-with-note">
                                <input
                                    type="text"
                                    id="admin_teacher_id"
                                    data-input-type="number"
                                    inputmode="numeric"
                                    required>
                                <span class="tyuuigaki">※半角数字</span>
                            </div>
                        </td>

                        <td>
                            <input
                                type="text"
                                id="admin_teacher_name"
                                required>
                        </td>

                        <td>
                            <select id="admin_department_id" required>
                                <?php
                                // 学科選択肢を表示
                                $search_selected_department_id = $selected_department_id ?? null;
                                $selected_department_id = null;

                                include 'components/_department_options.php';

                                $selected_department_id = $search_selected_department_id;
                                ?>
                            </select>
                        </td>

                        <td>
                            <button
                                type="button"
                                class="add-btn"
                                onclick="addAdminTeacher(this)">
                                登録
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>

        </div>

    </div>
</div>