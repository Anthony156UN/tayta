-- Seleccionar la base de TAYTA Alwaysdata antes de ejecutar. No borra datos.
CREATE TABLE IF NOT EXISTS tayta_reporte_profesor (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 reserva_id INT UNSIGNED NOT NULL,
 reportante_id INT UNSIGNED NOT NULL,
 profesor_id INT UNSIGNED NOT NULL,
 categoria VARCHAR(24) NOT NULL,
 descripcion TEXT NOT NULL,
 estado ENUM('pendiente','resuelto','descartado') NOT NULL DEFAULT 'pendiente',
 creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 revisor_id INT UNSIGNED NULL,
 nota TEXT NULL,
 resuelto_en DATETIME NULL,
 UNIQUE KEY uq_tayta_rp_reserva (reserva_id),
 KEY ix_tayta_rp_estado (estado,id),
 KEY ix_tayta_rp_profesor (profesor_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
