<?php
declare(strict_types=1);
require_once __DIR__ . '/auth/core.php';
ba_private_response();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    ba_error(405, 'Metodo non consentito.');
}
ba_start_session();
if (!ba_session_valid()) ba_redirect('Login.php');
if (!ba_csrf_valid()) ba_error(403, 'Richiesta non autorizzata.');
ba_logout_session();
ba_redirect('Login.php');
