<?php
require_once __DIR__ . '/../auth/guard.php';

$id = filter_var($_POST['idtransamex'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$description = $_POST['descrizioneamex'] ?? null;
$amount = $_POST['importoamex'] ?? null;
$card = $_POST['newtipocartaamex'] ?? null;
if ($id === false || !is_string($description) || !is_string($amount) || !is_numeric($amount) || !is_string($card)) {
    http_response_code(400);
    exit('Dati Amex non validi.');
}

require_once __DIR__ . '/db.php';

try {
    $stmt = mysqli_prepare($conn, 'INSERT INTO americanexpress (descrizioneamex, importoamex, idtransamex, tipocarta) VALUES (?, ?, ?, ?)');
    if (!$stmt || !mysqli_stmt_bind_param($stmt, 'ssis', $description, $amount, $id, $card) || !mysqli_stmt_execute($stmt)) {
        throw new RuntimeException('Amex insert failed');
    }
    mysqli_stmt_close($stmt);
} catch (Throwable $e) {
    error_log('BudgetApp Amex insert: ' . $e->getMessage());
    http_response_code(500);
    exit('Impossibile salvare la spesa Amex.');
}
