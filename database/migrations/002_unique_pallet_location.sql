DELETE FROM existencias WHERE cantidad = 0;

ALTER TABLE existencias
    ADD CONSTRAINT uq_existencias_tarima UNIQUE (tarima);
