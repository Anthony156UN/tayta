-- Ejecutar en copia de pruebas primero. Aditivo, no modifica registros existentes.
CREATE TABLE IF NOT EXISTS tayta_pago_manual (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 usuario_id BIGINT UNSIGNED NOT NULL,
 tipo ENUM('clase','plan') NOT NULL,
 sesion_id BIGINT UNSIGNED NULL,
 periodo ENUM('mensual','anual') NULL,
 cantidad TINYINT UNSIGNED NOT NULL DEFAULT 1,
 unidad_centimos BIGINT UNSIGNED NOT NULL,
 modo ENUM('demo','real') NOT NULL,
 estado ENUM('borrador','revision','confirmado','observado','abandonado') NOT NULL DEFAULT 'borrador',
 operacion VARCHAR(80) NULL,
 detalle TEXT NOT NULL,
 creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 actualizado DATETIME NULL,
 admin_id BIGINT UNSIGNED NULL,
 motivo VARCHAR(1000) NULL,
 reserva_id BIGINT UNSIGNED NULL UNIQUE,
 plan_id BIGINT UNSIGNED NULL UNIQUE,
 KEY ix_usuario(usuario_id,tipo,estado), KEY ix_revision(estado,id), KEY ix_sesion(sesion_id,estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS tayta_codigo_presencial (
 reserva_id BIGINT UNSIGNED PRIMARY KEY,
 codigo VARCHAR(40) NOT NULL UNIQUE,
 canjeado DATETIME NULL,
 docente_id BIGINT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS tayta_sesion_referencia (
 sesion_id BIGINT UNSIGNED PRIMARY KEY,
 referencia VARCHAR(500) NULL,
 foto VARCHAR(255) NULL,
 materiales TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
