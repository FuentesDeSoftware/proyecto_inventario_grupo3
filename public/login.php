<?php

declare(strict_types=1);

session_start();
require_once __DIR__ . '/../app/core/Conexion.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'logout') {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool) $params['secure'],
            (bool) $params['httponly']
        );
    }
    session_destroy();
    header('Location: login.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$mensaje = null;
$usuarioSesion = $_SESSION['usuario_login'] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? 'login') === 'login') {
    $token = $_POST['csrf_token'] ?? '';
    $usuarioInput = trim($_POST['usuario'] ?? '');
    $passwordInput = $_POST['password'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $mensaje = 'Token de seguridad no válido. Recarga la página.';
    } elseif ($usuarioInput === '' || $passwordInput === '') {
        $mensaje = 'Escribe tu usuario y contraseña.';
    } else {
        try {
            $pdo = Conexion::conectar();
            $sql = 'SELECT u.id, u.nombre, u.usuario, u.password, u.activo, r.nombre AS rol
                    FROM usuarios u
                    INNER JOIN roles r ON r.id = u.rol_id
                    WHERE u.usuario = :usuario
                    LIMIT 1';
            $stmt = $pdo->prepare($sql);
            $stmt->execute(['usuario' => $usuarioInput]);
            $user = $stmt->fetch();

            if ($user && (int) $user['activo'] === 1 && password_verify($passwordInput, $user['password'])) {
                session_regenerate_id(true);
                $_SESSION['usuario_login'] = [
                    'id'      => (int) $user['id'],
                    'nombre'  => $user['nombre'],
                    'usuario' => $user['usuario'],
                    'rol'     => $user['rol'],
                ];
                $usuarioSesion = $_SESSION['usuario_login'];
            } else {
                $mensaje = 'Usuario o contraseña incorrectos.';
            }
        } catch (Throwable $e) {
            $mensaje = 'Error al conectar con la base de datos.';
        }
    }
}

/* ===== INICIO: Código hecho por Julio ===== */
// Con sesión iniciada se entra directo al panel con menú lateral.
if ($usuarioSesion !== null) {
    header('Location: index.php');
    exit;
}
/* ===== FIN: Código hecho por Julio ===== */
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Acceso — Inventario TechStore</title>
    <link rel="stylesheet" href="assets/css/login.css">
</head>
<body>
    <main class="tarjeta-login">
        <header class="encabezado-marca">
            <div class="icono-marca" aria-hidden="true">
                <!--Ícono de CPU / Chip tecnológico-->
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="7" y="7" width="10" height="10" rx="2"></rect>
                    <rect x="9" y="9" width="6" height="6"></rect>
                    <path d="M9 2v2M15 2v2M9 20v2M15 20v2M2 9h2M2 15h2M20 9h2M20 15h2"></path>
                </svg>
            </div>
            <div>
                <h1 class="titulo-sistema">Inventario Tecnológico 💻</h1>
                <p class="subtitulo-sistema">Control de equipos y hardware</p>
            </div>
        </header>

        <?php if ($usuarioSesion !== null): ?>
            <section class="panel-sesion" aria-label="Pantalla de inicio de ejemplo">
                <div class="insignia-rol">
                    <!--Ícono de escudo / rol-->
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                    </svg>
                    Rol activo: <?= htmlspecialchars($usuarioSesion['rol'], ENT_QUOTES, 'UTF-8') ?>
                </div>

                <h2 class="titulo-sistema">Hola, <?= htmlspecialchars($usuarioSesion['nombre'], ENT_QUOTES, 'UTF-8') ?></h2>
                <p class="subtitulo-sistema">Vista previa de pantalla de inicio para tienda de computadoras.</p>

                <div class="caja-ejemplo-inicio">
                    <p><strong>Usuario conectado:</strong> <?= htmlspecialchars($usuarioSesion['usuario'], ENT_QUOTES, 'UTF-8') ?></p>
                    <p><strong>Ejemplo de index:</strong> Dashboards de reportes de la tienda</p>
                    <p><strong>Ejemplo de módulo 1:</strong> Inventario total de la tienda</p>
                    <p><strong>Ejemplo de módulo 2:</strong> Control de entradas</p>
                    <p><strong>Ejemplo de módulo 3:</strong> Control de salidas</p>
                </div>

                <form method="POST" action="">
                    <input type="hidden" name="accion" value="logout">
                    <button type="submit" class="boton-secundario">
                        <!--Ícono de cerrar sesión-->
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                            <polyline points="16 17 21 12 16 7"></polyline>
                            <line x1="21" y1="12" x2="9" y2="12"></line>
                        </svg>
                        Cerrar sesión
                    </button>
                </form>
            </section>
        <?php else: ?>
            <?php if ($mensaje !== null): ?>
                <div class="alerta alerta-error" role="alert">
                    <!--Ícono de alerta-->
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="8" x2="12" y2="12"></line>
                        <line x1="12" y1="16" x2="12.01" y2="16"></line>
                    </svg>
                    <span><?= htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <input type="hidden" name="accion" value="login">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

                <div class="grupo-campo">
                    <label class="etiqueta-campo" for="usuario">Usuario</label>
                    <div class="caja-input">
                        <span class="icono-input" aria-hidden="true">
                            <!--Ícono de usuario-->
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                <circle cx="12" cy="7" r="4"></circle>
                            </svg>
                        </span>
                        <input id="usuario" name="usuario" class="campo-texto" type="text" placeholder="User" required>
                    </div>
                </div>

                <div class="grupo-campo">
                    <label class="etiqueta-campo" for="password">Contraseña</label>
                    <div class="caja-input">
                        <span class="icono-input" aria-hidden="true">
                            <!--Ícono de candado-->
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                                <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                            </svg>
                        </span>
                        <input id="password" name="password" class="campo-texto" type="password" placeholder="Password" required>
                    </div>
                </div>

                <button type="submit" class="boton-principal">
                    <!--Ícono de entrar/terminal-->
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="4 17 10 11 4 5"></polyline>
                        <line x1="12" y1="19" x2="20" y2="19"></line>
                    </svg>
                    Iniciar sesión
                </button>
            </form>
        <?php endif; ?>

        <footer class="pie-login">
            Tienda de ventas de computadoras · Control de acceso
        </footer>
    </main>
</body>
</html>