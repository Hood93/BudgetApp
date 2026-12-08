<?php
declare(strict_types=1);
// CLI only. Do not pass passwords as arguments or environment variables.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if ($argc < 3 || $argc > 4 || ($argc === 4 && $argv[3] !== '--rotate')) {
    fwrite(STDERR, "Uso: php scripts/configure-auth.php NOME_UTENTE GRUPPO_WEB [--rotate]\n");
    exit(1);
}
$username = $argv[1];
$group = $argv[2];
$rotate = ($argc === 4);
$path = '/etc/budgetapp/auth.json';
$dir = dirname($path);
if (!is_dir($dir) || !is_writable($dir) || trim($username) === '' || strlen($username) > 128 ||
    !preg_match('/^[a-zA-Z0-9_-]+$/D', $group)) {
    fwrite(STDERR, "Configurazione non valida. Prepara la directory /etc/budgetapp.\n"); exit(1);
}
if (file_exists($path) && !$rotate) {
    fwrite(STDERR, "Credenziali già presenti; usare --rotate solo per sostituirle consapevolmente.\n"); exit(1);
}
$password = stream_get_contents(STDIN, 1025);
if (!is_string($password) || strlen($password) < 14 || strlen($password) > 1024 || strpos($password, "\0") !== false) {
    fwrite(STDERR, "Password non valida: minimo 14 caratteri, massimo 1024 byte.\n"); exit(1);
}
$algorithm = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
if ($algorithm === PASSWORD_BCRYPT && strlen($password) > 72) {
    fwrite(STDERR, "Con bcrypt la password non deve superare 72 byte.\n"); exit(1);
}
$temp = null;
try {
    $data = json_encode(['username' => $username, 'password_hash' => password_hash($password, $algorithm)], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
    unset($password);
    $temp = tempnam($dir, '.auth-');
    if ($temp === false || !chmod($temp, 0600) || file_put_contents($temp, $data . "\n", LOCK_EX) !== strlen($data . "\n") ||
        !chgrp($temp, $group) || !chmod($temp, 0640)) throw new RuntimeException('Cannot write configuration');
    if (!$rotate) {
        if (!link($temp, $path)) throw new RuntimeException('Configuration already exists or cannot be installed');
        unlink($temp);
    } elseif (!rename($temp, $path)) throw new RuntimeException('Cannot replace configuration');
    $temp = null;
    fwrite(STDOUT, "Credenziali configurate. Nessuna password in chiaro salvata.\n");
} catch (Throwable $e) {
    if (is_string($temp) && file_exists($temp)) unlink($temp);
    fwrite(STDERR, "Impossibile salvare la configurazione. Verificare permessi e gruppo web.\n");
    exit(1);
}
