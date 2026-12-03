-- ===== INICIO: Scripts hechos por Jenisse =====
-- Bitácora: registro de cada operación exitosa de los usuarios en Ventas y Salidas.
-- Solo se inserta desde la aplicación (nunca se edita ni se borra).

SET NAMES utf8mb4;

USE inventario_db;

CREATE TABLE IF NOT EXISTS bitacora (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT UNSIGNED NOT NULL,                 -- quién hizo la operación
  modulo ENUM('ventas','salidas') NOT NULL,
  accion VARCHAR(40) NOT NULL,                      -- registrar_venta | registrar_retiro
  referencia_id INT UNSIGNED NOT NULL,              -- id de la venta o de la salida
  descripcion VARCHAR(500) NOT NULL,                -- resumen legible de la operación
  detalle LONGTEXT NULL,                            -- JSON: líneas, stock antes/después, pago, motivo
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_bitacora_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
  CONSTRAINT chk_bitacora_detalle CHECK (detalle IS NULL OR JSON_VALID(detalle)),
  INDEX idx_bitacora_modulo_fecha (modulo, creado_en),
  INDEX idx_bitacora_usuario (usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== FIN: Scripts hechos por Jenisse =====
