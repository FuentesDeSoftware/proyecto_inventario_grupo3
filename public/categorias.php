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
        $nombre = trim($_POST['nombre'] ?? '');
        $descripcion = trim($_POST['descripcion'] ?? '');

        if ($nombre === '') {
            guardarFlash('error', 'El nombre de la categoría es obligatorio.');
            redirigir('categorias.php?accion=' . ($id > 0 ? 'editar&id=' . $id : 'nuevo'));
        }

        try {
            if ($id > 0) {
                $stmt = $pdo->prepare('UPDATE categorias SET nombre = :nombre, descripcion = :descripcion WHERE id = :id');
                $stmt->execute(['nombre' => $nombre, 'descripcion' => $descripcion ?: null, 'id' => $id]);
                guardarFlash('exito', 'Categoría actualizada.');
            } else {
                $stmt = $pdo->prepare('INSERT INTO categorias (nombre, descripcion) VALUES (:nombre, :descripcion)');
                $stmt->execute(['nombre' => $nombre, 'descripcion' => $descripcion ?: null]);
                guardarFlash('exito', 'Categoría creada.');
            }
        } catch (PDOException $ex) {
            if ($ex->getCode() !== '23000') {
                throw $ex;
            }
            guardarFlash('error', 'Ya existe una categoría con ese nombre.');
            redirigir('categorias.php?accion=' . ($id > 0 ? 'editar&id=' . $id : 'nuevo'));
        }
        redirigir('categorias.php');
    }

    if ($accion === 'desactivar' || $accion === 'activar') {
        $stmt = $pdo->prepare('UPDATE categorias SET activo = :activo WHERE id = :id');
        $stmt->execute(['activo' => $accion === 'activar' ? 1 : 0, 'id' => $id]);
        guardarFlash('exito', $accion === 'activar' ? 'Categoría activada.' : 'Categoría desactivada.');
        redirigir('categorias.php');
    }

    redirigir('categorias.php');
}

// ---- Vista ----
$accionVista = $_GET['accion'] ?? 'listar';
$registro = ['id' => 0, 'nombre' => '', 'descripcion' => ''];

if ($accionVista === 'editar') {
    $stmt = $pdo->prepare('SELECT * FROM categorias WHERE id = :id');
    $stmt->execute(['id' => (int) ($_GET['id'] ?? 0)]);
    $registro = $stmt->fetch() ?: redirigir('categorias.php');
}

$filtro = $_GET['estado'] ?? 'todos';
$condicion = match ($filtro) {
    'activos'   => 'WHERE c.activo = 1',
    'inactivos' => 'WHERE c.activo = 0',
    default     => '',
};
$categorias = $pdo->query(
    "SELECT c.*, (SELECT COUNT(*) FROM productos p WHERE p.categoria_id = c.id) AS total_productos
     FROM categorias c {$condicion} ORDER BY c.nombre"
)->fetchAll();

$tituloPagina = 'Categorías';
$paginaActiva = 'categorias';
require __DIR__ . '/../app/views/layout_inicio.php';
?>

<?php if (esAdmin() && in_array($accionVista, ['nuevo', 'editar'], true)): ?>
    <div class="card shadow-sm mb-4">
        <div class="card-header fw-semibold"><?= $registro['id'] ? 'Editar categoría' : 'Nueva categoría' ?></div>
        <div class="card-body">
            <form method="POST" class="row g-3">
                <input type="hidden" name="csrf_token" value="<?= e(tokenCsrf()) ?>">
                <input type="hidden" name="accion" value="guardar">
                <input type="hidden" name="id" value="<?= (int) $registro['id'] ?>">

                <div class="col-md-4">
                    <label for="nombre" class="form-label">Nombre *</label>
                    <input type="text" id="nombre" name="nombre" class="form-control" maxlength="80" required value="<?= e($registro['nombre']) ?>">
                </div>
                <div class="col-md-8">
                    <label for="descripcion" class="form-label">Descripción</label>
                    <input type="text" id="descripcion" name="descripcion" class="form-control" maxlength="255" value="<?= e($registro['descripcion']) ?>">
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Guardar</button>
                    <a href="categorias.php" class="btn btn-outline-secondary">Cancelar</a>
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
                <a href="categorias.php?accion=nuevo" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Nueva categoría</a>
            <?php endif; ?>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle tabla-catalogo mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Nombre</th>
                        <th>Descripción</th>
                        <th class="text-end">Productos</th>
                        <th>Estado</th>
                        <?php if (esAdmin()): ?><th class="text-end">Acciones</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($categorias as $c): ?>
                    <tr class="<?= $c['activo'] ? '' : 'text-body-secondary' ?>">
                        <td><?= e($c['nombre']) ?></td>
                        <td><?= e($c['descripcion'] ?? '') ?></td>
                        <td class="text-end"><?= (int) $c['total_productos'] ?></td>
                        <td><span class="badge <?= $c['activo'] ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= $c['activo'] ? 'Activo' : 'Inactivo' ?></span></td>
                        <?php if (esAdmin()): ?>
                            <td class="text-end">
                                <form method="POST" class="d-inline-flex gap-1" onsubmit="return confirm('¿Seguro?')">
                                    <a href="categorias.php?accion=editar&id=<?= (int) $c['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i> Editar</a>
                                    <input type="hidden" name="csrf_token" value="<?= e(tokenCsrf()) ?>">
                                    <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                                    <?php if ($c['activo']): ?>
                                        <button name="accion" value="desactivar" class="btn btn-sm btn-outline-danger"><i class="bi bi-slash-circle"></i> Desactivar</button>
                                    <?php else: ?>
                                        <button name="accion" value="activar" class="btn btn-sm btn-outline-success"><i class="bi bi-check-circle"></i> Activar</button>
                                    <?php endif; ?>
                                </form>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$categorias): ?>
                    <tr><td colspan="5" class="text-center text-secondary py-4">No hay categorías.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php
require __DIR__ . '/../app/views/layout_fin.php';
/* ===== FIN: Código hecho por Julio ===== */
