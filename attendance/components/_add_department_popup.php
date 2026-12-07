<div class="popup-wrapper" id="department-popup">
    <div class="popup-inside">
        <div class="popup-close">x</div>

        <div id="message">
            <table class="management-table add-table">
                <thead>
                    <tr>
                        <th>学科番号</th>
                        <th>学科名</th>
                        <th>学年数</th>
                        <th></th>
                    </tr>
                </thead>

                <tbody>
                    <tr>
                        <td>
                            <div class="input-with-note">
                                <input
                                    type="text"
                                    id="department_id"
                                    name="department_id"
                                    data-input-type="number"
                                    inputmode="numeric"
                                    required>
                                <span class="tyuuigaki">※半角数字</span>
                            </div>
                        </td>

                        <td>
                            <input
                                type="text"
                                id="department_name"
                                name="department_name"
                                required>
                        </td>

                        <td>
                            <input
                                type="number"
                                id="grade_count"
                                name="grade_count"
                                min="1"
                                max="10"
                                required>
                        </td>

                        <td>
                            <button
                                type="button"
                                class="add-btn"
                                onclick="addDepartment(this)">
                                登録
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>

            <!-- 終了要件入力欄 -->
            <div id="course-requirements-area">
                <h3>終了要件</h3>
                <div id="course-requirements-list"></div>
                <p>
                    参考：1年制の〇〇科は総訓練時間○○時間、最大欠席時間○○時間です<br>
                    2年生の〇〇科は総訓練時間○○時間、最大欠席時間○○時間です
                </p>
            </div>
        </div>
    </div>
</div>