<?php
require_once __DIR__ . '/../auth/guard.php';

$id = filter_var($_POST['idtransamex'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($id === false) {
    http_response_code(400);
    exit('<p role="alert">Addebito Amex non valido.</p>');
}

require_once __DIR__ . '/db.php';

try {
    $stmt = mysqli_prepare($conn, 'SELECT descrizioneamex, importoamex, tipocarta FROM americanexpress WHERE idtransamex = ?');
    if (!$stmt || !mysqli_stmt_bind_param($stmt, 'i', $id) ||
        !mysqli_stmt_execute($stmt) || !($result = mysqli_stmt_get_result($stmt))) {
        throw new RuntimeException('Amex detail query failed');
    }
} catch (Throwable $e) {
    error_log('BudgetApp Amex detail: ' . $e->getMessage());
    http_response_code(500);
    exit('<p role="alert">Impossibile caricare le spese Amex.</p>');
}

$escape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
?>
<div class="table-responsive ba-detail-table-wrap" role="region" aria-label="Dettaglio spese Amex" tabindex="0">
    <table class="table table-hover align-middle mb-0" id="table_DettaglioAmex">
        <thead>
            <tr>
                <th scope="col">Descrizione</th>
                <th scope="col" class="text-end">Importo</th>
                <th scope="col">Tipo Carta</th>
            </tr>
        </thead>
        <tbody>
            <?php while ($row = mysqli_fetch_assoc($result)): ?>
                <tr>
                    <td><?php echo $escape($row['descrizioneamex']); ?></td>
                    <td class="text-end"><?php echo number_format((float)$row['importoamex'], 2, ',', '.') . ' €'; ?></td>
                    <td><?php echo $escape($row['tipocarta']); ?></td>
                </tr>
            <?php endwhile; ?>
            <?php if (mysqli_num_rows($result) === 0): ?>
                <tr><td colspan="3" class="text-center">Nessuna spesa Amex associata a questo addebito.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>
<?php
mysqli_free_result($result);
mysqli_stmt_close($stmt);
