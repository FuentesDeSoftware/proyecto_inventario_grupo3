<?php

/* ===== INICIO: Código hecho por Jenisse ===== */

declare(strict_types=1);

require_once __DIR__ . '/Inventario.php';

// Honduras: los precios de venta ya incluyen el ISV (Impuesto Sobre Ventas) del 15%.
const ISV = 0.15;

// Separa un total con ISV incluido en [subtotal sin ISV, ISV].
function desglosarIsv(float $total): array
{
    $sinIsv = round($total / (1 + ISV), 2);
    return [$sinIsv, round($total - $sinIsv, 2)];
}

const METODOS_PAGO = ['efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta'];

// Formato de dinero en Lempiras: L 1,234.56
function lempiras(float|string $monto): string
{
    return 'L ' . number_format((float) $monto, 2);
}

// RTN hondureño: 14 dígitos (se aceptan guiones o espacios, p. ej. 0801-1999-123456).
// Devuelve los 14 dígitos, null si está vacío (Consumidor Final) o lanza error si no es válido.
function normalizarRtn(string $rtn): ?string
{
    $digitos = preg_replace('/[\s-]/', '', $rtn);
    if ($digitos === '') {
        return null;
    }
    if (!preg_match('/^[0-9]{14}$/', $digitos)) {
        throw new InvalidArgumentException('El RTN debe tener 14 dígitos (ej.: 0801-1999-123456). Déjalo vacío para Consumidor Final.');
    }
    return $digitos;
}

// Muestra el RTN como 0801-1999-123456.
function formatoRtn(?string $rtn): string
{
    return $rtn ? substr($rtn, 0, 4) . '-' . substr($rtn, 4, 4) . '-' . substr($rtn, 8) : 'Consumidor Final';
}

/**
 * Convierte lo que manda el formulario (items[i][producto_id], items[i][cantidad])
 * en [producto_id => cantidad], juntando líneas repetidas del mismo producto.
 */
function normalizarItemsVenta(mixed $items): array
{
    if (!is_array($items)) {
        return [];
    }
    $carrito = [];
    foreach ($items as $item) {
        if (!is_array($item)) {
            throw new InvalidArgumentException('El carrito no es válido.');
        }
        $productoId = filter_var($item['producto_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $cantidad = filter_var($item['cantidad'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($productoId === false) {
            throw new InvalidArgumentException('El carrito tiene un producto no válido.');
        }
        if ($cantidad === false) {
            throw new InvalidArgumentException('Cada cantidad debe ser un número entero mayor que cero.');
        }
        $carrito[$productoId] = ($carrito[$productoId] ?? 0) + $cantidad;
    }
    return $carrito;
}

/**
 * Registra la venta completa en una transacción: si una línea falla, no se guarda nada.
 * $carrito = [producto_id => cantidad] (ver normalizarItemsVenta).
 * Devuelve ['venta_id' => int, 'alertas' => string[]].
 */
function registrarVenta(PDO $pdo, array $carrito, int $usuarioId, string $cliente, string $rtn, string $metodoPago, float $efectivo): array
{
    if (!$carrito) {
        throw new InvalidArgumentException('Agrega al menos un producto a la venta.');
    }
    $cliente = $cliente !== '' ? $cliente : 'Consumidor Final';
    $rtn = normalizarRtn($rtn);
    if (!array_key_exists($metodoPago, METODOS_PAGO)) {
        throw new InvalidArgumentException('Selecciona un método de pago válido.');
    }

    $pdo->beginTransaction();
    try {
        // Bloquea todas las filas en orden de id para que dos ventas simultáneas no se traben ni descuenten el mismo stock.
        $ids = array_keys($carrito);
        sort($ids);
        $marcadores = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare(
            "SELECT id, nombre, stock_actual, stock_minimo, precio_venta, activo
             FROM productos WHERE id IN ({$marcadores}) ORDER BY id FOR UPDATE"
        );
        $stmt->execute($ids);
        $productos = [];
        foreach ($stmt->fetchAll() as $fila) {
            $productos[(int) $fila['id']] = $fila;
        }

        // Validar todas las líneas antes de tocar el stock. Los montos se calculan en centavos.
        $lineas = [];
        $totalCentavos = 0;
        foreach ($carrito as $productoId => $cantidad) {
            $producto = $productos[$productoId] ?? null;
            if ($producto === null || !(int) $producto['activo']) {
                throw new InvalidArgumentException('Uno de los productos del carrito ya no está disponible.');
            }
            $stock = (int) $producto['stock_actual'];
            if ($cantidad > $stock) {
                throw new InvalidArgumentException(
                    $stock === 0
                        ? "«{$producto['nombre']}» no tiene existencias."
                        : "La venta supera el stock: solo hay {$stock} unidades de «{$producto['nombre']}»."
                );
            }
            // El precio siempre se toma de la base de datos, nunca del navegador.
            $precioCentavos = (int) round((float) $producto['precio_venta'] * 100);
            $subtotalCentavos = $precioCentavos * $cantidad;
            $totalCentavos += $subtotalCentavos;
            $lineas[] = [
                'producto_id' => $productoId,
                'nombre'      => $producto['nombre'],
                'cantidad'    => $cantidad,
                'precio'      => $precioCentavos / 100,
                'subtotal'    => $subtotalCentavos / 100,
                'stock'       => $stock,
                'minimo'      => (int) $producto['stock_minimo'],
            ];
        }

        if ($totalCentavos <= 0) {
            throw new InvalidArgumentException('El total de la venta debe ser mayor que cero.');
        }
        $total = $totalCentavos / 100;
        // Con tarjeta se cobra el total exacto: no se pide efectivo ni hay cambio.
        $efectivoCentavos = $metodoPago === 'tarjeta' ? $totalCentavos : (int) round($efectivo * 100);
        if ($efectivoCentavos < $totalCentavos) {
            throw new InvalidArgumentException('El efectivo recibido (' . lempiras($efectivo) . ') no cubre el total (' . lempiras($total) . ').');
        }
        [$sinIsv, $isv] = desglosarIsv($total);

        $stmt = $pdo->prepare(
            'INSERT INTO ventas (usuario_id, cliente, rtn, total, subtotal_sin_isv, isv, metodo_pago, efectivo, cambio)
             VALUES (:usuario_id, :cliente, :rtn, :total, :sin_isv, :isv, :metodo_pago, :efectivo, :cambio)'
        );
        $stmt->execute([
            'usuario_id' => $usuarioId,
            'cliente'    => $cliente,
            'rtn'        => $rtn,
            'total'      => $total,
            'sin_isv'    => $sinIsv,
            'isv'        => $isv,
            'metodo_pago' => $metodoPago,
            'efectivo'   => $efectivoCentavos / 100,
            'cambio'     => ($efectivoCentavos - $totalCentavos) / 100,
        ]);
        $ventaId = (int) $pdo->lastInsertId();

        $descontar = $pdo->prepare(
            'UPDATE productos SET stock_actual = stock_actual - :cantidad
             WHERE id = :id AND stock_actual >= :cantidad_min'
        );
        $insertarDetalle = $pdo->prepare(
            'INSERT INTO venta_detalle (venta_id, producto_id, cantidad, precio_unitario, subtotal, stock_anterior, stock_resultante)
             VALUES (:venta_id, :producto_id, :cantidad, :precio, :subtotal, :stock_anterior, :stock_resultante)'
        );
        $alertas = [];
        $lineasBitacora = [];
        foreach ($lineas as $l) {
            // Segunda barrera: la condición del WHERE impide dejar el stock negativo.
            $descontar->execute(['cantidad' => $l['cantidad'], 'id' => $l['producto_id'], 'cantidad_min' => $l['cantidad']]);
            if ($descontar->rowCount() !== 1) {
                throw new InvalidArgumentException("No hay stock suficiente de «{$l['nombre']}».");
            }
            $resultante = $l['stock'] - $l['cantidad'];
            $insertarDetalle->execute([
                'venta_id'         => $ventaId,
                'producto_id'      => $l['producto_id'],
                'cantidad'         => $l['cantidad'],
                'precio'           => $l['precio'],
                'subtotal'         => $l['subtotal'],
                'stock_anterior'   => $l['stock'],
                'stock_resultante' => $resultante,
            ]);
            $alerta = mensajeAlertaStock($l['nombre'], $resultante, $l['minimo']);
            if ($alerta !== null) {
                $alertas[] = $alerta;
            }
            $lineasBitacora[] = [
                'producto'         => $l['nombre'],
                'cantidad'         => $l['cantidad'],
                'precio'           => $l['precio'],
                'subtotal'         => $l['subtotal'],
                'stock_anterior'   => $l['stock'],
                'stock_resultante' => $resultante,
            ];
        }

        // Bitácora dentro de la misma transacción: no puede quedar una venta sin su registro.
        $numero = str_pad((string) $ventaId, 6, '0', STR_PAD_LEFT);
        $articulos = array_sum(array_column($lineas, 'cantidad'));
        registrarBitacora(
            $pdo,
            $usuarioId,
            'ventas',
            'registrar_venta',
            $ventaId,
            "Venta #{$numero} · {$articulos} artículo(s) · Total " . lempiras($total)
                . ' · ' . METODOS_PAGO[$metodoPago] . " · Cliente: {$cliente}" . ($rtn ? ' (RTN ' . formatoRtn($rtn) . ')' : ''),
            [
                'metodo_pago' => METODOS_PAGO[$metodoPago],
                'total'       => $total,
                'efectivo'    => $efectivoCentavos / 100,
                'cambio'      => ($efectivoCentavos - $totalCentavos) / 100,
                'cliente'     => $cliente,
                'rtn'         => $rtn ? formatoRtn($rtn) : 'Consumidor Final',
                'lineas'      => $lineasBitacora,
            ]
        );

        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }

    return ['venta_id' => $ventaId, 'alertas' => $alertas];
}

/* ===== FIN: Código hecho por Jenisse ===== */
