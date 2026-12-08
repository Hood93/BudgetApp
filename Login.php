<?php
declare(strict_types=1);
require_once __DIR__ . '/auth/core.php';
ba_private_response();
header("Content-Security-Policy: default-src 'self'; style-src 'self'; img-src 'self'; script-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
ba_start_session();
$next = ba_next($_POST['next'] ?? $_GET['next'] ?? null);
if (ba_session_valid()) ba_redirect($next);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$error = '';
if ($method === 'POST') {
    if (!ba_csrf_valid()) ba_error(403, 'Richiesta non autorizzata. Ricarica la pagina di accesso.');
    $username = $_POST['username'] ?? null;
    $password = $_POST['password'] ?? null;
    if (!is_string($username) || !is_string($password) || strlen($username) > 128 || strlen($password) > 1024) {
        $error = 'Credenziali non valide.';
        http_response_code(400);
    } else {
        $result = ba_authenticate($username, $password);
        if ($result === 'ok') {
            ba_login_session();
            ba_redirect($next);
        }
        if ($result === 'limited') {
            http_response_code(429);
            header('Retry-After: 900');
            $error = 'Troppi tentativi. Riprova tra alcuni minuti.';
        } else {
            http_response_code(401);
            $error = 'Nome utente o password non validi.';
        }
    }
} elseif (!in_array($method, ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD, POST');
    ba_error(405, 'Metodo non consentito.');
}
$csrf = ba_csrf_token();
session_write_close();
?>
<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#192638">
<title>Accedi · BudgetApp</title>
<link rel="icon" href="assets/budgetapp-icon.svg" type="image/svg+xml">
<link rel="stylesheet" href="css/login.css">
<script src="assets/login-theme.js" defer></script>
</head>
<body>
<main class="login-layout">
 <section class="login-brand">
  <img src="assets/budgetapp-icon.svg" width="64" height="64" alt="">
  <p class="eyebrow">BUDGETAPP</p>
  <h1>Le tue finanze,<br>in un unico posto.</h1>
  <p>Accedi alla tua area riservata per consultare transazioni, categorie e report.</p>
 </section>
 <section class="login-card" aria-labelledby="login-title">
  <div class="lock-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="5" y="10" width="14" height="11" rx="3"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/></svg></div>
  <p class="eyebrow">AREA RISERVATA</p>
  <h2 id="login-title">Bentornato</h2>
  <p class="subtitle">Inserisci le credenziali per accedere a BudgetApp.</p>
  <?php if ($error !== ''): ?><div class="login-error" role="alert"><?= ba_escape($error) ?></div><?php endif; ?>
  <form method="post" action="Login.php">
   <input type="hidden" name="ba_csrf" value="<?= ba_escape($csrf) ?>">
   <input type="hidden" name="next" value="<?= ba_escape($next) ?>">
   <label for="username">Nome utente</label>
   <input id="username" name="username" type="text" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="128" required autofocus>
   <label for="password">Password</label>
   <div class="password-field"><input id="password" name="password" type="password" autocomplete="current-password" maxlength="1024" required><button id="toggle-password" type="button" aria-controls="password" aria-pressed="false" hidden>Mostra</button></div>
   <button class="login-submit" type="submit">Accedi <span aria-hidden="true">→</span></button>
  </form>
  <p class="login-note">Accesso protetto · Sessione personale</p>
 </section>
</main>
</body>
</html>
