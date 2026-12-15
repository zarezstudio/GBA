ALTER TABLE resultados_produccion
    ADD COLUMN kilogramos_ocupados DECIMAL(14,3) NULL AFTER movimiento_id,
    ADD CONSTRAINT chk_resultado_kilogramos_ocupados
        CHECK (kilogramos_ocupados IS NULL OR kilogramos_ocupados > 0);
