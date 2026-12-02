<?php

/* ===== INICIO: Código hecho por Julio ===== */

declare(strict_types=1);

require_once __DIR__ . '/../app/core/Auth.php';

requerirSesion();
$pdo = Conexion::conectar();

// ---- Acciones (solo Administrador) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCsrf();
    requerirAdmin();

    $accion = $_POST['accion'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    if ($accion === 'guardar') {
        $datos = [
            'codigo_barras' => trim($_POST['codigo_barras'] ?? ''),
            'nombre'        => trim($_POST['nombre'] ?? ''),
            'descripcion'   => trim($_POST['descripcion'] ?? '') ?: null,
            'categoria_id'  => (int) ($_POST['categoria_id'] ?? 0),
            'proveedor_id'  => (int) ($_POST['proveedor_id'] ?? 0),
            'precio_compra' => (float) ($_POST['precio_compra'] ?? 0),
            'precio_venta'  => (float) ($_POST['precio_venta'] ?? 0),
            'stock_actual'  => (int) ($_POST['stock_actual'] ?? 0),
            'stock_minimo'  => (int) ($_POST['stock_minimo'] ?? 0),
            'stock_maximo'  => (int) ($_POST['stock_maximo'] ?? 0),
        ];

        // Se guarda lo escrito para no perderlo si hay error.
        $_SESSION['producto_form'] = $datos + ['id' => $id];
        $volverFormulario = 'productos.php?accion=' . ($id > 0 ? 'editar&id=' . $id : 'nuevo');

        $error = match (true) {
            $datos['codigo_barras'] === '' || $datos['nombre'] === ''
                => 'El código de barras y el nombre son obligatorios.',
            !preg_match('/^[0-9A-Za-z\-]{4,50}$/', $datos['codigo_barras'])
                => 'El código de barras solo admite letras, números y guiones (4 a 50 caracteres).',
            $datos['categoria_id'] <= 0 || $datos['proveedor_id'] <= 0
                => 'Selecciona una categoría y un proveedor.',
            $datos['precio_compra'] < 0 || $datos['precio_venta'] < 0
                => 'Los precios no pueden ser negativos.',
            $datos['stock_actual'] < 0 || $datos['stock_minimo'] < 0 || $datos['stock_maximo'] < 0
                => 'Los valores de stock no pueden ser negativos.',
            $datos['stock_minimo'] > $datos['stock_maximo']
                => 'El stock mínimo no puede ser mayor que el stock máximo.',
            default => null,
        };
        if ($error !== null) {
            guardarFlash('error', $error);
            redirigir($volverFormulario);
        }

        try {
            if ($id > 0) {
                $stmt = $pdo->prepare(
                    'UPDATE productos SET codigo_barras = :codigo_barras, nombre = :nombre, descripcion = :descripcion,
                            categoria_id = :categoria_id, proveedor_id = :proveedor_id,
                            precio_compra = :precio_compra, precio_venta = :precio_venta,
                            stock_actual = :stock_actual, stock_minimo = :stock_minimo, stock_maximo = :stock_maximo
                     WHERE id = :id'
                );
                $stmt->execute($datos + ['id' => $id]);
                guardarFlash('exito', 'Producto actualizado.');
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO productos (codigo_barras, nombre, descripcion, categoria_id, proveedor_id,
                                           precio_compra, precio_venta, stock_actual, stock_minimo, stock_maximo)
                     VALUES (:codigo_barras, :nombre, :descripcion, :categoria_id, :proveedor_id,
                             :precio_compra, :precio_venta, :stock_actual, :stock_minimo, :stock_maximo)'
                );
                $stmt->execute($datos);
                guardarFlash('exito', 'Producto creado.');
            }
        } catch (PDOException $ex) {
            if ($ex->getCode() !== '23000') {
                throw $ex;
            }
            guardarFlash('error', 'Ya existe un producto con ese código de barras.');
            redirigir($volverFormulario);
        }
        unset($_SESSION['producto_form']);
        redirigir('productos.php');
    }

    if ($accion === 'desactivar' || $accion === 'activar') {
        $stmt = $pdo->prepare('UPDATE productos SET activo = :activo WHERE id = :id');
        $stmt->execute(['activo' => $accion === 'activar' ? 1 : 0, 'id' => $id]);
        guardarFlash('exito', $accion === 'activar' ? 'Producto activado.' : 'Producto desactivado.');
        redirigir('productos.php');
    }

    redirigir('productos.php');
}

// ---- Vista ----
$accionVista = $_GET['accion'] ?? 'listar';
$registro = [
    'id' => 0, 'codigo_barras' => '', 'nombre' => '', 'descripcion' => '',
    'categoria_id' => 0, 'proveedor_id' => 0, 'precio_compra' => '0.00', 'precio_venta' => '0.00',
    'stock_actual' => 0, 'stock_minimo' => 0, 'stock_maximo' => 0,
];

if ($accionVista === 'editar') {
    $stmt = $pdo->prepare('SELECT * FROM productos WHERE id = :id');
    $stmt->execute(['id' => (int) ($_GET['id'] ?? 0)]);
    $registro = $stmt->fetch() ?: redirigir('productos.php');
}
if (in_array($accionVista, ['nuevo', 'editar'], true) && isset($_SESSION['producto_form'])) {
    $registro = array_merge($registro, $_SESSION['producto_form']);
}
unset($_SESSION['producto_form']);

// En el formulario solo se ofrecen categorías/proveedores activos (más el ya asignado, por si fue desactivado).
$stmt = $pdo->prepare('SELECT id, nombre, activo FROM categorias WHERE activo = 1 OR id = :id ORDER BY nombre');
$stmt->execute(['id' => (int) $registro['categoria_id']]);
$listaCategorias = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT id, nombre, activo FROM proveedores WHERE activo = 1 OR id = :id ORDER BY nombre');
$stmt->execute(['id' => (int) $registro['proveedor_id']]);
$listaProveedores = $stmt->fetchAll();

// Listado con filtros
$filtro = $_GET['estado'] ?? 'todos';
$busqueda = trim($_GET['q'] ?? '');
$condiciones = [];
$parametros = [];
if ($filtro === 'activos') {
    $condiciones[] = 'p.activo = 1';
} elseif ($filtro === 'inactivos') {
    $condiciones[] = 'p.activo = 0';
} elseif ($filtro === 'stock_bajo') {
    $condiciones[] = 'p.activo = 1 AND p.stock_actual < p.stock_minimo';
}
if ($busqueda !== '') {
    $condiciones[] = '(p.codigo_barras LIKE :q1 OR p.nombre LIKE :q2)';
    $parametros['q1'] = '%' . $busqueda . '%';
    $parametros['q2'] = '%' . $busqueda . '%';
}
$where = $condiciones ? 'WHERE ' . implode(' AND ', $condiciones) : '';

$stmt = $pdo->prepare(
    "SELECT p.*, c.nombre AS categoria, pr.nombre AS proveedor
     FROM productos p
     INNER JOIN categorias c ON c.id = p.categoria_id
     INNER JOIN proveedores pr ON pr.id = p.proveedor_id
     {$where}
     ORDER BY p.nombre"
);
$stmt->execute($parametros);
$productos = $stmt->fetchAll();

$tituloPagina = 'Productos';
$paginaActiva = 'productos';
require __DIR__ . '/../app/views/layout_inicio.php';
?>

<?php if (esAdmin() && in_array($accionVista, ['nuevo', 'editar'], true)): ?>
    <div class="card shadow-sm mb-4">
        <div class="card-header fw-semibold"><?= $registro['id'] ? 'Editar producto' : 'Nuevo producto' ?></div>
        <div class="card-body">
            <form method="POST" class="row g-3">
                <input type="hidden" name="csrf_token" value="<?= e(tokenCsrf()) ?>">
                <input type="hidden" name="accion" value="guardar">
                <input type="hidden" name="id" value="<?= (int) $registro['id'] ?>">

                <div class="col-md-4">
                    <label for="codigo_barras" class="form-label">Código de barras *</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-upc-scan"></i></span>
                        <input type="text" id="codigo_barras" name="codigo_barras" class="form-control codigo-barras" maxlength="50" required autofocus
                               pattern="[0-9A-Za-z\-]{4,50}" value="<?= e($registro['codigo_barras']) ?>">
                    </div>
                </div>
                <div class="col-md-8">
                    <label for="nombre" class="form-label">Nombre *</label>
                    <input type="text" id="nombre" name="nombre" class="form-control" maxlength="150" required value="<?= e($registro['nombre']) ?>">
                </div>
                <div class="col-12">
                    <label for="descripcion" class="form-label">Descripción</label>
                    <input type="text" id="descripcion" name="descripcion" class="form-control" maxlength="255" value="<?= e($registro['descripcion']) ?>">
                </div>
                <div class="col-md-6">
                    <label for="categoria_id" class="form-label">Categoría *</label>
                    <select id="categoria_id" name="categoria_id" class="form-select" required>
                        <option value="">Selecciona…</option>
                        <?php foreach ($listaCategorias as $c): ?>
                            <option value="<?= (int) $c['id'] ?>" <?= (int) $c['id'] === (int) $registro['categoria_id'] ? 'selected' : '' ?>>
                                <?= e($c['nombre']) ?><?= $c['activo'] ? '' : ' (inactiva)' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label for="proveedor_id" class="form-label">Proveedor *</label>
                    <select id="proveedor_id" name="proveedor_id" class="form-select" required>
                        <option value="">Selecciona…</option>
                        <?php foreach ($listaProveedores as $pr): ?>
                            <option value="<?= (int) $pr['id'] ?>" <?= (int) $pr['id'] === (int) $registro['proveedor_id'] ? 'selected' : '' ?>>
                                <?= e($pr['nombre']) ?><?= $pr['activo'] ? '' : ' (inactivo)' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label for="precio_compra" class="form-label">Precio de compra</label>
                    <input type="number" id="precio_compra" name="precio_compra" class="form-control" min="0" step="0.01" value="<?= e($registro['precio_compra']) ?>">
                </div>
                <div class="col-md-6">
                    <label for="precio_venta" class="form-label">Precio de venta</label>
                    <input type="number" id="precio_venta" name="precio_venta" class="form-control" min="0" step="0.01" value="<?= e($registro['precio_venta']) ?>">
                </div>
                <div class="col-md-4">
                    <label for="stock_actual" class="form-label">Stock actual</label>
                    <input type="number" id="stock_actual" name="stock_actual" class="form-control" min="0" step="1" value="<?= (int) $registro['stock_actual'] ?>">
                </div>
                <div class="col-md-4">
                    <label for="stock_minimo" class="form-label">Stock mínimo</label>
                    <input type="number" id="stock_minimo" name="stock_minimo" class="form-control" min="0" step="1" value="<?= (int) $registro['stock_minimo'] ?>">
                </div>
                <div class="col-md-4">
                    <label for="stock_maximo" class="form-label">Stock máximo</label>
                    <input type="number" id="stock_maximo" name="stock_maximo" class="form-control" min="0" step="1" value="<?= (int) $registro['stock_maximo'] ?>">
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Guardar</button>
                    <a href="productos.php" class="btn btn-outline-secondary">Cancelar</a>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<div class="card shadow-sm">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-auto">
                    <label for="q" class="form-label small text-secondary mb-1">Buscar</label>
                    <input type="search" id="q" name="q" class="form-control form-control-sm" placeholder="Código de barras o nombre" value="<?= e($busqueda) ?>">
                </div>
                <div class="col-auto">
                    <label for="estado" class="form-label small text-secondary mb-1">Estado</label>
                    <select id="estado" name="estado" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="todos" <?= $filtro === 'todos' ? 'selected' : '' ?>>Todos</option>
                        <option value="activos" <?= $filtro === 'activos' ? 'selected' : '' ?>>Activos</option>
                        <option value="inactivos" <?= $filtro === 'inactivos' ? 'selected' : '' ?>>Inactivos</option>
                        <option value="stock_bajo" <?= $filtro === 'stock_bajo' ? 'selected' : '' ?>>Stock bajo</option>
                    </select>
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-search"></i> Filtrar</button>
                </div>
            </form>
            <?php if (esAdmin()): ?>
                <a href="productos.php?accion=nuevo" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Nuevo producto</a>
            <?php endif; ?>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle tabla-catalogo mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Código de barras</th>
                        <th>Nombre</th>
                        <th>Categoría</th>
                        <th>Proveedor</th>
                        <th class="text-end">P. compra</th>
                        <th class="text-end">P. venta</th>
                        <th class="text-end">Stock</th>
                        <th class="text-end">Mín.</th>
                        <th class="text-end">Máx.</th>
                        <th>Estado</th>
                        <?php if (esAdmin()): ?><th class="text-end">Acciones</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($productos as $p): ?>
                    <?php $stockBajo = (int) $p['stock_actual'] < (int) $p['stock_minimo']; ?>
                    <tr class="<?= $p['activo'] ? '' : 'text-body-secondary' ?>">
                        <td class="codigo-barras"><?= e($p['codigo_barras']) ?></td>
                        <td><?= e($p['nombre']) ?></td>
                        <td><?= e($p['categoria']) ?></td>
                        <td><?= e($p['proveedor']) ?></td>
                        <td class="text-end"><?= number_format((float) $p['precio_compra'], 2) ?></td>
                        <td class="text-end"><?= number_format((float) $p['precio_venta'], 2) ?></td>
                        <td class="text-end">
                            <?php if ($stockBajo): ?><span class="badge text-bg-warning me-1">Bajo</span><?php endif; ?>
                            <?= (int) $p['stock_actual'] ?>
                        </td>
                        <td class="text-end"><?= (int) $p['stock_minimo'] ?></td>
                        <td class="text-end"><?= (int) $p['stock_maximo'] ?></td>
                        <td><span class="badge <?= $p['activo'] ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= $p['activo'] ? 'Activo' : 'Inactivo' ?></span></td>
                        <?php if (esAdmin()): ?>
                            <td class="text-end">
                                <form method="POST" class="d-inline-flex gap-1" onsubmit="return confirm('¿Seguro?')">
                                    <a href="productos.php?accion=editar&id=<?= (int) $p['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i> Editar</a>
                                    <input type="hidden" name="csrf_token" value="<?= e(tokenCsrf()) ?>">
                                    <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                    <?php if ($p['activo']): ?>
                                        <button name="accion" value="desactivar" class="btn btn-sm btn-outline-danger"><i class="bi bi-slash-circle"></i> Desactivar</button>
                                    <?php else: ?>
                                        <button name="accion" value="activar" class="btn btn-sm btn-outline-success"><i class="bi bi-check-circle"></i> Activar</button>
                                    <?php endif; ?>
                                </form>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$productos): ?>
                    <tr><td colspan="11" class="text-center text-secondary py-4">No hay productos.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php
require __DIR__ . '/../app/views/layout_fin.php';
/* ===== FIN: Código hecho por Julio ===== */
