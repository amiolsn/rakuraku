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
                            <select id="grade_count" name="grade_count" required>
                                <option value="">選択してください</option>
                                <option value="0">半年課程</option>
                                <option value="1">1年制</option>
                                <option value="2">2年制</option>
                            </select>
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

                <!-- 参考情報の表示場所 -->
                <div id="course-requirements-reference"></div>
            </div>
        </div>
    </div>
</div>