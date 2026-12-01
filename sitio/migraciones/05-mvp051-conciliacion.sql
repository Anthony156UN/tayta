-- Requiere 04-mvp05-manual.sql. No modifica pagos ni reservas existentes.
ALTER TABLE tayta_pago_manual ADD COLUMN IF NOT EXISTS declarado_en DATETIME NULL AFTER creado;
ALTER TABLE tayta_operacion MODIFY COLUMN tipo ENUM('reserva','plan','pago_manual') NOT NULL;
CREATE TABLE IF NOT EXISTS tayta_m5_devolucion (
 pago_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 modo ENUM('demo','real') NOT NULL,
 motivo VARCHAR(500) NOT NULL,
 importe_centimos BIGINT UNSIGNED NOT NULL,
 solicitado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 solicitado_por BIGINT UNSIGNED NOT NULL,
 devuelto DATETIME NULL,
 devuelto_por BIGINT UNSIGNED NULL,
 referencia VARCHAR(60) NULL,
 UNIQUE KEY ux_m5_devolucion_ref (modo,referencia),
 CONSTRAINT fk_m5_devolucion_pago FOREIGN KEY (pago_id) REFERENCES tayta_pago_manual(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
