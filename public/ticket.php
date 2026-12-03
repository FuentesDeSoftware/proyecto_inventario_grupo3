<?php

/* ===== INICIO: Código hecho por Jenisse ===== */
// Devuelve SOLO el HTML del ticket de una venta. ventas.php lo carga dentro de una
// ventana (modal) con el botón Imprimir; no es una pantalla aparte.

declare(strict_types=1);

require_once __DIR__ . '/../app/core/Auth.php';
require_once __DIR__ . '/../app/core/Ventas.php';

if (usuarioActual() === null) {
    http_response_code(401);
    exit('Tu sesión terminó. Vuelve a iniciar sesión.');
}
$pdo = Conexion::conectar();

$stmt = $pdo->prepare(
    'SELECT v.*, u.nombre AS vendedor
     FROM ventas v INNER JOIN usuarios u ON u.id = v.usuario_id
     WHERE v.id = :id'
);
$stmt->execute(['id' => (int) ($_GET['id'] ?? 0)]);
$venta = $stmt->fetch();
if (!$venta) {
    http_response_code(404);
    exit('No se encontró el ticket.');
}

$stmt = $pdo->prepare(
    'SELECT d.cantidad, d.precio_unitario, d.subtotal, p.nombre
     FROM venta_detalle d INNER JOIN productos p ON p.id = d.producto_id
     WHERE d.venta_id = :id ORDER BY d.id'
);
$stmt->execute(['id' => (int) $venta['id']]);
$detalle = $stmt->fetchAll();

$numero = str_pad((string) $venta['id'], 6, '0', STR_PAD_LEFT);
header('Content-Type: text/html; charset=UTF-8');
?>
<div class="ticket" data-numero="<?= e($numero) ?>">
    <div class="text-center">
        <div class="ticket-titulo">Inventario TechStore</div>
        <div>Tienda de computadoras</div>
        <div>Honduras</div>
    </div>
    <div class="ticket-linea"></div>
    <table>
        <tr><td>Ticket:</td><td class="der">#<?= e($numero) ?></td></tr>
        <tr><td>Fecha:</td><td class="der"><?= e(date('d/m/Y H:i:s', strtotime($venta['creado_en']))) ?></td></tr>
        <tr><td>Atendió:</td><td class="der"><?= e($venta['vendedor']) ?></td></tr>
        <tr><td>Cliente:</td><td class="der"><?= e($venta['cliente']) ?></td></tr>
        <tr><td>RTN:</td><td class="der"><?= e(formatoRtn($venta['rtn'])) ?></td></tr>
    </table>
    <div class="ticket-linea"></div>
    <table>
        <?php foreach ($detalle as $d): ?>
            <tr><td colspan="2"><?= e($d['nombre']) ?></td></tr>
            <tr>
                <td><?= (int) $d['cantidad'] ?> x <?= lempiras($d['precio_unitario']) ?></td>
                <td class="der"><?= lempiras($d['subtotal']) ?></td>
            </tr>
        <?php endforeach; ?>
    </table>
    <div class="ticket-linea"></div>
    <table>
        <tr><td>Artículos:</td><td class="der"><?= array_sum(array_column($detalle, 'cantidad')) ?></td></tr>
        <tr><td>Subtotal (sin ISV):</td><td class="der"><?= lempiras($venta['subtotal_sin_isv']) ?></td></tr>
        <tr><td>ISV <?= (int) round(ISV * 100) ?>% (incluido):</td><td class="der"><?= lempiras($venta['isv']) ?></td></tr>
        <tr class="ticket-total"><td>TOTAL:</td><td class="der"><?= lempiras($venta['total']) ?></td></tr>
        <?php if ($venta['metodo_pago'] === 'tarjeta'): ?>
            <tr><td>Pago con tarjeta:</td><td class="der"><?= lempiras($venta['total']) ?></td></tr>
        <?php else: ?>
            <tr><td>Efectivo:</td><td class="der"><?= lempiras($venta['efectivo']) ?></td></tr>
            <tr><td>Cambio:</td><td class="der"><?= lempiras($venta['cambio']) ?></td></tr>
        <?php endif; ?>
    </table>
    <div class="ticket-linea"></div>
    <div class="text-center">¡Gracias por su compra!</div>
</div>
<?php /* ===== FIN: Código hecho por Jenisse ===== */ ?>
