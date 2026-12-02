<?php

declare(strict_types=1);

class Conexion
{
    public static function conectar(): PDO
    {
        /* ===== INICIO: Código hecho por Julio ===== */
        // Docker define estas variables; sin ellas (XAMPP) se usan los valores de siempre.
        $host = getenv('DB_HOST') ?: '127.0.0.1';
        $puerto = getenv('DB_PORT') ?: '3306';
        $baseDatos = getenv('DB_NAME') ?: 'inventario_db';
        $usuario = getenv('DB_USER') ?: 'root';
        $contrasena = getenv('DB_PASS') ?: '';
        /* ===== FIN: Código hecho por Julio ===== */
        $charset = 'utf8mb4';

        $dsn = "mysql:host={$host};port={$puerto};dbname={$baseDatos};charset={$charset}";

        return new PDO($dsn, $usuario, $contrasena, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
}