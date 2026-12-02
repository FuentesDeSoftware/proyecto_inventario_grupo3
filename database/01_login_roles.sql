CREATE DATABASE IF NOT EXISTS inventario_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE inventario_db;

CREATE TABLE IF NOT EXISTS roles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(30) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS usuarios (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(100) NOT NULL,
  usuario VARCHAR(50) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  rol_id INT UNSIGNED NOT NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT fk_usuarios_rol FOREIGN KEY (rol_id) REFERENCES roles(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO roles (nombre) VALUES
  ('Administrador'),
  ('Despacho'),
  ('Supervisor');

-- Contraseña de ejemplo: 123456
INSERT IGNORE INTO usuarios (nombre, usuario, password, rol_id, activo)
SELECT
  'Administrador General',
  'admin',
  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
  id,
  1
FROM roles
WHERE nombre = 'Administrador'
LIMIT 1;

INSERT IGNORE INTO usuarios (nombre, usuario, password, rol_id, activo)
SELECT
  'Encargado de Despacho',
  'despacho',
  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
  id,
  1
FROM roles
WHERE nombre = 'Despacho'
LIMIT 1;

INSERT IGNORE INTO usuarios (nombre, usuario, password, rol_id, activo)
SELECT
  'Supervisor de Inventario',
  'supervisor',
  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
  id,
  1
FROM roles
WHERE nombre = 'Supervisor'
LIMIT 1;