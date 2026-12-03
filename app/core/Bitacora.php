<?php

/* ===== INICIO: Código hecho por Jenisse ===== */

declare(strict_types=1);

require_once __DIR__ . '/Auth.php';

const ACCIONES_BITACORA = [
    'registrar_venta'  => 'Registró venta',
    'registrar_retiro' => 'Registró retiro',
];

/**
 * Guarda una operación en la bitácora. Se llama DENTRO de la transacción de la operación,
 * antes del commit: si la bitácora falla, la operación completa se revierte.
 */
function registrarBitacora(PDO $pdo, int $usuarioId, string $modulo, string $accion, int $referenciaId, string $descripcion, array $detalle = []): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO bitacora (usuario_id, modulo, accion, referencia_id, descripcion, detalle)
         VALUES (:usuario_id, :modulo, :accion, :referencia_id, :descripcion, :detalle)'
    );
    $stmt->execute([
        'usuario_id'    => $usuarioId,
        'modulo'        => $modulo,
        'accion'        => $accion,
        'referencia_id' => $referenciaId,
        'descripcion'   => mb_substr($descripcion, 0, 500),
        'detalle'       => $detalle ? json_encode($detalle, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null,
    ]);
}

// Administrador y Supervisor pueden ver la bitácora; Despacho no.
function puedeVerBitacora(): bool
{
    return in_array(usuarioActual()['rol'] ?? '', ['Administrador', 'Supervisor'], true);
}

/**
 * Registros de la bitácora de un módulo, con filtros opcionales:
 * ['usuario_id' => int, 'desde' => 'Y-m-d', 'hasta' => 'Y-m-d'].
 */
function consultarBitacora(PDO $pdo, string $modulo, array $filtros = []): array
{
    $condiciones = ['b.modulo = :modulo'];
    $parametros = ['modulo' => $modulo];
    if (!empty($filtros['usuario_id'])) {
        $condiciones[] = 'b.usuario_id = :usuario_id';
        $parametros['usuario_id'] = (int) $filtros['usuario_id'];
    }
    if (!empty($filtros['desde']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filtros['desde'])) {
        $condiciones[] = 'b.creado_en >= :desde';
        $parametros['desde'] = $filtros['desde'] . ' 00:00:00';
    }
    if (!empty($filtros['hasta']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filtros['hasta'])) {
        $condiciones[] = 'b.creado_en <= :hasta';
        $parametros['hasta'] = $filtros['hasta'] . ' 23:59:59';
    }

    $stmt = $pdo->prepare(
        'SELECT b.*, u.nombre AS usuario, u.usuario AS login, r.nombre AS rol
         FROM bitacora b
         INNER JOIN usuarios u ON u.id = b.usuario_id
         INNER JOIN roles r ON r.id = u.rol_id
         WHERE ' . implode(' AND ', $condiciones) . '
         ORDER BY b.id DESC
         LIMIT 200'
    );
    $stmt->execute($parametros);
    return $stmt->fetchAll();
}

// Usuarios que aparecen en la bitácora del módulo (para el filtro).
function usuariosEnBitacora(PDO $pdo, string $modulo): array
{
    $stmt = $pdo->prepare(
        'SELECT DISTINCT u.id, u.nombre
         FROM bitacora b INNER JOIN usuarios u ON u.id = b.usuario_id
         WHERE b.modulo = :modulo ORDER BY u.nombre'
    );
    $stmt->execute(['modulo' => $modulo]);
    return $stmt->fetchAll();
}

/* ===== FIN: Código hecho por Jenisse ===== */
