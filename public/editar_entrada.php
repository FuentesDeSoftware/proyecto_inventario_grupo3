
<?php
require_once __DIR__ . '/../app/core/Auth.php';
require_once __DIR__ . '/../app/core/Conexion.php';
require_once __DIR__ . '/../app/core/Entradas.php';

$usuario = requerirSesion();
requerirPermisoEntradas();//nuevo agregado
$pdo = Conexion::conectar();

$tituloPagina = 'Editar entrada';
$paginaActiva = 'entradas';

$errores = [];

// Validar el ID.
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    guardarFlash('error', 'El número de entrada no es válido.');
    redirigir('entradas.php');
}

// Buscar la entrada.
$stmtEntrada = $pdo->prepare(
    "SELECT e.*, p.nombre AS proveedor
     FROM entradas e
     INNER JOIN proveedores p ON p.id = e.proveedor_id
     WHERE e.id = :id
     LIMIT 1"
);

$stmtEntrada->execute(['id' => $id]);
$entrada = $stmtEntrada->fetch(PDO::FETCH_ASSOC);

if (!$entrada) {
    guardarFlash('error', 'La entrada no existe.');
    redirigir('entradas.php');
}

if ($entrada['estado'] !== 'ACTIVA') {
    guardarFlash('error', 'No puedes editar una entrada anulada.');
    redirigir('entradas.php');
}


// Obtener proveedores activos y conservar el proveedor original.
$stmtProveedores = $pdo->prepare(
    "SELECT id, nombre
     FROM proveedores
     WHERE activo = 1 OR id = :proveedor_id
     ORDER BY nombre"
);

$stmtProveedores->execute([
    'proveedor_id' => (int) $entrada['proveedor_id']
]);

$proveedores = $stmtProveedores->fetchAll(PDO::FETCH_ASSOC);


// Obtener productos.
$productos = $pdo->query(
    "SELECT id, codigo_barras, nombre, precio_compra, activo
     FROM productos
     ORDER BY nombre"
)->fetchAll(PDO::FETCH_ASSOC);

// Obtener detalles actuales.
$stmtDetalles = $pdo->prepare(
    "SELECT
        de.producto_id,
        de.cantidad,
        de.precio_unitario
     FROM detalle_entradas de
     WHERE de.entrada_id = :id
     ORDER BY de.id ASC"
);

$stmtDetalles->execute(['id' => $id]);
$detallesOriginales = $stmtDetalles->fetchAll(PDO::FETCH_ASSOC);

// Valores iniciales del formulario.
$proveedorSeleccionado = (string) $entrada['proveedor_id'];
$numeroDocumento = $entrada['numero_documento'] ?? '';
$observacion = $entrada['observacion'] ?? '';

$detallesFormulario = array_map(
    function ($detalle) {
        return [
            'producto_id' => (string) $detalle['producto_id'],
            'cantidad' => (string) $detalle['cantidad'],
            'precio_unitario' => (string) $detalle['precio_unitario']
        ];
    },
    $detallesOriginales
);

// Procesar actualización.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requerirPermisoEntradas();//<-- nuevo agregado
    try {
        validarCsrf();

        $proveedorSeleccionado = $_POST['proveedor_id'] ?? '';
        $numeroDocumento = trim($_POST['numero_documento'] ?? '');
        $observacion = trim($_POST['observacion'] ?? '');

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

        $detallesFormulario = [];

        $detalles = [];

        foreach ($productosPost as $i => $productoId) {
            $detalle = [
                'producto_id' => $productoId,
                'cantidad' => $cantidadesPost[$i] ?? null,
                'precio_unitario' => $preciosPost[$i] ?? null
            ];

            $detalles[] = $detalle;
            $detallesFormulario[] = [
                'producto_id' => (string) $detalle['producto_id'],
                'cantidad' => (string) $detalle['cantidad'],
                'precio_unitario' => (string) $detalle['precio_unitario']
            ];
        }

        $proveedorId = filter_var(
            $proveedorSeleccionado,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if (!$proveedorId) {
            throw new InvalidArgumentException(
                'Selecciona un proveedor válido.'
            );
        }

        $resultado = actualizarEntrada(
            $pdo,
            (int) $id,
            (int) $proveedorId,
            $detalles,
            (int) $usuario['id'],
            $numeroDocumento,
            $observacion
        );

        guardarFlash(
            'success',
            'La entrada #' . $id . ' fue actualizada correctamente.'
        );

        redirigir('entradas.php');

    } catch (InvalidArgumentException $e) {
        $errores[] = $e->getMessage();

    } catch (Throwable $e) {
        error_log('Error al editar entrada: ' . $e->getMessage());

        $errores[] = 'Ocurrió un error al actualizar la entrada. Intenta nuevamente.';
    }
}

require_once __DIR__ . '/../app/views/layout_inicio.php';
?>

<div class="container-fluid py-3">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="mb-1">
                <i class="bi bi-pencil-square me-2"></i>
                Editar entrada #<?= (int) $entrada['id'] ?>
            </h3>
            <p class="text-muted mb-0">
                Modifica los datos y productos de esta entrada.
            </p>
        </div>

        <a href="entradas.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i>
            Volver
        </a>
    </div>

    <?php foreach ($errores as $error): ?>
        <div class="alert alert-danger">
            <?= e($error) ?>
        </div>
    <?php endforeach; ?>

    <div class="card shadow-sm">
        <div class="card-header">
            <strong>
                <i class="bi bi-pencil me-2"></i>
                Información de la entrada
            </strong>
        </div>

        <div class="card-body">

            <form method="POST" id="form-editar-entrada">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(tokenCsrf()) ?>"
                >

                <input
                    type="hidden"
                    name="entrada_id"
                    value="<?= (int) $id ?>"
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
                                <option
                                    value="<?= (int) $proveedor['id'] ?>"
                                    <?= (string) $proveedor['id'] === $proveedorSeleccionado ? 'selected' : '' ?>
                                >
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
                            value="<?= e($numeroDocumento) ?>"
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
                            value="<?= e($observacion) ?>"
                        >
                    </div>

                </div>

                <hr>

                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="mb-0">Productos de la entrada</h5>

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

                            <?php foreach ($detallesFormulario as $detalle): ?>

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
                                                    value="<?= (int) $producto['id'] ?>"
                                                    data-precio="<?= e((string) $producto['precio_compra']) ?>"
                                                    <?= (string) $producto['id'] === $detalle['producto_id'] ? 'selected' : '' ?>
                                                >
                                                    <?= e($producto['nombre']) ?>
                                                    (<?= e($producto['codigo_barras']) ?>)
                                                    <?= (int) $producto['activo'] !== 1 ? ' - Inactivo' : '' ?>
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
                                            value="<?= e($detalle['cantidad']) ?>"
                                            required
                                        >
                                    </td>

                                    <td>
                                        <input
                                            type="number"
                                            name="precio_unitario[]"
                                            class="form-control precio-input"
                                            min="0"
                                            max="99999999.99"
                                            step="0.01"
                                            value="<?= e($detalle['precio_unitario']) ?>"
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
                                        >
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        </tbody>
                    </table>
                </div>

                <div class="text-end mb-3">
                    <h4>
                        Total:
                        <span id="total-entrada">L 0.00</span>
                    </h4>
                </div>

                <div class="d-flex justify-content-end gap-2">

                    <a href="entradas.php" class="btn btn-secondary">
                        Cancelar
                    </a>

                    <button
                        type="submit"
                        class="btn btn-primary"
                        id="btn-registrar-entrada"
                    >
                        <i class="bi bi-save me-1"></i>
                        Guardar cambios
                    </button>

                </div>

                <!-- Modal de confirmación -->
                <div
                    class="modal fade"
                    id="modal-confirmar-entrada"
                    tabindex="-1"
                    aria-hidden="true"
                >
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">

                            <div class="modal-header bg-primary text-white">
                                <h5 class="modal-title">
                                    <i class="bi bi-pencil-square me-2"></i>
                                    Confirmar cambios
                                </h5>

                                <button
                                    type="button"
                                    class="btn-close btn-close-white"
                                    data-bs-dismiss="modal"
                                ></button>
                            </div>

                            <div class="modal-body">
                                <p>
                                    ¿Estás seguro de guardar los cambios de esta entrada?
                                </p>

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

                                <button
                                    type="button"
                                    class="btn btn-secondary"
                                    data-bs-dismiss="modal"
                                >
                                    Cancelar
                                </button>

                                <button
                                    type="button"
                                    class="btn btn-primary"
                                    id="btn-confirmar-entrada"
                                >
                                    <i class="bi bi-check-lg me-1"></i>
                                    Confirmar cambios
                                </button>

                            </div>
                        </div>
                    </div>
                </div>

            </form>

        </div>
    </div>

</div>

<script src="assets/js/editar_entrada.js"></script>

<?php require_once __DIR__ . '/../app/views/layout_fin.php'; ?>
