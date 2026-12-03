<?php
/* ===== INICIO: Código hecho por Jenisse ===== */
// Tabla de bitácora reutilizada en ventas.php y salidas.php (pestaña "Bitácora").
// Variables esperadas:
//   $paginaBitacora    'ventas.php' | 'salidas.php'
//   $registrosBitacora resultado de consultarBitacora()
//   $usuariosBitacora  resultado de usuariosEnBitacora()
//   $filtroBitacora    ['usuario_id' => int, 'desde' => string, 'hasta' => string]
?>
<form method="GET" action="<?= e($paginaBitacora) ?>#historial" class="row g-2 align-items-end mb-3">
    <input type="hidden" name="vista" value="bitacora">
    <div class="col-auto">
        <label for="b-usuario" class="form-label small text-secondary mb-1">Usuario</label>
        <select id="b-usuario" name="b_usuario" class="form-select form-select-sm">
            <option value="">Todos</option>
            <?php foreach ($usuariosBitacora as $u): ?>
                <option value="<?= (int) $u['id'] ?>" <?= (int) $u['id'] === (int) $filtroBitacora['usuario_id'] ? 'selected' : '' ?>><?= e($u['nombre']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-auto">
        <label for="b-desde" class="form-label small text-secondary mb-1">Desde</label>
        <input type="date" id="b-desde" name="b_desde" class="form-control form-control-sm" value="<?= e($filtroBitacora['desde']) ?>">
    </div>
    <div class="col-auto">
        <label for="b-hasta" class="form-label small text-secondary mb-1">Hasta</label>
        <input type="date" id="b-hasta" name="b_hasta" class="form-control form-control-sm" value="<?= e($filtroBitacora['hasta']) ?>">
    </div>
    <div class="col-auto">
        <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-search"></i> Filtrar</button>
        <a href="<?= e($paginaBitacora) ?>?vista=bitacora#historial" class="btn btn-sm btn-link">Limpiar</a>
    </div>
</form>

<div class="table-responsive">
    <table class="table table-hover align-middle tabla-catalogo mb-0">
        <thead class="table-light">
            <tr>
                <th>Fecha y hora</th>
                <th>Usuario</th>
                <th>Acción</th>
                <th>Descripción</th>
                <th class="text-end"></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($registrosBitacora as $b): ?>
            <tr>
                <td class="text-nowrap"><?= e(date('d/m/Y H:i:s', strtotime($b['creado_en']))) ?></td>
                <td class="text-nowrap">
                    <?= e($b['usuario']) ?>
                    <span class="d-block"><span class="badge text-bg-light border"><?= e($b['rol']) ?></span> <span class="small text-secondary"><?= e($b['login']) ?></span></span>
                </td>
                <td><span class="badge text-bg-primary"><?= e(ACCIONES_BITACORA[$b['accion']] ?? $b['accion']) ?></span></td>
                <td class="small"><?= e($b['descripcion']) ?></td>
                <td class="text-end">
                    <button type="button" class="btn btn-sm btn-outline-secondary ver-bitacora"
                            data-fecha="<?= e(date('d/m/Y H:i:s', strtotime($b['creado_en']))) ?>"
                            data-usuario="<?= e($b['usuario'] . ' (' . $b['rol'] . ')') ?>"
                            data-accion="<?= e(ACCIONES_BITACORA[$b['accion']] ?? $b['accion']) ?>"
                            data-descripcion="<?= e($b['descripcion']) ?>"
                            data-detalle="<?= e($b['detalle'] ?? '{}') ?>">
                        <i class="bi bi-eye"></i> Detalle
                    </button>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$registrosBitacora): ?>
            <tr><td colspan="5" class="text-center text-secondary py-4">No hay operaciones registradas en la bitácora.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Ventana con el detalle de una operación de la bitácora -->
<div class="modal fade" id="modal-bitacora" tabindex="-1" aria-labelledby="modal-bitacora-titulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="modal-bitacora-titulo"><i class="bi bi-journal-text me-2"></i>Detalle de la operación</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" id="bitacora-contenido"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>
<?php /* ===== FIN: Código hecho por Jenisse ===== */ ?>
