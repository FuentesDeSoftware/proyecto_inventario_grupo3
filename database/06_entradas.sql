
-- =====================================================
-- PROYECTO: INVENTARIO TECHSTORE
-- MODULO: ENTRADAS DE INVENTARIO
-- Gerson Montes
-- =====================================================
-- Ejecutar despues de crear:
-- productos, proveedores, usuarios, salidas y bitacora.
-- =====================================================

-- 1. TABLA: ENTRADAS
-- Guarda la informacion general de cada compra.

CREATE TABLE IF NOT EXISTS entradas (
    id INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    proveedor_id INT(10) UNSIGNED NOT NULL,
    usuario_id INT(10) UNSIGNED NOT NULL,
    numero_documento VARCHAR(80) DEFAULT NULL,
    fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    observacion VARCHAR(255) DEFAULT NULL,
    estado ENUM('ACTIVA', 'ANULADA') NOT NULL DEFAULT 'ACTIVA',
    creado_en TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    INDEX idx_entradas_proveedor (proveedor_id),
    INDEX idx_entradas_usuario (usuario_id),
    INDEX idx_entradas_fecha (fecha),
    INDEX idx_entradas_estado (estado),

    CONSTRAINT fk_entradas_proveedor
        FOREIGN KEY (proveedor_id)
        REFERENCES proveedores(id),

    CONSTRAINT fk_entradas_usuario
        FOREIGN KEY (usuario_id)
        REFERENCES usuarios(id)

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- 2. TABLA: DETALLE_ENTRADAS
-- Guarda los productos que pertenecen a cada entrada.

CREATE TABLE IF NOT EXISTS detalle_entradas (
    id INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    entrada_id INT(10) UNSIGNED NOT NULL,
    producto_id INT(10) UNSIGNED NOT NULL,
    cantidad INT(10) UNSIGNED NOT NULL,
    precio_unitario DECIMAL(10,2) NOT NULL,

    PRIMARY KEY (id),

    INDEX idx_detalle_entrada (entrada_id),
    INDEX idx_detalle_producto (producto_id),

    CONSTRAINT fk_detalle_entradas_entrada
        FOREIGN KEY (entrada_id)
        REFERENCES entradas(id),

    CONSTRAINT fk_detalle_entradas_producto
        FOREIGN KEY (producto_id)
        REFERENCES productos(id)

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- 3. TABLA: MOVIMIENTOS
-- Registra entradas, salidas y anulaciones para el Kardex.
-- Esta tabla tambien es utilizada por el modulo de Salidas.

CREATE TABLE IF NOT EXISTS movimientos (
    id INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    producto_id INT(10) UNSIGNED NOT NULL,
    tipo ENUM('ENTRADA', 'SALIDA', 'ANULACION') NOT NULL,
    entrada_id INT(10) UNSIGNED DEFAULT NULL,
    salida_id INT(10) UNSIGNED DEFAULT NULL,
    cantidad INT(10) UNSIGNED NOT NULL,
    costo_unitario DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    stock_anterior INT(10) UNSIGNED NOT NULL,
    stock_nuevo INT(10) UNSIGNED NOT NULL,
    usuario_id INT(10) UNSIGNED NOT NULL,
    fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    INDEX idx_movimientos_producto (producto_id),
    INDEX idx_movimientos_entrada (entrada_id),
    INDEX idx_movimientos_salida (salida_id),
    INDEX idx_movimientos_usuario (usuario_id),
    INDEX idx_movimientos_fecha (fecha),

    CONSTRAINT fk_movimientos_producto
        FOREIGN KEY (producto_id)
        REFERENCES productos(id),

    CONSTRAINT fk_movimientos_entrada
        FOREIGN KEY (entrada_id)
        REFERENCES entradas(id),

    CONSTRAINT fk_movimientos_salida
        FOREIGN KEY (salida_id)
        REFERENCES salidas(id),

    CONSTRAINT fk_movimientos_usuario
        FOREIGN KEY (usuario_id)
        REFERENCES usuarios(id)

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- 4. MODIFICAR BITACORA
-- Permite registrar las acciones del modulo de Entradas.

ALTER TABLE bitacora
MODIFY COLUMN modulo
ENUM('ventas', 'salidas', 'entradas') NOT NULL;

-- =====================================================
-- FIN DEL SCRIPT DEL MODULO DE ENTRADAS
-- =====================================================
