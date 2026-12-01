-- Alwaysdata TAYTA, ejecutar despues de 01-reportes.sql. Migracion aditiva.
-- No habilita cobros ni cambia importes de solicitudes anteriores.
CREATE TABLE IF NOT EXISTS tayta_plan_precio (
 periodo ENUM('mensual','anual') NOT NULL PRIMARY KEY,
 normal DECIMAL(9,2) NOT NULL,
 promocional DECIMAL(9,2) NULL,
 promocion TINYINT(1) NOT NULL DEFAULT 0,
 actualizado DATETIME NULL,
 actualizado_por INT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO tayta_plan_precio (periodo,normal) VALUES ('mensual',15.00),('anual',162.00);
CREATE TABLE IF NOT EXISTS tayta_precio_historial (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 periodo ENUM('mensual','anual') NOT NULL,
 anterior TEXT NOT NULL,
 nuevo TEXT NOT NULL,
 admin_id INT UNSIGNED NOT NULL,
 creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Contrato de pagos futuros. Solo un adaptador de servidor verificado podra escribir.
-- El MVP03 no inserta pagos ni confirma compras en esta tabla.
CREATE TABLE IF NOT EXISTS tayta_pago (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 referencia CHAR(36) NOT NULL UNIQUE,
 usuario_id INT UNSIGNED NOT NULL,
 tipo ENUM('clase','plan') NOT NULL,
 sesion_id INT UNSIGNED NULL,
 periodo ENUM('mensual','anual') NULL,
 meses TINYINT UNSIGNED NULL,
 importe_centimos BIGINT UNSIGNED NOT NULL,
 moneda CHAR(3) NOT NULL DEFAULT 'PEN',
 proveedor VARCHAR(24) NOT NULL DEFAULT 'culqi',
 proveedor_id VARCHAR(120) NULL,
 estado ENUM('iniciado','procesando','verificado','aplicado','rechazado','abandonado','incidencia','reembolsado') NOT NULL DEFAULT 'iniciado',
 reserva_id INT UNSIGNED NULL,
 plan_id INT UNSIGNED NULL,
 incidencia VARCHAR(255) NULL,
 creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 actualizado DATETIME NULL,
 UNIQUE KEY uq_pago_proveedor (proveedor,proveedor_id),
 UNIQUE KEY uq_pago_reserva (reserva_id),
 UNIQUE KEY uq_pago_plan (plan_id),
 KEY ix_pago_usuario (usuario_id,id),
 KEY ix_pago_estado (estado,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
