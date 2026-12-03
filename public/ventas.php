<?php

/* ===== INICIO: Código hecho por Jenisse ===== */

declare(strict_types=1);

require_once __DIR__ . '/../app/core/Auth.php';
require_once __DIR__ . '/../app/core/Ventas.php';
require_once __DIR__ . '/../app/core/Bitacora.php';

$usuario = requerirSesion();
$pdo = Conexion::conectar();

// ---- Acciones (Administrador y Despacho) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCsrf();
    requerirPermisoSalidas();

    if (($_POST['accion'] ?? '') === 'vender') {
        $cliente = mb_substr(trim((string) ($_POST['cliente'] ?? '')), 0, 120);
        $rtn = mb_substr(trim((string) ($_POST['rtn'] ?? '')), 0, 20);
        $metodoPago = (string) ($_POST['metodo_pago'] ?? 'efectivo');
        $efectivoTexto = trim((string) ($_POST['efectivo'] ?? ''));
        $efectivo = is_numeric($efectivoTexto) ? (float) $efectivoTexto : -1.0;

        try {
            $carrito = normalizarItemsVenta($_POST['items'] ?? []);
            // Se guarda lo escrito para no perder el carrito si hay error.
            $_SESSION['venta_form'] = ['carrito' => $carrito, 'cliente' => $cliente, 'rtn' => $rtn, 'metodo_pago' => $metodoPago, 'efectivo' => $efectivoTexto];
            if ($metodoPago !== 'tarjeta' && $efectivo < 0) {
                throw new InvalidArgumentException('Escribe el efectivo recibido.');
            }
            $resultado = registrarVenta($pdo, $carrito, (int) $usuario['id'], $cliente, $rtn, $metodoPago, $efectivo);
        } catch (InvalidArgumentException $ex) {
            guardarFlash('error', $ex->getMessage());
            redirigir('ventas.php');
        } catch (PDOException $ex) {
            // Error de base de datos (incluida la bitácora): la transacción ya se revirtió.
            error_log('Error al registrar la venta: ' . $ex->getMessage());
            guardarFlash('error', 'No se pudo registrar la venta por un error del sistema. No se guardó nada ni cambió el stock; intenta de nuevo.');
            redirigir('ventas.php');
        }

        unset($_SESSION['venta_form']);
        $numeroTicket = str_pad((string) $resultado['venta_id'], 6, '0', STR_PAD_LEFT);
        guardarFlash('exito', "Venta registrada. Ticket #{$numeroTicket}.");
        // Al volver a Ventas se abre la ventana del ticket para imprimirlo.
        redirigir('ventas.php?imprimir=' . $resultado['venta_id']);
    }
    redirigir('ventas.php');
}

// ---- Vista ----
$formulario = ['carrito' => [], 'cliente' => '', 'rtn' => '', 'metodo_pago' => 'efectivo', 'efectivo' => ''];
if (isset($_SESSION['venta_form'])) {
    $formulario = array_merge($formulario, $_SESSION['venta_form']);
}
unset($_SESSION['venta_form']);
// Desde Existencias se puede llegar con un producto ya agregado.
$productoInicial = (int) ($_GET['producto_id'] ?? 0);
if (!$formulario['carrito'] && $productoInicial > 0) {
    $formulario['carrito'] = [$productoInicial => 1];
}

$productosDisponibles = $pdo->query(
    'SELECT id, codigo_barras, nombre, stock_actual, stock_minimo, precio_venta
     FROM productos WHERE activo = 1 AND stock_actual > 0 ORDER BY nombre'
)->fetchAll();

// Historial con filtros
$desde = $_GET['desde'] ?? '';
$hasta = $_GET['hasta'] ?? '';
$ticketBuscado = (int) ($_GET['ticket'] ?? 0);
// Si se está filtrando el historial, no se enfoca el buscador (haría saltar la página hacia arriba).
$filtrandoHistorial = isset($_GET['ticket']) || isset($_GET['desde']) || isset($_GET['hasta']) || isset($_GET['vista']);

// Pestaña Bitácora (solo Administrador y Supervisor)
$vistaBitacora = ($_GET['vista'] ?? '') === 'bitacora' && puedeVerBitacora();
if ($vistaBitacora) {
    $paginaBitacora = 'ventas.php';
    $filtroBitacora = [
        'usuario_id' => (int) ($_GET['b_usuario'] ?? 0),
        'desde'      => is_string($_GET['b_desde'] ?? null) ? $_GET['b_desde'] : '',
        'hasta'      => is_string($_GET['b_hasta'] ?? null) ? $_GET['b_hasta'] : '',
    ];
    $registrosBitacora = consultarBitacora($pdo, 'ventas', $filtroBitacora);
    $usuariosBitacora = usuariosEnBitacora($pdo, 'ventas');
}
$condiciones = [];
$parametros = [];
if (is_string($desde) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) {
    $condiciones[] = 'v.creado_en >= :desde';
    $parametros['desde'] = $desde . ' 00:00:00';
}
if (is_string($hasta) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) {
    $condiciones[] = 'v.creado_en <= :hasta';
    $parametros['hasta'] = $hasta . ' 23:59:59';
}
if ($ticketBuscado > 0) {
    $condiciones[] = 'v.id = :ticket';
    $parametros['ticket'] = $ticketBuscado;
}
$where = $condiciones ? 'WHERE ' . implode(' AND ', $condiciones) : '';

$stmt = $pdo->prepare(
    "SELECT v.id, v.creado_en, v.cliente, v.rtn, v.total, v.metodo_pago, u.nombre AS vendedor,
            (SELECT SUM(d.cantidad) FROM venta_detalle d WHERE d.venta_id = v.id) AS articulos
     FROM ventas v
     INNER JOIN usuarios u ON u.id = v.usuario_id
     {$where}
     ORDER BY v.id DESC
     LIMIT 200"
);
$stmt->execute($parametros);
$ventas = $stmt->fetchAll();
$totalListado = array_sum(array_map(fn ($v) => (float) $v['total'], $ventas));

$tituloPagina = 'Ventas';
$paginaActiva = 'ventas';
require __DIR__ . '/../app/views/layout_inicio.php';
?>
<link rel="stylesheet" href="assets/css/ventas.css">

<?php if (puedeRegistrarSalidas()): ?>
    <div class="card shadow-sm mb-4">
        <div class="card-header fw-semibold"><i class="bi bi-cart me-1"></i>Nueva venta</div>
        <div class="card-body">
            <?php if (!$productosDisponibles): ?>
                <p class="text-secondary mb-0">No hay productos activos con existencias para vender.</p>
            <?php else: ?>
            <!-- Agregar productos al carrito -->
            <?php
            // Catálogo para el buscador (lo lee ventas.js).
            $catalogo = array_map(fn ($p) => [
                'id'     => (int) $p['id'],
                'codigo' => $p['codigo_barras'],
                'nombre' => $p['nombre'],
                'stock'  => (int) $p['stock_actual'],
                'minimo' => (int) $p['stock_minimo'],
                'precio' => (float) $p['precio_venta'],
            ], $productosDisponibles);
            ?>
            <div class="row g-2 align-items-end mb-3">
                <div class="col">
                    <label for="buscar-producto" class="form-label small text-secondary mb-1">Buscar producto (nombre o código de barras)</label>
                    <div class="position-relative">
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                            <input type="text" id="buscar-producto" class="form-control" placeholder="Escribe para buscar o escanea el código…"
                                   autocomplete="off" <?= $filtrandoHistorial ? '' : 'autofocus' ?> role="combobox" aria-expanded="false" aria-controls="sugerencias"
                                   data-catalogo="<?= e(json_encode($catalogo)) ?>">
                        </div>
                        <div id="sugerencias" class="list-group shadow position-absolute w-100 d-none" role="listbox"
                             style="z-index: 1050; max-height: 18rem; overflow-y: auto;"></div>
                    </div>
                </div>
                <div class="col-auto">
                    <label for="cantidad-agregar" class="form-label small text-secondary mb-1">Cant.</label>
                    <input type="number" id="cantidad-agregar" class="form-control text-center" min="1" step="1" value="1" style="width: 5rem;">
                </div>
                <div class="col-auto">
                    <button type="button" id="btn-agregar" class="btn btn-outline-primary"><i class="bi bi-plus-lg me-1"></i>Agregar</button>
                </div>
                <div class="col-12"><div id="error-agregar" class="text-danger small"></div></div>
            </div>

            <form method="POST" id="form-venta" novalidate
                  data-carrito="<?= e(json_encode((object) $formulario['carrito'])) ?>">
                <input type="hidden" name="csrf_token" value="<?= e(tokenCsrf()) ?>">
                <input type="hidden" name="accion" value="vender">
                <div id="items-ocultos"></div>

                <div class="table-responsive mb-3">
                    <table class="table align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Código</th>
                                <th>Producto</th>
                                <th class="text-end">Precio</th>
                                <th class="text-center" style="width: 6rem;">Cantidad</th>
                                <th class="text-end">Subtotal</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody id="carrito">
                            <tr id="carrito-vacio"><td colspan="6" class="text-center text-secondary py-4">El carrito está vacío.</td></tr>
                        </tbody>
                    </table>
                </div>

                <div class="row g-3">
                    <div class="col-md-7">
                        <div class="row g-2">
                            <div class="col-sm-8">
                                <label for="cliente" class="form-label">Cliente</label>
                                <input type="text" id="cliente" name="cliente" class="form-control" maxlength="120" placeholder="Consumidor Final" value="<?= e($formulario['cliente']) ?>">
                            </div>
                            <div class="col-sm-4">
                                <label for="rtn" class="form-label">RTN</label>
                                <input type="text" id="rtn" name="rtn" class="form-control" maxlength="20" inputmode="numeric"
                                       placeholder="Consumidor Final" pattern="[0-9]{4}(?:-| )?[0-9]{4}(?:-| )?[0-9]{6}"
                                       title="14 dígitos, ej.: 0801-1999-123456" value="<?= e($formulario['rtn']) ?>">
                                <div class="invalid-feedback">El RTN debe tener 14 dígitos (ej.: 0801-1999-123456).</div>
                            </div>
                            <div class="col-12">
                                <span class="form-label d-block fw-semibold">Método de pago</span>
                                <div class="btn-group metodo-pago" role="group" aria-label="Método de pago">
                                    <?php foreach (METODOS_PAGO as $clave => $texto): ?>
                                        <input type="radio" class="btn-check" name="metodo_pago" id="pago-<?= e($clave) ?>" value="<?= e($clave) ?>" autocomplete="off"
                                               <?= $clave === $formulario['metodo_pago'] ? 'checked' : '' ?>>
                                        <label class="btn btn-outline-success btn-lg" for="pago-<?= e($clave) ?>">
                                            <i class="bi <?= $clave === 'tarjeta' ? 'bi-credit-card' : 'bi-cash-coin' ?> me-1"></i><?= e($texto) ?>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="col-sm-6 pago-efectivo">
                                <label for="efectivo" class="form-label fw-semibold"><i class="bi bi-cash-coin me-1 text-success"></i>Efectivo recibido *</label>
                                <div class="input-group input-group-lg efectivo-destacado">
                                    <span class="input-group-text fw-bold">L</span>
                                    <input type="number" id="efectivo" name="efectivo" class="form-control fw-bold" min="0" step="0.01" required placeholder="0.00" value="<?= e($formulario['efectivo']) ?>">
                                </div>
                                <div class="text-danger small" id="error-efectivo"></div>
                            </div>
                            <div class="col-sm-6 pago-efectivo">
                                <label class="form-label">Cambio</label>
                                <div class="form-control-plaintext fs-5 fw-semibold" id="cambio">L 0.00</div>
                            </div>
                            <div class="col-12 pago-tarjeta d-none">
                                <div class="alert alert-success d-flex align-items-center gap-2 mb-0 py-2">
                                    <i class="bi bi-credit-card fs-4"></i>
                                    <div>Pago con tarjeta por el total: <strong id="monto-tarjeta">L 0.00</strong>. No hay que marcar efectivo.</div>
                                </div>
                            </div>
                        </div>
                        <div id="avisos-stock" class="mt-3"></div>
                    </div>
                    <div class="col-md-5">
                        <div class="border rounded p-3 bg-body-tertiary">
                            <div class="d-flex justify-content-between"><span>Subtotal (sin ISV)</span><span id="sin-isv">L 0.00</span></div>
                            <div class="d-flex justify-content-between"><span>ISV <?= (int) round(ISV * 100) ?>% (incluido)</span><span id="isv">L 0.00</span></div>
                            <hr class="my-2">
                            <div class="d-flex justify-content-between fs-4 fw-bold"><span>Total</span><span id="total">L 0.00</span></div>
                            <button type="submit" id="btn-cobrar" class="btn btn-success w-100 mt-3" disabled>
                                <i class="bi bi-receipt me-1"></i>Cobrar y generar ticket
                            </button>
                        </div>
                    </div>
                </div>
            </form>

            <!-- Ventana de confirmación del cobro (reemplaza el confirm() del navegador) -->
            <div class="modal fade" id="modal-cobro" tabindex="-1" aria-labelledby="modal-cobro-titulo" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header bg-success text-white">
                            <h2 class="modal-title fs-5" id="modal-cobro-titulo"><i class="bi bi-receipt me-2"></i>Confirmar venta</h2>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <div class="modal-body">
                            <p class="mb-2">Cliente: <strong id="cobro-cliente"></strong> · RTN: <strong id="cobro-rtn"></strong></p>
                            <table class="table table-sm align-middle mb-3">
                                <thead class="table-light"><tr><th>Producto</th><th class="text-end">Cant.</th><th class="text-end">Subtotal</th></tr></thead>
                                <tbody id="cobro-lineas"></tbody>
                            </table>
                            <div class="d-flex justify-content-between"><span>Subtotal (sin ISV)</span><span id="cobro-sin-isv"></span></div>
                            <div class="d-flex justify-content-between"><span>ISV <?= (int) round(ISV * 100) ?>%</span><span id="cobro-isv"></span></div>
                            <div class="d-flex justify-content-between fs-4 fw-bold border-top mt-2 pt-2"><span>Total</span><span id="cobro-total"></span></div>
                            <div class="d-flex justify-content-between"><span>Método de pago</span><strong id="cobro-metodo"></strong></div>
                            <div class="d-flex justify-content-between cobro-efectivo"><span>Efectivo</span><span id="cobro-efectivo"></span></div>
                            <div class="d-flex justify-content-between fw-semibold text-success cobro-efectivo"><span>Cambio</span><span id="cobro-cambio"></span></div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Seguir editando</button>
                            <button type="button" class="btn btn-success" id="btn-confirmar-cobro"><i class="bi bi-check-lg me-1"></i>Confirmar y generar ticket</button>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<div class="card shadow-sm" id="historial">
    <?php if (puedeVerBitacora()): ?>
        <div class="card-header">
            <ul class="nav nav-tabs card-header-tabs">
                <li class="nav-item">
                    <a class="nav-link <?= $vistaBitacora ? '' : 'active fw-semibold' ?>" href="ventas.php?vista=historial#historial"><i class="bi bi-clock-history me-1"></i>Historial de ventas</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $vistaBitacora ? 'active fw-semibold' : '' ?>" href="ventas.php?vista=bitacora#historial"><i class="bi bi-journal-text me-1"></i>Bitácora</a>
                </li>
            </ul>
        </div>
    <?php else: ?>
        <div class="card-header fw-semibold"><i class="bi bi-clock-history me-1"></i>Historial de ventas</div>
    <?php endif; ?>
    <div class="card-body">
    <?php if ($vistaBitacora): ?>
        <?php require __DIR__ . '/../app/views/bitacora_tabla.php'; ?>
    <?php else: ?>
        <form method="GET" action="ventas.php#historial" class="row g-2 align-items-end mb-3">
            <div class="col-auto">
                <label for="ticket" class="form-label small text-secondary mb-1">Nº de ticket</label>
                <input type="number" id="ticket" name="ticket" class="form-control form-control-sm" min="1" value="<?= $ticketBuscado ?: '' ?>">
            </div>
            <div class="col-auto">
                <label for="desde" class="form-label small text-secondary mb-1">Desde</label>
                <input type="date" id="desde" name="desde" class="form-control form-control-sm" value="<?= e(is_string($desde) ? $desde : '') ?>">
            </div>
            <div class="col-auto">
                <label for="hasta" class="form-label small text-secondary mb-1">Hasta</label>
                <input type="date" id="hasta" name="hasta" class="form-control form-control-sm" value="<?= e(is_string($hasta) ? $hasta : '') ?>">
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-search"></i> Filtrar</button>
                <a href="ventas.php?ticket=#historial" class="btn btn-sm btn-link">Limpiar</a>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-hover align-middle tabla-catalogo mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Ticket</th>
                        <th>Fecha</th>
                        <th>Cliente</th>
                        <th>RTN</th>
                        <th>Vendedor</th>
                        <th class="text-end">Artículos</th>
                        <th>Pago</th>
                        <th class="text-end">Total</th>
                        <th class="text-end"></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($ventas as $v): ?>
                    <tr>
                        <td class="fw-semibold">#<?= str_pad((string) $v['id'], 6, '0', STR_PAD_LEFT) ?></td>
                        <td class="text-nowrap"><?= e(date('d/m/Y H:i', strtotime($v['creado_en']))) ?></td>
                        <td><?= e($v['cliente']) ?></td>
                        <td class="text-nowrap"><?= e(formatoRtn($v['rtn'])) ?></td>
                        <td><?= e($v['vendedor']) ?></td>
                        <td class="text-end"><?= (int) $v['articulos'] ?></td>
                        <td><span class="badge <?= $v['metodo_pago'] === 'tarjeta' ? 'text-bg-info' : 'text-bg-success' ?>"><i class="bi <?= $v['metodo_pago'] === 'tarjeta' ? 'bi-credit-card' : 'bi-cash-coin' ?> me-1"></i><?= e(METODOS_PAGO[$v['metodo_pago']] ?? $v['metodo_pago']) ?></span></td>
                        <td class="text-end fw-semibold"><?= lempiras($v['total']) ?></td>
                        <td class="text-end">
                            <button type="button" class="btn btn-sm btn-outline-primary ver-ticket" data-ticket="<?= (int) $v['id'] ?>"><i class="bi bi-receipt"></i> Ver ticket</button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$ventas): ?>
                    <tr><td colspan="9" class="text-center text-secondary py-4">No hay ventas registradas.</td></tr>
                <?php endif; ?>
                </tbody>
                <?php if ($ventas): ?>
                    <tfoot>
                        <tr class="fw-bold">
                            <td colspan="7" class="text-end">Total del listado</td>
                            <td class="text-end"><?= lempiras($totalListado) ?></td>
                            <td></td>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>
    <?php endif; ?>
    </div>
</div>

<!-- Ventana del ticket: se carga desde ticket.php y tiene el botón Imprimir -->
<div class="modal fade" id="modal-ticket" tabindex="-1" aria-labelledby="modal-ticket-titulo" aria-hidden="true"
     data-abrir="<?= (int) ($_GET['imprimir'] ?? 0) ?>">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="modal-ticket-titulo"><i class="bi bi-receipt me-2"></i>Ticket de venta</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body bg-body-tertiary" id="ticket-contenido"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
                <button type="button" class="btn btn-primary" id="btn-imprimir-ticket" disabled><i class="bi bi-printer me-1"></i>Imprimir</button>
            </div>
        </div>
    </div>
</div>

<script src="assets/js/ventas.js"></script>
<script src="assets/js/ticket.js"></script>
<script src="assets/js/bitacora.js"></script>
<?php
require __DIR__ . '/../app/views/layout_fin.php';
/* ===== FIN: Código hecho por Jenisse ===== */
