<?php

/* ===== INICIO: Código hecho por Jenisse ===== */

declare(strict_types=1);

require_once __DIR__ . '/../app/core/Auth.php';
require_once __DIR__ . '/../app/core/Inventario.php';
require_once __DIR__ . '/../app/core/Bitacora.php';

$usuario = requerirSesion();
$pdo = Conexion::conectar();

// ---- Acciones (Administrador y Despacho) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCsrf();
    requerirPermisoSalidas();

    if (($_POST['accion'] ?? '') === 'registrar') {
        $productoId = (int) ($_POST['producto_id'] ?? 0);
        $tipo = (string) ($_POST['tipo'] ?? '');
        // Solo enteros: "2.5", "abc" o "-1" se convierten en 0 y se rechazan.
        $cantidad = filter_var($_POST['cantidad'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
        $observacion = mb_substr(trim((string) ($_POST['observacion'] ?? '')), 0, 255);

        $_SESSION['salida_form'] = [
            'producto_id' => $productoId,
            'tipo'        => $tipo,
            'cantidad'    => $_POST['cantidad'] ?? '',
            'observacion' => $observacion,
        ];

        try {
            $resultado = registrarSalida($pdo, $productoId, $tipo, $cantidad, $observacion, (int) $usuario['id']);
        } catch (InvalidArgumentException $ex) {
            guardarFlash('error', $ex->getMessage());
            redirigir('salidas.php');
        } catch (PDOException $ex) {
            // Error de base de datos (incluida la bitácora): la transacción ya se revirtió.
            error_log('Error al registrar el retiro: ' . $ex->getMessage());
            guardarFlash('error', 'No se pudo registrar el retiro por un error del sistema. No se guardó nada ni cambió el stock; intenta de nuevo.');
            redirigir('salidas.php');
        }

        unset($_SESSION['salida_form']);
        guardarFlash('exito', "Retiro registrado: {$cantidad} unidad(es) de «{$resultado['producto']}». Stock actual: {$resultado['stock_resultante']}.");
        $alerta = mensajeAlertaStock($resultado['producto'], $resultado['stock_resultante'], $resultado['stock_minimo']);
        if ($alerta !== null) {
            $_SESSION['alerta_stock'] = $alerta;
        }
    }
    redirigir('salidas.php');
}

// ---- Vista ----
$alertaStock = $_SESSION['alerta_stock'] ?? null;
unset($_SESSION['alerta_stock']);

$formulario = ['producto_id' => (int) ($_GET['producto_id'] ?? 0), 'tipo' => 'danado', 'cantidad' => '', 'observacion' => ''];
if (isset($_SESSION['salida_form'])) {
    $formulario = array_merge($formulario, $_SESSION['salida_form']);
}
unset($_SESSION['salida_form']);

// Solo productos activos con existencias pueden tener salida.
$productosDisponibles = $pdo->query(
    'SELECT id, codigo_barras, nombre, stock_actual, stock_minimo
     FROM productos WHERE activo = 1 AND stock_actual > 0 ORDER BY nombre'
)->fetchAll();

// Historial con filtros
$filtroTipo = $_GET['tipo'] ?? '';
$desde = $_GET['desde'] ?? '';
$hasta = $_GET['hasta'] ?? '';
$busqueda = trim($_GET['q'] ?? '');

// Pestaña Bitácora (solo Administrador y Supervisor)
$vistaBitacora = ($_GET['vista'] ?? '') === 'bitacora' && puedeVerBitacora();
if ($vistaBitacora) {
    $paginaBitacora = 'salidas.php';
    $filtroBitacora = [
        'usuario_id' => (int) ($_GET['b_usuario'] ?? 0),
        'desde'      => is_string($_GET['b_desde'] ?? null) ? $_GET['b_desde'] : '',
        'hasta'      => is_string($_GET['b_hasta'] ?? null) ? $_GET['b_hasta'] : '',
    ];
    $registrosBitacora = consultarBitacora($pdo, 'salidas', $filtroBitacora);
    $usuariosBitacora = usuariosEnBitacora($pdo, 'salidas');
}
$condiciones = [];
$parametros = [];
if (array_key_exists($filtroTipo, TIPOS_SALIDA)) {
    $condiciones[] = 's.tipo = :tipo';
    $parametros['tipo'] = $filtroTipo;
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) {
    $condiciones[] = 's.creado_en >= :desde';
    $parametros['desde'] = $desde . ' 00:00:00';
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) {
    $condiciones[] = 's.creado_en <= :hasta';
    $parametros['hasta'] = $hasta . ' 23:59:59';
}
if ($busqueda !== '') {
    $condiciones[] = '(p.codigo_barras LIKE :q1 OR p.nombre LIKE :q2)';
    $parametros['q1'] = '%' . $busqueda . '%';
    $parametros['q2'] = '%' . $busqueda . '%';
}
$where = $condiciones ? 'WHERE ' . implode(' AND ', $condiciones) : '';

$stmt = $pdo->prepare(
    "SELECT s.*, p.codigo_barras, p.nombre AS producto, u.nombre AS usuario
     FROM salidas s
     INNER JOIN productos p ON p.id = s.producto_id
     INNER JOIN usuarios u ON u.id = s.usuario_id
     {$where}
     ORDER BY s.creado_en DESC, s.id DESC
     LIMIT 200"
);
$stmt->execute($parametros);
$historial = $stmt->fetchAll();

$tituloPagina = 'Retiros de producto (dañado / devuelto)';
$paginaActiva = 'salidas';
require __DIR__ . '/../app/views/layout_inicio.php';
?>

<?php if ($alertaStock !== null): ?>
    <div class="alert alert-warning d-flex align-items-center gap-2" role="alert">
        <i class="bi bi-exclamation-triangle-fill fs-4"></i>
        <div><strong>Alerta de stock:</strong> <?= e($alertaStock) ?> <a href="existencias.php?estado=alerta" class="alert-link">Ver existencias</a></div>
    </div>
<?php endif; ?>

<?php if (puedeRegistrarSalidas()): ?>
    <div class="card shadow-sm mb-4">
        <div class="card-header fw-semibold"><i class="bi bi-box-arrow-up me-1"></i>Registrar retiro</div>
        <div class="card-body">
            <?php if (!$productosDisponibles): ?>
                <p class="text-secondary mb-0">No hay productos activos con existencias.</p>
            <?php else: ?>
            <form method="POST" id="form-salida" class="row g-3" novalidate>
                <input type="hidden" name="csrf_token" value="<?= e(tokenCsrf()) ?>">
                <input type="hidden" name="accion" value="registrar">

                <div class="col-md-6">
                    <label for="producto_id" class="form-label">Producto *</label>
                    <select id="producto_id" name="producto_id" class="form-select" required>
                        <option value="">Selecciona…</option>
                        <?php foreach ($productosDisponibles as $p): ?>
                            <option value="<?= (int) $p['id'] ?>"
                                    data-nombre="<?= e($p['nombre']) ?>"
                                    data-stock="<?= (int) $p['stock_actual'] ?>"
                                    data-minimo="<?= (int) $p['stock_minimo'] ?>"
                                    <?= (int) $p['id'] === (int) $formulario['producto_id'] ? 'selected' : '' ?>>
                                <?= e($p['codigo_barras']) ?> — <?= e($p['nombre']) ?> (disp. <?= (int) $p['stock_actual'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text" id="info-stock">Selecciona un producto para ver su stock.</div>
                </div>
                <div class="col-md-3">
                    <label for="tipo" class="form-label">Tipo de salida *</label>
                    <select id="tipo" name="tipo" class="form-select" required>
                        <?php foreach (TIPOS_SALIDA as $clave => $texto): ?>
                            <option value="<?= e($clave) ?>" <?= $clave === $formulario['tipo'] ? 'selected' : '' ?>><?= e($texto) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="cantidad" class="form-label">Cantidad *</label>
                    <input type="number" id="cantidad" name="cantidad" class="form-control" min="1" step="1" required
                           value="<?= e($formulario['cantidad']) ?>">
                    <div class="invalid-feedback" id="error-cantidad"></div>
                </div>
                <div class="col-12">
                    <label for="observacion" class="form-label">Motivo / observación <span class="text-danger">*</span></label>
                    <input type="text" id="observacion" name="observacion" class="form-control" maxlength="255" required
                           placeholder="Ej.: pantalla quebrada, devolución al proveedor por garantía…" value="<?= e($formulario['observacion']) ?>">
                    <div class="invalid-feedback">Indica el motivo del retiro.</div>
                </div>
                <div class="col-12">
                    <div id="aviso-stock" class="alert alert-warning py-2 d-none mb-0" role="status"></div>
                </div>
                <div class="col-12">
                    <button type="submit" id="btn-registrar" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Registrar retiro</button>
                </div>
            </form>

            <!-- Ventana de confirmación del retiro (reemplaza el confirm() del navegador) -->
            <div class="modal fade" id="modal-retiro" tabindex="-1" aria-labelledby="modal-retiro-titulo" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header bg-danger text-white">
                            <h2 class="modal-title fs-5" id="modal-retiro-titulo"><i class="bi bi-box-arrow-up me-2"></i>Confirmar retiro</h2>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <div class="modal-body">
                            <dl class="row mb-0">
                                <dt class="col-sm-4">Producto</dt><dd class="col-sm-8" id="retiro-producto"></dd>
                                <dt class="col-sm-4">Tipo</dt><dd class="col-sm-8" id="retiro-tipo"></dd>
                                <dt class="col-sm-4">Cantidad</dt><dd class="col-sm-8 fw-bold" id="retiro-cantidad"></dd>
                                <dt class="col-sm-4">Stock</dt><dd class="col-sm-8" id="retiro-stock"></dd>
                                <dt class="col-sm-4">Motivo</dt><dd class="col-sm-8" id="retiro-motivo"></dd>
                            </dl>
                            <div id="retiro-aviso" class="alert alert-warning py-2 mt-3 mb-0 small d-none"></div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                            <button type="button" class="btn btn-danger" id="btn-confirmar-retiro"><i class="bi bi-check-lg me-1"></i>Confirmar retiro</button>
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
                    <a class="nav-link <?= $vistaBitacora ? '' : 'active fw-semibold' ?>" href="salidas.php?vista=historial#historial"><i class="bi bi-clock-history me-1"></i>Historial de retiros</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $vistaBitacora ? 'active fw-semibold' : '' ?>" href="salidas.php?vista=bitacora#historial"><i class="bi bi-journal-text me-1"></i>Bitácora</a>
                </li>
            </ul>
        </div>
    <?php else: ?>
        <div class="card-header fw-semibold"><i class="bi bi-clock-history me-1"></i>Historial de retiros</div>
    <?php endif; ?>
    <div class="card-body">
    <?php if ($vistaBitacora): ?>
        <?php require __DIR__ . '/../app/views/bitacora_tabla.php'; ?>
    <?php else: ?>
        <form method="GET" action="salidas.php#historial" class="row g-2 align-items-end mb-3">
            <div class="col-auto">
                <label for="q" class="form-label small text-secondary mb-1">Buscar</label>
                <input type="search" id="q" name="q" class="form-control form-control-sm" placeholder="Código o nombre" value="<?= e($busqueda) ?>">
            </div>
            <div class="col-auto">
                <label for="filtro-tipo" class="form-label small text-secondary mb-1">Tipo</label>
                <select id="filtro-tipo" name="tipo" class="form-select form-select-sm">
                    <option value="">Todos</option>
                    <?php foreach (TIPOS_SALIDA as $clave => $texto): ?>
                        <option value="<?= e($clave) ?>" <?= $clave === $filtroTipo ? 'selected' : '' ?>><?= e($texto) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-auto">
                <label for="desde" class="form-label small text-secondary mb-1">Desde</label>
                <input type="date" id="desde" name="desde" class="form-control form-control-sm" value="<?= e($desde) ?>">
            </div>
            <div class="col-auto">
                <label for="hasta" class="form-label small text-secondary mb-1">Hasta</label>
                <input type="date" id="hasta" name="hasta" class="form-control form-control-sm" value="<?= e($hasta) ?>">
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-search"></i> Filtrar</button>
                <a href="salidas.php?vista=historial#historial" class="btn btn-sm btn-link">Limpiar</a>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-hover align-middle tabla-catalogo mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Fecha</th>
                        <th>Producto</th>
                        <th>Tipo</th>
                        <th class="text-end">Cantidad</th>
                        <th class="text-end">Stock antes → después</th>
                        <th>Usuario</th>
                        <th>Observación</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($historial as $s): ?>
                    <tr>
                        <td class="text-nowrap"><?= e(date('d/m/Y H:i', strtotime($s['creado_en']))) ?></td>
                        <td><span class="codigo-barras small text-secondary"><?= e($s['codigo_barras']) ?></span><br><?= e($s['producto']) ?></td>
                        <td><span class="badge <?= e(COLORES_TIPO_SALIDA[$s['tipo']] ?? 'text-bg-light') ?>"><?= e(TIPOS_SALIDA[$s['tipo']] ?? $s['tipo']) ?></span></td>
                        <td class="text-end fw-semibold"><?= (int) $s['cantidad'] ?></td>
                        <td class="text-end text-nowrap"><?= (int) $s['stock_anterior'] ?> → <?= (int) $s['stock_resultante'] ?></td>
                        <td><?= e($s['usuario']) ?></td>
                        <td><?= e($s['observacion'] ?? '') ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$historial): ?>
                    <tr><td colspan="7" class="text-center text-secondary py-4">No hay retiros registrados.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    </div>
</div>

<script src="assets/js/salidas.js"></script>
<script src="assets/js/bitacora.js"></script>
<?php
require __DIR__ . '/../app/views/layout_fin.php';
/* ===== FIN: Código hecho por Jenisse ===== */
