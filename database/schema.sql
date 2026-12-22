-- TAYTA | La experiencia se comparte
-- Revision tecnica 02, MariaDB 11.8 (objetivo 10.11+). Pendiente de ejecutar en el motor.
-- IMPORTAR SOLO EN UNA BASE DE PRUEBAS NUEVA Y VACIA. No es una migracion.
-- Sin datos reales, sin secretos, sin DROP ni CREATE DATABASE ni USE.
-- El backend debe usar UTC en la conexion, transacciones InnoDB y consultas preparadas.
SET NAMES utf8mb4;
SET time_zone = '+00:00';

CREATE TABLE usuarios (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 username VARCHAR(40) NOT NULL UNIQUE,
 nombres VARCHAR(80) NOT NULL,
 apellidos VARCHAR(100) NOT NULL,
 correo VARCHAR(254) NOT NULL UNIQUE,
 clave_hash VARCHAR(255) NULL,
 correo_verificado_en DATETIME(6) NULL,
 fecha_nacimiento DATE NULL,
 foto_ruta VARCHAR(255) NULL,
 estado ENUM('habilitado','deshabilitado') NOT NULL DEFAULT 'habilitado',
 preferencias_completadas BOOLEAN NOT NULL DEFAULT FALSE,
 terminos_version VARCHAR(32) NOT NULL,
 terminos_aceptados_en DATETIME(6) NOT NULL,
 creado_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 INDEX ix_usuario_nombre(apellidos,nombres)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE identidades_google (
 google_sub VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 usuario_id BIGINT UNSIGNED NOT NULL UNIQUE,
 vinculado_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tokens_cuenta (
 token_hash BINARY(32) PRIMARY KEY,
 usuario_id BIGINT UNSIGNED NOT NULL,
 finalidad ENUM('verificar_correo','recuperar_clave') NOT NULL,
 vence_en DATETIME(6) NOT NULL,
 usado_en DATETIME(6) NULL,
 FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
 INDEX ix_token_vencimiento(vence_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE administradores (
 usuario_id BIGINT UNSIGNED PRIMARY KEY,
 nivel ENUM('principal','operativo') NOT NULL,
 activo BOOLEAN NOT NULL DEFAULT TRUE,
 cambiar_clave BOOLEAN NOT NULL DEFAULT TRUE,
 creado_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Editorial entries only, never sourced from profiles, accounts or fixture classes.
CREATE TABLE portada_publica (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tipo ENUM('especialidad','docente','clase') NOT NULL,
 titulo VARCHAR(140) NOT NULL,
 resumen VARCHAR(500) NOT NULL,
 metadatos JSON NULL,
 empieza_en DATETIME(6) NULL,
 publicada BOOLEAN NOT NULL DEFAULT FALSE,
 orden SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 creado_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 CHECK (publicada IN (0,1)),
 CHECK ((tipo='clase' AND empieza_en IS NOT NULL) OR (tipo<>'clase' AND empieza_en IS NULL)),
 CHECK (CHAR_LENGTH(TRIM(titulo))>0 AND CHAR_LENGTH(TRIM(resumen))>0),
 INDEX ix_portada_publicacion(tipo,publicada,orden,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE anuncios_administrativos (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 titulo VARCHAR(120) NOT NULL,
 mensaje VARCHAR(1200) NOT NULL,
 imagen_ruta VARCHAR(36) NULL,
 texto_alternativo VARCHAR(180) NULL,
 estado ENUM('borrador','visible','oculto') NOT NULL DEFAULT 'borrador',
 publica_en DATETIME(6) NULL,
 termina_en DATETIME(6) NULL,
 publica_portada BOOLEAN NOT NULL DEFAULT FALSE,
 revision INT UNSIGNED NOT NULL DEFAULT 1,
 creado_por BIGINT UNSIGNED NOT NULL,
 actualizado_por BIGINT UNSIGNED NOT NULL,
 creado_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 actualizado_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 CONSTRAINT chk_anuncio_publicacion CHECK (estado<>'visible' OR publica_en IS NOT NULL),
 CONSTRAINT chk_anuncio_margen CHECK (publica_en IS NULL OR termina_en IS NULL OR termina_en>publica_en),
 CONSTRAINT chk_anuncio_alternativa CHECK ((imagen_ruta IS NULL AND texto_alternativo IS NULL) OR (imagen_ruta IS NOT NULL AND texto_alternativo IS NOT NULL)),
 FOREIGN KEY (creado_por) REFERENCES administradores(usuario_id),
 FOREIGN KEY (actualizado_por) REFERENCES administradores(usuario_id),
 INDEX ix_anuncio_visible (estado,publica_en,termina_en),
 INDEX ix_anuncio_actualizado (actualizado_en,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE especialidades (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nombre VARCHAR(100) NOT NULL UNIQUE,
 slug VARCHAR(120) NOT NULL UNIQUE,
 activo BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE preferencias_usuario (
 usuario_id BIGINT UNSIGNED NOT NULL,
 especialidad_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY (usuario_id,especialidad_id),
 FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
 FOREIGN KEY (especialidad_id) REFERENCES especialidades(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE perfiles_docentes (
 usuario_id BIGINT UNSIGNED PRIMARY KEY,
 biografia TEXT NULL,
 portada_ruta VARCHAR(255) NULL,
 creado_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE docente_especialidades (
 docente_id BIGINT UNSIGNED NOT NULL,
 especialidad_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY (docente_id,especialidad_id),
 FOREIGN KEY (docente_id) REFERENCES perfiles_docentes(usuario_id),
 FOREIGN KEY (especialidad_id) REFERENCES especialidades(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE distritos (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nombre VARCHAR(100) NOT NULL,
 ubigeo CHAR(6) CHARACTER SET ascii COLLATE ascii_bin NULL UNIQUE,
 provincia VARCHAR(100) NOT NULL,
 departamento VARCHAR(100) NOT NULL,
 activo BOOLEAN NOT NULL DEFAULT TRUE,
 UNIQUE (departamento,provincia,nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE publicaciones_docentes (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 docente_id BIGINT UNSIGNED NOT NULL,
 imagen_ruta VARCHAR(255) NOT NULL,
 descripcion VARCHAR(1000) NULL,
 estado ENUM('visible','oculta','retirada') NOT NULL DEFAULT 'visible',
 creado_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 FOREIGN KEY (docente_id) REFERENCES perfiles_docentes(usuario_id),
 INDEX ix_publicacion(docente_id,estado,creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Las tarifas son versiones inmutables; desactivar y crear una nueva.
CREATE TABLE tarifas_docentes (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 periodo ENUM('mensual','anual') NOT NULL,
 dias SMALLINT UNSIGNED NOT NULL,
 importe_centimos BIGINT UNSIGNED NOT NULL,
 vigente_desde DATETIME(6) NOT NULL,
 vigente_hasta DATETIME(6) NULL,
 activo BOOLEAN NOT NULL DEFAULT FALSE,
 periodo_activo VARCHAR(12) GENERATED ALWAYS AS (CASE WHEN activo=1 THEN periodo ELSE NULL END) STORED,
 creado_por BIGINT UNSIGNED NOT NULL,
 UNIQUE (periodo_activo),
 CHECK (importe_centimos>0),
 CHECK ((periodo='mensual' AND dias=30) OR (periodo='anual' AND dias=365)),
 CHECK (vigente_hasta IS NULL OR vigente_hasta>vigente_desde),
 FOREIGN KEY (creado_por) REFERENCES administradores(usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE clases (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 docente_id BIGINT UNSIGNED NOT NULL,
 especialidad_id BIGINT UNSIGNED NOT NULL,
 titulo VARCHAR(150) NOT NULL,
 descripcion TEXT NOT NULL,
 materiales TEXT NULL,
 foto_ruta VARCHAR(255) NULL,
 modalidad ENUM('virtual','presencial') NOT NULL,
 distrito_id BIGINT UNSIGNED NULL,
 direccion VARCHAR(240) NULL,
 referencia_lugar VARCHAR(500) NULL,
 meet_url VARCHAR(512) NULL,
 inicio_en DATETIME(6) NOT NULL,
 duracion_min SMALLINT UNSIGNED NOT NULL,
 precio_centimos BIGINT UNSIGNED NOT NULL,
 capacidad SMALLINT UNSIGNED NOT NULL,
 estado ENUM('borrador','publicada','en_curso','finalizada','cancelada','no_realizada') NOT NULL DEFAULT 'borrador',
 iniciada_en DATETIME(6) NULL,
 finalizada_en DATETIME(6) NULL,
 creado_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 FOREIGN KEY (docente_id) REFERENCES perfiles_docentes(usuario_id),
 FOREIGN KEY (especialidad_id) REFERENCES especialidades(id),
 FOREIGN KEY (distrito_id) REFERENCES distritos(id),
 CHECK (duracion_min>0 AND capacidad>0),
 CHECK (finalizada_en IS NULL OR (iniciada_en IS NOT NULL AND finalizada_en>=iniciada_en)),
 CHECK (estado<>'en_curso' OR iniciada_en IS NOT NULL),
 CHECK (estado<>'finalizada' OR finalizada_en IS NOT NULL),
 CHECK ((modalidad='virtual' AND meet_url IS NOT NULL AND distrito_id IS NULL AND direccion IS NULL) OR (modalidad='presencial' AND meet_url IS NULL AND distrito_id IS NOT NULL AND direccion IS NOT NULL)),
 INDEX ix_clase_catalogo(estado,inicio_en,especialidad_id),
 INDEX ix_clase_docente(docente_id,inicio_en,estado),
 INDEX ix_clase_modalidad(modalidad,distrito_id,inicio_en),
 INDEX ix_clase_titulo(titulo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Crear una solicitud solo al recibir una declaracion real o al registrarla el admin.
-- Abrir el borrador Gmail no crea una solicitud, operacion ni reserva de cupo.
CREATE TABLE solicitudes_pago (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 usuario_id BIGINT UNSIGNED NOT NULL,
 tipo ENUM('ALU','PRO') NOT NULL,
 clase_id BIGINT UNSIGNED NULL,
 tarifa_id BIGINT UNSIGNED NULL,
 cantidad TINYINT UNSIGNED NOT NULL DEFAULT 1,
 unidad_centimos BIGINT UNSIGNED NOT NULL,
 dias_por_unidad SMALLINT UNSIGNED NULL,
 estado ENUM('revision','observada','aplicada','rechazada','cerrada') NOT NULL DEFAULT 'revision',
 clave_idempotencia VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 creado_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
 FOREIGN KEY (clase_id) REFERENCES clases(id),
 FOREIGN KEY (tarifa_id) REFERENCES tarifas_docentes(id),
 CHECK (unidad_centimos>0),
 CHECK ((tipo='ALU' AND clase_id IS NOT NULL AND tarifa_id IS NULL AND cantidad=1 AND dias_por_unidad IS NULL) OR (tipo='PRO' AND clase_id IS NULL AND tarifa_id IS NOT NULL AND dias_por_unidad IS NOT NULL AND ((dias_por_unidad=30 AND cantidad BETWEEN 1 AND 11) OR (dias_por_unidad=365 AND cantidad=1)))),
 INDEX ix_solicitud_usuario(usuario_id,estado,creado_en),
 INDEX ix_solicitud_revision(estado,creado_en),
 INDEX ix_solicitud_clase(clase_id,usuario_id,estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Un abono puede existir sin servicio aplicado (ej. ultimo cupo ocupado).
-- destino_clave identifica la cuenta receptora sin guardar su numero ni secreto.
CREATE TABLE abonos (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 usuario_id BIGINT UNSIGNED NOT NULL,
 solicitud_id BIGINT UNSIGNED NULL,
 medio ENUM('yape','otro_historico') NOT NULL DEFAULT 'yape',
 destino_clave VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 referencia_bancaria VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 importe_centimos BIGINT UNSIGNED NOT NULL,
 recibido_en DATETIME(6) NOT NULL,
 verificado_por BIGINT UNSIGNED NOT NULL,
 verificado_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 observacion VARCHAR(1000) NULL,
 UNIQUE (medio,destino_clave,referencia_bancaria),
 CHECK (importe_centimos>0),
 CHECK (CHAR_LENGTH(TRIM(referencia_bancaria))>0 AND referencia_bancaria=TRIM(referencia_bancaria)),
 FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
 FOREIGN KEY (solicitud_id) REFERENCES solicitudes_pago(id),
 FOREIGN KEY (verificado_por) REFERENCES administradores(usuario_id),
 INDEX ix_abono_usuario(usuario_id,recibido_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ID global AUTO_INCREMENT. El codigo visible se deriva de tipo e id.
-- No se reutiliza ni modifica. Los saltos por rollback son aceptables.
CREATE TABLE solicitudes_academicas (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 usuario_id BIGINT UNSIGNED NOT NULL,
 tipo ENUM('ALU','PRO') NOT NULL,
 clase_id BIGINT UNSIGNED NULL,
 dias INT UNSIGNED NULL,
 importe_centimos INT UNSIGNED NOT NULL DEFAULT 0,
 comprobante VARCHAR(36) NOT NULL,
 estado ENUM('pendiente','confirmada','rechazada') NOT NULL DEFAULT 'pendiente',
 clave CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 pendiente_target BIGINT UNSIGNED GENERATED ALWAYS AS (CASE WHEN estado='pendiente' THEN COALESCE(clase_id,0) ELSE NULL END) STORED,
 creado_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 resuelto_en DATETIME(6) NULL,
 resuelto_por BIGINT UNSIGNED NULL,
 UNIQUE KEY uq_academica_pendiente(usuario_id,tipo,pendiente_target),
 CHECK (importe_centimos=0),
 CHECK ((tipo='ALU' AND clase_id IS NOT NULL AND dias IS NULL) OR (tipo='PRO' AND clase_id IS NULL AND dias IS NOT NULL AND dias IN (30,365))),
 FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
 FOREIGN KEY (clase_id) REFERENCES clases(id),
 FOREIGN KEY (resuelto_por) REFERENCES administradores(usuario_id),
 INDEX ix_academica_estado(estado,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE operaciones (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 solicitud_id BIGINT UNSIGNED NULL UNIQUE,
 abono_id BIGINT UNSIGNED NULL UNIQUE,
 solicitud_academica_id BIGINT UNSIGNED NULL UNIQUE,
 CONSTRAINT ck_operacion_origen CHECK ((solicitud_academica_id IS NULL AND solicitud_id IS NOT NULL AND abono_id IS NOT NULL) OR (solicitud_academica_id IS NOT NULL AND solicitud_id IS NULL AND abono_id IS NULL)),
 FOREIGN KEY (solicitud_academica_id) REFERENCES solicitudes_academicas(id),
 tipo ENUM('ALU','PRO') NOT NULL,
 concepto ENUM('inscripcion','activacion','renovacion','reactivacion') NOT NULL,
 confirmado_por BIGINT UNSIGNED NOT NULL,
 confirmado_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 CHECK ((tipo='ALU' AND concepto='inscripcion') OR (tipo='PRO' AND concepto IN ('activacion','renovacion','reactivacion'))),
 FOREIGN KEY (solicitud_id) REFERENCES solicitudes_pago(id),
 FOREIGN KEY (abono_id) REFERENCES abonos(id),
 FOREIGN KEY (confirmado_por) REFERENCES administradores(usuario_id),
 INDEX ix_operacion_historial(tipo,confirmado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE alias_operacion (
 codigo_original VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 operacion_id BIGINT UNSIGNED NOT NULL,
 FOREIGN KEY (operacion_id) REFERENCES operaciones(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE inscripciones (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 clase_id BIGINT UNSIGNED NOT NULL,
 alumno_id BIGINT UNSIGNED NOT NULL,
 operacion_id BIGINT UNSIGNED NOT NULL UNIQUE,
 estado ENUM('confirmada','cancelada') NOT NULL DEFAULT 'confirmada',
 activa TINYINT GENERATED ALWAYS AS (CASE WHEN estado='confirmada' THEN 1 ELSE NULL END) STORED,
 creada_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 UNIQUE (clase_id,alumno_id,activa),
 FOREIGN KEY (clase_id) REFERENCES clases(id),
 FOREIGN KEY (alumno_id) REFERENCES usuarios(id),
 FOREIGN KEY (operacion_id) REFERENCES operaciones(id),
 INDEX ix_inscripcion_alumno(alumno_id,estado,creada_en),
 INDEX ix_inscripcion_cupos(clase_id,estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE asistencia (
 inscripcion_id BIGINT UNSIGNED PRIMARY KEY,
 estado ENUM('pendiente','presente','ausente') NOT NULL DEFAULT 'pendiente',
 registrado_por BIGINT UNSIGNED NULL,
 actualizado_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
 FOREIGN KEY (inscripcion_id) REFERENCES inscripciones(id),
 FOREIGN KEY (registrado_por) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE codigos_asistencia (
 inscripcion_id BIGINT UNSIGNED PRIMARY KEY,
 codigo_hmac BINARY(32) NOT NULL UNIQUE,
 vence_en DATETIME(6) NOT NULL,
 usado_en DATETIME(6) NULL,
 FOREIGN KEY (inscripcion_id) REFERENCES inscripciones(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ciclo agrupa activacion y renovaciones; una reactivacion abre otro ciclo.
-- La vigencia se deriva de las fechas de periodos, no de un contador duplicado.
CREATE TABLE ciclos_docentes (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 docente_id BIGINT UNSIGNED NOT NULL,
 estado ENUM('abierto','cerrado','cancelado') NOT NULL DEFAULT 'abierto',
 abierto TINYINT GENERATED ALWAYS AS (CASE WHEN estado='abierto' THEN 1 ELSE NULL END) STORED,
 creado_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 UNIQUE (docente_id,abierto),
 FOREIGN KEY (docente_id) REFERENCES perfiles_docentes(usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE periodos_docentes (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 ciclo_id BIGINT UNSIGNED NOT NULL,
 operacion_id BIGINT UNSIGNED NOT NULL UNIQUE,
 inicio_en DATETIME(6) NOT NULL,
 vence_en DATETIME(6) NOT NULL,
 FOREIGN KEY (ciclo_id) REFERENCES ciclos_docentes(id),
 FOREIGN KEY (operacion_id) REFERENCES operaciones(id),
 CHECK (vence_en>inicio_en),
 INDEX ix_periodo_ciclo(ciclo_id,inicio_en,vence_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Una solicitud puede provenir del profesor/alumno o ser iniciada por el admin.
-- El objetivo de una cancelacion es explicito; no se borra el pago.
CREATE TABLE cancelaciones (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 clase_id BIGINT UNSIGNED NULL,
 inscripcion_id BIGINT UNSIGNED NULL,
 ciclo_id BIGINT UNSIGNED NULL,
 operacion_origen_id BIGINT UNSIGNED NULL,
 solicitado_por BIGINT UNSIGNED NOT NULL,
 motivo VARCHAR(1000) NOT NULL,
 estado ENUM('pendiente','aprobada','rechazada') NOT NULL DEFAULT 'pendiente',
 resuelto_por BIGINT UNSIGNED NULL,
 resuelto_en DATETIME(6) NULL,
 motivo_resolucion VARCHAR(1000) NULL,
 en_tramite TINYINT GENERATED ALWAYS AS (CASE WHEN estado IN ('pendiente','aprobada') THEN 1 ELSE NULL END) STORED,
 UNIQUE (clase_id,en_tramite),
 UNIQUE (inscripcion_id,en_tramite),
 UNIQUE (ciclo_id,en_tramite),
 creado_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 CHECK ((clase_id IS NOT NULL)+(inscripcion_id IS NOT NULL)+(ciclo_id IS NOT NULL)=1),
 CHECK ((estado='pendiente' AND resuelto_por IS NULL AND resuelto_en IS NULL) OR (estado<>'pendiente' AND resuelto_por IS NOT NULL AND resuelto_en IS NOT NULL AND motivo_resolucion IS NOT NULL AND CHAR_LENGTH(TRIM(motivo_resolucion))>0)),
 CHECK (CHAR_LENGTH(TRIM(motivo))>0),
 FOREIGN KEY (clase_id) REFERENCES clases(id),
 FOREIGN KEY (inscripcion_id) REFERENCES inscripciones(id),
 FOREIGN KEY (ciclo_id) REFERENCES ciclos_docentes(id),
 FOREIGN KEY (operacion_origen_id) REFERENCES operaciones(id),
 FOREIGN KEY (solicitado_por) REFERENCES usuarios(id),
 FOREIGN KEY (resuelto_por) REFERENCES administradores(usuario_id),
 INDEX ix_cancelacion_revision(estado,creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Registro global de salidas reales; una misma referencia no se reutiliza
-- entre devoluciones y liquidaciones. La aplicacion valida el tipo y los importes.
CREATE TABLE salidas_dinero (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tipo ENUM('devolucion','liquidacion') NOT NULL,
 referencia_salida VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 importe_centimos BIGINT UNSIGNED NOT NULL,
 transferido_en DATETIME(6) NOT NULL,
 registrado_por BIGINT UNSIGNED NOT NULL,
 CHECK (importe_centimos>0),
 CHECK (CHAR_LENGTH(TRIM(referencia_salida))>0 AND referencia_salida=TRIM(referencia_salida)),
 FOREIGN KEY (registrado_por) REFERENCES administradores(usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE devoluciones (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 abono_id BIGINT UNSIGNED NOT NULL,
 cancelacion_id BIGINT UNSIGNED NULL,
 importe_centimos BIGINT UNSIGNED NOT NULL,
 estado ENUM('pendiente','realizada','descartada') NOT NULL DEFAULT 'pendiente',
 motivo VARCHAR(1000) NOT NULL,
 salida_id BIGINT UNSIGNED NULL UNIQUE,
 registrado_por BIGINT UNSIGNED NOT NULL,
 ejecutado_por BIGINT UNSIGNED NULL,
 ejecutado_en DATETIME(6) NULL,
 creado_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 CHECK (importe_centimos>0),
 CHECK ((estado='realizada' AND salida_id IS NOT NULL AND ejecutado_en IS NOT NULL AND ejecutado_por IS NOT NULL) OR (estado<>'realizada' AND salida_id IS NULL AND ejecutado_en IS NULL AND ejecutado_por IS NULL)),
 FOREIGN KEY (salida_id) REFERENCES salidas_dinero(id),
 FOREIGN KEY (abono_id) REFERENCES abonos(id),
 FOREIGN KEY (cancelacion_id) REFERENCES cancelaciones(id),
 FOREIGN KEY (registrado_por) REFERENCES administradores(usuario_id),
 FOREIGN KEY (ejecutado_por) REFERENCES administradores(usuario_id),
 INDEX ix_devolucion_estado(estado,creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Liquidacion: cada salida real y su distribucion entre inscripciones.
-- No implica que la politica de comision o elegibilidad ya este aprobada.
CREATE TABLE liquidaciones (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 docente_id BIGINT UNSIGNED NOT NULL,
 salida_id BIGINT UNSIGNED NOT NULL UNIQUE,
 observacion VARCHAR(1000) NULL,
 FOREIGN KEY (docente_id) REFERENCES perfiles_docentes(usuario_id),
 FOREIGN KEY (salida_id) REFERENCES salidas_dinero(id),
 INDEX ix_liquidacion_docente(docente_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE liquidacion_detalles (
 liquidacion_id BIGINT UNSIGNED NOT NULL,
 inscripcion_id BIGINT UNSIGNED NOT NULL,
 importe_centimos BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY (liquidacion_id,inscripcion_id),
 FOREIGN KEY (liquidacion_id) REFERENCES liquidaciones(id),
 FOREIGN KEY (inscripcion_id) REFERENCES inscripciones(id),
 CHECK (importe_centimos>0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE valoraciones (
 inscripcion_id BIGINT UNSIGNED PRIMARY KEY,
 estrellas TINYINT UNSIGNED NOT NULL,
 comentario VARCHAR(1200) NULL,
 comentario_oculto_en DATETIME(6) NULL,
 comentario_oculto_por BIGINT UNSIGNED NULL,
 creado_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 CHECK (estrellas BETWEEN 1 AND 5),
 CHECK ((comentario_oculto_en IS NULL AND comentario_oculto_por IS NULL) OR (comentario_oculto_en IS NOT NULL AND comentario_oculto_por IS NOT NULL AND comentario IS NOT NULL)),
 FOREIGN KEY (inscripcion_id) REFERENCES inscripciones(id),
 FOREIGN KEY (comentario_oculto_por) REFERENCES administradores(usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reportes (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 reportante_id BIGINT UNSIGNED NOT NULL,
 reportado_id BIGINT UNSIGNED NOT NULL,
 inscripcion_id BIGINT UNSIGNED NULL,
 publicacion_id BIGINT UNSIGNED NULL,
 valoracion_id BIGINT UNSIGNED NULL,
 categoria VARCHAR(60) NOT NULL,
 descripcion TEXT NOT NULL,
 estado ENUM('pendiente','resuelto','descartado') NOT NULL DEFAULT 'pendiente',
 revisado_por BIGINT UNSIGNED NULL,
 resuelto_en DATETIME(6) NULL,
 nota_privada TEXT NULL,
 creado_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 UNIQUE (reportante_id,inscripcion_id),
 UNIQUE (reportante_id,publicacion_id),
 UNIQUE (reportante_id,valoracion_id),
 CHECK (reportante_id<>reportado_id),
 CHECK ((estado='pendiente' AND revisado_por IS NULL AND resuelto_en IS NULL) OR (estado<>'pendiente' AND revisado_por IS NOT NULL AND resuelto_en IS NOT NULL)),
 CHECK ((inscripcion_id IS NOT NULL)+(publicacion_id IS NOT NULL)+(valoracion_id IS NOT NULL)=1),
 FOREIGN KEY (reportante_id) REFERENCES usuarios(id),
 FOREIGN KEY (reportado_id) REFERENCES usuarios(id),
 FOREIGN KEY (inscripcion_id) REFERENCES inscripciones(id),
 FOREIGN KEY (publicacion_id) REFERENCES publicaciones_docentes(id),
 FOREIGN KEY (valoracion_id) REFERENCES valoraciones(inscripcion_id),
 FOREIGN KEY (revisado_por) REFERENCES administradores(usuario_id),
 INDEX ix_reporte_revision(estado,creado_en),
 INDEX ix_reporte_antecedentes(reportado_id,estado,creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sanciones (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 usuario_id BIGINT UNSIGNED NOT NULL,
 tipo ENUM('primera_advertencia','segunda_advertencia','suspension') NOT NULL,
 motivo_privado TEXT NOT NULL,
 aviso_publicable VARCHAR(1000) NOT NULL,
 inicio_en DATETIME(6) NOT NULL,
 vence_en DATETIME(6) NULL,
 aplicado_por BIGINT UNSIGNED NOT NULL,
 revocado_en DATETIME(6) NULL,
 revocado_por BIGINT UNSIGNED NULL,
 motivo_revocacion VARCHAR(1000) NULL,
 CHECK ((tipo='suspension' AND vence_en IS NOT NULL AND vence_en=DATE_ADD(inicio_en,INTERVAL 24 HOUR)) OR (tipo<>'suspension' AND vence_en IS NULL)),
 CHECK ((revocado_en IS NULL AND revocado_por IS NULL AND motivo_revocacion IS NULL) OR (revocado_en IS NOT NULL AND revocado_por IS NOT NULL AND motivo_revocacion IS NOT NULL AND CHAR_LENGTH(TRIM(motivo_revocacion))>0 AND revocado_en>=inicio_en)),
 FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
 FOREIGN KEY (aplicado_por) REFERENCES administradores(usuario_id),
 FOREIGN KEY (revocado_por) REFERENCES administradores(usuario_id),
 INDEX ix_sancion_usuario(usuario_id,tipo,inicio_en,vence_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sancion_reportes (
 sancion_id BIGINT UNSIGNED NOT NULL,
 reporte_id BIGINT UNSIGNED NOT NULL UNIQUE,
 PRIMARY KEY (sancion_id,reporte_id),
 FOREIGN KEY (sancion_id) REFERENCES sanciones(id),
 FOREIGN KEY (reporte_id) REFERENCES reportes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notificaciones (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 usuario_id BIGINT UNSIGNED NOT NULL,
 tipo VARCHAR(50) NOT NULL,
 titulo VARCHAR(150) NOT NULL,
 mensaje VARCHAR(1000) NOT NULL,
 inscripcion_id BIGINT UNSIGNED NULL,
 operacion_id BIGINT UNSIGNED NULL,
 clase_id BIGINT UNSIGNED NULL,
 sancion_id BIGINT UNSIGNED NULL,
 clave_evento VARCHAR(120) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 leido_en DATETIME(6) NULL,
 resuelto_en DATETIME(6) NULL,
 creado_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
 FOREIGN KEY (inscripcion_id) REFERENCES inscripciones(id),
 FOREIGN KEY (operacion_id) REFERENCES operaciones(id),
 FOREIGN KEY (clase_id) REFERENCES clases(id),
 FOREIGN KEY (sancion_id) REFERENCES sanciones(id),
 INDEX ix_notificacion_usuario(usuario_id,leido_en,creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Opcional para avisos por correo y recuperacion de cuenta; no lee Gmail ni confirma pagos.
CREATE TABLE cola_correo (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 usuario_id BIGINT UNSIGNED NOT NULL,
 clave_evento VARCHAR(120) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 tipo VARCHAR(50) NOT NULL,
 estado ENUM('pendiente','en_proceso','enviado','fallido') NOT NULL DEFAULT 'pendiente',
 intentos SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 siguiente_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 enviado_en DATETIME(6) NULL,
 FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
 INDEX ix_cola_correo(estado,siguiente_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Solo configuracion no secreta. Las credenciales viven fuera de la BD y del repo.
CREATE TABLE configuracion (
 clave VARCHAR(100) PRIMARY KEY,
 valor VARCHAR(1000) NOT NULL,
 actualizado_por BIGINT UNSIGNED NOT NULL,
 actualizado_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
 FOREIGN KEY (actualizado_por) REFERENCES administradores(usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE auditoria (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 actor_id BIGINT UNSIGNED NULL,
 accion VARCHAR(80) NOT NULL,
 entidad VARCHAR(60) NOT NULL,
 entidad_id BIGINT UNSIGNED NULL,
 operacion_id BIGINT UNSIGNED NULL,
 motivo VARCHAR(1000) NULL,
 datos_anteriores JSON NULL,
 datos_posteriores JSON NULL,
 creado_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 FOREIGN KEY (actor_id) REFERENCES usuarios(id),
 FOREIGN KEY (operacion_id) REFERENCES operaciones(id),
 INDEX ix_auditoria_actor(actor_id,creado_en),
 INDEX ix_auditoria_entidad(entidad,entidad_id,creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE migraciones (
 version VARCHAR(100) PRIMARY KEY,
 aplicada_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Vistas internas: no exponer directamente al publico.
CREATE SQL SECURITY INVOKER VIEW v_operaciones AS
SELECT o.id, CONCAT('TAYTA-',o.tipo,'-',LPAD(CAST(o.id AS CHAR),GREATEST(6,CHAR_LENGTH(CAST(o.id AS CHAR))),'0')) AS codigo,
       o.tipo,o.concepto,s.usuario_id,s.clase_id,a.id AS abono_id,a.importe_centimos,o.confirmado_en
FROM operaciones o JOIN solicitudes_pago s ON s.id=o.solicitud_id JOIN abonos a ON a.id=o.abono_id;

CREATE SQL SECURITY INVOKER VIEW v_valoracion_docente AS
SELECT c.docente_id, COUNT(*) AS total_valoraciones, AVG(v.estrellas) AS promedio
FROM valoraciones v JOIN inscripciones i ON i.id=v.inscripcion_id JOIN clases c ON c.id=i.clase_id JOIN asistencia a ON a.inscripcion_id=i.id
WHERE i.estado='confirmada' AND c.estado='finalizada' AND a.estado='presente'
GROUP BY c.docente_id;

-- Auditoria append-only. El instalador necesita permisos para crear triggers;
-- el usuario de la aplicacion no debe tener privilegios DROP/ALTER/TRIGGER.
CREATE TRIGGER auditoria_no_editar BEFORE UPDATE ON auditoria
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='La auditoria no se modifica';
CREATE TRIGGER auditoria_no_borrar BEFORE DELETE ON auditoria
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='La auditoria no se elimina';


-- Integridad transversal: restricciones adicionales, no sustituyen las transacciones del servicio.
DELIMITER $$
CREATE TRIGGER abono_validar_alta BEFORE INSERT ON abonos FOR EACH ROW
BEGIN
 IF NEW.solicitud_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM solicitudes_pago s WHERE s.id=NEW.solicitud_id AND s.usuario_id=NEW.usuario_id) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Solicitud de otro usuario';
 END IF;
END$$
CREATE TRIGGER abono_proteger BEFORE UPDATE ON abonos FOR EACH ROW
BEGIN
 IF NOT (NEW.id <=> OLD.id AND NEW.usuario_id <=> OLD.usuario_id AND NEW.medio <=> OLD.medio AND NEW.destino_clave <=> OLD.destino_clave AND NEW.referencia_bancaria <=> OLD.referencia_bancaria AND NEW.importe_centimos <=> OLD.importe_centimos AND NEW.recibido_en <=> OLD.recibido_en AND NEW.verificado_por <=> OLD.verificado_por AND NEW.verificado_en <=> OLD.verificado_en) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Hechos del abono inmutables';
 END IF;
 IF (OLD.solicitud_id IS NOT NULL AND NOT (NEW.solicitud_id <=> OLD.solicitud_id)) OR (NEW.solicitud_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM solicitudes_pago s WHERE s.id=NEW.solicitud_id AND s.usuario_id=NEW.usuario_id)) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Vinculo de abono invalido';
 END IF;
END$$
CREATE TRIGGER solicitud_proteger BEFORE UPDATE ON solicitudes_pago FOR EACH ROW
BEGIN
 IF NOT (NEW.id <=> OLD.id AND NEW.usuario_id <=> OLD.usuario_id AND NEW.tipo <=> OLD.tipo AND NEW.clase_id <=> OLD.clase_id AND NEW.tarifa_id <=> OLD.tarifa_id AND NEW.cantidad <=> OLD.cantidad AND NEW.unidad_centimos <=> OLD.unidad_centimos AND NEW.dias_por_unidad <=> OLD.dias_por_unidad AND NEW.clave_idempotencia <=> OLD.clave_idempotencia AND NEW.creado_en <=> OLD.creado_en) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Datos contratados inmutables';
 END IF;
END$$
CREATE TRIGGER operacion_validar_alta BEFORE INSERT ON operaciones FOR EACH ROW
BEGIN
 IF NEW.solicitud_academica_id IS NOT NULL THEN
  IF NOT EXISTS (SELECT 1 FROM solicitudes_academicas s JOIN administradores a ON a.usuario_id=NEW.confirmado_por WHERE s.id=NEW.solicitud_academica_id AND s.tipo=NEW.tipo AND s.estado='pendiente' AND s.importe_centimos=0 AND a.activo=1 AND a.nivel='principal' AND a.cambiar_clave=0) THEN
   SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Operacion academica incompatible';
  END IF;
 ELSEIF NOT EXISTS (SELECT 1 FROM solicitudes_pago s JOIN abonos a ON a.id=NEW.abono_id WHERE s.id=NEW.solicitud_id AND s.tipo=NEW.tipo AND s.estado IN ('revision','observada') AND a.solicitud_id=s.id AND a.usuario_id=s.usuario_id AND a.importe_centimos=s.unidad_centimos*s.cantidad) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Operacion incompatible con solicitud o abono';
 END IF;
END$$
CREATE TRIGGER operacion_no_editar BEFORE UPDATE ON operaciones FOR EACH ROW
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Operacion confirmada inmutable'$$
CREATE TRIGGER operacion_no_borrar BEFORE DELETE ON operaciones FOR EACH ROW
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Operacion confirmada no se elimina'$$
CREATE TRIGGER inscripcion_validar_alta BEFORE INSERT ON inscripciones FOR EACH ROW
BEGIN
 IF NOT EXISTS (SELECT 1 FROM operaciones o JOIN solicitudes_pago s ON s.id=o.solicitud_id JOIN clases c ON c.id=s.clase_id WHERE o.id=NEW.operacion_id AND o.tipo='ALU' AND s.clase_id=NEW.clase_id AND s.usuario_id=NEW.alumno_id AND c.docente_id<>NEW.alumno_id)
 AND NOT EXISTS (SELECT 1 FROM operaciones o JOIN solicitudes_academicas s ON s.id=o.solicitud_academica_id JOIN clases c ON c.id=s.clase_id WHERE o.id=NEW.operacion_id AND o.tipo='ALU' AND s.estado='pendiente' AND s.clase_id=NEW.clase_id AND s.usuario_id=NEW.alumno_id AND c.docente_id<>NEW.alumno_id) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Inscripcion incompatible con operacion';
 END IF;
END$$
CREATE TRIGGER inscripcion_proteger BEFORE UPDATE ON inscripciones FOR EACH ROW
BEGIN
 IF NOT (NEW.id <=> OLD.id AND NEW.clase_id <=> OLD.clase_id AND NEW.alumno_id <=> OLD.alumno_id AND NEW.operacion_id <=> OLD.operacion_id AND NEW.creada_en <=> OLD.creada_en) OR (OLD.estado='cancelada' AND NEW.estado<>'cancelada') THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Inscripcion historica inmutable';
 END IF;
END$$
CREATE TRIGGER periodo_validar_alta BEFORE INSERT ON periodos_docentes FOR EACH ROW
BEGIN
 IF NOT EXISTS (SELECT 1 FROM operaciones o JOIN solicitudes_pago s ON s.id=o.solicitud_id JOIN ciclos_docentes c ON c.id=NEW.ciclo_id WHERE o.id=NEW.operacion_id AND o.tipo='PRO' AND s.usuario_id=c.docente_id AND NEW.vence_en=DATE_ADD(NEW.inicio_en,INTERVAL (s.dias_por_unidad*s.cantidad) DAY))
 AND NOT EXISTS (SELECT 1 FROM operaciones o JOIN solicitudes_academicas s ON s.id=o.solicitud_academica_id JOIN ciclos_docentes c ON c.id=NEW.ciclo_id WHERE o.id=NEW.operacion_id AND o.tipo='PRO' AND s.estado='pendiente' AND s.usuario_id=c.docente_id AND NEW.vence_en=DATE_ADD(NEW.inicio_en,INTERVAL s.dias DAY)) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Periodo incompatible con operacion';
 END IF;
END$$
CREATE TRIGGER periodo_no_editar BEFORE UPDATE ON periodos_docentes FOR EACH ROW
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Periodo contratado inmutable'$$
CREATE TRIGGER salida_no_editar BEFORE UPDATE ON salidas_dinero FOR EACH ROW
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Salida real inmutable'$$
CREATE TRIGGER salida_no_borrar BEFORE DELETE ON salidas_dinero FOR EACH ROW
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Salida real no se elimina'$$
CREATE TRIGGER devolucion_validar_alta BEFORE INSERT ON devoluciones FOR EACH ROW
BEGIN
 IF NOT EXISTS (SELECT 1 FROM abonos a WHERE a.id=NEW.abono_id AND NEW.importe_centimos<=a.importe_centimos) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Devolucion superior al abono';
 END IF;
 IF NEW.salida_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM salidas_dinero s WHERE s.id=NEW.salida_id AND s.tipo='devolucion' AND s.importe_centimos=NEW.importe_centimos) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Salida de devolucion incompatible';
 END IF;
END$$
CREATE TRIGGER devolucion_validar_cambio BEFORE UPDATE ON devoluciones FOR EACH ROW
BEGIN
 IF NOT (NEW.id <=> OLD.id AND NEW.abono_id <=> OLD.abono_id AND NEW.cancelacion_id <=> OLD.cancelacion_id AND NEW.importe_centimos <=> OLD.importe_centimos) OR OLD.estado<>'pendiente' THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Devolucion historica inmutable';
 END IF;
 IF NEW.salida_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM salidas_dinero s WHERE s.id=NEW.salida_id AND s.tipo='devolucion' AND s.importe_centimos=NEW.importe_centimos) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Salida de devolucion incompatible';
 END IF;
END$$
CREATE TRIGGER liquidacion_validar_alta BEFORE INSERT ON liquidaciones FOR EACH ROW
BEGIN
 IF NOT EXISTS (SELECT 1 FROM salidas_dinero s WHERE s.id=NEW.salida_id AND s.tipo='liquidacion') THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Salida de liquidacion incompatible';
 END IF;
END$$
CREATE TRIGGER liquidacion_detalle_validar BEFORE INSERT ON liquidacion_detalles FOR EACH ROW
BEGIN
 IF NOT EXISTS (SELECT 1 FROM liquidaciones l JOIN inscripciones i ON i.id=NEW.inscripcion_id JOIN clases c ON c.id=i.clase_id WHERE l.id=NEW.liquidacion_id AND l.docente_id=c.docente_id AND c.estado='finalizada') THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Detalle de liquidacion incompatible';
 END IF;
END$$
CREATE TRIGGER valoracion_validar_alta BEFORE INSERT ON valoraciones FOR EACH ROW
BEGIN
 IF NOT EXISTS (SELECT 1 FROM inscripciones i JOIN clases c ON c.id=i.clase_id JOIN asistencia a ON a.inscripcion_id=i.id WHERE i.id=NEW.inscripcion_id AND i.estado='confirmada' AND c.estado='finalizada' AND a.estado='presente') THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Clase no elegible para valorar';
 END IF;
END$$
CREATE TRIGGER valoracion_proteger BEFORE UPDATE ON valoraciones FOR EACH ROW
BEGIN
 IF NOT (NEW.inscripcion_id <=> OLD.inscripcion_id AND NEW.estrellas <=> OLD.estrellas AND NEW.comentario <=> OLD.comentario AND NEW.creado_en <=> OLD.creado_en) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Valoracion original inmutable';
 END IF;
END$$
CREATE TRIGGER tarifa_proteger BEFORE UPDATE ON tarifas_docentes FOR EACH ROW
BEGIN
 IF NOT (NEW.id <=> OLD.id AND NEW.periodo <=> OLD.periodo AND NEW.dias <=> OLD.dias AND NEW.importe_centimos <=> OLD.importe_centimos AND NEW.vigente_desde <=> OLD.vigente_desde AND NEW.creado_por <=> OLD.creado_por) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Tarifa historica inmutable';
 END IF;
END$$
CREATE TRIGGER abono_no_borrar BEFORE DELETE ON abonos FOR EACH ROW
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Abono verificado no se elimina'$$
CREATE TRIGGER periodo_no_borrar BEFORE DELETE ON periodos_docentes FOR EACH ROW
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Periodo contratado no se elimina'$$
CREATE TRIGGER valoracion_no_borrar BEFORE DELETE ON valoraciones FOR EACH ROW
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Valoracion no se elimina por este flujo'$$
DELIMITER ;


CREATE TABLE cierres_academicos (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 operacion_id BIGINT UNSIGNED NOT NULL,
 tipo ENUM('cancelacion','devolucion','liquidacion') NOT NULL,
 estado ENUM('pendiente','aprobada','rechazada') NOT NULL,
 solicitado_por BIGINT UNSIGNED NOT NULL,
 resuelto_por BIGINT UNSIGNED NULL,
 creado_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 resuelto_en DATETIME(6) NULL,
 UNIQUE(operacion_id,tipo),
 FOREIGN KEY (operacion_id) REFERENCES operaciones(id),
 FOREIGN KEY (solicitado_por) REFERENCES usuarios(id),
 FOREIGN KEY (resuelto_por) REFERENCES administradores(usuario_id),
 CHECK ((estado='pendiente' AND resuelto_por IS NULL AND resuelto_en IS NULL) OR
        (estado<>'pendiente' AND resuelto_por IS NOT NULL AND resuelto_en IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
