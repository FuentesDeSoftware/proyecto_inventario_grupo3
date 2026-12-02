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
    $volverFormulario = 'proveedores.php?accion=' . ($id > 0 ? 'editar&id=' . $id : 'nuevo');

    if ($accion === 'guardar') {
        $datos = [
            'nombre'    => trim($_POST['nombre'] ?? ''),
            'contacto'  => trim($_POST['contacto'] ?? '') ?: null,
            'telefono'  => trim($_POST['telefono'] ?? '') ?: null,
            'correo'    => trim($_POST['correo'] ?? '') ?: null,
            'direccion' => trim($_POST['direccion'] ?? '') ?: null,
        ];

        if ($datos['nombre'] === '') {
            guardarFlash('error', 'El nombre del proveedor es obligatorio.');
            redirigir($volverFormulario);
        }
        if ($datos['correo'] !== null && !filter_var($datos['correo'], FILTER_VALIDATE_EMAIL)) {
            guardarFlash('error', 'El correo no es válido.');
            redirigir($volverFormulario);
        }

        try {
            if ($id > 0) {
                $stmt = $pdo->prepare(
                    'UPDATE proveedores SET nombre = :nombre, contacto = :contacto, telefono = :telefono,
                            correo = :correo, direccion = :direccion
                     WHERE id = :id'
                );
                $stmt->execute($datos + ['id' => $id]);
                guardarFlash('exito', 'Proveedor actualizado.');
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO proveedores (nombre, contacto, telefono, correo, direccion)
                     VALUES (:nombre, :contacto, :telefono, :correo, :direccion)'
                );
                $stmt->execute($datos);
                guardarFlash('exito', 'Proveedor creado.');
            }
        } catch (PDOException $ex) {
            if ($ex->getCode() !== '23000') {
                throw $ex;
            }
            guardarFlash('error', 'Ya existe un proveedor con ese nombre.');
            redirigir($volverFormulario);
        }
        redirigir('proveedores.php');
    }

    if ($accion === 'desactivar' || $accion === 'activar') {
        $stmt = $pdo->prepare('UPDATE proveedores SET activo = :activo WHERE id = :id');
        $stmt->execute(['activo' => $accion === 'activar' ? 1 : 0, 'id' => $id]);
        guardarFlash('exito', $accion === 'activar' ? 'Proveedor activado.' : 'Proveedor desactivado.');
        redirigir('proveedores.php');
    }

    redirigir('proveedores.php');
}

// ---- Vista ----
$accionVista = $_GET['accion'] ?? 'listar';
$registro = ['id' => 0, 'nombre' => '', 'contacto' => '', 'telefono' => '', 'correo' => '', 'direccion' => ''];

if ($accionVista === 'editar') {
    $stmt = $pdo->prepare('SELECT * FROM proveedores WHERE id = :id');
    $stmt->execute(['id' => (int) ($_GET['id'] ?? 0)]);
    $registro = $stmt->fetch() ?: redirigir('proveedores.php');
}

$filtro = $_GET['estado'] ?? 'todos';
$condicion = match ($filtro) {
    'activos'   => 'WHERE activo = 1',
    'inactivos' => 'WHERE activo = 0',
    default     => '',
};
$proveedores = $pdo->query("SELECT * FROM proveedores {$condicion} ORDER BY nombre")->fetchAll();

$tituloPagina = 'Proveedores';
$paginaActiva = 'proveedores';
require __DIR__ . '/../app/views/layout_inicio.php';
?>

<?php if (esAdmin() && in_array($accionVista, ['nuevo', 'editar'], true)): ?>
    <div class="card shadow-sm mb-4">
        <div class="card-header fw-semibold"><?= $registro['id'] ? 'Editar proveedor' : 'Nuevo proveedor' ?></div>
        <div class="card-body">
            <form method="POST" class="row g-3">
                <input type="hidden" name="csrf_token" value="<?= e(tokenCsrf()) ?>">
                <input type="hidden" name="accion" value="guardar">
                <input type="hidden" name="id" value="<?= (int) $registro['id'] ?>">

                <div class="col-md-6">
                    <label for="nombre" class="form-label">Nombre / Empresa *</label>
                    <input type="text" id="nombre" name="nombre" class="form-control" maxlength="120" required value="<?= e($registro['nombre']) ?>">
                </div>
                <div class="col-md-6">
                    <label for="contacto" class="form-label">Persona de contacto</label>
                    <input type="text" id="contacto" name="contacto" class="form-control" maxlength="100" value="<?= e($registro['contacto']) ?>">
                </div>
                <div class="col-md-4">
                    <label for="telefono" class="form-label">Teléfono</label>
                    <input type="text" id="telefono" name="telefono" class="form-control" maxlength="30" value="<?= e($registro['telefono']) ?>">
                </div>
                <div class="col-md-8">
                    <label for="correo" class="form-label">Correo</label>
                    <input type="email" id="correo" name="correo" class="form-control" maxlength="120" value="<?= e($registro['correo']) ?>">
                </div>
                <div class="col-12">
                    <label for="direccion" class="form-label">Dirección</label>
                    <input type="text" id="direccion" name="direccion" class="form-control" maxlength="255" value="<?= e($registro['direccion']) ?>">
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Guardar</button>
                    <a href="proveedores.php" class="btn btn-outline-secondary">Cancelar</a>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<div class="card shadow-sm">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
            <form method="GET">
                <label for="estado" class="form-label small text-secondary mb-1">Estado</label>
                <select id="estado" name="estado" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="todos" <?= $filtro === 'todos' ? 'selected' : '' ?>>Todos</option>
                    <option value="activos" <?= $filtro === 'activos' ? 'selected' : '' ?>>Activos</option>
                    <option value="inactivos" <?= $filtro === 'inactivos' ? 'selected' : '' ?>>Inactivos</option>
                </select>
            </form>
            <?php if (esAdmin()): ?>
                <a href="proveedores.php?accion=nuevo" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Nuevo proveedor</a>
            <?php endif; ?>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle tabla-catalogo mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Nombre</th>
                        <th>Contacto</th>
                        <th>Teléfono</th>
                        <th>Correo</th>
                        <th>Dirección</th>
                        <th>Estado</th>
                        <?php if (esAdmin()): ?><th class="text-end">Acciones</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($proveedores as $p): ?>
                    <tr class="<?= $p['activo'] ? '' : 'text-body-secondary' ?>">
                        <td><?= e($p['nombre']) ?></td>
                        <td><?= e($p['contacto'] ?? '') ?></td>
                        <td><?= e($p['telefono'] ?? '') ?></td>
                        <td><?= e($p['correo'] ?? '') ?></td>
                        <td><?= e($p['direccion'] ?? '') ?></td>
                        <td><span class="badge <?= $p['activo'] ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= $p['activo'] ? 'Activo' : 'Inactivo' ?></span></td>
                        <?php if (esAdmin()): ?>
                            <td class="text-end">
                                <form method="POST" class="d-inline-flex gap-1" onsubmit="return confirm('¿Seguro?')">
                                    <a href="proveedores.php?accion=editar&id=<?= (int) $p['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i> Editar</a>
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
                <?php if (!$proveedores): ?>
                    <tr><td colspan="7" class="text-center text-secondary py-4">No hay proveedores.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php
require __DIR__ . '/../app/views/layout_fin.php';
/* ===== FIN: Código hecho por Julio ===== */
