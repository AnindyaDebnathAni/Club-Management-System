<?php
declare(strict_types=1);

require_once __DIR__ . '/expense_guard.php';

$user = exp_current_user();
if ($user === null) {
    header('Location: login.php');
    exit;
}

header('Location: ' . (exp_is_oca($user) ? 'oca_expenses.php' : 'budget_overview.php'));
exit;
