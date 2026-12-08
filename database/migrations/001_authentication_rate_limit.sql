CREATE TABLE IF NOT EXISTS autenticacion_intentos (
    clave CHAR(64) PRIMARY KEY,
    fallos SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    inicio_ventana DATETIME NOT NULL,
    bloqueado_hasta DATETIME NULL,
    actualizada_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_autenticacion_fallos CHECK (fallos >= 0),
    INDEX idx_autenticacion_actualizada (actualizada_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE usuarios
    ADD COLUMN es_demo TINYINT(1) NOT NULL DEFAULT 0;

UPDATE usuarios
SET es_demo = 1
WHERE nombre_usuario IN ('operador', 'supervisor', 'gerencia');
