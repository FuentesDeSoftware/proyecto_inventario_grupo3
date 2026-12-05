<?php
declare(strict_types=1);

/* ===== INICIO: Módulo de Reportes (Kardex, Movimientos y Valorización) — Lisy ===== */
require_once __DIR__ . '/../app/core/Auth.php';
require_once __DIR__ . '/../app/core/Conexion.php';

requerirSesion();

$pdo = Conexion::conectar();

// Pestaña activa: 'kardex' | 'movimientos' | 'valorizacion'
$tab = $_GET['tab'] ?? 'kardex';
if (!in_array($tab, ['kardex', 'movimientos', 'valorizacion'], true)) {
    $tab = 'kardex';
}

// Listas base para selectores de filtro
$listaProductos = $pdo->query("
    SELECT id, codigo_barras, nombre, stock_actual, stock_minimo, precio_compra, precio_venta
    FROM productos
    WHERE activo = 1
    ORDER BY nombre ASC
")->fetchAll(PDO::FETCH_ASSOC);

$listaCategorias = $pdo->query("
    SELECT id, nombre
    FROM categorias
    ORDER BY nombre ASC
")->fetchAll(PDO::FETCH_ASSOC);

// =========================================================================
// 1. PARÁMETROS Y CONSULTAS POR TIPO DE REPORTE
// =========================================================================

// --- A) KARDEX POR PRODUCTO ---
$productoId = isset($_GET['producto_id']) ? (int) $_GET['producto_id'] : 0;
if ($productoId <= 0 && !empty($listaProductos)) {
    $productoId = (int) $listaProductos[0]['id'];
}

$productoSeleccionado = null;
$registrosKardex = [];
$resumenKardex = ['entradas' => 0, 'salidas' => 0, 'anulaciones' => 0];

if ($productoId > 0) {
    $stmtProd = $pdo->prepare("
        SELECT p.*, COALESCE(c.nombre, 'Sin categoría') AS categoria_nombre
        FROM productos p
        LEFT JOIN categorias c ON c.id = p.categoria_id
        WHERE p.id = :id
    ");
    $stmtProd->execute([':id' => $productoId]);
    $productoSeleccionado = $stmtProd->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($productoSeleccionado !== null) {
        $stmtKardex = $pdo->prepare("
            SELECT
                m.id,
                m.fecha,
                m.tipo,
                m.cantidad,
                m.costo_unitario,
                m.stock_anterior,
                m.stock_nuevo,
                m.entrada_id,
                m.salida_id,
                COALESCE(u.nombre, 'Sistema') AS usuario_nombre,
                e.numero_documento AS doc_entrada,
                e.observacion AS obs_entrada,
                s.tipo AS tipo_salida,
                s.observacion AS obs_salida
            FROM movimientos m
            LEFT JOIN usuarios u ON u.id = m.usuario_id
            LEFT JOIN entradas e ON e.id = m.entrada_id
            LEFT JOIN salidas s ON s.id = m.salida_id
            WHERE m.producto_id = :producto_id
            ORDER BY m.fecha ASC, m.id ASC
        ");
        $stmtKardex->execute([':producto_id' => $productoId]);
        $registrosKardex = $stmtKardex->fetchAll(PDO::FETCH_ASSOC);

        foreach ($registrosKardex as $mov) {
            if ($mov['tipo'] === 'ENTRADA') {
                $resumenKardex['entradas'] += (int) $mov['cantidad'];
            } elseif ($mov['tipo'] === 'SALIDA') {
                $resumenKardex['salidas'] += (int) $mov['cantidad'];
            } elseif ($mov['tipo'] === 'ANULACION') {
                $resumenKardex['anulaciones'] += (int) $mov['cantidad'];
            }
        }
    }
}

// --- B) MOVIMIENTOS GENERALES POR FECHA Y TIPO ---
$fechaDesde = $_GET['desde'] ?? date('Y-m-01');
$fechaHasta = $_GET['hasta'] ?? date('Y-m-d');
$tipoFiltro = $_GET['tipo'] ?? '';
$prodFiltro = isset($_GET['prod_filtro']) ? (int) $_GET['prod_filtro'] : 0;

$condicionesMov = ["DATE(m.fecha) BETWEEN :desde AND :hasta"];
$paramsMov = [
    ':desde' => $fechaDesde,
    ':hasta' => $fechaHasta,
];

if (in_array($tipoFiltro, ['ENTRADA', 'SALIDA', 'ANULACION'], true)) {
    $condicionesMov[] = "m.tipo = :tipo";
    $paramsMov[':tipo'] = $tipoFiltro;
}
if ($prodFiltro > 0) {
    $condicionesMov[] = "m.producto_id = :prod_filtro";
    $paramsMov[':prod_filtro'] = $prodFiltro;
}

$sqlMovimientos = "
    SELECT
        m.id,
        m.fecha,
        m.tipo,
        m.cantidad,
        m.costo_unitario,
        m.stock_anterior,
        m.stock_nuevo,
        m.entrada_id,
        m.salida_id,
        p.codigo_barras,
        p.nombre AS producto_nombre,
        COALESCE(u.nombre, 'Sistema') AS usuario_nombre,
        e.numero_documento AS doc_entrada,
        s.observacion AS obs_salida
    FROM movimientos m
    INNER JOIN productos p ON p.id = m.producto_id
    LEFT JOIN usuarios u ON u.id = m.usuario_id
    LEFT JOIN entradas e ON e.id = m.entrada_id
    LEFT JOIN salidas s ON s.id = m.salida_id
    WHERE " . implode(' AND ', $condicionesMov) . "
    ORDER BY m.fecha DESC, m.id DESC
";
$stmtMov = $pdo->prepare($sqlMovimientos);
$stmtMov->execute($paramsMov);
$registrosMovimientos = $stmtMov->fetchAll(PDO::FETCH_ASSOC);

$totalesMov = ['entradas' => 0, 'salidas' => 0, 'anulaciones' => 0, 'monto_costo' => 0.0];
foreach ($registrosMovimientos as $rm) {
    $cant = (int) $rm['cantidad'];
    $costo = (float) $rm['costo_unitario'];
    if ($rm['tipo'] === 'ENTRADA') {
        $totalesMov['entradas'] += $cant;
    } elseif ($rm['tipo'] === 'SALIDA') {
        $totalesMov['salidas'] += $cant;
    } else {
        $totalesMov['anulaciones'] += $cant;
    }
    $totalesMov['monto_costo'] += ($cant * $costo);
}

// --- C) VALORIZACIÓN DE INVENTARIO ---
$categoriaFiltro = isset($_GET['categoria_id']) ? (int) $_GET['categoria_id'] : 0;
$soloConStock = isset($_GET['solo_stock']) && $_GET['solo_stock'] === '1';

$condicionesVal = ["p.activo = 1"];
$paramsVal = [];
if ($categoriaFiltro > 0) {
    $condicionesVal[] = "p.categoria_id = :categoria_id";
    $paramsVal[':categoria_id'] = $categoriaFiltro;
}
if ($soloConStock) {
    $condicionesVal[] = "p.stock_actual > 0";
}

$sqlValorizacion = "
    SELECT
        p.id,
        p.codigo_barras,
        p.nombre,
        COALESCE(c.nombre, 'Sin categoría') AS categoria_nombre,
        p.stock_actual,
        p.stock_minimo,
        p.precio_compra,
        p.precio_venta,
        (p.stock_actual * p.precio_compra) AS total_costo,
        (p.stock_actual * p.precio_venta) AS total_venta,
        (p.stock_actual * (p.precio_venta - p.precio_compra)) AS utilidad_proyectada
    FROM productos p
    LEFT JOIN categorias c ON c.id = p.categoria_id
    WHERE " . implode(' AND ', $condicionesVal) . "
    ORDER BY c.nombre ASC, p.nombre ASC
";
$stmtVal = $pdo->prepare($sqlValorizacion);
$stmtVal->execute($paramsVal);
$registrosValorizacion = $stmtVal->fetchAll(PDO::FETCH_ASSOC);

$resumenVal = [
    'unidades' => 0,
    'costo' => 0.0,
    'venta' => 0.0,
    'utilidad' => 0.0,
];
foreach ($registrosValorizacion as $rv) {
    $resumenVal['unidades'] += (int) $rv['stock_actual'];
    $resumenVal['costo']    += (float) $rv['total_costo'];
    $resumenVal['venta']    += (float) $rv['total_venta'];
    $resumenVal['utilidad'] += (float) $rv['utilidad_proyectada'];
}

// =========================================================================
// 2. EXPORTACIÓN DIRECTA A CSV (EXCEL) SEGÚN LA PESTAÑA ACTIVA
// =========================================================================
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $nombreArchivo = 'reporte_' . $tab . '_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');

    $salida = fopen('php://output', 'w');
    // BOM UTF-8 para que Excel muestre tildes correctamente
    fwrite($salida, "\xEF\xBB\xBF");

    if ($tab === 'kardex') {
        fputcsv($salida, ['KARDEX DE PRODUCTO', $productoSeleccionado['nombre'] ?? 'N/A', 'Código:', $productoSeleccionado['codigo_barras'] ?? '']);
        fputcsv($salida, ['Fecha', 'Tipo', 'Referencia', 'Usuario', 'Costo Unitario (L)', 'Saldo Anterior', 'Cantidad', 'Saldo Resultante']);
        foreach ($registrosKardex as $m) {
            $ref = $m['entrada_id']
                ? ('Entrada #' . $m['entrada_id'] . ($m['doc_entrada'] ? ' (' . $m['doc_entrada'] . ')' : ''))
                : ($m['salida_id'] ? ('Salida #' . $m['salida_id']) : 'Movimiento #' . $m['id']);
            fputcsv($salida, [
                $m['fecha'],
                $m['tipo'],
                $ref,
                $m['usuario_nombre'],
                number_format((float) $m['costo_unitario'], 2, '.', ''),
                $m['stock_anterior'],
                $m['cantidad'],
                $m['stock_nuevo'],
            ]);
        }
    } elseif ($tab === 'movimientos') {
        fputcsv($salida, ['REPORTE DE MOVIMIENTOS', 'Desde: ' . $fechaDesde, 'Hasta: ' . $fechaHasta]);
        fputcsv($salida, ['ID', 'Fecha', 'Código', 'Producto', 'Tipo', 'Cantidad', 'Costo Unitario (L)', 'Stock Anterior', 'Stock Nuevo', 'Usuario']);
        foreach ($registrosMovimientos as $m) {
            fputcsv($salida, [
                $m['id'],
                $m['fecha'],
                $m['codigo_barras'],
                $m['producto_nombre'],
                $m['tipo'],
                $m['cantidad'],
                number_format((float) $m['costo_unitario'], 2, '.', ''),
                $m['stock_anterior'],
                $m['stock_nuevo'],
                $m['usuario_nombre'],
            ]);
        }
    } elseif ($tab === 'valorizacion') {
        fputcsv($salida, ['REPORTE DE VALORIZACIÓN DE INVENTARIO', 'Fecha de corte: ' . date('Y-m-d H:i')]);
        fputcsv($salida, ['Código', 'Producto', 'Categoría', 'Stock Actual', 'Precio Compra (L)', 'Precio Venta (L)', 'Valor Costo Total (L)', 'Valor Venta Total (L)', 'Utilidad Proyectada (L)']);
        foreach ($registrosValorizacion as $v) {
            fputcsv($salida, [
                $v['codigo_barras'],
                $v['nombre'],
                $v['categoria_nombre'],
                $v['stock_actual'],
                number_format((float) $v['precio_compra'], 2, '.', ''),
                number_format((float) $v['precio_venta'], 2, '.', ''),
                number_format((float) $v['total_costo'], 2, '.', ''),
                number_format((float) $v['total_venta'], 2, '.', ''),
                number_format((float) $v['utilidad_proyectada'], 2, '.', ''),
            ]);
        }
    }

    fclose($salida);
    exit;
}

// =========================================================================
// 3. VISTA HTML CON BOOTSTRAP 5
// =========================================================================
$tituloPagina = 'Reportes de Inventario';
$paginaActiva = 'reportes';
require __DIR__ . '/../app/views/layout_inicio.php';

// Construir URL actual + export=csv conservando filtros
$queryExport = array_merge($_GET, ['tab' => $tab, 'export' => 'csv']);
$urlExportCsv = 'reportes.php?' . http_build_query($queryExport);
?>

<style>
@media print {
    aside.menu-lateral,
    .no-imprimir {
        display: none !important;
    }
    main {
        padding: 0 !important;
        width: 100% !important;
    }
    .card {
        border: 1px solid #dee2e6 !important;
        box-shadow: none !important;
    }
}
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4 no-imprimir">
    <p class="text-muted mb-0">
        Consulta trazabilidad de <strong>Kardex</strong>, historial de <strong>Movimientos</strong> y <strong>Valorización</strong> financiera del inventario.
    </p>
    <div class="d-flex gap-2">
        <a href="<?= e($urlExportCsv) ?>" class="btn btn-success btn-sm">
            <i class="bi bi-file-earmark-spreadsheet me-1"></i>Exportar CSV (Excel)
        </a>
        <button type="button" onclick="window.print()" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-printer me-1"></i>Imprimir / PDF
        </button>
    </div>
</div>

<!-- Navegación por pestañas de Reportes -->
<ul class="nav nav-tabs mb-4 no-imprimir">
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'kardex' ? 'active fw-semibold' : '' ?>" href="reportes.php?tab=kardex">
            <i class="bi bi-journal-text me-1"></i>1. Kardex por Producto
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'movimientos' ? 'active fw-semibold' : '' ?>" href="reportes.php?tab=movimientos">
            <i class="bi bi-arrow-left-right me-1"></i>2. Movimientos Generales
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'valorizacion' ? 'active fw-semibold' : '' ?>" href="reportes.php?tab=valorizacion">
            <i class="bi bi-cash-coin me-1"></i>3. Valorización de Inventario
        </a>
    </li>
</ul>

<?php if ($tab === 'kardex'): ?>
    <!-- ==================== PESTAÑA 1: KARDEX POR PRODUCTO ==================== -->
    <div class="card shadow-sm mb-4 no-imprimir">
        <div class="card-body">
            <form method="GET" action="reportes.php" class="row g-3 align-items-end">
                <input type="hidden" name="tab" value="kardex">
                <div class="col-md-8">
                    <label for="producto_id" class="form-label fw-semibold">Seleccione el producto a auditar</label>
                    <select name="producto_id" id="producto_id" class="form-select">
                        <?php foreach ($listaProductos as $prod): ?>
                            <option value="<?= (int) $prod['id'] ?>" <?= (int) $prod['id'] === $productoId ? 'selected' : '' ?>>
                                <?= e($prod['codigo_barras'] . ' — ' . $prod['nombre'] . ' (Stock actual: ' . $prod['stock_actual'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-search me-1"></i>Consultar Kardex
                    </button>
                </div>
            </form>
        </div>
    </div>

    <?php if ($productoSeleccionado !== null): ?>
        <div class="row g-3 mb-4">
            <div class="col-sm-6 col-xl-3">
                <div class="card border-primary h-100 shadow-sm">
                    <div class="card-body">
                        <div class="text-muted small text-uppercase fw-semibold">Stock Actual</div>
                        <div class="fs-4 fw-bold text-primary"><?= (int) $productoSeleccionado['stock_actual'] ?> uds.</div>
                        <div class="small text-muted">Mínimo: <?= (int) $productoSeleccionado['stock_minimo'] ?> | Cat: <?= e($productoSeleccionado['categoria_nombre']) ?></div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="card border-success h-100 shadow-sm">
                    <div class="card-body">
                        <div class="text-muted small text-uppercase fw-semibold">Total Entradas</div>
                        <div class="fs-4 fw-bold text-success">+<?= $resumenKardex['entradas'] ?> uds.</div>
                        <div class="small text-muted">Ingresos registrados en Kardex</div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="card border-danger h-100 shadow-sm">
                    <div class="card-body">
                        <div class="text-muted small text-uppercase fw-semibold">Total Salidas</div>
                        <div class="fs-4 fw-bold text-danger">-<?= $resumenKardex['salidas'] ?> uds.</div>
                        <div class="small text-muted">Anulaciones: <?= $resumenKardex['anulaciones'] ?> uds.</div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="card border-dark h-100 shadow-sm">
                    <div class="card-body">
                        <div class="text-muted small text-uppercase fw-semibold">Valorización en Costo</div>
                        <div class="fs-4 fw-bold">
                            L <?= number_format((float) $productoSeleccionado['stock_actual'] * (float) $productoSeleccionado['precio_compra'], 2) ?>
                        </div>
                        <div class="small text-muted">Costo unit.: L <?= number_format((float) $productoSeleccionado['precio_compra'], 2) ?></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                <span><i class="bi bi-journal-check me-2 text-primary"></i>Kardex Histórico: <?= e($productoSeleccionado['nombre']) ?> (<?= e($productoSeleccionado['codigo_barras']) ?>)</span>
                <span class="badge text-bg-secondary"><?= count($registrosKardex) ?> movimientos</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Fecha / Hora</th>
                            <th>Tipo</th>
                            <th>Documento / Detalle</th>
                            <th>Responsable</th>
                            <th class="text-end">Costo Unit.</th>
                            <th class="text-center">Saldo Ant.</th>
                            <th class="text-center">Cantidad</th>
                            <th class="text-center">Saldo Nuevo</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($registrosKardex)): ?>
                            <tr>
                                <td colspan="8" class="text-center text-muted py-4">
                                    Este producto aún no registra movimientos en la tabla <code>movimientos</code>.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($registrosKardex as $m): ?>
                                <?php
                                $badgeTipo = 'secondary';
                                $signo = '';
                                if ($m['tipo'] === 'ENTRADA') {
                                    $badgeTipo = 'success';
                                    $signo = '+';
                                } elseif ($m['tipo'] === 'SALIDA') {
                                    $badgeTipo = 'danger';
                                    $signo = '-';
                                } elseif ($m['tipo'] === 'ANULACION') {
                                    $badgeTipo = 'warning text-dark';
                                }

                                if (!empty($m['entrada_id'])) {
                                    $detalleDoc = 'Entrada #' . $m['entrada_id'];
                                    if (!empty($m['doc_entrada'])) {
                                        $detalleDoc .= ' — Doc: ' . $m['doc_entrada'];
                                    }
                                    if (!empty($m['obs_entrada'])) {
                                        $detalleDoc .= ' (' . $m['obs_entrada'] . ')';
                                    }
                                } elseif (!empty($m['salida_id'])) {
                                    $detalleDoc = 'Salida #' . $m['salida_id'];
                                    if (!empty($m['tipo_salida'])) {
                                        $detalleDoc .= ' [' . ucfirst($m['tipo_salida']) . ']';
                                    }
                                    if (!empty($m['obs_salida'])) {
                                        $detalleDoc .= ' — ' . $m['obs_salida'];
                                    }
                                } else {
                                    $detalleDoc = 'Movimiento #' . $m['id'];
                                }
                                ?>
                                <tr>
                                    <td class="text-nowrap"><?= e($m['fecha']) ?></td>
                                    <td><span class="badge text-bg-<?= e($badgeTipo) ?>"><?= e($m['tipo']) ?></span></td>
                                    <td><?= e($detalleDoc) ?></td>
                                    <td><?= e($m['usuario_nombre']) ?></td>
                                    <td class="text-end">L <?= number_format((float) $m['costo_unitario'], 2) ?></td>
                                    <td class="text-center text-muted"><?= (int) $m['stock_anterior'] ?></td>
                                    <td class="text-center fw-bold"><?= $signo . (int) $m['cantidad'] ?></td>
                                    <td class="text-center fw-bold text-primary"><?= (int) $m['stock_nuevo'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

<?php elseif ($tab === 'movimientos'): ?>
    <!-- ==================== PESTAÑA 2: MOVIMIENTOS GENERALES ==================== -->
    <div class="card shadow-sm mb-4 no-imprimir">
        <div class="card-body">
            <form method="GET" action="reportes.php" class="row g-3 align-items-end">
                <input type="hidden" name="tab" value="movimientos">
                <div class="col-md-3">
                    <label for="desde" class="form-label fw-semibold">Desde</label>
                    <input type="date" id="desde" name="desde" class="form-control" value="<?= e($fechaDesde) ?>">
                </div>
                <div class="col-md-3">
                    <label for="hasta" class="form-label fw-semibold">Hasta</label>
                    <input type="date" id="hasta" name="hasta" class="form-control" value="<?= e($fechaHasta) ?>">
                </div>
                <div class="col-md-2">
                    <label for="tipo" class="form-label fw-semibold">Tipo</label>
                    <select id="tipo" name="tipo" class="form-select">
                        <option value="">Todos</option>
                        <option value="ENTRADA" <?= $tipoFiltro === 'ENTRADA' ? 'selected' : '' ?>>ENTRADA</option>
                        <option value="SALIDA" <?= $tipoFiltro === 'SALIDA' ? 'selected' : '' ?>>SALIDA</option>
                        <option value="ANULACION" <?= $tipoFiltro === 'ANULACION' ? 'selected' : '' ?>>ANULACIÓN</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="prod_filtro" class="form-label fw-semibold">Producto</label>
                    <select id="prod_filtro" name="prod_filtro" class="form-select">
                        <option value="0">Todos</option>
                        <?php foreach ($listaProductos as $prod): ?>
                            <option value="<?= (int) $prod['id'] ?>" <?= (int) $prod['id'] === $prodFiltro ? 'selected' : '' ?>>
                                <?= e($prod['nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-funnel me-1"></i>Filtrar
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card border-primary shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small text-uppercase fw-semibold">Registros en Período</div>
                    <div class="fs-4 fw-bold text-primary"><?= count($registrosMovimientos) ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-success shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small text-uppercase fw-semibold">Unidades Ingresadas</div>
                    <div class="fs-4 fw-bold text-success">+<?= $totalesMov['entradas'] ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-danger shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small text-uppercase fw-semibold">Unidades Despachadas</div>
                    <div class="fs-4 fw-bold text-danger">-<?= $totalesMov['salidas'] ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-dark shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small text-uppercase fw-semibold">Costo Movilizado</div>
                    <div class="fs-4 fw-bold">L <?= number_format($totalesMov['monto_costo'], 2) ?></div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header bg-white fw-semibold">
            <i class="bi bi-arrow-left-right me-2 text-primary"></i>Bitácora de Movimientos (<?= e($fechaDesde) ?> al <?= e($fechaHasta) ?>)
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>Fecha</th>
                        <th>Producto</th>
                        <th>Tipo</th>
                        <th class="text-center">Cantidad</th>
                        <th class="text-end">Costo Unit.</th>
                        <th class="text-center">Ant. → Nuevo</th>
                        <th>Usuario</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($registrosMovimientos)): ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">
                                No se encontraron movimientos en el rango de fechas seleccionado.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($registrosMovimientos as $m): ?>
                            <?php
                            $badge = $m['tipo'] === 'ENTRADA' ? 'success' : ($m['tipo'] === 'SALIDA' ? 'danger' : 'warning text-dark');
                            ?>
                            <tr>
                                <td><?= (int) $m['id'] ?></td>
                                <td class="text-nowrap"><?= e($m['fecha']) ?></td>
                                <td>
                                    <div class="fw-semibold"><?= e($m['producto_nombre']) ?></div>
                                    <small class="text-muted"><?= e($m['codigo_barras']) ?></small>
                                </td>
                                <td><span class="badge text-bg-<?= e($badge) ?>"><?= e($m['tipo']) ?></span></td>
                                <td class="text-center fw-bold"><?= (int) $m['cantidad'] ?></td>
                                <td class="text-end">L <?= number_format((float) $m['costo_unitario'], 2) ?></td>
                                <td class="text-center"><?= (int) $m['stock_anterior'] ?> &rarr; <strong><?= (int) $m['stock_nuevo'] ?></strong></td>
                                <td><?= e($m['usuario_nombre']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php elseif ($tab === 'valorizacion'): ?>
    <!-- ==================== PESTAÑA 3: VALORIZACIÓN DE INVENTARIO ==================== -->
    <div class="card shadow-sm mb-4 no-imprimir">
        <div class="card-body">
            <form method="GET" action="reportes.php" class="row g-3 align-items-end">
                <input type="hidden" name="tab" value="valorizacion">
                <div class="col-md-5">
                    <label for="categoria_id" class="form-label fw-semibold">Filtrar por Categoría</label>
                    <select id="categoria_id" name="categoria_id" class="form-select">
                        <option value="0">Todas las categorías</option>
                        <?php foreach ($listaCategorias as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>" <?= (int) $cat['id'] === $categoriaFiltro ? 'selected' : '' ?>>
                                <?= e($cat['nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="solo_stock" name="solo_stock" value="1" <?= $soloConStock ? 'checked' : '' ?>>
                        <label class="form-check-label" for="solo_stock">
                            Mostrar únicamente productos con stock &gt; 0
                        </label>
                    </div>
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-calculator me-1"></i>Calcular Valorización
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="card border-secondary shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small text-uppercase fw-semibold">Unidades en Existencia</div>
                    <div class="fs-4 fw-bold"><?= number_format($resumenVal['unidades']) ?> uds.</div>
                    <div class="small text-muted"><?= count($registrosValorizacion) ?> artículos evaluados</div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-primary shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small text-uppercase fw-semibold">Valorización al Costo</div>
                    <div class="fs-4 fw-bold text-primary">L <?= number_format($resumenVal['costo'], 2) ?></div>
                    <div class="small text-muted">Inversión en bodega</div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-success shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small text-uppercase fw-semibold">Valorización a Venta</div>
                    <div class="fs-4 fw-bold text-success">L <?= number_format($resumenVal['venta'], 2) ?></div>
                    <div class="small text-muted">Ingreso potencial bruto</div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-info shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small text-uppercase fw-semibold">Utilidad Proyectada</div>
                    <div class="fs-4 fw-bold text-info">L <?= number_format($resumenVal['utilidad'], 2) ?></div>
                    <div class="small text-muted">Margen estimado sobre stock</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header bg-white fw-semibold">
            <i class="bi bi-cash-stack me-2 text-success"></i>Detalle Contable de Valorización por Producto
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Código</th>
                        <th>Producto</th>
                        <th>Categoría</th>
                        <th class="text-center">Stock</th>
                        <th class="text-end">Costo Unit.</th>
                        <th class="text-end">Precio Venta</th>
                        <th class="text-end">Total Costo</th>
                        <th class="text-end">Total Venta</th>
                        <th class="text-end">Utilidad Est.</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($registrosValorizacion)): ?>
                        <tr>
                            <td colspan="9" class="text-center text-muted py-4">
                                No hay productos activos que coincidan con el filtro seleccionado.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($registrosValorizacion as $v): ?>
                            <tr>
                                <td class="text-muted small"><?= e($v['codigo_barras']) ?></td>
                                <td class="fw-semibold"><?= e($v['nombre']) ?></td>
                                <td><?= e($v['categoria_nombre']) ?></td>
                                <td class="text-center">
                                    <span class="badge <?= (int) $v['stock_actual'] <= (int) $v['stock_minimo'] ? 'text-bg-danger' : 'text-bg-light text-dark border' ?>">
                                        <?= (int) $v['stock_actual'] ?>
                                    </span>
                                </td>
                                <td class="text-end">L <?= number_format((float) $v['precio_compra'], 2) ?></td>
                                <td class="text-end">L <?= number_format((float) $v['precio_venta'], 2) ?></td>
                                <td class="text-end fw-semibold">L <?= number_format((float) $v['total_costo'], 2) ?></td>
                                <td class="text-end text-success fw-semibold">L <?= number_format((float) $v['total_venta'], 2) ?></td>
                                <td class="text-end text-primary fw-bold">L <?= number_format((float) $v['utilidad_proyectada'], 2) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <?php if (!empty($registrosValorizacion)): ?>
                    <tfoot class="table-light fw-bold">
                        <tr>
                            <td colspan="3" class="text-end">TOTALES GENERALES:</td>
                            <td class="text-center"><?= number_format($resumenVal['unidades']) ?></td>
                            <td colspan="2"></td>
                            <td class="text-end">L <?= number_format($resumenVal['costo'], 2) ?></td>
                            <td class="text-end text-success">L <?= number_format($resumenVal['venta'], 2) ?></td>
                            <td class="text-end text-primary">L <?= number_format($resumenVal['utilidad'], 2) ?></td>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php
/* ===== FIN: Módulo de Reportes — Lisy ===== */
require __DIR__ . '/../app/views/layout_fin.php';