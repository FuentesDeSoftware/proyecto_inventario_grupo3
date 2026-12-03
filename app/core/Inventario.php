<?php

/* ===== INICIO: Código hecho por Jenisse ===== */

declare(strict_types=1);

require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/Bitacora.php';

// Las ventas NO son salidas: se registran en ventas.php (app/core/Ventas.php).
const TIPOS_SALIDA = [
    'danado'   => 'Producto dañado',
    'devuelto' => 'Producto devuelto',
];

const COLORES_TIPO_SALIDA = [
    'danado'   => 'text-bg-danger',
    'devuelto' => 'text-bg-secondary',
];

// Devuelve [clave, texto, clase del badge] según el stock del producto.
function estadoStock(int $actual, int $minimo, int $maximo): array
{
    return match (true) {
        $actual === 0                   => ['agotado', 'Agotado', 'text-bg-danger'],
        $actual < $minimo               => ['bajo', 'Bajo mínimo', 'text-bg-danger'],
        $actual === $minimo             => ['minimo', 'En mínimo', 'text-bg-warning'],
        $maximo > 0 && $actual > $maximo => ['exceso', 'Sobre máximo', 'text-bg-info'],
        default                         => ['normal', 'Normal', 'text-bg-success'],
    };
}

// Administrador y Despacho registran salidas y ventas; Supervisor solo consulta.
function puedeRegistrarSalidas(): bool
{
    return in_array(usuarioActual()['rol'] ?? '', ['Administrador', 'Despacho'], true);
}

function requerirPermisoSalidas(): void
{
    if (!puedeRegistrarSalidas()) {
        http_response_code(403);
        exit('Acceso denegado: tu rol no puede registrar salidas ni ventas.');
    }
}

/**
 * Registra una salida y descuenta el stock en una sola transacción.
 * Lanza InvalidArgumentException con un mensaje para el usuario si algo no es válido.
 */
function registrarSalida(PDO $pdo, int $productoId, string $tipo, int $cantidad, ?string $observacion, int $usuarioId): array
{
    // Validaciones que no necesitan la base de datos.
    if (!array_key_exists($tipo, TIPOS_SALIDA)) {
        throw new InvalidArgumentException('Selecciona un tipo de salida válido.');
    }
    if ($cantidad <= 0) {
        throw new InvalidArgumentException('La cantidad debe ser un número entero mayor que cero.');
    }
    if ($observacion === null || $observacion === '') {
        throw new InvalidArgumentException('Indica el motivo (observación) del retiro.');
    }

    $pdo->beginTransaction();
    try {
        // FOR UPDATE bloquea la fila: dos salidas simultáneas no pueden descontar el mismo stock.
        $stmt = $pdo->prepare(
            'SELECT id, nombre, stock_actual, stock_minimo, activo
             FROM productos WHERE id = :id FOR UPDATE'
        );
        $stmt->execute(['id' => $productoId]);
        $producto = $stmt->fetch();

        if (!$producto || !(int) $producto['activo']) {
            throw new InvalidArgumentException('Selecciona un producto activo.');
        }

        $stockAnterior = (int) $producto['stock_actual'];
        if ($stockAnterior === 0) {
            throw new InvalidArgumentException("«{$producto['nombre']}» no tiene existencias.");
        }
        if ($cantidad > $stockAnterior) {
            throw new InvalidArgumentException(
                "La salida supera el stock: solo hay {$stockAnterior} unidades disponibles de «{$producto['nombre']}»."
            );
        }

        // Segunda barrera: la condición del WHERE impide dejar el stock negativo.
        $stmt = $pdo->prepare(
            'UPDATE productos SET stock_actual = stock_actual - :cantidad
             WHERE id = :id AND stock_actual >= :cantidad_min'
        );
        $stmt->execute(['cantidad' => $cantidad, 'id' => $productoId, 'cantidad_min' => $cantidad]);
        if ($stmt->rowCount() !== 1) {
            throw new InvalidArgumentException('No hay stock suficiente para esta salida.');
        }

        $stockResultante = $stockAnterior - $cantidad;
        $stmt = $pdo->prepare(
            'INSERT INTO salidas (producto_id, usuario_id, tipo, cantidad,
                                  stock_anterior, stock_resultante, observacion)
             VALUES (:producto_id, :usuario_id, :tipo, :cantidad,
                     :stock_anterior, :stock_resultante, :observacion)'
        );
        $stmt->execute([
            'producto_id'      => $productoId,
            'usuario_id'       => $usuarioId,
            'tipo'             => $tipo,
            'cantidad'         => $cantidad,
            'stock_anterior'   => $stockAnterior,
            'stock_resultante' => $stockResultante,
            'observacion'      => $observacion,
        ]);
        $salidaId = (int) $pdo->lastInsertId();

        // Bitácora dentro de la misma transacción: no puede quedar un retiro sin su registro.
        registrarBitacora(
            $pdo,
            $usuarioId,
            'salidas',
            'registrar_retiro',
            $salidaId,
            "Retiro #{$salidaId} · " . TIPOS_SALIDA[$tipo] . " · {$cantidad} × {$producto['nombre']}"
                . " · Stock {$stockAnterior} → {$stockResultante} · Motivo: {$observacion}",
            [
                'tipo'     => TIPOS_SALIDA[$tipo],
                'motivo'   => $observacion,
                'lineas'   => [[
                    'producto'         => $producto['nombre'],
                    'cantidad'         => $cantidad,
                    'stock_anterior'   => $stockAnterior,
                    'stock_resultante' => $stockResultante,
                ]],
            ]
        );

        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }

    return [
        'producto'         => $producto['nombre'],
        'stock_resultante' => $stockResultante,
        'stock_minimo'     => (int) $producto['stock_minimo'],
    ];
}

// Texto de alerta cuando el producto queda en el mínimo o por debajo; null si está bien.
function mensajeAlertaStock(string $producto, int $stock, int $minimo): ?string
{
    return match (true) {
        $stock === 0      => "«{$producto}» quedó AGOTADO (0 unidades). Hay que reabastecerlo.",
        $stock < $minimo  => "«{$producto}» quedó en {$stock} unidades, por debajo del stock mínimo ({$minimo}).",
        $stock === $minimo => "«{$producto}» quedó en {$stock} unidades, justo en el stock mínimo.",
        default           => null,
    };
}

/* ===== FIN: Código hecho por Jenisse ===== */
