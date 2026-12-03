<?php

/* ===== INICIO: Código hecho por Jenisse ===== */

declare(strict_types=1);

require_once __DIR__ . '/../app/core/Auth.php';
require_once __DIR__ . '/../app/core/Inventario.php';

requerirSesion();
$pdo = Conexion::conectar();

$resumen = $pdo->query(
    'SELECT
        COUNT(*) AS productos,
        COALESCE(SUM(stock_actual), 0) AS unidades,
        COALESCE(SUM(stock_actual = 0), 0) AS agotados,
        COALESCE(SUM(stock_actual > 0 AND stock_actual < stock_minimo), 0) AS bajo,
        COALESCE(SUM(stock_actual > 0 AND stock_actual = stock_minimo), 0) AS en_minimo,
        COALESCE(SUM(stock_actual * precio_compra), 0) AS valor
     FROM productos WHERE activo = 1'
)->fetch();

// Filtros
$filtrosEstado = [
    'todos'   => ['Todos', null],
    'alerta'  => ['En mínimo o por debajo', 'p.stock_actual <= p.stock_minimo'],
    'agotado' => ['Agotados', 'p.stock_actual = 0'],
    'bajo'    => ['Bajo mínimo', 'p.stock_actual > 0 AND p.stock_actual < p.stock_minimo'],
    'minimo'  => ['En mínimo', 'p.stock_actual > 0 AND p.stock_actual = p.stock_minimo'],
    'normal'  => ['Normal', 'p.stock_actual > p.stock_minimo AND (p.stock_maximo = 0 OR p.stock_actual <= p.stock_maximo)'],
    'exceso'  => ['Sobre máximo', 'p.stock_maximo > 0 AND p.stock_actual > p.stock_maximo'],
];
$filtro = array_key_exists($_GET['estado'] ?? '', $filtrosEstado) ? $_GET['estado'] : 'todos';
$busqueda = trim($_GET['q'] ?? '');

$condiciones = ['p.activo = 1'];
$parametros = [];
if ($filtrosEstado[$filtro][1] !== null) {
    $condiciones[] = $filtrosEstado[$filtro][1];
}
if ($busqueda !== '') {
    $condiciones[] = '(p.codigo_barras LIKE :q1 OR p.nombre LIKE :q2)';
    $parametros['q1'] = '%' . $busqueda . '%';
    $parametros['q2'] = '%' . $busqueda . '%';
}

$stmt = $pdo->prepare(
    'SELECT p.id, p.codigo_barras, p.nombre, p.stock_actual, p.stock_minimo, p.stock_maximo,
            p.precio_compra, c.nombre AS categoria
     FROM productos p
     INNER JOIN categorias c ON c.id = p.categoria_id
     WHERE ' . implode(' AND ', $condiciones) . '
     ORDER BY (p.stock_actual <= p.stock_minimo) DESC, CAST(p.stock_actual AS SIGNED) - CAST(p.stock_minimo AS SIGNED), p.nombre'
);
$stmt->execute($parametros);
$productos = $stmt->fetchAll();

$tituloPagina = 'Existencias';
$paginaActiva = 'existencias';
require __DIR__ . '/../app/views/layout_inicio.php';
?>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <a href="existencias.php" class="card tarjeta-dato shadow-sm text-decoration-none h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <i class="bi bi-box-seam fs-2 text-primary"></i>
                <div>
                    <div class="fs-2 fw-bold text-body"><?= (int) $resumen['productos'] ?></div>
                    <div class="text-secondary">Productos activos (<?= (int) $resumen['unidades'] ?> unidades)</div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-sm-6 col-xl-3">
        <a href="existencias.php?estado=agotado" class="card tarjeta-dato shadow-sm text-decoration-none h-100 <?= $resumen['agotados'] > 0 ? 'border-danger bg-danger-subtle' : '' ?>">
            <div class="card-body d-flex align-items-center gap-3">
                <i class="bi bi-x-octagon fs-2 text-danger"></i>
                <div>
                    <div class="fs-2 fw-bold text-body"><?= (int) $resumen['agotados'] ?></div>
                    <div class="text-secondary">Agotados</div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-sm-6 col-xl-3">
        <a href="existencias.php?estado=alerta" class="card tarjeta-dato shadow-sm text-decoration-none h-100 <?= ($resumen['bajo'] + $resumen['en_minimo']) > 0 ? 'border-warning bg-warning-subtle' : '' ?>">
            <div class="card-body d-flex align-items-center gap-3">
                <i class="bi bi-exclamation-triangle fs-2 text-warning"></i>
                <div>
                    <div class="fs-2 fw-bold text-body"><?= (int) $resumen['bajo'] + (int) $resumen['en_minimo'] ?></div>
                    <div class="text-secondary">Bajo mínimo (<?= (int) $resumen['bajo'] ?>) / en mínimo (<?= (int) $resumen['en_minimo'] ?>)</div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card tarjeta-dato shadow-sm h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <i class="bi bi-cash-stack fs-2 text-success"></i>
                <div>
                    <div class="fs-2 fw-bold text-body"><?= number_format((float) $resumen['valor'], 2) ?></div>
                    <div class="text-secondary">Valor del inventario (costo)</div>
                </div>
            </div>
        </div>
    </div>
</div>


<div class="card shadow-sm">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end mb-3">
            <div class="col-auto">
                <label for="q" class="form-label small text-secondary mb-1">Buscar</label>
                <input type="search" id="q" name="q" class="form-control form-control-sm" placeholder="Código de barras o nombre" value="<?= e($busqueda) ?>">
            </div>
            <div class="col-auto">
                <label for="estado" class="form-label small text-secondary mb-1">Estado del stock</label>
                <select id="estado" name="estado" class="form-select form-select-sm" onchange="this.form.submit()">
                    <?php foreach ($filtrosEstado as $clave => [$texto]): ?>
                        <option value="<?= e($clave) ?>" <?= $clave === $filtro ? 'selected' : '' ?>><?= e($texto) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-search"></i> Filtrar</button>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-hover align-middle tabla-catalogo mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Código de barras</th>
                        <th>Producto</th>
                        <th>Categoría</th>
                        <th class="text-end">Stock actual</th>
                        <th class="text-end">Mín.</th>
                        <th class="text-end">Máx.</th>
                        <th>Estado</th>
                        <?php if (puedeRegistrarSalidas()): ?><th class="text-end">Acciones</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($productos as $p): ?>
                    <?php
                    [$claveEstado, $textoEstado, $claseEstado] = estadoStock((int) $p['stock_actual'], (int) $p['stock_minimo'], (int) $p['stock_maximo']);
                    $claseFila = match ($claveEstado) {
                        'agotado', 'bajo' => 'table-danger',
                        'minimo'          => 'table-warning',
                        default           => '',
                    };
                    ?>
                    <tr class="<?= $claseFila ?>">
                        <td class="codigo-barras"><?= e($p['codigo_barras']) ?></td>
                        <td><?= e($p['nombre']) ?></td>
                        <td><?= e($p['categoria']) ?></td>
                        <td class="text-end fw-bold"><?= (int) $p['stock_actual'] ?></td>
                        <td class="text-end"><?= (int) $p['stock_minimo'] ?></td>
                        <td class="text-end"><?= (int) $p['stock_maximo'] ?></td>
                        <td><span class="badge <?= e($claseEstado) ?>"><?= e($textoEstado) ?></span></td>
                        <?php if (puedeRegistrarSalidas()): ?>
                            <td class="text-end">
                                <?php if ((int) $p['stock_actual'] > 0): ?>
                                    <a href="salidas.php?producto_id=<?= (int) $p['id'] ?>" class="btn btn-sm btn-outline-danger">
                                        <i class="bi bi-box-arrow-up"></i> Retiro
                                    </a>
                                <?php else: ?>
                                    <span class="text-secondary small">Sin existencias</span>
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$productos): ?>
                    <tr><td colspan="8" class="text-center text-secondary py-4">No hay productos para este filtro.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php
require __DIR__ . '/../app/views/layout_fin.php';
/* ===== FIN: Código hecho por Jenisse ===== */
