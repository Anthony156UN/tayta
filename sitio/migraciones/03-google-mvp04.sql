-- Ejecutar únicamente en la base de datos TAYTA, después de respaldarla.
-- No modifica usuarios, pagos ni planes existentes.
CREATE TABLE IF NOT EXISTS tayta_google_cuenta (
 google_sub VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 usuario_id INT UNSIGNED NOT NULL UNIQUE,
 vinculada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_tayta_google_usuario FOREIGN KEY(usuario_id) REFERENCES usuario(id)
) ENGINE=InnoDB;
