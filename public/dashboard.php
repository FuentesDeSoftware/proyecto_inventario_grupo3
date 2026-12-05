<?php

/* ===== INICIO: Código hecho por Lisy ===== */

declare(strict_types=1);

require_once __DIR__ . '/../app/core/Auth.php';

$usuario = requerirSesion();
$pdo = Conexion::conectar();

// 1. INDICADORES PRINCIPALES (KPIs) DESDE TODAS LAS TABLAS
$kpis = $pdo->query(
    "SELECT
        (SELECT COUNT(*) FROM productos WHERE activo = 1) AS total_productos,
        (SELECT COALESCE(SUM(stock_actual), 0) FROM productos WHERE activo = 1) AS unidades_stock,
        (SELECT COALESCE(SUM(stock_actual * precio_venta), 0) FROM productos WHERE activo = 1) AS valor_inventario,
        (SELECT COUNT(*) FROM productos WHERE activo = 1 AND stock_actual <= stock_minimo) AS stock_bajo,
        (SELECT COUNT(*) FROM entradas WHERE estado = 'ACTIVA') AS total_entradas,
        (SELECT COALESCE(SUM(cantidad), 0) FROM salidas) AS total_salidas,
        (SELECT COALESCE(SUM(total), 0) FROM ventas WHERE DATE(creado_en) = CURDATE()) AS ventas_hoy,
        (SELECT COALESCE(SUM(total), 0) FROM ventas) AS ventas_totales"
)->fetch();

// 2. DATOS PARA GRÁFICA 1: PRODUCTOS POR CATEGORÍA (STOCK TOTAL)
$stmtCategorias = $pdo->query(
    "SELECT c.nombre AS categoria, COALESCE(SUM(p.stock_actual), 0) AS stock
     FROM categorias c
     LEFT JOIN productos p ON p.categoria_id = c.id AND p.activo = 1
     WHERE c.activo = 1
     GROUP BY c.id, c.nombre
     ORDER BY stock DESC
     LIMIT 6"
);
$labelsCategorias = [];
$datosCategorias = [];
foreach ($stmtCategorias->fetchAll() as $fila) {
    $labelsCategorias[] = $fila['categoria'];
    $datosCategorias[] = (int) $fila['stock'];
}

// 3. DATOS PARA GRÁFICA 2: VENTAS POR MÉTODO DE PAGO (EFECTIVO VS TARJETA)
$stmtPagos = $pdo->query(
    "SELECT metodo_pago, COALESCE(SUM(total), 0) AS monto
     FROM ventas
     GROUP BY metodo_pago"
);
$labelsPagos = [];
$datosPagos = [];
foreach ($stmtPagos->fetchAll() as $fila) {
    $labelsPagos[] = ucfirst($fila['metodo_pago']);
    $datosPagos[] = (float) $fila['monto'];
}

// 4. TABLA DE ALERTAS DE STOCK BAJO (CRÍTICOS)
$productosCriticos = $pdo->query(
    "SELECT p.codigo_barras, p.nombre, p.stock_actual, p.stock_minimo, c.nombre AS categoria
     FROM productos p
     INNER JOIN categorias c ON p.categoria_id = c.id
     WHERE p.activo = 1 AND p.stock_actual <= p.stock_minimo
     ORDER BY p.stock_actual ASC
     LIMIT 6"
)->fetchAll();

// 5. TABLA DE ÚLTIMAS VENTAS Y SALIDAS RECIENTES
$ultimasVentas = $pdo->query(
    "SELECT v.id, v.cliente, v.total, v.metodo_pago, v.creado_en, u.nombre AS vendedor
     FROM ventas v
     INNER JOIN usuarios u ON v.usuario_id = u.id
     ORDER BY v.creado_en DESC
     LIMIT 5"
)->fetchAll();

$ultimasSalidas = $pdo->query(
    "SELECT s.id, p.nombre AS producto, s.tipo, s.cantidad, s.creado_en
     FROM salidas s
     INNER JOIN productos p ON s.producto_id = p.id
     ORDER BY s.creado_en DESC
     LIMIT 5"
)->fetchAll();

$tituloPagina = 'Dashboard Gerencial';
$paginaActiva = 'dashboard';
require __DIR__ . '/../app/views/layout_inicio.php';
?>

<p class="text-secondary mb-3">
    Panel general de monitoreo en tiempo real — Bienvenido(a), <strong><?= e($usuario['nombre']) ?></strong>.
</p>

<!-- ===== INICIO: Conexión directa desde Dashboard hacia el Módulo de Reportes (reportes.php) — Lisy ===== -->
<div class="d-flex flex-wrap gap-2 mb-4">
    <a href="reportes.php?tab=kardex" class="btn btn-outline-primary btn-sm">
        <i class="bi bi-journal-text me-1"></i>Ver Kardex por Producto
    </a>
    <a href="reportes.php?tab=movimientos" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left-right me-1"></i>Reporte de Movimientos
    </a>
    <a href="reportes.php?tab=valorizacion" class="btn btn-outline-success btn-sm">
        <i class="bi bi-cash-coin me-1"></i>Valorización de Inventario
    </a>
</div>
<!-- ===== FIN: Conexión directa desde Dashboard hacia el Módulo de Reportes ===== -->

<!-- FILA 1: TARJETAS DE KPIs FINANCIEROS Y OPERATIVOS -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card tarjeta-dato shadow-sm border-start border-primary border-4 h-100">
            <div class="card-body d-flex align-items-center justify-content-between">
                <div>
                    <div class="text-secondary small text-uppercase fw-semibold">Valor del Inventario</div>
                    <div class="fs-4 fw-bold text-primary">L <?= number_format((float) $kpis['valor_inventario'], 2) ?></div>
                    <div class="small text-muted"><?= (int) $kpis['unidades_stock'] ?> unidades en stock</div>
                </div>
                <i class="bi bi-cash-coin fs-1 text-primary opacity-50"></i>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="card tarjeta-dato shadow-sm border-start border-success border-4 h-100">
            <div class="card-body d-flex align-items-center justify-content-between">
                <div>
                    <div class="text-secondary small text-uppercase fw-semibold">Ventas Acumuladas</div>
                    <div class="fs-4 fw-bold text-success">L <?= number_format((float) $kpis['ventas_totales'], 2) ?></div>
                    <div class="small text-muted">Hoy: L <?= number_format((float) $kpis['ventas_hoy'], 2) ?></div>
                </div>
                <i class="bi bi-graph-up-arrow fs-1 text-success opacity-50"></i>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="card tarjeta-dato shadow-sm border-start border-info border-4 h-100">
            <div class="card-body d-flex align-items-center justify-content-between">
                <div>
                    <div class="text-secondary small text-uppercase fw-semibold">Movimientos</div>
                    <div class="fs-4 fw-bold text-info"><?= (int) $kpis['total_entradas'] ?> Entradas</div>
                    <div class="small text-muted"><?= (int) $kpis['total_salidas'] ?> unidades en salidas</div>
                </div>
                <i class="bi bi-arrow-left-right fs-1 text-info opacity-50"></i>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <a href="productos.php?estado=stock_bajo" class="card tarjeta-dato shadow-sm border-start border-danger border-4 text-decoration-none h-100 <?= $kpis['stock_bajo'] > 0 ? 'bg-danger-subtle' : '' ?>">
            <div class="card-body d-flex align-items-center justify-content-between">
                <div>
                    <div class="text-secondary small text-uppercase fw-semibold">Alertas Stock Bajo</div>
                    <div class="fs-4 fw-bold text-danger"><?= (int) $kpis['stock_bajo'] ?> Productos</div>
                    <div class="small text-muted">Por debajo del mínimo</div>
                </div>
                <i class="bi bi-exclamation-octagon fs-1 text-danger opacity-75"></i>
            </div>
        </a>
    </div>
</div>

<!-- FILA 2: GRÁFICAS ESTADÍSTICAS -->
<div class="row g-3 mb-4">
    <div class="col-lg-8">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">
                <i class="bi bi-bar-chart-fill text-primary me-2"></i>Existencias por Categoría
            </div>
            <div class="card-body">
                <canvas id="graficaCategorias" height="110"></canvas>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">
                <i class="bi bi-pie-chart-fill text-success me-2"></i>Ingresos por Método de Pago
            </div>
            <div class="card-body d-flex align-items-center justify-content-center">
                <?php if (empty($datosPagos)): ?>
                    <p class="text-muted text-center my-4">Aún no hay ventas registradas para graficar.</p>
                <?php else: ?>
                    <canvas id="graficaPagos" height="200"></canvas>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- FILA 3: TABLAS DE ALERTA Y ACTIVIDAD RECIENTE -->
<div class="row g-3">
    <!-- Tabla de productos críticos -->
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-semibold text-danger">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i>Productos Críticos (Reabastecer)
                </span>
                <a href="entradas.php" class="btn btn-sm btn-outline-primary">Registrar entrada</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Producto</th>
                            <th>Categoría</th>
                            <th class="text-center">Actual / Mín</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($productosCriticos)): ?>
                            <tr>
                                <td colspan="3" class="text-center text-muted py-3">Todo el inventario tiene stock saludable.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($productosCriticos as $prod): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?= e($prod['nombre']) ?></div>
                                        <small class="text-muted"><?= e($prod['codigo_barras']) ?></small>
                                    </td>
                                    <td><?= e($prod['categoria']) ?></td>
                                    <td class="text-center">
                                        <span class="badge text-bg-danger"><?= (int) $prod['stock_actual'] ?></span>
                                        <span class="text-muted small">/ <?= (int) $prod['stock_minimo'] ?></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Tabla de últimas ventas y salidas -->
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-semibold">
                    <i class="bi bi-clock-history text-primary me-2"></i>Últimas Ventas Registradas
                </span>
                <a href="ventas.php" class="btn btn-sm btn-outline-secondary">Ver todas</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Cliente</th>
                            <th>Método</th>
                            <th class="text-end">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($ultimasVentas)): ?>
                            <tr>
                                <td colspan="3" class="text-center text-muted py-3">Sin ventas registradas todavía.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($ultimasVentas as $venta): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?= e($venta['cliente']) ?></div>
                                        <small class="text-muted"><?= e($venta['creado_en']) ?></small>
                                    </td>
                                    <td><span class="badge text-bg-light border text-dark"><?= e(ucfirst($venta['metodo_pago'])) ?></span></td>
                                    <td class="text-end fw-semibold text-success">L <?= number_format((float) $venta['total'], 2) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- LIBRERÍA CHART.JS Y CONVERSIÓN DE ARREGLOS PHP A JAVASCRIPT -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const ctxCat = document.getElementById('graficaCategorias');
    if (ctxCat) {
        new Chart(ctxCat, {
            type: 'bar',
            data: {
                labels: <?= json_encode($labelsCategorias, JSON_UNESCAPED_UNICODE) ?>,
                datasets: [{
                    label: 'Unidades en Stock',
                    data: <?= json_encode($datosCategorias) ?>,
                    backgroundColor: 'rgba(13, 110, 253, 0.75)',
                    borderColor: 'rgb(13, 110, 253)',
                    borderWidth: 1,
                    borderRadius: 6
                }]
            },
            options: {
                responsive: true,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true } }
            }
        });
    }

    const ctxPagos = document.getElementById('graficaPagos');
    if (ctxPagos) {
        new Chart(ctxPagos, {
            type: 'doughnut',
            data: {
                labels: <?= json_encode($labelsPagos, JSON_UNESCAPED_UNICODE) ?>,
                datasets: [{
                    data: <?= json_encode($datosPagos) ?>,
                    backgroundColor: ['#198754', '#0dcaf0', '#ffc107']
                }]
            },
            options: {
                responsive: true,
                plugins: { legend: { position: 'bottom' } }
            }
        });
    }
});
</script>

<?php
require __DIR__ . '/../app/views/layout_fin.php';
/* ===== FIN: Código hecho por Lisy ===== */