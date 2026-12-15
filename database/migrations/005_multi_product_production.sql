CREATE TABLE resultados_produccion (
    proceso_id BIGINT UNSIGNED NOT NULL,
    movimiento_id BIGINT UNSIGNED NOT NULL UNIQUE,
    PRIMARY KEY (proceso_id, movimiento_id),
    CONSTRAINT fk_resultado_produccion_proceso FOREIGN KEY (proceso_id) REFERENCES procesos_produccion(id),
    CONSTRAINT fk_resultado_produccion_movimiento FOREIGN KEY (movimiento_id) REFERENCES movimientos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO resultados_produccion (proceso_id, movimiento_id)
SELECT id, movimiento_entrada_id
FROM procesos_produccion
WHERE movimiento_entrada_id IS NOT NULL;
