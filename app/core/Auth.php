<?php

/* ===== INICIO: Código hecho por Julio ===== */

declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/Conexion.php';

// Escapa texto para imprimirlo en HTML.
function e(mixed $valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function usuarioActual(): ?array
{
    return $_SESSION['usuario_login'] ?? null;
}

// Si no hay sesión, regresa al login.
function requerirSesion(): array
{
    $usuario = usuarioActual();
    if ($usuario === null) {
        header('Location: login.php');
        exit;
    }
    return $usuario;
}

function esAdmin(): bool
{
    return (usuarioActual()['rol'] ?? '') === 'Administrador';
}

function requerirAdmin(): void
{
    if (!esAdmin()) {
        http_response_code(403);
        exit('Acceso denegado: solo el Administrador puede realizar esta acción.');
    }
}

function tokenCsrf(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validarCsrf(): void
{
    if (!hash_equals(tokenCsrf(), $_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        exit('Token de seguridad no válido. Recarga la página.');
    }
}

// Mensajes que sobreviven a una redirección.
function guardarFlash(string $tipo, string $texto): void
{
    $_SESSION['flash'] = ['tipo' => $tipo, 'texto' => $texto];
}

function tomarFlash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

function redirigir(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/* ===== FIN: Código hecho por Julio ===== */
