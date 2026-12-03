
<?php
require_once __DIR__ . '/../app/core/Auth.php';
require_once __DIR__ . '/../app/core/Conexion.php';

$usuario = requerirSesion();
$pdo = Conexion::conectar();

$tituloPagina = 'Detalle de entrada';
$paginaActiva = 'entradas';

// Validar el ID recibido.
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    $_SESSION['flash'] = [
        'tipo' => 'error',
        'texto' => 'El número de entrada no es válido.'
    ];

    header('Location: entradas.php');
    exit;
}

// Obtener información general de la entrada.
$sqlEntrada = "
    SELECT
        e.id,
        e.numero_documento,
        e.fecha,
        e.observacion,
        e.estado,
        p.nombre AS proveedor,
        u.nombre AS usuario
    FROM entradas e
    INNER JOIN proveedores p ON p.id = e.proveedor_id
    INNER JOIN usuarios u ON u.id = e.usuario_id
    WHERE e.id = :id
    LIMIT 1
";

$stmtEntrada = $pdo->prepare($sqlEntrada);
$stmtEntrada->execute(['id' => $id]);
$entrada = $stmtEntrada->fetch(PDO::FETCH_ASSOC);

if (!$entrada) {
    $_SESSION['flash'] = [
        'tipo' => 'error',
        'texto' => 'La entrada solicitada no existe.'
    ];

    header('Location: entradas.php');
    exit;
}

// Obtener los productos de la entrada.
$sqlDetalles = "
    SELECT
        p.codigo_barras,
        p.nombre AS producto,
        de.cantidad,
        de.precio_unitario,
        (de.cantidad * de.precio_unitario) AS subtotal
    FROM detalle_entradas de
    INNER JOIN productos p ON p.id = de.producto_id
    WHERE de.entrada_id = :id
    ORDER BY de.id ASC
";

$stmtDetalles = $pdo->prepare($sqlDetalles);
$stmtDetalles->execute(['id' => $id]);
$detalles = $stmtDetalles->fetchAll(PDO::FETCH_ASSOC);

// Calcular el total.
$total = 0;

foreach ($detalles as $detalle) {
    $total += (float) $detalle['subtotal'];
}

require_once __DIR__ . '/../app/views/layout_inicio.php';
?>

<div class="container-fluid py-3">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="mb-1">
                <i class="bi bi-receipt me-2"></i>
                Detalle de entrada #<?= (int)$entrada['id'] ?>
            </h3>
            <p class="text-muted mb-0">
                Información completa de los productos recibidos.
            </p>
        </div>

        <a href="entradas.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i>
            Volver
        </a>
    </div>

    <div class="card shadow-sm mb-4">
        <div class="card-header">
            <strong>Información general</strong>
        </div>

        <div class="card-body">
            <div class="row g-3">

                <div class="col-md-4">
                    <strong>Número de entrada:</strong>
                    <p><?= (int)$entrada['id'] ?></p>
                </div>

                <div class="col-md-4">
                    <strong>Documento:</strong>
                    <p><?= e($entrada['numero_documento'] ?: 'Sin documento') ?></p>
                </div>

                <div class="col-md-4">
                    <strong>Fecha:</strong>
                    <p><?= e(date('d/m/Y H:i', strtotime($entrada['fecha']))) ?></p>
                </div>

                <div class="col-md-4">
                    <strong>Proveedor:</strong>
                    <p><?= e($entrada['proveedor']) ?></p>
                </div>

                <div class="col-md-4">
                    <strong>Registrado por:</strong>
                    <p><?= e($entrada['usuario']) ?></p>
                </div>

                <div class="col-md-4">
                    <strong>Estado:</strong>
                    <p>
                        <?php if ($entrada['estado'] === 'ACTIVA'): ?>
                            <span class="badge bg-success">Activa</span>
                        <?php else: ?>
                            <span class="badge bg-secondary">Anulada</span>
                        <?php endif; ?>
                    </p>
                </div>

                <div class="col-12">
                    <strong>Observación:</strong>
                    <p><?= e($entrada['observacion'] ?: 'Sin observaciones') ?></p>
                </div>

            </div>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header">
            <strong>
                <i class="bi bi-box-seam me-2"></i>
                Productos recibidos
            </strong>
        </div>

        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle">

                    <thead class="table-light">
                        <tr>
                            <th>Código</th>
                            <th>Producto</th>
                            <th>Cantidad</th>
                            <th>Precio unitario</th>
                            <th>Subtotal</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if (!$detalles): ?>
                            <tr>
                                <td colspan="5" class="text-center text-muted">
                                    Esta entrada no tiene productos registrados.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($detalles as $detalle): ?>
                                <tr>
                                    <td><?= e($detalle['codigo_barras']) ?></td>
                                    <td><?= e($detalle['producto']) ?></td>
                                    <td><?= (int)$detalle['cantidad'] ?></td>
                                    <td>
                                        L <?= number_format((float)$detalle['precio_unitario'], 2) ?>
                                    </td>
                                    <td>
                                        L <?= number_format((float)$detalle['subtotal'], 2) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>

                    <tfoot>
                        <tr>
                            <th colspan="4" class="text-end">Total:</th>
                            <th>L <?= number_format($total, 2) ?></th>
                        </tr>
                    </tfoot>

                </table>
            </div>
        </div>
    </div>

</div>

<?php require_once __DIR__ . '/../app/views/layout_fin.php'; ?>
