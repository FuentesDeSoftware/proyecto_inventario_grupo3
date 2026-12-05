<?php
/* ===== INICIO: Código hecho por Julio ===== */
// Variables esperadas: $tituloPagina, $paginaActiva ('inicio'|'categorias'|'proveedores'|'productos'|'existencias'|'salidas')
$usuarioMenu = usuarioActual();
$opcionesMenu = [
    'inicio'      => ['Inicio', 'index.php', 'bi-house'],
    // Agregado por Lisy: módulo de Dashboard y Reportes
    'dashboard'   => ['Dashboard', 'dashboard.php', 'bi-speedometer2'],
    'reportes'    => ['Reportes', 'reportes.php', 'bi-file-earmark-bar-graph'],
    'categorias'  => ['Categorías', 'categorias.php', 'bi-grid'],
    'proveedores' => ['Proveedores', 'proveedores.php', 'bi-truck'],
    'productos'   => ['Productos', 'productos.php', 'bi-box-seam'],
    // Agregado por Jenisse: módulo de salidas y existencias
    'existencias' => ['Existencias', 'existencias.php', 'bi-clipboard-data'],
    'ventas'      => ['Ventas', 'ventas.php', 'bi-cart'],
    'salidas'     => ['Salidas', 'salidas.php', 'bi-box-arrow-up'],
    'entradas' => ['Entradas', 'entradas.php', 'bi-box-arrow-in-down'],
];
/*agregado por Gerson*/
// El Supervisor únicamente puede visualizar el Dashboard.
if (($usuarioMenu['rol'] ?? '') === 'Supervisor') {
    $opcionesMenu = [
        'dashboard' => $opcionesMenu['dashboard']
    ];
}/*agregado por Gerson*/
$flash = tomarFlash();
$clasesAlerta = ['exito' => 'success', 'error' => 'danger'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($tituloPagina) ?> — Inventario TechStore</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="bg-body-tertiary">
<div class="d-flex flex-column flex-md-row min-vh-100">
    <aside class="menu-lateral d-flex flex-column bg-dark text-white p-3">
        <a href="index.php" class="d-flex align-items-center gap-2 mb-3 text-white text-decoration-none fs-5 fw-semibold">
            <i class="bi bi-cpu bg-primary rounded-3 px-2 py-1"></i>
            Inventario TechStore
        </a>
        <hr class="my-2">

        <ul class="nav nav-pills flex-row flex-md-column gap-1 mb-auto">
            <?php foreach ($opcionesMenu as $clave => [$texto, $url, $icono]): ?>
                <li class="nav-item">
                    <a href="<?= e($url) ?>" class="nav-link <?= $clave === $paginaActiva ? 'active' : 'text-white' ?>">
                        <i class="bi <?= e($icono) ?> me-2"></i><?= e($texto) ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>

        <hr>
        <div>
            <div class="fw-semibold"><?= e($usuarioMenu['nombre']) ?></div>
            <span class="badge text-bg-primary mb-2"><?= e($usuarioMenu['rol']) ?></span>
            <form method="POST" action="login.php">
                <input type="hidden" name="accion" value="logout">
                <button type="submit" class="btn btn-outline-light btn-sm w-100">
                    <i class="bi bi-box-arrow-right me-1"></i>Cerrar sesión
                </button>
            </form>
        </div>
    </aside>

    <main class="flex-grow-1 p-3 p-md-4" style="min-width: 0;">
        <h1 class="h3 mb-4"><?= e($tituloPagina) ?></h1>
        <?php if ($flash !== null): ?>
            <div class="alert alert-<?= e($clasesAlerta[$flash['tipo']] ?? 'info') ?> alert-dismissible fade show" role="alert">
                <?= e($flash['texto']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
            </div>
        <?php endif; ?>
<?php /* ===== FIN: Código hecho por Julio ===== */ ?>
