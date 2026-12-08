-- Instalacion integral para una base nueva.
-- Requiere MySQL 8.0.16 o superior para aplicar las restricciones CHECK.
-- No elimina tablas ni debe ejecutarse sobre una base con informacion existente.
-- Modelo relacional: productos, almacenes, usuarios, ordenes, movimientos y saldos
-- se separan por entidad; las claves foraneas preservan sus relaciones.

CREATE DATABASE IF NOT EXISTS kardex_gba
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;
USE kardex_gba;
SET NAMES utf8mb4;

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
    es_demo TINYINT(1) NOT NULL DEFAULT 0,
    fecha_creacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_usuario_nombre CHECK (CHAR_LENGTH(TRIM(nombre_usuario)) > 0),
    CONSTRAINT chk_usuario_nombre_visible CHECK (CHAR_LENGTH(TRIM(nombre_visible)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS autenticacion_intentos (
    clave CHAR(64) PRIMARY KEY,
    fallos SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    inicio_ventana DATETIME NOT NULL,
    bloqueado_hasta DATETIME NULL,
    actualizada_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_autenticacion_fallos CHECK (fallos >= 0),
    INDEX idx_autenticacion_actualizada (actualizada_en)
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
    CONSTRAINT uq_existencias_tarima UNIQUE (tarima),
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

CREATE TABLE IF NOT EXISTS procesos_produccion (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    movimiento_salida_id BIGINT UNSIGNED NOT NULL UNIQUE,
    movimiento_entrada_id BIGINT UNSIGNED NULL UNIQUE,
    estado ENUM('Pendiente', 'Completado', 'Diferencia') NOT NULL DEFAULT 'Pendiente',
    CONSTRAINT fk_proceso_salida FOREIGN KEY (movimiento_salida_id) REFERENCES movimientos(id),
    CONSTRAINT fk_proceso_entrada FOREIGN KEY (movimiento_entrada_id) REFERENCES movimientos(id),
    CONSTRAINT chk_proceso_movimientos CHECK (
        movimiento_entrada_id IS NULL OR movimiento_entrada_id <> movimiento_salida_id
    ),
    CONSTRAINT chk_proceso_estado CHECK (
        (estado = 'Pendiente' AND movimiento_entrada_id IS NULL)
        OR (estado IN ('Completado', 'Diferencia') AND movimiento_entrada_id IS NOT NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lineas_automatizacion (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id BIGINT UNSIGNED NOT NULL,
    flujo_id VARCHAR(40) NOT NULL,
    estado ENUM('En proceso', 'En pausa', 'Completada') NOT NULL DEFAULT 'En proceso',
    paso_actual SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    tarima_actual VARCHAR(40) NOT NULL DEFAULT '',
    producto_actual VARCHAR(32) NOT NULL DEFAULT '',
    proceso_produccion_id BIGINT UNSIGNED NULL,
    ejecuciones_json JSON NOT NULL,
    fecha_creacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_actualizacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_linea_automatizacion_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
    CONSTRAINT fk_linea_automatizacion_proceso FOREIGN KEY (proceso_produccion_id) REFERENCES procesos_produccion(id),
    CONSTRAINT chk_linea_automatizacion_paso CHECK (paso_actual >= 0),
    INDEX idx_linea_automatizacion_usuario_estado (usuario_id, estado, fecha_actualizacion)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

START TRANSACTION;

INSERT INTO usuarios (id, nombre_usuario, nombre_visible, rol, hash_contrasena, es_demo) VALUES
    (1, 'operador', 'Operador de planta', 'operador', '$2y$12$iCdxkt281tmDuC5fGkU/.eyL4D/yj9zQDGHHIR4dW3aoxkLogNxl2', 1),
    (2, 'supervisor', 'Supervisor de almacén', 'supervisor', '$2y$12$coxPirDvuPSs0oRelVOuwek3afo2kxZGPg2AcyiLWx1MhaisIipQq', 1),
    (3, 'gerencia', 'Gerencia', 'gerencia', '$2y$12$9R5KHi2shnqXNopqQeFPOctkWNm14ETaqYuugJ14LD.g8C2VBsw.', 1);

INSERT INTO productos (clave, descripcion, corte, medida, azucar, presentacion, unidad) VALUES
    ('FRESCA', 'Fresa fresca recibida', 'Fresca', 'kg', 'Sin azúcar', 'Granel', 'kg'),
    ('FC12N', 'Fresa cubo 1/2 natural', 'Cubo 1/2', 'Natural', 'Sin azúcar', 'Cubeta 30 lbs', 'cubetas'),
    ('FC38A', 'Fresa cubo 3/8 con azúcar 4+1', 'Cubo 3/8', '4+1', 'Con azúcar', 'Cubeta 28 lbs', 'cubetas'),
    ('FREN', 'Fresa entera natural', 'Entera', 'Natural', 'Sin azúcar', 'Cubeta 30 lbs', 'cubetas'),
    ('FPUR', 'Puré de fresa natural', 'Puré', 'Natural', 'Sin azúcar', 'Barril 400 lbs', 'barriles'),
    ('FDES', 'Fresa despatada (semi PT)', 'Despatada', 'Granel', 'Sin azúcar', 'Granel kg', 'kg');

INSERT INTO almacenes (id, nombre, descripcion) VALUES
    (1, 'Fresa fresca', 'Fruta recibida de productores, sin procesar'),
    (2, 'Semi PT', 'Producto semiterminado que puede volver a proceso'),
    (3, 'Congelado interno', 'Producto terminado congelado en planta (SQF)'),
    (4, 'Congelado externo', 'Producto terminado en bodegas externas');

INSERT INTO ordenes_compra (clave, cliente, producto_clave, cantidad, unidad, estado) VALUES
    ('PO-310', 'Cliente de ejemplo', 'FC12N', 30.000, 'cubetas', 'Abierta'),
    ('PO-305', 'Cliente de ejemplo', 'FREN', 20.000, 'cubetas', 'Surtida'),
    ('PO-999', 'Pedido cancelado de ejemplo', 'FPUR', 5.000, 'barriles', 'Cancelada');

INSERT INTO movimientos (
    id, clave_idempotencia, tarima, producto_clave, tipo_movimiento, cantidad, unidad,
    almacen_origen_id, almacen_destino_id, referencia, po_folio, motivo,
    fecha_movimiento, fecha_proceso, saldo_origen_antes, saldo_origen_despues,
    saldo_destino_antes, saldo_destino_despues, usuario_id
) VALUES
    (1, 'demo-1', 'T-001', 'FRESCA', 'recepcion', 1200.000, 'kg',
     NULL, 1, 'NR-1450', NULL, '', '2026-12-01 07:30:00', NULL,
     NULL, NULL, 0.000, 1200.000, 1),
    (2, 'demo-2', 'T-001', 'FRESCA', 'salida_produccion', 1200.000, 'kg',
     1, NULL, '', NULL, '', '2026-12-01 08:15:00', '2026-12-01 08:15:00',
     1200.000, 0.000, NULL, NULL, 1),
    (3, 'demo-3', 'T-090', 'FREN', 'maquila_iqf', 40.000, 'cubetas',
     NULL, 3, 'MAQ-22', NULL, '', '2026-12-01 08:15:00', NULL,
     NULL, NULL, 0.000, 40.000, 1),
    (4, 'demo-4', 'T-101', 'FDES', 'entrada_produccion', 1200.000, 'kg',
     NULL, 2, '', NULL, '', '2026-12-01 11:40:00', '2026-12-01 11:40:00',
     NULL, NULL, 0.000, 1200.000, 1),
    (5, 'demo-5', 'T-102', 'FC12N', 'maquila_iqf', 24.000, 'cubetas',
     NULL, 3, 'MAQ-23', NULL, '', '2026-12-01 11:40:00', NULL,
     NULL, NULL, 0.000, 24.000, 1),
    (6, 'demo-6', 'T-102', 'FC12N', 'detector_metales', 24.000, 'cubetas',
     3, 3, '', NULL, '', '2026-12-01 13:00:00', NULL,
     24.000, 24.000, 24.000, 24.000, 1),
    (7, 'demo-7', 'T-101', 'FDES', 'salida_produccion', 1200.000, 'kg',
     2, NULL, '', NULL, '', '2026-12-02 09:00:00', '2026-12-02 09:00:00',
     1200.000, 0.000, NULL, NULL, 1),
    (8, 'demo-8', 'T-102', 'FC12N', 'traspaso', 24.000, 'cubetas',
     3, 4, '', NULL, '', '2026-12-02 10:30:00', NULL,
     24.000, 0.000, 0.000, 24.000, 1),
    (9, 'demo-9', 'T-090', 'FREN', 'detector_metales', 20.000, 'cubetas',
     3, 3, '', NULL, '', '2026-12-03 07:30:00', NULL,
     40.000, 40.000, 40.000, 40.000, 1),
    (10, 'demo-10', 'T-090', 'FREN', 'traspaso', 20.000, 'cubetas',
     3, 4, '', NULL, '', '2026-12-03 07:45:00', NULL,
     40.000, 20.000, 0.000, 20.000, 1),
    (11, 'demo-11', 'T-090', 'FREN', 'embarque', 20.000, 'cubetas',
     4, NULL, '', 'PO-305', '', '2026-12-03 08:05:00', NULL,
     20.000, 0.000, NULL, NULL, 1);

INSERT INTO procesos_produccion (id, movimiento_salida_id, movimiento_entrada_id, estado) VALUES
    (1, 2, 4, 'Completado'),
    (2, 7, NULL, 'Pendiente');

INSERT INTO existencias (tarima, producto_clave, almacen_id, cantidad) VALUES
    ('T-001', 'FRESCA', 1, 0.000),
    ('T-090', 'FREN', 3, 20.000),
    ('T-090', 'FREN', 4, 0.000),
    ('T-101', 'FDES', 2, 0.000),
    ('T-102', 'FC12N', 3, 0.000),
    ('T-102', 'FC12N', 4, 24.000);

INSERT INTO secuencias_folios (tipo, ultimo_numero) VALUES
    ('tarima', 102),
    ('orden_compra', 999);

COMMIT;

-- La salida de 30 cubetas de T-102 hacia PO-310 no se inserta:
-- la tarima solo tiene 24 cubetas y el sistema debe rechazarla.

DELIMITER $$

CREATE TRIGGER movimientos_sin_actualizar
    BEFORE UPDATE ON movimientos
    FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Los movimientos son inmutables';
END$$

CREATE TRIGGER movimientos_sin_borrar
    BEFORE DELETE ON movimientos
    FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Los movimientos no se pueden borrar';
END$$

CREATE TRIGGER ordenes_compra_sin_borrar
    BEFORE DELETE ON ordenes_compra
    FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Las órdenes de compra no se pueden borrar';
END$$

DELIMITER ;
