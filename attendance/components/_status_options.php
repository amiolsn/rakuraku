<?php
// _status_options.php
$selected_status = $_GET['status'] ?? '1';
?>

<option value="all" <?= $selected_status === 'all' ? 'selected' : '' ?>>全員</option>
<option value="1" <?= $selected_status === '1' ? 'selected' : '' ?>>在校</option>
<option value="0" <?= $selected_status === '0' ? 'selected' : '' ?>>退校・卒業</option>