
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
        throw new InvalidArgumentException('Debes seleccionar un proveedor.');
    }

    if (count($detalles) === 0) {
        throw new InvalidArgumentException('Debes agregar al menos un producto.');
    }

    if ($numeroDocumento !== null && mb_strlen($numeroDocumento) > 80) {
        throw new InvalidArgumentException('El número de documento no puede superar 80 caracteres.');
    }

    if ($observacion !== null && mb_strlen($observacion) > 255) {
        throw new InvalidArgumentException('La observación no puede superar 255 caracteres.');
    }

    $productosRepetidos = [];

    foreach ($detalles as $detalle) {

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
            throw new InvalidArgumentException('Selecciona un producto válido.');
        }

        if (!$cantidad) {
            throw new InvalidArgumentException('Las cantidades deben ser números enteros mayores que cero.');
        }

        if (!is_numeric($precio) || (float) $precio < 0) {
            throw new InvalidArgumentException('El precio de compra debe ser un número igual o mayor que cero.');
        }

        if (isset($productosRepetidos[$productoId])) {
            throw new InvalidArgumentException('No agregues el mismo producto dos veces. Modifica su cantidad en una sola fila.');
        }

        $productosRepetidos[$productoId] = true;
    }
}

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
