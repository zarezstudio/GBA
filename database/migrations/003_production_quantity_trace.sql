CREATE TABLE procesos_produccion (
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
