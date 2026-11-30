<?php

/**_department_options.php
 * 必要な変数:
 * @var array $allDepartments
 * @var int|null $selected_department_id
 */
?>

<option value="">- 学科選択 -</option>

<?php foreach ($allDepartments as $department): ?>
    <option
        value="<?= (int)$department['department_id'] ?>"
        <?= (isset($selected_department_id) &&
            (string)$selected_department_id === (string)$department['department_id'])
            ? 'selected' : '' ?>>
        <?= htmlspecialchars($department['department_name'], ENT_QUOTES, 'UTF-8') ?>
    </option>
<?php endforeach; ?>