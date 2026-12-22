ALTER TABLE clases ADD COLUMN IF NOT EXISTS precio_referencia_centimos INT UNSIGNED NULL;
ALTER TABLE solicitudes_academicas ADD COLUMN IF NOT EXISTS precio_referencia_centimos INT UNSIGNED NULL;