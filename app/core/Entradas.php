
<?php


/**
 * ==========================================================
 * MODULO DE ENTRADAS DE INVENTARIO
 * hecho por Gerson Montes
 * ==========================================================
 */

require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/Bitacora.php';


/**
 * Validar los datos generales de una entrada.
 */
function validarDatosEntrada(
    int $proveedorId,
    array $detalles,
    ?string $numeroDocumento,
    ?string $observacion
): void {

    if ($proveedorId <= 0) {
        throw new InvalidArgumentException(
            'Debes seleccionar un proveedor.'
        );
    }

    if (count($detalles) === 0) {
        throw new InvalidArgumentException(
            'Debes agregar al menos un producto.'
        );
    }

    if (
        $numeroDocumento !== null &&
        mb_strlen($numeroDocumento) > 80
    ) {
        throw new InvalidArgumentException(
            'El número de documento no puede superar 80 caracteres.'
        );
    }

    if (
        $observacion !== null &&
        mb_strlen($observacion) > 255
    ) {
        throw new InvalidArgumentException(
            'La observación no puede superar 255 caracteres.'
        );
    }

    $productosRepetidos = [];

    foreach ($detalles as $detalle) {

        if (!is_array($detalle)) {
            throw new InvalidArgumentException(
                'Los datos de los productos no son válidos.'
            );
        }

        $productoId = filter_var(
            $detalle['producto_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        $cantidad = filter_var(
            $detalle['cantidad'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        $precio = $detalle['precio_unitario'] ?? null;

        if (!$productoId) {
            throw new InvalidArgumentException(
                'Selecciona un producto válido.'
            );
        }

        if (!$cantidad) {
            throw new InvalidArgumentException(
                'Las cantidades deben ser números enteros mayores que cero.'
            );
        }

        // Validar precio DECIMAL(10,2).
        if (
            !is_scalar($precio) ||
            !preg_match(
                '/^\d{1,8}(?:\.\d{1,2})?$/',
                (string) $precio
            )
        ) {
            throw new InvalidArgumentException(
                'El precio debe ser un número positivo con máximo dos decimales y no superar 99,999,999.99.'
            );
        }

        if (isset($productosRepetidos[$productoId])) {
            throw new InvalidArgumentException(
                'No agregues el mismo producto dos veces. Modifica su cantidad en una sola fila.'
            );
        }

        $productosRepetidos[$productoId] = true;
    }
}
/*Nuevo*/
// Administrador y Despacho pueden registrar entradas.
function puedeRegistrarEntradas(): bool
{
    return in_array(
        usuarioActual()['rol'] ?? '',
        ['Administrador', 'Despacho'],
        true
    );
}

// Impide registrar entradas a usuarios sin autorización.
function requerirPermisoEntradas(): void
{
    if (!puedeRegistrarEntradas()) {
        http_response_code(403);
        exit('Acceso denegado: tu rol no puede registrar ni editar entradas.');
    }
}/*Nuevo*/

/**
 * Registrar una entrada con varios productos.
 *
 * Todas las operaciones se realizan dentro de una transacción.
 */
function registrarEntrada(
    PDO $pdo,
    int $proveedorId,
    array $detalles,
    int $usuarioId,
    ?string $numeroDocumento = null,
    ?string $observacion = null
): array {

    $numeroDocumento = $numeroDocumento !== null
        ? trim($numeroDocumento)
        : null;

    $observacion = $observacion !== null
        ? trim($observacion)
        : null;

    $numeroDocumento = $numeroDocumento === '' ? null : $numeroDocumento;
    $observacion = $observacion === '' ? null : $observacion;

    validarDatosEntrada(
        $proveedorId,
        $detalles,
        $numeroDocumento,
        $observacion
    );

    if ($usuarioId <= 0) {
        throw new InvalidArgumentException('Usuario no válido.');
    }

    try {

        $pdo->beginTransaction();

        // Verificar proveedor.
        $stmtProveedor = $pdo->prepare(
            'SELECT id, nombre
             FROM proveedores
             WHERE id = :id AND activo = 1
             FOR UPDATE'
        );

        $stmtProveedor->execute(['id' => $proveedorId]);

        $proveedor = $stmtProveedor->fetch();

        if (!$proveedor) {
            throw new InvalidArgumentException('El proveedor seleccionado no existe o está inactivo.');
        }

        // Crear encabezado de entrada.
        $stmtEntrada = $pdo->prepare(
            'INSERT INTO entradas
                (proveedor_id, usuario_id, numero_documento, observacion)
             VALUES
                (:proveedor_id, :usuario_id, :numero_documento, :observacion)'
        );

        $stmtEntrada->execute([
            'proveedor_id' => $proveedorId,
            'usuario_id' => $usuarioId,
            'numero_documento' => $numeroDocumento,
            'observacion' => $observacion
        ]);

        $entradaId = (int) $pdo->lastInsertId();

        $stmtProducto = $pdo->prepare(
            'SELECT id, nombre, stock_actual, precio_compra, activo
             FROM productos
             WHERE id = :id
             FOR UPDATE'
        );

        $stmtDetalle = $pdo->prepare(
            'INSERT INTO detalle_entradas
                (entrada_id, producto_id, cantidad, precio_unitario)
             VALUES
                (:entrada_id, :producto_id, :cantidad, :precio_unitario)'
        );

        $stmtActualizar = $pdo->prepare(
            'UPDATE productos
             SET stock_actual = stock_actual + :cantidad,
                 precio_compra = :precio
             WHERE id = :id'
        );

        $stmtMovimiento = $pdo->prepare(
            'INSERT INTO movimientos
                (producto_id, tipo, entrada_id, salida_id,
                 cantidad, costo_unitario, stock_anterior,
                 stock_nuevo, usuario_id)
             VALUES
                (:producto_id, "ENTRADA", :entrada_id, NULL,
                 :cantidad, :costo, :stock_anterior,
                 :stock_nuevo, :usuario_id)'
        );

        $totalProductos = 0;
        $totalUnidades = 0;
        $totalCompra = 0;

        foreach ($detalles as $detalle) {

            $productoId = (int) $detalle['producto_id'];
            $cantidad = (int) $detalle['cantidad'];
            $precio = round((float) $detalle['precio_unitario'], 2);

            $stmtProducto->execute(['id' => $productoId]);

            $producto = $stmtProducto->fetch();

            if (!$producto || (int) $producto['activo'] !== 1) {
                throw new InvalidArgumentException('Uno de los productos no existe o está inactivo.');
            }

            $stockAnterior = (int) $producto['stock_actual'];

            // Evitar desbordamiento del campo INT UNSIGNED.
            $stockNuevo = $stockAnterior + $cantidad;

            if ($stockNuevo > 4294967295) {
                throw new InvalidArgumentException(
                    'La cantidad supera el máximo de existencias permitido para «' .
                    $producto['nombre'] . '».'
                );
            }

            // Guardar detalle.
            $stmtDetalle->execute([
                'entrada_id' => $entradaId,
                'producto_id' => $productoId,
                'cantidad' => $cantidad,
                'precio_unitario' => $precio
            ]);

            // Actualizar existencias y precio de compra.
            $stmtActualizar->execute([
                'cantidad' => $cantidad,
                'precio' => $precio,
                'id' => $productoId
            ]);

            // Registrar movimiento para Kardex.
            $stmtMovimiento->execute([
                'producto_id' => $productoId,
                'entrada_id' => $entradaId,
                'cantidad' => $cantidad,
                'costo' => $precio,
                'stock_anterior' => $stockAnterior,
                'stock_nuevo' => $stockNuevo,
                'usuario_id' => $usuarioId
            ]);

            $totalProductos++;
            $totalUnidades += $cantidad;
            $totalCompra += $cantidad * $precio;
        }

        // Registrar en bitácora.
        registrarBitacora(
            $pdo,
            $usuarioId,
            'entradas',
            'crear',
            $entradaId,
            'Se registró una entrada de inventario.',
            [
                'proveedor' => $proveedor['nombre'],
                'productos' => $totalProductos,
                'unidades' => $totalUnidades,
                'total' => round($totalCompra, 2)
            ]
        );

        $pdo->commit();

        return [
            'entrada_id' => $entradaId,
            'proveedor' => $proveedor['nombre'],
            'productos' => $totalProductos,
            'unidades' => $totalUnidades,
            'total' => round($totalCompra, 2)
        ];

    } catch (Throwable $ex) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $ex;
    }
}

/**
 * Actualizar una entrada existente sin alterar incorrectamente
 * las existencias del inventario.
 */
function actualizarEntrada(
    PDO $pdo,
    int $entradaId,
    int $proveedorId,
    array $detalles,
    int $usuarioId,
    ?string $numeroDocumento = null,
    ?string $observacion = null
): array {

    $numeroDocumento = $numeroDocumento !== null
        ? trim($numeroDocumento)
        : null;

    $observacion = $observacion !== null
        ? trim($observacion)
        : null;

    $numeroDocumento = $numeroDocumento === '' ? null : $numeroDocumento;
    $observacion = $observacion === '' ? null : $observacion;

    if ($entradaId <= 0 || $usuarioId <= 0) {
        throw new InvalidArgumentException('Los datos de la entrada no son válidos.');
    }

    validarDatosEntrada(
        $proveedorId,
        $detalles,
        $numeroDocumento,
        $observacion
    );

    try {
        $pdo->beginTransaction();

        
// Bloquear y comprobar la entrada.
$stmtEntrada = $pdo->prepare(
    "SELECT id, estado, proveedor_id
     FROM entradas
     WHERE id = :id
     FOR UPDATE"
);

$stmtEntrada->execute(['id' => $entradaId]);
$entrada = $stmtEntrada->fetch(PDO::FETCH_ASSOC);


        if (!$entrada) {
            throw new InvalidArgumentException('La entrada no existe.');
        }

        if ($entrada['estado'] !== 'ACTIVA') {
            throw new InvalidArgumentException('No se pueden editar entradas anuladas.');
        }

        
// Comprobar que el proveedor exista y esté activo,
// excepto cuando sea el proveedor original de esta entrada.
$stmtProveedor = $pdo->prepare(
    "SELECT id, nombre
     FROM proveedores
     WHERE id = :id
       AND (activo = 1 OR id = :proveedor_original)
     FOR UPDATE"
);

$stmtProveedor->execute([
    'id' => $proveedorId,
    'proveedor_original' => (int) $entrada['proveedor_id']
]);

$proveedor = $stmtProveedor->fetch(PDO::FETCH_ASSOC);

if (!$proveedor) {
    throw new InvalidArgumentException(
        'El proveedor no existe o está inactivo. Selecciona uno activo.'
    );
}


        // Obtener las cantidades originales por producto.
        $stmtAnteriores = $pdo->prepare(
            "SELECT
                producto_id,
                SUM(cantidad) AS cantidad,
                SUM(cantidad * precio_unitario) / SUM(cantidad) AS costo
             FROM detalle_entradas
             WHERE entrada_id = :id
             GROUP BY producto_id"
        );

        $stmtAnteriores->execute(['id' => $entradaId]);
        $anteriores = $stmtAnteriores->fetchAll(PDO::FETCH_ASSOC);

        $anterioresPorProducto = [];

        foreach ($anteriores as $anterior) {
            $productoId = (int) $anterior['producto_id'];

            $anterioresPorProducto[$productoId] = [
                'cantidad' => (int) $anterior['cantidad'],
                'costo' => (float) $anterior['costo']
            ];
        }

        // Organizar las nuevas cantidades.
        $nuevosPorProducto = [];

        foreach ($detalles as $detalle) {
            $productoId = (int) $detalle['producto_id'];

            $nuevosPorProducto[$productoId] = [
                'cantidad' => (int) $detalle['cantidad'],
                'costo' => round((float) $detalle['precio_unitario'], 2)
            ];
        }

        // Obtener todos los productos afectados.
        $productosIds = array_unique(array_merge(
            array_keys($anterioresPorProducto),
            array_keys($nuevosPorProducto)
        ));

        sort($productosIds);

        // Bloquear productos para evitar modificaciones simultáneas.
        $stmtProducto = $pdo->prepare(
            "SELECT id, nombre, stock_actual, activo
             FROM productos
             WHERE id = :id
             FOR UPDATE"
        );

        $productos = [];

        foreach ($productosIds as $productoId) {
            $stmtProducto->execute(['id' => $productoId]);
            $producto = $stmtProducto->fetch(PDO::FETCH_ASSOC);

            if (!$producto) {
                throw new InvalidArgumentException('Uno de los productos ya no existe.');
            }

            if (
                isset($nuevosPorProducto[$productoId]) &&
                (int) $producto['activo'] !== 1
            ) {
                throw new InvalidArgumentException(
                    'Uno de los productos seleccionados está inactivo.'
                );
            }

            $productos[$productoId] = $producto;
        }

        // Actualizar encabezado.
        $stmtActualizarEntrada = $pdo->prepare(
            "UPDATE entradas
             SET proveedor_id = :proveedor_id,
                 numero_documento = :numero_documento,
                 observacion = :observacion
             WHERE id = :id"
        );

        $stmtActualizarEntrada->execute([
            'proveedor_id' => $proveedorId,
            'numero_documento' => $numeroDocumento,
            'observacion' => $observacion,
            'id' => $entradaId
        ]);

        // Reemplazar los detalles anteriores por los nuevos.
        $stmtEliminarDetalles = $pdo->prepare(
            "DELETE FROM detalle_entradas
             WHERE entrada_id = :id"
        );

        $stmtEliminarDetalles->execute(['id' => $entradaId]);

        $stmtInsertarDetalle = $pdo->prepare(
            "INSERT INTO detalle_entradas
                (entrada_id, producto_id, cantidad, precio_unitario)
             VALUES
                (:entrada_id, :producto_id, :cantidad, :precio)"
        );

        $stmtMovimiento = $pdo->prepare(
            "INSERT INTO movimientos
                (producto_id, tipo, entrada_id, salida_id,
                 cantidad, costo_unitario, stock_anterior,
                 stock_nuevo, usuario_id)
             VALUES
                (:producto_id, :tipo, :entrada_id, NULL,
                 :cantidad, :costo, :stock_anterior,
                 :stock_nuevo, :usuario_id)"
        );

        $stmtActualizarStock = $pdo->prepare(
            "UPDATE productos
             SET stock_actual = :stock
             WHERE id = :id"
        );

        $totalProductos = 0;
        $totalUnidades = 0;
        $totalCompra = 0;

        foreach ($productosIds as $productoId) {

            $stockActual = (int) $productos[$productoId]['stock_actual'];

            $cantidadAnterior = $anterioresPorProducto[$productoId]['cantidad'] ?? 0;
            $cantidadNueva = $nuevosPorProducto[$productoId]['cantidad'] ?? 0;

            $costoAnterior = $anterioresPorProducto[$productoId]['costo'] ?? 0;
            $costoNuevo = $nuevosPorProducto[$productoId]['costo'] ?? 0;

            
// Calcular únicamente la diferencia entre la cantidad anterior y la nueva.
$diferencia = $cantidadNueva - $cantidadAnterior;

// Calcular el stock resultante.
$stockNuevo = $stockActual + $diferencia;

// Evitar existencias negativas.
if ($stockNuevo < 0) {
    throw new InvalidArgumentException(
        'No se puede reducir la cantidad de «' .
        $productos[$productoId]['nombre'] .
        '» porque no hay suficientes existencias disponibles.'
    );
}

// Comprobar el límite de INT UNSIGNED.
if ($stockNuevo > 4294967295) {
    throw new InvalidArgumentException(
        'Las existencias superan el máximo permitido para «' .
        $productos[$productoId]['nombre'] . '».'
    );
}

// Registrar solamente el movimiento correspondiente a la diferencia.
if ($diferencia > 0) {

    // Se agregaron unidades a la entrada.
    $stmtMovimiento->execute([
        'producto_id' => $productoId,
        'tipo' => 'ENTRADA',
        'entrada_id' => $entradaId,
        'cantidad' => $diferencia,
        'costo' => $costoNuevo,
        'stock_anterior' => $stockActual,
        'stock_nuevo' => $stockNuevo,
        'usuario_id' => $usuarioId
    ]);

} elseif ($diferencia < 0) {

    // Se redujeron unidades de la entrada original.
    $stmtMovimiento->execute([
        'producto_id' => $productoId,
        'tipo' => 'ANULACION',
        'entrada_id' => $entradaId,
        'cantidad' => abs($diferencia),
        'costo' => $costoAnterior,
        'stock_anterior' => $stockActual,
        'stock_nuevo' => $stockNuevo,
        'usuario_id' => $usuarioId
    ]);
}

// Guardar el nuevo detalle de la entrada.
if ($cantidadNueva > 0) {
    $stmtInsertarDetalle->execute([
        'entrada_id' => $entradaId,
        'producto_id' => $productoId,
        'cantidad' => $cantidadNueva,
        'precio' => $costoNuevo
    ]);

    $totalProductos++;
    $totalUnidades += $cantidadNueva;
    $totalCompra += $cantidadNueva * $costoNuevo;
}

// Guardar las existencias resultantes.
$stmtActualizarStock->execute([
    'stock' => $stockNuevo,
    'id' => $productoId
]);

        }

        // Actualizar el precio de compra según la última entrada activa.
        $stmtUltimoPrecio = $pdo->prepare(
            "SELECT de.precio_unitario
             FROM detalle_entradas de
             INNER JOIN entradas e ON e.id = de.entrada_id
             WHERE de.producto_id = :producto_id
               AND e.estado = 'ACTIVA'
             ORDER BY e.fecha DESC, e.id DESC, de.id DESC
             LIMIT 1"
        );

        $stmtActualizarPrecio = $pdo->prepare(
            "UPDATE productos
             SET precio_compra = :precio
             WHERE id = :id"
        );

        foreach ($productosIds as $productoId) {
            $stmtUltimoPrecio->execute(['producto_id' => $productoId]);
            $ultimoPrecio = $stmtUltimoPrecio->fetchColumn();

            if ($ultimoPrecio !== false) {
                $stmtActualizarPrecio->execute([
                    'precio' => $ultimoPrecio,
                    'id' => $productoId
                ]);
            }
        }

        // Registrar la modificación en la bitácora.
        registrarBitacora(
            $pdo,
            $usuarioId,
            'entradas',
            'editar',
            $entradaId,
            'Se modificó una entrada de inventario.',
            [
                'proveedor' => $proveedor['nombre'],
                'productos' => $totalProductos,
                'unidades' => $totalUnidades,
                'total' => round($totalCompra, 2)
            ]
        );

        $pdo->commit();

        return [
            'entrada_id' => $entradaId,
            'productos' => $totalProductos,
            'unidades' => $totalUnidades,
            'total' => round($totalCompra, 2)
        ];

    } catch (Throwable $ex) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $ex;
    }
}

