CREATE DATABASE IF NOT EXISTS kardex_gba CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE kardex_gba;

CREATE TABLE IF NOT EXISTS secuencias_folios (
    tipo ENUM('tarima', 'orden_compra') PRIMARY KEY,
    ultimo_numero BIGINT UNSIGNED NOT NULL DEFAULT 0,
    CONSTRAINT chk_secuencia_folio_no_negativa CHECK (ultimo_numero >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS usuarios (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre_usuario VARCHAR(80) NOT NULL UNIQUE,
    nombre_visible VARCHAR(140) NOT NULL,
    rol ENUM('operador', 'supervisor', 'gerencia') NOT NULL,
    hash_contrasena VARCHAR(255) NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    fecha_creacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_usuario_nombre CHECK (CHAR_LENGTH(TRIM(nombre_usuario)) > 0),
    CONSTRAINT chk_usuario_nombre_visible CHECK (CHAR_LENGTH(TRIM(nombre_visible)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS productos (
    clave VARCHAR(32) PRIMARY KEY,
    descripcion VARCHAR(180) NOT NULL,
    corte VARCHAR(100) NOT NULL DEFAULT '',
    medida VARCHAR(100) NOT NULL DEFAULT '',
    azucar VARCHAR(100) NOT NULL DEFAULT '',
    presentacion VARCHAR(120) NOT NULL,
    unidad VARCHAR(32) NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    CONSTRAINT chk_producto_descripcion CHECK (CHAR_LENGTH(TRIM(descripcion)) > 0),
    CONSTRAINT chk_producto_presentacion CHECK (CHAR_LENGTH(TRIM(presentacion)) > 0),
    CONSTRAINT chk_producto_unidad CHECK (CHAR_LENGTH(TRIM(unidad)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS almacenes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL UNIQUE,
    descripcion VARCHAR(220) NOT NULL DEFAULT '',
    activo TINYINT(1) NOT NULL DEFAULT 1,
    CONSTRAINT chk_almacen_nombre CHECK (CHAR_LENGTH(TRIM(nombre)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ordenes_compra (
    clave VARCHAR(40) PRIMARY KEY,
    cliente VARCHAR(160) NOT NULL,
    producto_clave VARCHAR(32) NOT NULL,
    cantidad DECIMAL(14,3) NOT NULL,
    unidad VARCHAR(32) NOT NULL,
    estado ENUM('Abierta', 'Surtida', 'Cancelada') NOT NULL DEFAULT 'Abierta',
    fecha_creacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_orden_producto FOREIGN KEY (producto_clave) REFERENCES productos(clave),
    CONSTRAINT chk_orden_cantidad CHECK (cantidad > 0),
    CONSTRAINT chk_orden_cliente CHECK (CHAR_LENGTH(TRIM(cliente)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS existencias (
    tarima VARCHAR(40) NOT NULL,
    producto_clave VARCHAR(32) NOT NULL,
    almacen_id BIGINT UNSIGNED NOT NULL,
    cantidad DECIMAL(14,3) NOT NULL DEFAULT 0,
    PRIMARY KEY (tarima, producto_clave, almacen_id),
    CONSTRAINT fk_existencia_producto FOREIGN KEY (producto_clave) REFERENCES productos(clave),
    CONSTRAINT fk_existencia_almacen FOREIGN KEY (almacen_id) REFERENCES almacenes(id),
    CONSTRAINT chk_existencia_no_negativa CHECK (cantidad >= 0),
    CONSTRAINT chk_existencia_tarima CHECK (CHAR_LENGTH(TRIM(tarima)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS movimientos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    clave_idempotencia VARCHAR(100) NOT NULL UNIQUE,
    tarima VARCHAR(40) NOT NULL,
    producto_clave VARCHAR(32) NOT NULL,
    tipo_movimiento ENUM(
        'recepcion', 'maquila_iqf', 'salida_produccion', 'entrada_produccion',
        'traspaso', 'embarque', 'detector_metales', 'ajuste_entrada', 'ajuste_salida'
    ) NOT NULL,
    cantidad DECIMAL(14,3) NOT NULL,
    unidad VARCHAR(32) NOT NULL,
    almacen_origen_id BIGINT UNSIGNED NULL,
    almacen_destino_id BIGINT UNSIGNED NULL,
    referencia VARCHAR(120) NOT NULL DEFAULT '',
    po_folio VARCHAR(40) NULL,
    motivo VARCHAR(500) NOT NULL DEFAULT '',
    fecha_movimiento DATETIME NOT NULL,
    fecha_captura TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_proceso DATETIME NULL,
    saldo_origen_antes DECIMAL(14,3) NULL,
    saldo_origen_despues DECIMAL(14,3) NULL,
    saldo_destino_antes DECIMAL(14,3) NULL,
    saldo_destino_despues DECIMAL(14,3) NULL,
    usuario_id BIGINT UNSIGNED NOT NULL,
    CONSTRAINT fk_movimiento_producto FOREIGN KEY (producto_clave) REFERENCES productos(clave),
    CONSTRAINT fk_movimiento_origen FOREIGN KEY (almacen_origen_id) REFERENCES almacenes(id),
    CONSTRAINT fk_movimiento_destino FOREIGN KEY (almacen_destino_id) REFERENCES almacenes(id),
    CONSTRAINT fk_movimiento_orden FOREIGN KEY (po_folio) REFERENCES ordenes_compra(clave),
    CONSTRAINT fk_movimiento_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
    CONSTRAINT chk_movimiento_cantidad CHECK (cantidad > 0),
    CONSTRAINT chk_movimiento_idempotencia CHECK (CHAR_LENGTH(TRIM(clave_idempotencia)) > 0),
    CONSTRAINT chk_movimiento_tarima CHECK (CHAR_LENGTH(TRIM(tarima)) > 0),
    CONSTRAINT chk_movimiento_rutas CHECK (
        (tipo_movimiento IN ('recepcion', 'maquila_iqf', 'entrada_produccion', 'ajuste_entrada')
            AND almacen_origen_id IS NULL AND almacen_destino_id IS NOT NULL)
        OR (tipo_movimiento IN ('salida_produccion', 'embarque', 'ajuste_salida')
            AND almacen_origen_id IS NOT NULL AND almacen_destino_id IS NULL)
        OR (tipo_movimiento = 'traspaso'
            AND almacen_origen_id IS NOT NULL AND almacen_destino_id IS NOT NULL
            AND almacen_origen_id <> almacen_destino_id)
        OR (tipo_movimiento = 'detector_metales'
            AND almacen_origen_id IS NOT NULL AND almacen_origen_id = almacen_destino_id)
    ),
    CONSTRAINT chk_movimiento_orden CHECK (
        (tipo_movimiento = 'embarque' AND po_folio IS NOT NULL)
        OR (tipo_movimiento <> 'embarque' AND po_folio IS NULL)
    ),
    CONSTRAINT chk_movimiento_referencia CHECK (
        tipo_movimiento NOT IN ('recepcion', 'maquila_iqf') OR CHAR_LENGTH(TRIM(referencia)) > 0
    ),
    CONSTRAINT chk_movimiento_motivo_ajuste CHECK (
        tipo_movimiento NOT IN ('ajuste_entrada', 'ajuste_salida') OR CHAR_LENGTH(TRIM(motivo)) > 0
    ),
    CONSTRAINT chk_movimiento_hora_proceso CHECK (
        (tipo_movimiento IN ('salida_produccion', 'entrada_produccion')
            AND fecha_proceso IS NOT NULL AND fecha_proceso = fecha_movimiento)
        OR (tipo_movimiento NOT IN ('salida_produccion', 'entrada_produccion') AND fecha_proceso IS NULL)
    ),
    CONSTRAINT chk_movimiento_saldos_no_negativos CHECK (
        (saldo_origen_antes IS NULL OR saldo_origen_antes >= 0)
        AND (saldo_origen_despues IS NULL OR saldo_origen_despues >= 0)
        AND (saldo_destino_antes IS NULL OR saldo_destino_antes >= 0)
        AND (saldo_destino_despues IS NULL OR saldo_destino_despues >= 0)
    ),
    CONSTRAINT chk_movimiento_saldo_origen CHECK (
        (tipo_movimiento IN ('salida_produccion', 'embarque', 'ajuste_salida', 'traspaso')
            AND saldo_origen_antes IS NOT NULL AND saldo_origen_despues IS NOT NULL
            AND saldo_origen_antes >= cantidad AND saldo_origen_despues = saldo_origen_antes - cantidad)
        OR (tipo_movimiento = 'detector_metales'
            AND saldo_origen_antes IS NOT NULL AND saldo_origen_despues IS NOT NULL
            AND saldo_origen_despues = saldo_origen_antes)
        OR (tipo_movimiento IN ('recepcion', 'maquila_iqf', 'entrada_produccion', 'ajuste_entrada')
            AND saldo_origen_antes IS NULL AND saldo_origen_despues IS NULL)
    ),
    CONSTRAINT chk_movimiento_saldo_destino CHECK (
        (tipo_movimiento IN ('recepcion', 'maquila_iqf', 'entrada_produccion', 'ajuste_entrada', 'traspaso')
            AND saldo_destino_antes IS NOT NULL AND saldo_destino_despues IS NOT NULL
            AND saldo_destino_despues = saldo_destino_antes + cantidad)
        OR (tipo_movimiento = 'detector_metales'
            AND saldo_destino_antes IS NOT NULL AND saldo_destino_despues IS NOT NULL
            AND saldo_destino_despues = saldo_destino_antes)
        OR (tipo_movimiento IN ('salida_produccion', 'embarque', 'ajuste_salida')
            AND saldo_destino_antes IS NULL AND saldo_destino_despues IS NULL)
    ),
    INDEX idx_movimiento_tarima_fecha (tarima, fecha_movimiento, id),
    INDEX idx_movimiento_producto_fecha (producto_clave, fecha_movimiento, id),
    INDEX idx_movimiento_orden (po_folio, tipo_movimiento)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
