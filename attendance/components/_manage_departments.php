<?php

/**
 * 必要な変数:
 * @var array $department_results 
 * @var array $department_options
 */

$departments = [];

foreach ($department_results as $dp) {

    $departmentId = $dp['department_id'];

    // 学科がまだ登録されていなければ初期化
    if (!isset($departments[$departmentId])) {
        $departments[$departmentId] = [
            'department_id' => $dp['department_id'],
            'user_id' => $dp['user_id'],
            'is_active' => $dp['is_active'],
            'department_name' => $dp['department_name'],
            'course_requirements' => []
        ];
    }

    // 終了要件が存在する場合は追加
    if ($dp['grade'] !== null) {
        $departments[$departmentId]['course_requirements'][] = [
            'grade' => $dp['grade'],
            'total_training_hours' => $dp['total_training_hours'],
            'max_absence_hours' => $dp['max_absence_hours']
        ];
    }
}

?>

<div class="table-actions-top">

    <button
        type="button"
        class="add-btn"
        data-popup-target="department-popup">
        新規追加
    </button>
    <?php include 'components/_add_department_popup.php'; ?>

    <button
        type="button"
        class="bulkAdd-btn"
        data-type="department">
        CSV一括登録
    </button>
    <?php include 'components/_import_popup.php'; ?>

</div>

<div class="table-actions-top">
    <!-- 検索フィルター -->

    <form action="" method="GET"
        class="period-header select"
        id="department-search-form">

        <input type="hidden" name="tab" value="department">

        <table class="management-table search-table" id="department-table">
            <tr>

                <td>
                    <div class="form-group">
                        <label for="is_active">表示状態</label>
                        <select name="is_active" id="is_active" onchange="this.form.submit()">
                            <option value="1"
                                <?= ($_GET['is_active'] ?? '1') === '1' ? 'selected' : '' ?>>
                                有効
                            </option>
                            <option value="0"
                                <?= ($_GET['is_active'] ?? '1') === '0' ? 'selected' : '' ?>> <!-- 変更 -->
                                無効
                            </option>
                        </select>
                    </div>
                </td>
                <td>
                    <div class="form-group">
                        <label for="department_id">学科番号</label>
                        <input type="text" name="department_id" data-input-type="number"
                            inputmode="numeric"
                            value="<?= htmlspecialchars($_GET['department_id'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                </td>

                <td>
                    <div class="form-group">
                        <label for="department_filter_id">学科名</label> <!--変更-->
                        <select id="department_filter_id" name="department_filter_id" onchange="this.form.submit()"> <!--変更-->
                            <?php
                            //変更：GETで選択された学科IDを取得
                            $selected_department_id = (isset($_GET['department_filter_id']) && $_GET['department_filter_id'] !== '')
                                ? (int)$_GET['department_filter_id']
                                : null;

                            $allDepartments = $department_options;
                            include 'components/_department_options.php';
                            ?>
                        </select>
                    </div>
                </td>

                <td>
                    <div class="table-actions">
                        <button type="submit" id="search-btn" class="search-btn">検索</button>
                        <button type="button" id="clear-btn" class="clear-btn">クリア</button>
                    </div>
                </td>

            </tr>
        </table>
    </form>




</div>
<?php $departmentCount = count($department_results); ?>
<div class="result-count">
    検索結果：<?= $departmentCount ?>件
</div>

<div class="table_box department-table">

    <?php if ($departmentCount === 0): ?>
        <p>該当する学科は存在しません。</p>

    <?php else: ?>
        <table class="management-table">
            <thead>
                <tr>
                    <th rowspan="2" class="sticky">No</th>
                    <th rowspan="2" class="sticky">学科番号</th>
                    <th rowspan="2" class="sticky">学科名</th>
                    <th rowspan="2" class="sticky">修業年限</th>
                    <th colspan="3" class="sticky border-day-end">終了要件</th>
                    <th rowspan="2" class="sticky">操作</th>
                </tr>
                <tr>
                    <th class="sticky">学年</th>
                    <th class="sticky">総訓練時数</th>
                    <th class="sticky border-day-end">最大欠席時数</th>
                </tr>
            </thead>
            <tbody>
                <?php $i = 1; ?>

                <?php foreach ($departments as $dp): ?>
                    <?php
                    $requirements = $dp['course_requirements'];
                    $maxRows = max(1, count($requirements));

                    $rowClass = ($i % 2 === 0) ? 'even-row' : 'odd-row';
                    ?>

                    <?php for ($row = 0; $row < $maxRows; $row++): ?>
                        <tr class="<?= $rowClass ?>"
                            data-department-id="<?= htmlspecialchars($dp['department_id']) ?>">

                            <?php if ($row === 0): ?>
                                <td rowspan="<?= $maxRows ?>"><?= $i++ ?></td>
                                <td rowspan="<?= $maxRows ?>">
                                    <?= htmlspecialchars($dp['department_id']) ?>
                                </td>
                                <td rowspan="<?= $maxRows ?>" class="editable" data-field="department_name">
                                    <?= htmlspecialchars($dp['department_name']) ?>
                                </td>
                                <td rowspan="<?= $maxRows ?>">
                                    <?= count($requirements) ?>年
                                </td>
                            <?php endif; ?>

                            <?php if (isset($requirements[$row])): ?>

                                <!-- 学年 -->
                                <td class="requirement-cell">
                                    <?= htmlspecialchars($requirements[$row]['grade']) ?>年
                                </td>

                                <!-- 総訓練時間 -->
                                <td
                                    class="requirement-cell editable"
                                    data-field="total_training_hours"
                                    data-grade="<?= htmlspecialchars($requirements[$row]['grade']) ?>">
                                    <?= htmlspecialchars($requirements[$row]['total_training_hours']) ?>
                                </td>

                                <!-- 最大欠席時間 -->
                                <td
                                    class="requirement-cell editable border-day-end"
                                    data-field="max_absence_hours"
                                    data-grade="<?= htmlspecialchars($requirements[$row]['grade']) ?>">
                                    <?= htmlspecialchars($requirements[$row]['max_absence_hours']) ?>
                                </td>

                            <?php else: ?>

                                <td class="requirement-cell">-</td>
                                <td class="requirement-cell">-</td>
                                <td class="requirement-cell border-day-end">-</td>

                            <?php endif; ?>

                            <?php if ($row === 0): ?>
                                <td rowspan="<?= $maxRows ?>" class="table-actions">
                                    <button class="edit-btn" onclick="toggleDepartmentEdit(this)">編集</button>

                                    <?php if ((int)$dp['is_active'] === 1): ?>
                                        <button type="button" class="delete-btn"
                                            data-type="department"
                                            data-id="<?= htmlspecialchars($dp['department_id'], ENT_QUOTES, 'UTF-8') ?>">
                                            無効化
                                        </button>
                                    <?php else: ?>
                                        <button type="button" class="restore-btn"
                                            data-type="department"
                                            data-id="<?= htmlspecialchars($dp['department_id'], ENT_QUOTES, 'UTF-8') ?>"
                                            onclick="restoreDepartment(this.dataset.id)">
                                            再有効化
                                        </button>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>

                        </tr>
                    <?php endfor; ?>

                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>