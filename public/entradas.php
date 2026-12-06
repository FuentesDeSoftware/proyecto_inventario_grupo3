
<?php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/../app/core/Auth.php';
require_once __DIR__ . '/../app/core/Conexion.php';
require_once __DIR__ . '/../app/core/Entradas.php';

$usuario = requerirSesion();
$pdo = Conexion::conectar();

$tituloPagina = 'Entradas de inventario';
$paginaActiva = 'entradas';

$errores = [];
$mensaje = null;

// Obtener proveedores activos.
$stmtProveedores = $pdo->query(
    "SELECT id, nombre
     FROM proveedores
     WHERE activo = 1
     ORDER BY nombre"
);
$proveedores = $stmtProveedores->fetchAll(PDO::FETCH_ASSOC);

// Obtener productos activos.
$stmtProductos = $pdo->query(
    "SELECT id, codigo_barras, nombre, precio_compra, stock_actual
     FROM productos
     WHERE activo = 1
     ORDER BY nombre"
);
$productos = $stmtProductos->fetchAll(PDO::FETCH_ASSOC);

// Registrar entrada.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
     requerirPermisoEntradas();    //<--nuevo agregado
    try {
        validarCsrf();

        $proveedorId = filter_input(
            INPUT_POST,
            'proveedor_id',
            FILTER_VALIDATE_INT
        );

        $numeroDocumento = trim($_POST['numero_documento'] ?? '');
        $observacion = trim($_POST['observacion'] ?? '');

        $detalles = [];

        $productosPost = $_POST['producto_id'] ?? [];
        $cantidadesPost = $_POST['cantidad'] ?? [];
        $preciosPost = $_POST['precio_unitario'] ?? [];

        if (
            !is_array($productosPost) ||
            !is_array($cantidadesPost) ||
            !is_array($preciosPost) ||
            count($productosPost) !== count($cantidadesPost) ||
            count($productosPost) !== count($preciosPost)
        ) {
            throw new InvalidArgumentException(
                'Los datos de los productos no son válidos.'
            );
        }

        foreach ($productosPost as $i => $productoId) {
            $detalles[] = [
                'producto_id' => $productoId,
                'cantidad' => $cantidadesPost[$i] ?? null,
                'precio_unitario' => $preciosPost[$i] ?? null
            ];
        }

        $resultado = registrarEntrada(
            $pdo,
            (int) $proveedorId,
            $detalles,
            (int) $usuario['id'],
            $numeroDocumento,
            $observacion
        );

        $_SESSION['flash'] = [
            'tipo' => 'success',
            'texto' => 'Entrada registrada correctamente.'
        ];

        header('Location: entradas.php');
        exit;

    } catch (InvalidArgumentException $e) {
        $errores[] = $e->getMessage();

    } catch (Throwable $e) {
        $errores[] = 'Ocurrió un error al registrar la entrada. Intenta nuevamente.';
    }
}

// Historial de entradas con filtros.
$busqueda = trim($_GET['q'] ?? '');
$filtroTipo = $_GET['tipo'] ?? '';
$desde = $_GET['desde'] ?? '';
$hasta = $_GET['hasta'] ?? '';

$condiciones = [];
$parametros = [];

// Buscar por ID, documento o proveedor.
if ($busqueda !== '') {
    $condiciones[] = "(
        CAST(e.id AS CHAR) LIKE :q1
        OR e.numero_documento LIKE :q2
        OR p.nombre LIKE :q3
    )";

    $parametros['q1'] = '%' . $busqueda . '%';
    $parametros['q2'] = '%' . $busqueda . '%';
    $parametros['q3'] = '%' . $busqueda . '%';
}

// Filtrar por estado.
if (in_array($filtroTipo, ['ACTIVA', 'ANULADA'], true)) {
    $condiciones[] = 'e.estado = :tipo';
    $parametros['tipo'] = $filtroTipo;
}

// Filtrar fecha inicial.
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) {
    $condiciones[] = 'e.fecha >= :desde';
    $parametros['desde'] = $desde . ' 00:00:00';
}

// Filtrar fecha final.
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) {
    $condiciones[] = 'e.fecha <= :hasta';
    $parametros['hasta'] = $hasta . ' 23:59:59';
}

$where = $condiciones
    ? 'WHERE ' . implode(' AND ', $condiciones)
    : '';

$sql = "
    SELECT
        e.id,
        e.numero_documento,
        e.fecha,
        e.estado,
        p.nombre AS proveedor,
        u.nombre AS usuario,
        COUNT(de.id) AS cantidad_productos,
        COALESCE(SUM(de.cantidad), 0) AS unidades,
        COALESCE(SUM(de.cantidad * de.precio_unitario), 0) AS total
    FROM entradas e
    INNER JOIN proveedores p ON p.id = e.proveedor_id
    INNER JOIN usuarios u ON u.id = e.usuario_id
    LEFT JOIN detalle_entradas de ON de.entrada_id = e.id
    {$where}
    GROUP BY
        e.id, e.numero_documento, e.fecha,
        e.estado, p.nombre, u.nombre
    ORDER BY e.fecha DESC, e.id DESC
    LIMIT 200
";

$stmtHistorial = $pdo->prepare($sql);
$stmtHistorial->execute($parametros);
$entradas = $stmtHistorial->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/../app/views/layout_inicio.php';
?>

<div class="container-fluid py-3">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="mb-1">
                <i class="bi bi-box-arrow-in-down me-2"></i>
                Entradas de inventario
            </h3>
            <p class="text-muted mb-0">
                Registro y control de compras y abastecimiento.
            </p>
        </div>
    </div>

    <?php if ($errores): ?>
        <?php foreach ($errores as $error): ?>
            <div class="alert alert-danger">
                <?= e($error) ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <?php if (!empty($_SESSION['flash'])): ?>
        <div class="alert alert-success">
            <?= e($_SESSION['flash']['texto']) ?>
        </div>
        <?php unset($_SESSION['flash']); ?>
    <?php endif; ?>

    <?php if (puedeRegistrarEntradas()): ?>//<-- nuevo agregado y abajo del formulario esta el fin es para ocultar el formulario
    <!-- FORMULARIO DE ENTRADA -->
    <div class="card shadow-sm mb-4">

        <div class="card-header">
            <strong>
                <i class="bi bi-plus-circle me-2"></i>
                Registrar nueva entrada
            </strong>
        </div>

        <div class="card-body">

            <form method="POST" id="form-entrada">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(tokenCsrf()) ?>"
                >

                <div class="row g-3 mb-3">

                    <div class="col-md-4">
                        <label class="form-label">
                            Proveedor <span class="text-danger">*</span>
                        </label>

                        <select
                            name="proveedor_id"
                            id="proveedor_id"
                            class="form-select"
                            required
                        >
                            <option value="">Seleccionar proveedor</option>

                            <?php foreach ($proveedores as $proveedor): ?>
                                <option value="<?= (int)$proveedor['id'] ?>">
                                    <?= e($proveedor['nombre']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">
                            Número de documento
                        </label>

                        <input
                            type="text"
                            name="numero_documento"
                            id="numero_documento"
                            class="form-control"
                            maxlength="80"
                            placeholder="Factura o comprobante"
                        >
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">
                            Observación
                        </label>

                        <input
                            type="text"
                            name="observacion"
                            id="observacion"
                            class="form-control"
                            maxlength="255"
                            placeholder="Descripción adicional"
                        >
                    </div>

                </div>

                <hr>

                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="mb-0">Productos recibidos</h5>

                    <button
                        type="button"
                        class="btn btn-outline-primary btn-sm"
                        id="btn-agregar-producto"
                    >
                        <i class="bi bi-plus-lg me-1"></i>
                        Agregar producto
                    </button>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered align-middle">
                        <thead class="table-light">
                            <tr>
                                <th style="min-width:220px">Producto</th>
                                <th style="width:150px">Cantidad</th>
                                <th style="width:180px">Precio unitario</th>
                                <th style="width:160px">Subtotal</th>
                                <th style="width:70px">Quitar</th>
                            </tr>
                        </thead>

                        <tbody id="lista-productos">
                            <tr class="fila-producto">
                                <td>
                                    <select
                                        name="producto_id[]"
                                        class="form-select producto-select"
                                        required
                                    >
                                        <option value="">Seleccionar producto</option>

                                        <?php foreach ($productos as $producto): ?>
                                            <option
                                                value="<?= (int)$producto['id'] ?>"
                                                data-precio="<?= e((string)$producto['precio_compra']) ?>"
                                            >
                                                <?= e($producto['nombre']) ?>
                                                (<?= e($producto['codigo_barras']) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>

                                <td>
                                    <input
                                        type="number"
                                        name="cantidad[]"
                                        class="form-control cantidad-input"
                                        min="1"
                                        step="1"
                                        required
                                    >
                                </td>

                                <td>
                                    <input
                                        type="number"
                                        name="precio_unitario[]"
                                        class="form-control precio-input"
                                        min="0"
                                        step="0.01"
                                        required
                                    >
                                </td>

                                <td>
                                    <span class="subtotal">L 0.00</span>
                                </td>

                                <td class="text-center">
                                    <button
                                        type="button"
                                        class="btn btn-outline-danger btn-sm btn-quitar"
                                        disabled
                                    >
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="text-end mb-3">
                    <h4>
                        Total:
                        <span id="total-entrada">L 0.00</span>
                    </h4>
                </div>

                <div class="d-flex justify-content-end">
                    <button
                        type="submit"
                        class="btn btn-success"
                        id="btn-registrar-entrada"
                    >
                        <i class="bi bi-check-circle me-1"></i>
                        Registrar entrada
                    </button>
                </div>

                <!-- Modal de confirmación de entrada -->
                <div class="modal fade" id="modal-confirmar-entrada" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">

                            <div class="modal-header bg-primary text-white">
                                <h5 class="modal-title">
                                    <i class="bi bi-box-arrow-in-down me-2"></i>
                                    Confirmar entrada
                                </h5>
                                <button type="button" class="btn-close btn-close-white"
                                        data-bs-dismiss="modal"></button>
                            </div>

                            <div class="modal-body">
                                <p>¿Estás seguro de registrar esta entrada?</p>

                                <div class="alert alert-light border">
                                    <strong>Proveedor:</strong>
                                    <span id="confirmar-proveedor"></span>
                                    <hr>
                                    <strong>Productos:</strong>
                                    <span id="confirmar-cantidad"></span>
                                    <hr>
                                    <strong>Total:</strong>
                                    <span id="confirmar-total" class="fw-bold"></span>
                                </div>
                            </div>

                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary"
                                        data-bs-dismiss="modal">
                                    Cancelar
                                </button>

                                <button type="button" class="btn btn-success"
                                        id="btn-confirmar-entrada">
                                    <i class="bi bi-check-lg me-1"></i>
                                    Confirmar entrada
                                </button>
                            </div>

                        </div>
                    </div>
                </div>

            </form>

        </div>
    </div>
<?php endif; ?> //fin del formulario
    <!-- HISTORIAL -->
    <div class="card shadow-sm" id="historial">

        <div class="card-header">
            <strong>
                <i class="bi bi-clock-history me-2"></i>
                Historial de entradas
            </strong>
        </div>

        <div class="card-body">

            <!-- FILTROS DEL HISTORIAL -->
            <form
                method="GET"
                action="entradas.php#historial"
                class="row g-2 align-items-end mb-3"
            >

                <div class="col-md-4">
                    <label for="q" class="form-label">Buscar</label>
                    <input
                        type="text"
                        name="q"
                        id="q"
                        class="form-control"
                        placeholder="ID, documento o proveedor"
                        value="<?= e($busqueda) ?>"
                    >
                </div>

                <div class="col-md-2">
                    <label for="tipo" class="form-label">Estado</label>
                    <select name="tipo" id="tipo" class="form-select">
                        <option value="">Todos</option>
                        <option value="ACTIVA" <?= $filtroTipo === 'ACTIVA' ? 'selected' : '' ?>>
                            Activas
                        </option>
                        <option value="ANULADA" <?= $filtroTipo === 'ANULADA' ? 'selected' : '' ?>>
                            Anuladas
                        </option>
                    </select>
                </div>

                <div class="col-md-2">
                    <label for="desde" class="form-label">Desde</label>
                    <input
                        type="date"
                        name="desde"
                        id="desde"
                        class="form-control"
                        value="<?= e($desde) ?>"
                    >
                </div>

                <div class="col-md-2">
                    <label for="hasta" class="form-label">Hasta</label>
                    <input
                        type="date"
                        name="hasta"
                        id="hasta"
                        class="form-control"
                        value="<?= e($hasta) ?>"
                    >
                </div>

                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-funnel me-1"></i>
                        Filtrar
                    </button>

                    <a
                        href="entradas.php#historial"
                        class="btn btn-outline-secondary"
                        title="Limpiar filtros"
                    >
                        <i class="bi bi-x-lg"></i>
                    </a>
                </div>

            </form>

            <div class="table-responsive">
                <table class="table table-hover align-middle">

                    <thead class="table-light">
                        <tr>
                            <th>ID</th>
                            <th>Documento</th>
                            <th>Proveedor</th>
                            <th>Fecha</th>
                            <th>Productos</th>
                            <th>Unidades</th>
                            <th>Total</th>
                            <th>Estado</th>
                            <th>Usuario</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if (!$entradas): ?>
                            <tr>
                                <td colspan="10" class="text-center text-muted">
                                    No se encontraron entradas con los filtros seleccionados.
                                </td>
                            </tr>
                        <?php else: ?>

                            <?php foreach ($entradas as $entrada): ?>
                                <tr>
                                    <td><?= (int)$entrada['id'] ?></td>

                                    <td>
                                        <?= e($entrada['numero_documento'] ?? 'Sin documento') ?>
                                    </td>

                                    <td><?= e($entrada['proveedor']) ?></td>

                                    <td>
                                        <?= e(date('d/m/Y H:i', strtotime($entrada['fecha']))) ?>
                                    </td>

                                    <td><?= (int)$entrada['cantidad_productos'] ?></td>

                                    <td><?= (int)$entrada['unidades'] ?></td>

                                    <td>
                                        L <?= number_format((float)$entrada['total'], 2) ?>
                                    </td>

                                    <td>
                                        <?php if ($entrada['estado'] === 'ACTIVA'): ?>
                                            <span class="badge bg-success">Activa</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Anulada</span>
                                        <?php endif; ?>
                                    </td>

                                    <td><?= e($entrada['usuario']) ?></td>

                                    <td>
                                        <div class="d-flex gap-1">

                                            <a
                                                href="ver_entrada.php?id=<?= (int)$entrada['id'] ?>"
                                                class="btn btn-sm btn-outline-primary"
                                                title="Ver detalles"
                                            >
                                                <i class="bi bi-eye"></i>
                                                Ver
                                            </a>

                                            /*nuevo las primeras 3 lineas de abajo*/
                                            <?php if ($entrada['estado'] === 'ACTIVA' && puedeRegistrarEntradas()): ?>
                                            <a
                                                href="editar_entrada.php?id=<?= (int)$entrada['id'] ?>"
                                                    class="btn btn-sm btn-outline-warning"
                                                    title="Editar entrada"
                                                >
                                                    <i class="bi bi-pencil-square"></i>
                                                    Editar
                                                </a>
                                            <?php endif; ?>

                                        </div>
                                    </td>

                                </tr>
                            <?php endforeach; ?>

                        <?php endif; ?>
                    </tbody>

                </table>
            </div>

        </div>
    </div>

</div>

<script src="assets/js/entradas.js"></script>

<?php require_once __DIR__ . '/../app/views/layout_fin.php'; ?>
