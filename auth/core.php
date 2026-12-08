<?php
declare(strict_types=1);

const BA_BASE = '/BudgetApp/';
const BA_PAGES = ['Homepage.php', 'Gestione.php', 'TransazioniTotali.php', 'TransazioniMese.php', 'TransazioniPending.php'];
const BA_IDLE = 1800;
const BA_ABSOLUTE = 43200;
const BA_ATTEMPT_WINDOW = 900;
const BA_MAX_ATTEMPTS = 5;

function ba_private_response(): void {
    header('Cache-Control: no-store, private, max-age=0');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
}

function ba_error(int $status, string $message, bool $json = false): void {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    http_response_code($status);
    ba_private_response();
    header('Content-Type: ' . ($json ? 'application/json' : 'text/plain') . '; charset=utf-8');
    echo $json ? json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE) : $message;
    exit;
}

function ba_config(): array {
    static $config = null;
    if ($config !== null) return $config;
    $path = getenv('BUDGET_AUTH_CONFIG') ?: '/etc/budgetapp/auth.json';
    $state = getenv('BUDGET_AUTH_STATE_DIR') ?: '/var/lib/budgetapp/auth';
    try {
        $root = realpath(dirname(__DIR__));
        $resolved = realpath($path);
        $state = realpath($state);
        if (!$resolved || !$state || !$root || strpos($resolved, $root . DIRECTORY_SEPARATOR) === 0 ||
            $state === $root || strpos($state, $root . DIRECTORY_SEPARATOR) === 0 ||
            !is_readable($resolved) || !is_dir($state . '/sessions') ||
            !is_writable($state) || !is_writable($state . '/sessions')) {
            throw new RuntimeException('Invalid private configuration or state directory');
        }
        $data = json_decode((string)file_get_contents($resolved), true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($data) || !is_string($data['username'] ?? null) || trim($data['username']) === '' ||
            strlen($data['username']) > 128 || !is_string($data['password_hash'] ?? null) ||
            empty(password_get_info($data['password_hash'])['algo'])) {
            throw new RuntimeException('Invalid credential configuration');
        }
        $config = ['username' => $data['username'], 'password_hash' => $data['password_hash'], 'state' => $state];
        return $config;
    } catch (Throwable $e) {
        error_log('BudgetApp authentication configuration unavailable');
        ba_error(503, 'Autenticazione non configurata o temporaneamente non disponibile.');
    }
}

function ba_start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $config = ba_config();
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_cookies', '1');
    ini_set('session.save_handler', 'files');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.gc_maxlifetime', (string)BA_ABSOLUTE);
    session_save_path($config['state'] . '/sessions');
    session_name('BudgetAppSession');
    session_cache_limiter('');
    session_set_cookie_params([
        'lifetime' => 0, 'path' => BA_BASE, 'domain' => '', 'secure' => true,
        'httponly' => true, 'samesite' => 'Lax',
    ]);
    if (!session_start()) ba_error(503, 'Sessione temporaneamente non disponibile.');
}

function ba_fingerprint(array $config): string {
    return hash('sha256', $config['username'] . "\0" . $config['password_hash']);
}

function ba_session_valid(): bool {
    $auth = $_SESSION['ba_auth'] ?? null;
    $now = time();
    if (!is_array($auth)) return false;
    $valid = is_int($auth['created'] ?? null) && is_int($auth['last'] ?? null) &&
        $auth['created'] <= $now && $auth['last'] <= $now &&
        $now - $auth['created'] < BA_ABSOLUTE && $now - $auth['last'] < BA_IDLE &&
        is_string($auth['fingerprint'] ?? null) &&
        hash_equals(ba_fingerprint(ba_config()), $auth['fingerprint']);
    if (!$valid) {
        $_SESSION = [];
        if (!session_regenerate_id(true)) ba_error(503, 'Sessione temporaneamente non disponibile.');
        return false;
    }
    $_SESSION['ba_auth']['last'] = $now;
    return true;
}

function ba_csrf_token(): string {
    if (!is_string($_SESSION['ba_csrf'] ?? null)) $_SESSION['ba_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['ba_csrf'];
}

function ba_csrf_valid(): bool {
    $token = $_SERVER['HTTP_X_BUDGET_CSRF'] ?? $_POST['ba_csrf'] ?? null;
    return is_string($token) && is_string($_SESSION['ba_csrf'] ?? null) && hash_equals($_SESSION['ba_csrf'], $token);
}

function ba_escape(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function ba_next($next): string {
    return is_string($next) && in_array($next, BA_PAGES, true) ? $next : 'Homepage.php';
}

function ba_redirect(string $page): void {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    header('Location: ' . BA_BASE . $page, true, 303);
    exit;
}

/* Global throttle for a single private account; never trusts forwarded IP headers. */
function ba_authenticate(string $username, string $password): string {
    $config = ba_config();
    $path = $config['state'] . '/attempts.json';
    $handle = fopen($path, 'c+');
    if (!$handle || !flock($handle, LOCK_EX)) {
        if (is_resource($handle)) fclose($handle);
        ba_error(503, 'Autenticazione temporaneamente non disponibile.');
    }
    try {
        rewind($handle);
        $raw = stream_get_contents($handle, 8192);
        if ($raw === false) throw new RuntimeException('Throttle read failed');
        $attempts = $raw === '' ? [] : json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($attempts)) throw new RuntimeException('Invalid throttle state');
        $now = time();
        $attempts = array_values(array_filter($attempts, static fn($t) => is_int($t) && $t <= $now && $now - $t < BA_ATTEMPT_WINDOW));
        if (count($attempts) >= BA_MAX_ATTEMPTS) return 'limited';
        $passwordOk = password_verify($password, $config['password_hash']);
        if (strpos($password, "\0") !== false || (password_get_info($config['password_hash'])['algoName'] === 'bcrypt' && strlen($password) > 72)) $passwordOk = false;
        $ok = hash_equals($config['username'], $username) && $passwordOk;
        if ($ok) $attempts = [];
        else $attempts[] = $now;
        $data = json_encode($attempts, JSON_THROW_ON_ERROR);
        if (!rewind($handle) || !ftruncate($handle, 0) || fwrite($handle, $data) !== strlen($data) || !fflush($handle)) {
            throw new RuntimeException('Throttle write failed');
        }
        return $ok ? 'ok' : 'invalid';
    } catch (Throwable $e) {
        error_log('BudgetApp authentication throttle unavailable');
        ba_error(503, 'Autenticazione temporaneamente non disponibile.');
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

function ba_login_session(): void {
    $_SESSION = [];
    if (!session_regenerate_id(true)) ba_error(503, 'Sessione temporaneamente non disponibile.');
    $now = time();
    $_SESSION['ba_auth'] = ['created' => $now, 'last' => $now, 'fingerprint' => ba_fingerprint(ba_config())];
    ba_csrf_token();
}

function ba_logout_session(): void {
    $_SESSION = [];
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 3600, 'path' => $params['path'],
        'secure' => true, 'httponly' => true, 'samesite' => 'Lax',
    ]);
    session_destroy();
}

/* Direct requests are classified using the executed filesystem path, not a client header. */
function ba_require_access(): void {
    if (PHP_SAPI === 'cli') return;
    ba_private_response();
    $root = realpath(dirname(__DIR__));
    $script = realpath($_SERVER['SCRIPT_FILENAME'] ?? '');
    if (!$root || !$script || strpos($script, $root . DIRECTORY_SEPARATOR) !== 0) ba_error(404, 'Risorsa non disponibile.');
    $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($script, strlen($root) + 1));
    $page = in_array($relative, BA_PAGES, true);
    $endpoint = strpos($relative, 'php/') === 0 && !in_array($relative, ['php/db.php', 'php/utility.php'], true);
    if (!$page && !$endpoint) ba_error(404, 'Risorsa non disponibile.');
    if (!isset($_COOKIE['BudgetAppSession'])) {
        if ($endpoint) ba_error(401, 'Sessione non attiva.', true);
        ba_redirect('Login.php?next=' . rawurlencode($relative));
    }
    ba_start_session();
    if (!ba_session_valid()) {
        if ($endpoint) ba_error(401, 'Sessione scaduta o non attiva.', true);
        ba_redirect('Login.php?next=' . rawurlencode($relative));
    }
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    $mutating = $endpoint && preg_match('~^php/(?:ins|upd|update_|dis|upload)~', $relative);
    $allowed = $page ? ['GET', 'HEAD', 'POST'] : ($mutating ? ['POST'] : ['GET', 'HEAD', 'POST']);
    if (!in_array($method, $allowed, true)) {
        header('Allow: ' . implode(', ', $allowed));
        ba_error(405, 'Metodo non consentito.', $endpoint);
    }
    if ($method === 'POST' && !ba_csrf_valid()) ba_error(403, 'Richiesta non autorizzata (CSRF).', $endpoint);
    ba_csrf_token();
    session_write_close();
}

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    ba_error(404, 'Risorsa non disponibile.');
}
