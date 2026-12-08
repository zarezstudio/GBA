CREATE TABLE lineas_automatizacion (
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
