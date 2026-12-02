<?php

/* ===== INICIO: Código hecho por Julio ===== */

declare(strict_types=1);

require_once __DIR__ . '/../app/core/Auth.php';

$usuario = requerirSesion();
$pdo = Conexion::conectar();

$resumen = $pdo->query(
    'SELECT
        (SELECT COUNT(*) FROM categorias WHERE activo = 1) AS categorias,
        (SELECT COUNT(*) FROM proveedores WHERE activo = 1) AS proveedores,
        (SELECT COUNT(*) FROM productos WHERE activo = 1) AS productos,
        (SELECT COUNT(*) FROM productos WHERE activo = 1 AND stock_actual < stock_minimo) AS stock_bajo'
)->fetch();

$tituloPagina = 'Inicio';
$paginaActiva = 'inicio';
require __DIR__ . '/../app/views/layout_inicio.php';
?>

<p class="text-secondary">Hola, <?= e($usuario['nombre']) ?>. Este es el resumen del inventario.</p>

<div class="row g-3">
    <div class="col-sm-6 col-xl-3">
        <a href="categorias.php?estado=activos" class="card tarjeta-dato shadow-sm text-decoration-none h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <i class="bi bi-grid fs-2 text-primary"></i>
                <div>
                    <div class="fs-2 fw-bold text-body"><?= (int) $resumen['categorias'] ?></div>
                    <div class="text-secondary">Categorías activas</div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-sm-6 col-xl-3">
        <a href="proveedores.php?estado=activos" class="card tarjeta-dato shadow-sm text-decoration-none h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <i class="bi bi-truck fs-2 text-primary"></i>
                <div>
                    <div class="fs-2 fw-bold text-body"><?= (int) $resumen['proveedores'] ?></div>
                    <div class="text-secondary">Proveedores activos</div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-sm-6 col-xl-3">
        <a href="productos.php?estado=activos" class="card tarjeta-dato shadow-sm text-decoration-none h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <i class="bi bi-box-seam fs-2 text-primary"></i>
                <div>
                    <div class="fs-2 fw-bold text-body"><?= (int) $resumen['productos'] ?></div>
                    <div class="text-secondary">Productos activos</div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-sm-6 col-xl-3">
        <a href="productos.php?estado=stock_bajo" class="card tarjeta-dato shadow-sm text-decoration-none h-100 <?= $resumen['stock_bajo'] > 0 ? 'border-warning bg-warning-subtle' : '' ?>">
            <div class="card-body d-flex align-items-center gap-3">
                <i class="bi bi-exclamation-triangle fs-2 text-warning"></i>
                <div>
                    <div class="fs-2 fw-bold text-body"><?= (int) $resumen['stock_bajo'] ?></div>
                    <div class="text-secondary">Productos con stock bajo</div>
                </div>
            </div>
        </a>
    </div>
</div>

<?php
require __DIR__ . '/../app/views/layout_fin.php';
/* ===== FIN: Código hecho por Julio ===== */
