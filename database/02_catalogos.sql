-- ===== INICIO: Scripts hechos por Julio =====
-- Catálogos del inventario: categorías, proveedores y productos.
-- Nota: los registros no se eliminan, se desactivan con activo = 0.

-- Fuerza UTF-8 al importar para que los acentos (é, í, ñ) no se guarden dañados.
SET NAMES utf8mb4;

USE inventario_db;

CREATE TABLE IF NOT EXISTS categorias (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(80) NOT NULL UNIQUE,
  descripcion VARCHAR(255) NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS proveedores (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(120) NOT NULL UNIQUE,
  contacto VARCHAR(100) NULL,
  telefono VARCHAR(30) NULL,
  correo VARCHAR(120) NULL,
  direccion VARCHAR(255) NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS productos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  codigo_barras VARCHAR(50) NOT NULL UNIQUE,
  nombre VARCHAR(150) NOT NULL,
  descripcion VARCHAR(255) NULL,
  categoria_id INT UNSIGNED NOT NULL,
  proveedor_id INT UNSIGNED NOT NULL,
  precio_compra DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  precio_venta DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  stock_actual INT UNSIGNED NOT NULL DEFAULT 0,
  stock_minimo INT UNSIGNED NOT NULL DEFAULT 0,
  stock_maximo INT UNSIGNED NOT NULL DEFAULT 0,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_productos_categoria FOREIGN KEY (categoria_id) REFERENCES categorias(id),
  CONSTRAINT fk_productos_proveedor FOREIGN KEY (proveedor_id) REFERENCES proveedores(id),
  CONSTRAINT chk_productos_stock CHECK (stock_minimo <= stock_maximo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Datos de ejemplo
INSERT IGNORE INTO categorias (nombre, descripcion) VALUES
  ('Laptops', 'Computadoras portátiles'),
  ('Componentes', 'Procesadores, memorias, discos y tarjetas'),
  ('Periféricos', 'Teclados, mouse, monitores y audífonos'),
  ('Redes', 'Routers, switches y cables de red');

INSERT IGNORE INTO proveedores (nombre, contacto, telefono, correo, direccion) VALUES
  ('Distribuidora TecnoMax', 'Carlos Pérez', '5555-1001', 'ventas@tecnomax.com', 'Zona 10, Ciudad'),
  ('Importadora Digital', 'Ana López', '5555-2002', 'contacto@impdigital.com', 'Zona 4, Ciudad'),
  ('Redes y Más', 'Luis Gómez', '5555-3003', 'info@redesymas.com', 'Zona 1, Ciudad');

INSERT IGNORE INTO productos
  (codigo_barras, nombre, descripcion, categoria_id, proveedor_id, precio_compra, precio_venta, stock_actual, stock_minimo, stock_maximo)
SELECT '7501000000011', 'Laptop Lenovo IdeaPad 5', '15.6", Ryzen 5, 16GB RAM, 512GB SSD',
       c.id, p.id, 4500.00, 5800.00, 12, 5, 30
FROM categorias c, proveedores p
WHERE c.nombre = 'Laptops' AND p.nombre = 'Distribuidora TecnoMax';

INSERT IGNORE INTO productos
  (codigo_barras, nombre, descripcion, categoria_id, proveedor_id, precio_compra, precio_venta, stock_actual, stock_minimo, stock_maximo)
SELECT '7501000000028', 'Memoria RAM Kingston 16GB DDR4', '3200 MHz',
       c.id, p.id, 280.00, 390.00, 3, 10, 60
FROM categorias c, proveedores p
WHERE c.nombre = 'Componentes' AND p.nombre = 'Importadora Digital';

INSERT IGNORE INTO productos
  (codigo_barras, nombre, descripcion, categoria_id, proveedor_id, precio_compra, precio_venta, stock_actual, stock_minimo, stock_maximo)
SELECT '7501000000035', 'Mouse inalámbrico Logitech M185', 'USB, 1000 DPI',
       c.id, p.id, 75.00, 120.00, 40, 15, 100
FROM categorias c, proveedores p
WHERE c.nombre = 'Periféricos' AND p.nombre = 'Importadora Digital';

INSERT IGNORE INTO productos
  (codigo_barras, nombre, descripcion, categoria_id, proveedor_id, precio_compra, precio_venta, stock_actual, stock_minimo, stock_maximo)
SELECT '7501000000042', 'Router TP-Link Archer C6', 'Doble banda AC1200',
       c.id, p.id, 210.00, 320.00, 8, 5, 25
FROM categorias c, proveedores p
WHERE c.nombre = 'Redes' AND p.nombre = 'Redes y Más';

-- ===== FIN: Scripts hechos por Julio =====
