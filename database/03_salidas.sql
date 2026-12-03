-- ===== INICIO: Scripts hechos por Jenisse =====
-- Retiros de producto (salidas que NO son venta): producto dañado o producto devuelto.
-- Las ventas se registran aparte en 04_ventas.sql.
-- Cada salida descuenta stock de productos.stock_actual (que es UNSIGNED: nunca negativo).

SET NAMES utf8mb4;

USE inventario_db;

CREATE TABLE IF NOT EXISTS salidas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  producto_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  tipo ENUM('danado','devuelto') NOT NULL,
  cantidad INT UNSIGNED NOT NULL,
  stock_anterior INT UNSIGNED NOT NULL,
  stock_resultante INT UNSIGNED NOT NULL,
  observacion VARCHAR(255) NOT NULL,         -- motivo del retiro (obligatorio)
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_salidas_producto FOREIGN KEY (producto_id) REFERENCES productos(id),
  CONSTRAINT fk_salidas_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
  CONSTRAINT chk_salidas_cantidad CHECK (cantidad > 0),
  CONSTRAINT chk_salidas_stock CHECK (stock_resultante = stock_anterior - cantidad),
  INDEX idx_salidas_fecha (creado_en),
  INDEX idx_salidas_tipo (tipo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== FIN: Scripts hechos por Jenisse =====
