<?php
// Migración aditiva, privada por inclusión PHP. Sin rutas de instalación ni SQL de usuario.
if(!defined('TAYTA_ACTUALIZACION_VERSION'))define('TAYTA_ACTUALIZACION_VERSION',5);
function taytaEnumPlan($tabla,$tipo,$nullable,$defecto){
 $esquemas=[
 'reserva'=>["enum('solicitud','turno','revision','observada','aprobada')","enum('solicitud','turno','revision','observada','aprobada','cancelada')",'solicitud'],
 'plan_docente'=>["enum('pendiente','aprobado','observado')","enum('pendiente','aprobado','observado','cancelado')",'pendiente']];
 if(!isset($esquemas[$tabla]))throw new RuntimeException('Tabla no prevista');
 [$antes,$despues,$default]=$esquemas[$tabla];
 // MariaDB puede devolver el valor de DEFAULT entre comillas.
 if($nullable!=='NO'||trim((string)$defecto,"'")!==$default||!in_array(strtolower($tipo),[$antes,$despues],true))throw new RuntimeException('Estado incompatible: '.$tabla);
 return strtolower($tipo)===$antes?"ALTER TABLE `$tabla` MODIFY `estado` $despues NOT NULL DEFAULT '$default'":null;
}
function taytaEscalar($db,$sql,$args=[]){$st=$db->prepare($sql);$st->execute($args);return $st->fetchColumn();}
function taytaTablaExiste($db,$tabla){return (int)taytaEscalar($db,'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND TABLE_TYPE=\'BASE TABLE\'',[$tabla])===1;}
function taytaVersionLista($db){return taytaTablaExiste($db,'tayta_parche_version') && (int)taytaEscalar($db,'SELECT COUNT(*) FROM tayta_parche_version WHERE version=5')===1;}
function taytaVerificarColumnas($db,$tablas){
 $s=$db->query('SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()');$columnas=[];
 foreach($s as $c)$columnas[$c['TABLE_NAME']][$c['COLUMN_NAME']]=true;
 foreach($tablas as $tabla=>$cols)foreach(explode(' ',$cols) as $c)if(!isset($columnas[$tabla][$c]))throw new RuntimeException('Falta columna esperada: '.$tabla.'.'.$c);
}
function actualizarTayta($db){
 if($db->inTransaction())throw new RuntimeException('Actualización fuera de una transacción de negocio');
 if($db->query('SELECT DATABASE()')->fetchColumn()!==($GLOBALS['config']['db_name']??''))throw new RuntimeException('Base distinta de TAYTA; no se ejecutó ninguna modificación');
 if(taytaVersionLista($db))return;
 $lock='tayta_demo_v5_'.substr(hash('sha256',(string)($GLOBALS['config']['db_name']??'')),0,20);
 if((int)taytaEscalar($db,'SELECT GET_LOCK(?,10)',[$lock])!==1)throw new RuntimeException('Actualización en curso');
 try{
  if(taytaVersionLista($db))return;
  $base=[
   'usuario'=>'id alias nombres apellidos correo clave_hash verificado_en', 'usuario_rol'=>'usuario_id rol_id', 'rol'=>'id nombre',
   'maestro'=>'usuario_id biografia foto video', 'taller'=>'id maestro_id titulo especialidad descripcion portada publicado',
   'sesion'=>'id taller_id modalidad distrito_id direccion meet inicio fin precio cupos',
   'distrito'=>'id nombre','reserva'=>'id codigo usuario_id sesion_id participante importe estado vence creada',
   'comprobante'=>'id reserva_id destino_id operacion archivo_privado importe decision revisor_id motivo recibido',
   'destino_pago'=>'id medio titular numero qr','correo'=>'id reserva_id evento clave_evento programado enviado intentos ultimo_error acceso_unico',
   'entrada'=>'reserva_id token_hash canjeada operador_id','valoracion'=>'reserva_id estrellas comentario',
   'verificacion_correo'=>'token_hash usuario_id vence usado','plan_docente'=>'id usuario_id estado importe creado decidido vence revisor_id medio operacion motivo pendiente',
   'panel_reservas'=>'codigo nombres apellidos correo participante titulo inicio modalidad importe estado acceso'];
  taytaVerificarColumnas($db,$base);
  $s=$db->query("SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE IN ('reserva','comprobante','correo','entrada','valoracion','plan_docente')");
  if((int)$s->fetchColumn()>0)throw new RuntimeException('Triggers incompatibles con la lógica PHP DonWeb; no se modificó la base');
  $ddl=[];foreach(['reserva','plan_docente'] as $tabla){
   $st=$db->prepare("SELECT COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME='estado'");$st->execute([$tabla]);$c=$st->fetch();if(!$c)throw new RuntimeException('Falta estado');
   $q=taytaEnumPlan($tabla,$c['COLUMN_TYPE'],$c['IS_NULLABLE'],$c['COLUMN_DEFAULT']);if($q!==null)$ddl[]=$q;
  }
  // Si una instalación anterior quedó a medias, validar las tablas existentes antes de continuar.
  $nuevas=[
   'tayta_historial'=>'id tipo entidad accion actor detalle fecha',
   'tayta_cancelacion'=>'tipo entidad motivo actor fecha',
   'tayta_reembolso'=>'tipo entidad monto motivo estado creado devuelto referencia actor correo_enviado intentos',
   'tayta_asistencia'=>'reserva_id estado docente_id actualizado',
   'tayta_operacion'=>'medio operacion tipo entidad',
   'tayta_parche_version'=>'version aplicado'];
  foreach($nuevas as $t=>$cols)if(taytaTablaExiste($db,$t))taytaVerificarColumnas($db,[$t=>$cols]);
  // Se conserva todo el historial; los pagos históricos duplicados se bloquean al intentar reutilizarlos.
  $sql=[
   "CREATE TABLE IF NOT EXISTS tayta_historial (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tipo ENUM('reserva','plan') NOT NULL, entidad BIGINT UNSIGNED NOT NULL, accion VARCHAR(80) NOT NULL, actor BIGINT UNSIGNED NULL, detalle TEXT, fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX(tipo,entidad,fecha)
) ENGINE=InnoDB",
   "CREATE TABLE IF NOT EXISTS tayta_cancelacion (
 tipo ENUM('reserva','plan') NOT NULL, entidad BIGINT UNSIGNED NOT NULL, motivo VARCHAR(1000) NOT NULL, actor BIGINT UNSIGNED NOT NULL, fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(tipo,entidad)
) ENGINE=InnoDB",
   "CREATE TABLE IF NOT EXISTS tayta_reembolso (
 tipo ENUM('reserva','plan') NOT NULL, entidad BIGINT UNSIGNED NOT NULL, monto DECIMAL(9,2) NOT NULL, motivo VARCHAR(1000) NOT NULL, estado ENUM('pendiente','reembolsado') NOT NULL DEFAULT 'pendiente', creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, devuelto DATETIME NULL, referencia VARCHAR(100), actor BIGINT UNSIGNED NULL, correo_enviado DATETIME NULL, intentos INT UNSIGNED NOT NULL DEFAULT 0, PRIMARY KEY(tipo,entidad)
) ENGINE=InnoDB",
   "CREATE TABLE IF NOT EXISTS tayta_asistencia (
 reserva_id BIGINT UNSIGNED PRIMARY KEY, estado ENUM('presente','ausente') NOT NULL, docente_id BIGINT UNSIGNED NOT NULL, actualizado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB",
   "CREATE TABLE IF NOT EXISTS tayta_operacion (
 medio VARCHAR(32) NOT NULL, operacion VARCHAR(80) NOT NULL, tipo ENUM('reserva','plan') NOT NULL, entidad BIGINT UNSIGNED NOT NULL, PRIMARY KEY(medio,operacion), UNIQUE(tipo,entidad)
) ENGINE=InnoDB",
   "CREATE TABLE IF NOT EXISTS tayta_parche_version (version INT UNSIGNED PRIMARY KEY, aplicado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB"
  ];
  foreach($sql as $q)$db->exec($q);
  foreach($ddl as $q)$db->exec($q);
  taytaVerificarColumnas($db,$nuevas);
  $db->exec('INSERT INTO tayta_parche_version(version) VALUES(5)');
 }finally{try{taytaEscalar($db,'SELECT RELEASE_LOCK(?)',[$lock]);}catch(Throwable $e){error_log('TAYTA: no se pudo liberar el bloqueo de migración');}}
}
