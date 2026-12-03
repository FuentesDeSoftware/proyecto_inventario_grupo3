-- ===== INICIO: Scripts hechos por Jenisse =====
-- Ventas: encabezado (ventas = ticket) y detalle por producto (venta_detalle).
-- Honduras: montos en Lempiras (L). Los precios de venta ya incluyen ISV 15%:
-- total = subtotal_sin_isv + isv.

SET NAMES utf8mb4;

USE inventario_db;

CREATE TABLE IF NOT EXISTS ventas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,          -- número de ticket
  usuario_id INT UNSIGNED NOT NULL,                    -- quien realizó la venta
  cliente VARCHAR(120) NOT NULL DEFAULT 'Consumidor Final',
  rtn CHAR(14) NULL,                                   -- RTN de 14 dígitos; NULL = Consumidor Final
  total DECIMAL(10,2) NOT NULL,                        -- suma de subtotales (ISV incluido)
  subtotal_sin_isv DECIMAL(10,2) NOT NULL,             -- total / 1.15
  isv DECIMAL(10,2) NOT NULL,                          -- total - subtotal_sin_isv
  metodo_pago ENUM('efectivo','tarjeta') NOT NULL DEFAULT 'efectivo',
  efectivo DECIMAL(10,2) NOT NULL,                     -- dinero recibido (con tarjeta = total)
  cambio DECIMAL(10,2) NOT NULL,                       -- efectivo - total (con tarjeta = 0)
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_ventas_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
  CONSTRAINT chk_ventas_total CHECK (total > 0),
  CONSTRAINT chk_ventas_efectivo CHECK (efectivo >= total),
  CONSTRAINT chk_ventas_rtn CHECK (rtn IS NULL OR rtn REGEXP '^[0-9]{14}$'),
  INDEX idx_ventas_fecha (creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS venta_detalle (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  venta_id INT UNSIGNED NOT NULL,
  producto_id INT UNSIGNED NOT NULL,
  cantidad INT UNSIGNED NOT NULL,
  precio_unitario DECIMAL(10,2) NOT NULL,              -- precio_venta al momento de vender
  subtotal DECIMAL(10,2) NOT NULL,                     -- cantidad * precio_unitario
  stock_anterior INT UNSIGNED NOT NULL,
  stock_resultante INT UNSIGNED NOT NULL,
  CONSTRAINT fk_detalle_venta FOREIGN KEY (venta_id) REFERENCES ventas(id),
  CONSTRAINT fk_detalle_producto FOREIGN KEY (producto_id) REFERENCES productos(id),
  CONSTRAINT chk_detalle_cantidad CHECK (cantidad > 0),
  CONSTRAINT chk_detalle_stock CHECK (stock_resultante = stock_anterior - cantidad),
  CONSTRAINT uq_detalle_producto UNIQUE (venta_id, producto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Si la tabla ventas ya existía sin método de pago, se le agrega la columna.
ALTER TABLE ventas ADD COLUMN IF NOT EXISTS
  metodo_pago ENUM('efectivo','tarjeta') NOT NULL DEFAULT 'efectivo' AFTER isv;

-- ===== FIN: Scripts hechos por Jenisse =====
