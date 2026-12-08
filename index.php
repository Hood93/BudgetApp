<?php
require_once __DIR__ . '/auth/core.php';
ba_private_response();
if (isset($_COOKIE['BudgetAppSession'])) {
    ba_start_session();
    if (ba_session_valid()) ba_redirect('Homepage.php');
}
ba_redirect('Login.php');
