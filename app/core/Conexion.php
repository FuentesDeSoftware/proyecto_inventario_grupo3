<?php

declare(strict_types=1);

class Conexion
{
    public static function conectar(): PDO
    {
        $host = '127.0.0.1';
        $puerto = '3306';
        $baseDatos = 'inventario_db';
        $usuario = 'root';
        $contrasena = '';
        $charset = 'utf8mb4';

        $dsn = "mysql:host={$host};port={$puerto};dbname={$baseDatos};charset={$charset}";

        return new PDO($dsn, $usuario, $contrasena, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
}