<?php
require __DIR__.'/base.php';
require_once __DIR__.'/plan-docente.php';
require_once __DIR__.'/parche-admin.php';
require_once __DIR__.'/mvp-reportes.php';
require_once __DIR__.'/mvp-pagos.php';
require_once __DIR__.'/mvp05.php';
$_SESSION['csrf']??=bin2hex(random_bytes(32));
$page=is_string($_GET['p']??null)?$_GET['p']:'login';
if($page==='dashboard'&&in_array($_GET['e']??'', ['todos','cancelada'],true))$page='historial';
if($page==='dashboard'&&!isset($_GET['e'])&&!isset($_GET['legacy']))$page='mvp_admin';
$isAdmin=in_array($page,['admin','dashboard','planes','detalle','control','historial','mvp_admin','mvp_usuarios','mvp_pagos','mvp_historial','m5_admin_pagos','m5_profesores','m5_reportes'],true);
$login=$isAdmin?'admin':'login';
function urlp($p,$args=[]){return '/api/panel.php?'.http_build_query(['p'=>$p]+$args);}
function go($p,$args=[]){header('Location: '.urlp($p,$args),true,303);exit;}
function form($action,$fields,$label){echo '<form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="'.esc($_SESSION['csrf']).'"><input type="hidden" name="action" value="'.esc($action).'">'.$fields.'<button>'.esc($label).'</button></form>';}
function input($label,$name,$type='text',$extra='required'){return '<label>'.esc($label).'<input type="'.esc($type).'" name="'.esc($name).'" '.$extra.'></label>';}
function hidden($k,$v){return '<input type="hidden" name="'.esc($k).'" value="'.esc($v).'">';}
function cuposOcupados($sesion){
 $fila=one("SELECT COUNT(*) AS total FROM reserva WHERE sesion_id=? AND (estado IN ('aprobada','revision') OR (estado='turno' AND vence>UTC_TIMESTAMP()))",$sesion);
 return (int)$fila['total'];
}
function mediosDeReserva(){
 return query("SELECT id,medio,titular,numero,qr FROM destino_pago WHERE TRIM(numero)<>'' AND TRIM(titular)<>'' AND numero NOT LIKE '%DEMO%' AND titular NOT LIKE '%DEMO%' ORDER BY medio,id")->fetchAll();
}
function destinosYapeReserva(array $medios): array {
 return array_filter($medios,static fn($medio)=>$medio['medio']==='Yape');
}
function opcionesPagoReserva(array $medios): string {
 $opciones='';
 foreach($medios as $medio){
  $opciones.='<option value="'.(int)$medio['id'].'">'.esc($medio['medio'].' · '.$medio['titular'].' · termina en '.substr($medio['numero'],-4)).'</option>';
 }
 return $opciones;
}
function formularioComprobanteReserva(string $accion,int $id,array $medios,string $boton): void {
 form($accion,hidden('id',$id).'<label>Datos de pago<select name="destino" required>'.opcionesPagoReserva($medios).'</select></label>'
  .input('Número de operación','operacion','text','required maxlength="60"')
  .input('Captura','archivo','file','required accept="image/jpeg,image/png,image/webp"'),$boton);
}
function registrarComprobanteReserva(array $r,array $medios,bool $desdeCorreo=false): void {
 $operacion=field('operacion');
 if($operacion==='' || strlen($operacion)>60)throw new DomainException('Indica el número de operación de la captura (máximo 60 caracteres).');
 if(!in_array((int)field('destino'),array_map('intval',array_column($medios,'id')),true))throw new DomainException('Elige un medio de pago disponible.');
 $file=uploadFile('archivo',['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'],5*1024*1024,true);
 if(!$file)throw new DomainException('Selecciona la captura.');
 query('INSERT INTO comprobante(reserva_id,destino_id,operacion,archivo_privado,importe) VALUES(?,?,?,?,?)',$r['id'],(int)field('destino'),$operacion,$file,$r['importe']);
 $cid=database()->lastInsertId();
 query('UPDATE reserva SET estado="revision" WHERE id=?',$r['id']);
 if($desdeCorreo)historial('reserva',$r['id'],'comprobante recibido por correo');
 query('INSERT INTO correo(reserva_id,evento,clave_evento) VALUES(?,"recibido",?)',$r['id'],'rec-'.$cid);
}
function mostrarPagoReserva(array $r,array $medios): void {
 echo '<p>Este turno pertenece al sistema anterior. No realices un nuevo pago. Si ya pagaste, conserva el comprobante para la conciliación.</p>';
 if($medios){echo '<details><summary>Registrar un comprobante de un pago anterior</summary>';formularioComprobanteReserva('adjuntar',(int)$r['id'],$medios,'Enviar comprobante anterior');echo '</details>';}
}
function tokenQR($id){global $config;if(strlen($config['qr_key'])<32)throw new DomainException('Configura la clave privada de entradas en el hosting.');return hash_hmac('sha256','entrada-'.$id,$config['qr_key']);}
$modal=$page==='login' && ($_GET['modal']??'')==='1';
function modalReply($data,$status=200){
 http_response_code($status);header('Content-Type: application/json; charset=utf-8');header('Cache-Control: private, no-store');echo json_encode($data);exit;
}
if($modal && $_SERVER['REQUEST_METHOD']==='GET')modalReply(['csrf'=>$_SESSION['csrf'],'name'=>$_SESSION['name']??'']);
$error='';
// Comprobar la migración antes de aceptar operaciones o presentar datos de pagos.
try{database();}catch(Throwable $e){
 http_response_code(503);
 $msg='TAYTA no pudo completar la actualización segura. No intentes registrar pagos hasta que vuelva a estar disponible.';
 if($modal)modalReply(['error'=>$msg],503);
 echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>TAYTA</title><p role="alert">'.esc($msg).'</p></html>';exit;
}
try{
 if($page==='verificar' && isset($_GET['token'])){
 database()->beginTransaction();$v=one('SELECT * FROM verificacion_correo WHERE token_hash=UNHEX(SHA2(?,256)) AND usado IS NULL AND vence>UTC_TIMESTAMP() FOR UPDATE',$_GET['token']);if(!$v)throw new DomainException('El enlace venció o ya fue utilizado.');
 query('UPDATE usuario SET verificado_en=UTC_TIMESTAMP() WHERE id=?',$v['usuario_id']);query('UPDATE verificacion_correo SET usado=UTC_TIMESTAMP() WHERE usuario_id=?',$v['usuario_id']);$db->commit();if(!empty($_GET['s']))$_SESSION['booking']=(int)$_GET['s'];go('login',['ok'=>1]);}
 if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!hash_equals($_SESSION['csrf'],field('csrf')))throw new DomainException('Recarga la página e inténtalo otra vez.');
 $a=field('action');$id=(int)field('id');
 if($a==='login'){
 $u=one('SELECT * FROM usuario WHERE alias=? OR correo=? LIMIT 1',field('user'),field('user'));
 if(!$u||!password_verify(($_POST['pass']??''),$u['clave_hash']))throw new DomainException('Revisa el usuario y la contraseña.');
 $admin=one('SELECT 1 FROM usuario_rol WHERE usuario_id=? AND rol_id=3',$u['id']);
 if($isAdmin&&!$admin)throw new DomainException('Acceso administrativo restringido.');
 session_regenerate_id(true);unset($_SESSION['auth_google']);$_SESSION['uid']=$u['id'];$_SESSION['name']=$u['nombres'];if($modal)modalReply(['name'=>$u['nombres']]);if($page==='entrada_virtual')go('entrada_virtual',['codigo'=>$_GET['codigo']??'']);go($isAdmin?'mvp_admin':(!empty($_SESSION['booking'])?'reserva':'cuenta'),['s'=>$_SESSION['booking']??0]);}
 if($a==='logout'){$_SESSION=[];session_destroy();header('Location: /');exit;}
 if($a==='register'){
 $email=field('email');if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen(($_POST['pass']??''))<8||!field('nombres')||!field('apellidos'))throw new DomainException('Completa los datos y usa una contraseña de 8 caracteres o más.');
 database()->beginTransaction();try{query('INSERT INTO usuario(nombres,apellidos,correo,clave_hash) VALUES(?,?,?,?)',field('nombres'),field('apellidos'),$email,password_hash(($_POST['pass']??''),PASSWORD_DEFAULT));}catch(PDOException $e){if((int)($e->errorInfo[1]??0)===1062)throw new DomainException('Ya existe una cuenta con esos datos. Intenta iniciar sesión.');throw $e;}$user=$db->lastInsertId();query('INSERT INTO usuario_rol VALUES(?,1)',$user);if(field('teacher'))query('INSERT INTO usuario_rol VALUES(?,2)',$user);
 $db->commit();if($modal)modalReply(['registered'=>true]);go('login',['registro'=>1]);}
 if(!uid())throw new DomainException('Inicia sesión.');
 if(!empty($_SESSION['auth_google'])&&role(3))throw new DomainException('Inicia sesión con la contraseña administrativa.');
 if($a==='mvp_reportar')mvpReporteAlumno($id);
 if($a==='mvp_resolver_reporte')mvpResolverReporte($id);
 if($a==='mvp_emitir_entrada'){
  need(1);database()->beginTransaction();
  $ref=one('SELECT sesion_id FROM reserva WHERE id=? AND usuario_id=?',$id,uid());
  if(!$ref)throw new DomainException('Inscripción no disponible.');
  $slot=one("SELECT id,modalidad,inicio,fin FROM sesion WHERE id=? FOR UPDATE",$ref['sesion_id']);
  $r=one("SELECT id,estado FROM reserva WHERE id=? AND usuario_id=? FOR UPDATE",$id,uid());
  if(!$slot||!$r||$r['estado']!=='aprobada'||$slot['modalidad']!=='presencial'||strtotime($slot['inicio'].' UTC')>time()+1800||strtotime($slot['fin'].' UTC')<=time())throw new DomainException('La entrada todavía no está disponible.');
  $token=tokenQR($id);
  if(!one('SELECT reserva_id FROM entrada WHERE reserva_id=? FOR UPDATE',$id))query('INSERT INTO entrada(reserva_id,token_hash) VALUES(?,UNHEX(SHA2(?,256)))',$id,$token);
  $db->commit();go('reservas',['ok'=>1]);
 }
 if($a==='mvp3_precio')mvp3GuardarPrecio();
 if($a==='m5_plan')m5Start('plan');
 if($a==='m5_clase')m5Start('clase');
 if($a==='m5_declarar')m5Declare($id);
 if($a==='m5_abandonar')m5Abandon($id);
 if($a==='m5_aprobar')m5Approve($id);
 if($a==='m5_conciliar')m5StartRefund($id);
 if($a==='m5_devolver')m5FinishRefund($id);
 if($a==='m5_observar')m5Observe($id);
 if($a==='m5_canje')m5Canje($id);
 if(in_array($a,['guardar_destino','solicitar_plan','reservar','pagar'],true))throw new DomainException('Los cobros nuevos aún no están habilitados. No se registró una solicitud ni se realizó un cobro.');
 if($a==='agregar_pendiente')solicitarPlan(true);
 if($a==='revisar_plan')revisarPlan($id);
 if($a==='cancelar_tayta')cancelarTayta($id);
 if($a==='confirmar_reembolso')confirmarReembolso($id);
 if(in_array($a,['meet_docente','asistencia_docente','incidente_docente'],true))accionDocente($a,$id);
 if($a==='ser_docente'){query('INSERT IGNORE INTO usuario_rol(usuario_id,rol_id) VALUES(?,2)',uid());go('ensenar');}
 if($a==='perfil'){exigirPlan();$photo=uploadFile('foto',['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'],8*1024*1024);$video=uploadFile('video',['video/mp4'=>'mp4','video/webm'=>'webm'],30*1024*1024);
 query('INSERT INTO maestro(usuario_id,biografia,foto,video) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE biografia=VALUES(biografia),foto=COALESCE(VALUES(foto),foto),video=COALESCE(VALUES(video),video)',uid(),field('bio'),$photo,$video);go('ensenar',['ok'=>1]);}
 if($a==='editar'){exigirPlan();query('UPDATE taller SET titulo=?,descripcion=?,publicado=? WHERE id=? AND maestro_id=?',field('titulo'),field('descripcion'),field('publicado')==='1'?1:0,$id,uid());go('ensenar',['ok'=>1]);}
 if($a==='publicar'){exigirPlan();
 if(!field('titulo')||!field('especialidad')||!field('descripcion')||!in_array(field('modalidad'),['presencial','virtual'],true)||!preg_match('/^[1-9][0-9]*$/D',field('cupos'))||!preg_match('/^[0-9]+(?:[.][0-9]{1,2})?$/D',field('precio'))||(float)field('precio')<=0)throw new DomainException('Completa los datos del taller con un precio y cupos mayores a cero.');
 if(field('modalidad')!=='virtual' && (!field('direccion')||!one('SELECT id FROM distrito WHERE id=?',field('distrito'))))throw new DomainException('Indica el distrito y la dirección de la clase presencial.');
 $tz=new DateTimeZone('America/Lima');
 $fecha=field('fecha');$ini=$fecha.'T'.field('hora_inicio');$final=$fecha.'T'.field('hora_fin');
 $d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$ini,$tz);$f=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$final,$tz);
 if(!$d||!$f||$d->format('Y-m-d\TH:i')!==$ini||$f->format('Y-m-d\TH:i')!==$final||$f<=$d||$d->getTimestamp()<=time())throw new DomainException('Elige una fecha futura y una hora de fin posterior al inicio.');
 $start=gmdate('Y-m-d H:i:s',$d->getTimestamp());$end=gmdate('Y-m-d H:i:s',$f->getTimestamp());$mode=field('modalidad');
 database()->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');database()->beginTransaction();
 // Serializar las publicaciones de cada docente, incluso desde dos pestañas.
 one('SELECT id FROM usuario WHERE id=? FOR UPDATE',uid());
 if(one('SELECT s.id FROM sesion s JOIN taller t ON t.id=s.taller_id WHERE t.maestro_id=? AND s.inicio<? AND s.fin>? LIMIT 1',uid(),$end,$start))throw new DomainException('Ya tienes una clase en ese horario. Elige otro horario.');
 $portada=uploadFile('portada',['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'],5*1024*1024);query('INSERT INTO taller(maestro_id,titulo,especialidad,descripcion,portada,publicado) VALUES(?,?,?,?,?,1)',uid(),field('titulo'),field('especialidad'),field('descripcion'),$portada);$tid=$db->lastInsertId();
 query('INSERT INTO sesion(taller_id,modalidad,distrito_id,direccion,inicio,fin,precio,cupos) VALUES(?,?,?,?,?,?,?,?)',$tid,$mode,$mode==='presencial'?field('distrito'):null,$mode==='presencial'?field('direccion'):null,$start,$end,field('precio'),field('cupos'));$sid=$db->lastInsertId();if(m5Ready()){
 $mat=field('materiales');$ref=$mode==='presencial'?field('referencia'):'';if(strlen($mat)>2000||strlen($ref)>500)throw new DomainException('La referencia o materiales son demasiado largos.');$foto=$mode==='presencial'?uploadFile('foto_lugar',['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'],5*1024*1024,true):null;query('INSERT INTO tayta_sesion_referencia(sesion_id,referencia,foto,materiales) VALUES(?,?,?,?)',$sid,$ref,$foto,$mat);}
 $db->commit();go('ensenar',['ok'=>1]);}
 if(in_array($a,['adjuntar','valorar'],true)){
  need(1);database()->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');database()->beginTransaction();
  $owner=one('SELECT sesion_id FROM reserva WHERE id=? AND usuario_id=?',$id,uid());
  if(!$owner)throw new DomainException('Reserva desconocida.');
  $slot=one('SELECT * FROM sesion WHERE id=? FOR UPDATE',$owner['sesion_id']);
  $r=one('SELECT *,vence>UTC_TIMESTAMP() AS vigente FROM reserva WHERE id=? FOR UPDATE',$id);
  if($a==='adjuntar'){
   if($r['estado']!=='turno'||!$r['vigente'])throw new DomainException('Revisa que tu turno de pago siga vigente.');
   registrarComprobanteReserva($r,mediosDeReserva());
  }else{
   if($r['estado']!=='aprobada'||strtotime($slot['fin'].' UTC')>time())throw new DomainException('Solo puedes valorar una clase aprobada y finalizada.');
   query('INSERT INTO valoracion VALUES(?,?,?)',$id,field('estrellas'),field('comentario'));
  }
  $db->commit();
  go('reservas');
 }
 if($a==='registrar_captura_correo'){
  need(3);database()->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');database()->beginTransaction();
  $reserva=one('SELECT sesion_id FROM reserva WHERE id=?',$id);
  if(!$reserva)throw new DomainException('Reserva desconocida.');
  one('SELECT id FROM sesion WHERE id=? FOR UPDATE',$reserva['sesion_id']);
  $r=one('SELECT * FROM reserva WHERE id=? FOR UPDATE',$id);
  if(!$r||$r['estado']!=='turno')throw new DomainException('Esta reserva no está esperando un comprobante.');
  registrarComprobanteReserva($r,destinosYapeReserva(mediosDeReserva()),true);
  $db->commit();
  go('detalle',['codigo'=>$r['codigo'],'origen'=>'proceso','ok'=>1]);
 }
 if(in_array($a,['revision','accesos','recordatorios','programar_recordatorio','canje'],true)){need(3);
 if($a==='revision'){
  database()->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
  database()->beginTransaction();$ref=one('SELECT r.sesion_id FROM comprobante c JOIN reserva r ON r.id=c.reserva_id WHERE c.id=?',$id);if(!$ref)throw new DomainException('Comprobante no encontrado.');one('SELECT id FROM sesion WHERE id=? FOR UPDATE',$ref['sesion_id']);$c=one('SELECT c.*,r.importe esperado,r.estado FROM comprobante c JOIN reserva r ON r.id=c.reserva_id WHERE c.id=? FOR UPDATE',$id);
  $decision=field('decision');if(!$c||$c['decision']!=='pendiente'||$c['estado']!=='revision'||!in_array($decision,['observada','aprobada'])||($decision==='aprobada'&&(float)$c['importe']!==(float)$c['esperado'])||($decision==='observada'&&!field('motivo')))throw new DomainException('Revisa la operación, importe y motivo.');
  if($decision==='aprobada'){
   $medio=one('SELECT medio FROM destino_pago WHERE id=?',$c['destino_id']);registrarOperacion($medio['medio'],$c['operacion'],'reserva',$c['reserva_id']);
   $slot=one('SELECT s.id,s.cupos FROM sesion s JOIN reserva r ON r.sesion_id=s.id WHERE r.id=? FOR UPDATE',$c['reserva_id']);
   $used=one('SELECT COUNT(*) n FROM reserva WHERE sesion_id=? AND estado="aprobada"',$slot['id']);
   if((int)$used['n'] >= (int)$slot['cupos'])throw new DomainException('Horario completo. Coordina una devolución o una alternativa con el estudiante.');
  }
  query('UPDATE comprobante SET decision=?,motivo=?,revisor_id=? WHERE id=?',$decision,field('motivo'),uid(),$id);
  query('UPDATE reserva SET estado=? WHERE id=?',$decision,$c['reserva_id']);historial('reserva',$c['reserva_id'],$decision==='aprobada'?'pago confirmado':'pago observado',field('motivo'));
  query('INSERT INTO correo(reserva_id,evento,clave_evento) VALUES(?,?,?)',$c['reserva_id'],$decision==='aprobada'?'aprobado':'observado','rev-'.$id);
  $db->commit();go('dashboard',['e'=>$decision==='aprobada'?'aprobada':'proceso','ok'=>1]);
 }
 if($a==='canje'){query('UPDATE entrada e JOIN reserva r ON r.id=e.reserva_id SET e.canjeada=UTC_TIMESTAMP(),e.operador_id=? WHERE e.token_hash=UNHEX(SHA2(?,256)) AND e.canjeada IS NULL AND r.sesion_id=? AND r.estado="aprobada"',uid(),field('token'),$id)->rowCount()===1||throw new DomainException('Entrada ya utilizada o inválida para este horario.');go('control',['ok'=>1]);}
 database()->beginTransaction();$raw=$_POST['elegidos']??[];if(!is_array($raw))throw new DomainException('Selección inválida.');$ids=array_unique(array_map('intval',$raw));sort($ids);if(!$ids||count($ids)>500)throw new DomainException('Selecciona entre 1 y 500 reservas.');
 $slot=one('SELECT * FROM sesion WHERE id=? AND fin>UTC_TIMESTAMP() FOR UPDATE',$id);if(!$slot)throw new DomainException('La sesión ha finalizado o no existe.');
 if($slot['modalidad']==='virtual'){ $meet=field('meet')?:($slot['meet']??'');if(!meetValido($meet))throw new DomainException('Indica un enlace válido de Meet.');if($meet!==$slot['meet'])query('UPDATE sesion SET meet=? WHERE id=?',$meet,$id);}
 $programado=strtotime($slot['inicio'].' UTC')-1800;if($a==='programar_recordatorio'&&$programado<=time())throw new DomainException('Faltan menos de 30 minutos. Envía el recordatorio ahora.');
 $queued=0;$skipped=0;
 foreach($ids as $rid){$r=one('SELECT r.id,u.correo FROM reserva r JOIN usuario u ON u.id=r.usuario_id WHERE r.id=? AND r.sesion_id=? AND r.estado="aprobada" FOR UPDATE',$rid,$id);if(!$r)throw new DomainException('Selecciona pagos confirmados del mismo horario.');if(m5Ready()&&one("SELECT id FROM tayta_pago_manual WHERE reserva_id=? AND modo='demo'",$rid)){$skipped++;continue;}if(!filter_var($r['correo'],FILTER_VALIDATE_EMAIL))throw new DomainException('Un estudiante seleccionado no tiene correo válido.');
 $access=one("SELECT id,enviado,intentos FROM correo WHERE reserva_id=? AND evento='acceso' FOR UPDATE",$rid);
 if($a!=='accesos'&&(!$access||!$access['enviado']))throw new DomainException('Envía primero el acceso a cada estudiante seleccionado.');
 if($a==='accesos'){
 if($access&&$access['enviado']){$skipped++;continue;}
 if($slot['modalidad']==='presencial')query('INSERT IGNORE INTO entrada(reserva_id,token_hash) VALUES(?,UNHEX(SHA2(?,256)))',$rid,tokenQR($rid));
 if($access){if((int)$access['intentos']<10){$skipped++;continue;}query('UPDATE correo SET intentos=0,ultimo_error=NULL,programado=UTC_TIMESTAMP() WHERE id=? AND enviado IS NULL',$access['id']);}else query('INSERT INTO correo(reserva_id,evento,clave_evento) VALUES(?,"acceso",?)',$rid,'acceso-'.$rid);
 }elseif($a==='programar_recordatorio'){
 $old=one('SELECT id,enviado,intentos FROM correo WHERE clave_evento=? FOR UPDATE','rem-'.$rid);if($old&&($old['enviado']||(int)$old['intentos']<10)){$skipped++;continue;}if($old)query('UPDATE correo SET intentos=0,ultimo_error=NULL,programado=? WHERE id=?',gmdate('Y-m-d H:i:s',$programado),$old['id']);else query('INSERT INTO correo(reserva_id,evento,clave_evento,programado) VALUES(?,"recordatorio",?,?)',$rid,'rem-'.$rid,gmdate('Y-m-d H:i:s',$programado));
 }else{if(one("SELECT id FROM correo WHERE reserva_id=? AND evento='recordatorio' AND enviado IS NULL AND programado<=UTC_TIMESTAMP() AND intentos<10",$rid)){$skipped++;continue;}query('INSERT INTO correo(reserva_id,evento,clave_evento) VALUES(?,"recordatorio",?)',$rid,'manual-'.$rid.'-'.bin2hex(random_bytes(10)));}
 $queued++;historial('reserva',$rid,['accesos'=>'acceso solicitado','recordatorios'=>'recordatorio solicitado','programar_recordatorio'=>'recordatorio programado'][$a]);}
 $db->commit();$_SESSION['v6_notice']=$queued.' notificaciones '.($a==='programar_recordatorio'?'programadas':'puestas en cola').'. '.($skipped?$skipped.' ya estaban enviadas o en cola.':'').' El envío depende del servicio de correo.';go('dashboard',['e'=>'aprobada']);}
 }
}catch(Throwable $e){if($db && $db->inTransaction())$db->rollBack();if(!($e instanceof DomainException))error_log('TAYTA panel: '.$e->getMessage());$error=$e instanceof DomainException?$e->getMessage():'Revisa los datos, permisos, cupos y estado de la solicitud.';}
if($modal && $error)modalReply(['error'=>$error],422);
if($page==='m5_demo_acceso')m5DemoEntry();
if($page==='entrada_virtual' && uid()){
 $r=one("SELECT s.meet FROM reserva r JOIN sesion s ON s.id=r.sesion_id WHERE r.codigo=? AND r.usuario_id=? AND r.estado='aprobada' AND s.modalidad='virtual' AND s.inicio<=UTC_TIMESTAMP()+INTERVAL 30 MINUTE AND s.fin>UTC_TIMESTAMP()",$_GET['codigo']??'',uid());
 if($r&&meetValido($r['meet']??'')){header('Cache-Control: private,no-store');header('Location: '.$r['meet'],true,303);exit;}
 http_response_code(403);$error='Esta reserva no tiene acceso activo. Revisa Mis reservas.';
}

if($page==='m5_foto'){if(!uid()||!m5Ready()){http_response_code(404);exit;}$sid=(int)($_GET['id']??0);$f=one("SELECT x.foto FROM tayta_sesion_referencia x JOIN sesion s ON s.id=x.sesion_id JOIN taller t ON t.id=s.taller_id WHERE x.sesion_id=? AND (t.maestro_id=? OR EXISTS(SELECT 1 FROM reserva r WHERE r.sesion_id=s.id AND r.usuario_id=? AND r.estado='aprobada'))",$sid,uid(),uid());$path=dirname(__DIR__,2).'/tayta-comprobantes/'.basename($f['foto']??'');if(empty($f['foto'])||!is_file($path)){http_response_code(404);exit;}$mime=(new finfo(FILEINFO_MIME_TYPE))->file($path);if(!in_array($mime,['image/jpeg','image/png','image/webp'],true)){http_response_code(415);exit;}header('Cache-Control: private,no-store');header('X-Content-Type-Options: nosniff');header('Content-Type: '.$mime);readfile($path);exit;}
if($page==='m5_qr'){if(!uid()||!m5Enabled()||m5Mode()!=='real'||!($q=one("SELECT * FROM tayta_pago_manual WHERE id=? AND usuario_id=? AND estado='borrador' AND modo='real'",(int)($_GET['id']??0),uid()))||($q['tipo']==='clase'&&(!m5OpenClass(m5Session($q['sesion_id']))||strtotime($q['creado'].' UTC')<=time()-900))){http_response_code(404);exit;}header('Cache-Control: private,no-store');header('X-Content-Type-Options: nosniff');header('Content-Type: image/webp');readfile(dirname(__DIR__,2).'/tayta-yape.webp');exit;}
if($page==='archivo'){if(!role(3)||!empty($_SESSION['auth_google'])){http_response_code(403);exit;}$f=one('SELECT archivo_privado FROM comprobante WHERE id=?',(int)($_GET['id']??0));if(!$f){http_response_code(404);exit;}$path=dirname(__DIR__,2).'/tayta-comprobantes/'.basename($f['archivo_privado']);header('Cache-Control: private,no-store');header('X-Content-Type-Options: nosniff');if(!is_file($path)||!is_readable($path)){http_response_code(404);exit;}$mime=(new finfo(FILEINFO_MIME_TYPE))->file($path);if(!in_array($mime,['image/jpeg','image/png','image/webp'],true)){http_response_code(415);exit;}header('Content-Type: '.$mime);readfile($path);exit;}
if(!$isAdmin&&!uid())header('Cross-Origin-Opener-Policy: same-origin-allow-popups');
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>TAYTA · Talleres y reservas</title><link rel="stylesheet" href="/css/panel.css?v=donweb6"><link rel="stylesheet" href="/css/mvp05.css?v=1"><script defer src="/js/mvp05.js?v=1"></script><?php if($page==='ensenar'){ ?><link rel="stylesheet" href="/css/planes-docentes.css?v=72h2"><?php } ?><link rel="icon" type="image/svg+xml" href="/assets/tayta-icon-v6.svg"><script defer src="/js/entrada.js"></script><?php if(!$isAdmin&&!uid()){ ?><script defer src="/js/google-inline-mvp041.js?v=1"></script><link rel="stylesheet" href="/css/acceso-fc6694524f.css?v=mvp041"><?php } ?><?php if($isAdmin){ ?><script defer src="/js/admin-v6.js?v=6"></script><?php } ?></head><body class="<?=$isAdmin?'tayta-admin':''?>"><header class="v6-brandbar"><a class="v6-brand" href="<?=$isAdmin?urlp('mvp_admin'):'/'?>" aria-label="TAYTA · Inicio"><span class="v6-brand-mark" aria-hidden="true">T</span><span><strong>TAYTA</strong><small>EL QUE SABE, ENSEÑA</small></span></a><?php if($isAdmin&&uid()&&role(3)){ ?><form method="post" class="v6-logout"><?=hidden('csrf',$_SESSION['csrf']).hidden('action','logout')?><button>Cerrar sesión</button></form><?php }elseif(!$isAdmin){ ?><nav><a href="/explorar-clases.html">Explorar clases</a> <a href="/api/panel.php?p=profesores_publicos">Profesores</a> <a href="/mis-reservas.html">Mis clases</a> <a href="/api/panel.php?p=m5_mis">Mis pagos</a></nav><?php } ?></header><main>
<?php
if(m5Mode()==='demo')echo '<p class="m5-demo" role="status">DEMOSTRACIÓN · Pagos y comprobantes ficticios. No transfieras dinero.</p>';
if($error)echo '<p role="alert">'.esc($error).'</p>';
if(isset($_SESSION['v6_notice'])){echo '<p role="status">'.esc($_SESSION['v6_notice']).'</p>';unset($_SESSION['v6_notice']);}
if(isset($_GET['ok']))echo '<p role="status">Operación completada.</p>';
if(isset($_GET['solicitada']))echo '<p role="status">Solicitud registrada. Tu pago está pendiente. El cupo se confirma cuando se apruebe tu comprobante.</p>';
if(isset($_GET['registro']))echo '<p>Cuenta creada. Ya puedes iniciar sesión.</p>';
if($page==='reserva'&&isset($_GET['s'])&&(int)$_GET['s']>0)$_SESSION['booking']=(int)$_GET['s'];
if(in_array($page,['profesores_publicos','perfil_publico','clase_publica'],true)){require __DIR__.'/mvp-publico.php';}
elseif(!uid() || ($isAdmin&&(!role(3)||!empty($_SESSION['auth_google'])))){
 echo '<h1>'.($isAdmin?'Administración':'Iniciar sesión').'</h1>';if(!$isAdmin)echo '<p>¿Es tu primera vez? <a href="#registro">Crear una cuenta</a></p>';form('login',input('Correo o usuario','user').input('Contraseña','pass','password'),'Iniciar sesión');
 if(!$isAdmin){$destinoGoogle=$page==='reserva'&&!empty($_SESSION['booking'])?'/reserva.html?s='.(int)$_SESSION['booking']:($page==='ensenar'?'/quiero-ensenar.html':($page==='reservas'?'/mis-reservas.html':''));echo '<div class="access-google-inline" data-tayta-google="'.esc($destinoGoogle).'"></div>';}
 if(!$isAdmin){echo '<section id="registro"><h2>Crear una cuenta</h2>';form('register',input('Nombres','nombres').input('Apellidos','apellidos').input('Correo','email','email').input('Contraseña','pass','password','required minlength="8"').'<label><input type="checkbox" name="teacher" value="1">También quiero enseñar</label>','Crear cuenta');echo '<div class="access-google-inline" data-tayta-google="'.esc($destinoGoogle).'"></div></section>';}
}elseif($isAdmin){
 echo '<h1>Administración TAYTA</h1>';mvp3Nav($page);
 if(in_array($page,['mvp_admin','admin'],true))mvp3Resumen();
 elseif($page==='mvp_usuarios')mvpAdmin();
 elseif($page==='m5_reportes')mvpAdmin(true);
 elseif($page==='m5_admin_pagos')m5AdminPayments();
 elseif($page==='m5_profesores')m5AdminTeachers();
 elseif($page==='mvp_pagos')mvp3Pagos();
 elseif($page==='mvp_historial')mvp3Historial();
 elseif($page==='planes'){echo '<p>Conciliación de abonos antiguos. No aceptes pagos nuevos por este medio.</p>';panelPlanes();}
 elseif($page==='historial'||($page==='dashboard'&&in_array(adminParam('e'),['todos','cancelada'],true)))panelHistorialV6();
 elseif($page==='control'){form('canje',input('Número de horario','id','number').input('Código de entrada (lector QR o código del alumno)','token'),'Registrar ingreso');}
 elseif($page==='detalle'){$r=one('SELECT p.*,r.id reserva_id,s.fin FROM panel_reservas p JOIN reserva r ON r.codigo=p.codigo JOIN sesion s ON s.id=r.sesion_id WHERE p.codigo=?',$_GET['codigo']??'');if($r){$orig=adminParam('origen');$back=$orig==='historial'?urlp('historial'):urlp('dashboard',['e'=>in_array($orig,['solicitud','proceso','aprobada'],true)?$orig:'solicitud']);echo '<a href="'.esc($back).'">← Volver a reservas</a><section><h2>'.esc($r['titulo']).'</h2><p>'.esc(horario($r['inicio'],$r['fin'])).' · '.esc($r['modalidad']).'</p><p><strong>'.esc($r['nombres'].' '.$r['apellidos']).'</strong><br>'.esc($r['correo']).'</p><p>'.esc(estadoReserva($r['estado'])).' · S/ '.esc($r['importe']).'</p><p><small>Código: '.esc($r['codigo']).'</small></p></section>'; 
 if($r['estado']==='turno' && ($yapes=destinosYapeReserva(mediosDeReserva()))){
  echo '<section><h2>Comprobante recibido por Gmail</h2><p>Busca el código de esta reserva en el correo y adjunta la captura recibida. Registrarla no confirma el pago: verifica el abono antes de aprobarlo.</p>';
  formularioComprobanteReserva('registrar_captura_correo',(int)$r['reserva_id'],$yapes,'Registrar captura recibida');
  echo '</section>';
 }
 foreach(query('SELECT c.* FROM comprobante c JOIN reserva r ON r.id=c.reserva_id WHERE r.codigo=?',$r['codigo']) as $c){echo '<article>Operación '.esc($c['operacion']).' · S/ '.esc($c['importe']).' <a target="_blank" href="'.urlp('archivo',['id'=>$c['id']]).'">Abrir captura</a>';if($c['decision']==='pendiente' && $r['estado']==='revision'){echo '<p class="v6-muted">Verifica el abono real y el monto antes de aprobar.</p>';form('revision',hidden('id',$c['id']).hidden('decision','aprobada'),'Confirmar pago');form('revision',hidden('id',$c['id']).hidden('decision','observada').input('Motivo','motivo'),'Solicitar corrección');}echo '</article>';}accionesCancelar('reserva',$r['reserva_id'],$r['estado']);mostrarHistorial('reserva',$r['reserva_id']);}}
 else {echo '<p>Reservas anteriores · herramientas de conciliación.</p>';panelReservasNuevo();}
}elseif($page==='m5_pago'){m5RenderPayment((int)($_GET['id']??0));
}elseif($page==='m5_mis'){m5MyPayments();
}elseif($page==='ensenar'){
 $activo=mostrarPlan();
 if($activo && role(2)){
 echo '<div class="perfil-docente"><h2>Mi perfil docente</h2>';
 $t=one('SELECT * FROM maestro WHERE usuario_id=?',uid());
 form('perfil','<label>Lo que quiero enseñar<textarea name="bio" required>'.esc($t['biografia']??'').'</textarea></label>'.input('Foto de perfil','foto','file','accept="image/jpeg,image/png,image/webp"').input('Video de presentación opcional · MP4 o WebM, hasta 30 MB','video','file','accept="video/mp4,video/webm"'),'Guardar perfil');
 echo '</div>';
 if($t){if($t['video'])echo '<video controls playsinline src="/'.esc($t['video']).'"></video>';echo '<h2>Publicar un taller</h2>';$d='<label>Distrito presencial<select name="distrito">';foreach(query('SELECT * FROM distrito') as $row)$d.='<option value="'.$row['id'].'">'.esc($row['nombre']).'</option>';$d.='</select></label>';
 form('publicar',input('Foto de portada (opcional)','portada','file','accept="image/jpeg,image/png,image/webp"').input('Título','titulo','text','required maxlength="150"').input('Especialidad','especialidad','text','required maxlength="80"').'<label>Descripción<textarea name="descripcion" required></textarea></label>'.(m5Ready()?'<label>Materiales (opcional)<textarea name="materiales" maxlength="2000"></textarea></label>':'').'<label>Modalidad<select name="modalidad"><option>virtual</option><option>presencial</option></select></label>'.$d.input('Dirección para modalidad presencial','direccion','text','').(m5Ready()?input('Referencia del lugar (opcional)','referencia','text','maxlength="500"').input('Foto del lugar (opcional)','foto_lugar','file','accept="image/jpeg,image/png,image/webp"'):'').input('Fecha de la clase (Lima)','fecha','date').input('Hora de inicio','hora_inicio','time').input('Hora de fin','hora_fin','time').input('Precio por sesión (S/)','precio','number','min=".01" step=".01" required').input('Cupos por horario','cupos','number','min="1" required'),'Publicar clase');
 echo '<h2>Mis clases</h2>';foreach(query('SELECT * FROM taller WHERE maestro_id=? ORDER BY id DESC',uid()) as $own){form('editar',hidden('id',$own['id']).input('Título','titulo','text','required value="'.esc($own['titulo']).'"').'<label>Descripción<textarea name="descripcion" required>'.esc($own['descripcion']).'</textarea></label><label><input type="checkbox" name="publicado" value="1" '.($own['publicado']?'checked':'').'> Visible en el catálogo</label>','Guardar cambios');}}}proximasClases();}
elseif($page==='reserva'){
 $r=one("SELECT s.*,t.titulo,t.maestro_id, CONCAT(u.nombres,' ',u.apellidos) profesor FROM sesion s JOIN taller t ON t.id=s.taller_id JOIN usuario u ON u.id=t.maestro_id WHERE s.id=? AND t.publicado=1 AND ".condicionVigenciaTaller()." AND s.inicio>UTC_TIMESTAMP()",$_SESSION['booking']??0);
 if(!$r){echo '<h1>Reservar una clase</h1><p>Elige un horario disponible en el catálogo.</p><a href="/explorar-clases.html">Explorar clases</a>';}
 else{
  $user=one('SELECT nombres,apellidos,correo FROM usuario WHERE id=?',uid());
  $nombre=trim($user['nombres'].' '.$user['apellidos']);
  $libres=max(0,(int)$r['cupos']-cuposOcupados($r['id']));
  echo '<h1>Confirmar reserva</h1><section><h2>'.esc($r['titulo']).'</h2><p>Docente: '.esc($r['profesor']).' · <a href="'.esc(urlp('perfil_publico',['id'=>$r['maestro_id']])).'">Ver perfil</a></p><p>Horario: '.esc(horario($r['inicio'],$r['fin'])).'</p><p>Cupos disponibles: '.$libres.'</p><p>Modalidad: '.esc($r['modalidad']).'</p><p>'.esc($r['modalidad']==='presencial'?'La dirección se mostrará después de confirmar el pago.':'En línea por Google Meet').'</p><p>Total: S/ '.esc($r['precio']).'</p><p>Estudiante: '.esc($nombre).'<br>'.esc($user['correo']).'</p></section><p>El cupo se confirma únicamente después de verificar el pago.</p>';
  if(!$libres)echo '<p>Horario completo. <a href="/explorar-clases.html">Elegir otra clase</a></p>';else {if(m5Enabled())form('m5_clase',hidden('sesion',$r['id']),m5Mode()==='demo'?'Continuar al pago de prueba':'Pagar con Yape');else mvp3AvisoPago();echo '<p><a href="'.esc(urlp('m5_mis')).'">Mis solicitudes de pago</a></p><a href="/explorar-clases.html">Volver a explorar</a>';}
 }
}
elseif($page==='reservas'){echo '<h1>Mis clases</h1>';$rows=query("SELECT r.*,s.meet,s.direccion,s.inicio,s.fin,s.modalidad,t.titulo,CONCAT(alumno.nombres,' ',alumno.apellidos) nombre_alumno,alumno.correo correo_alumno,c.enviado FROM reserva r JOIN sesion s ON s.id=r.sesion_id JOIN taller t ON t.id=s.taller_id JOIN usuario alumno ON alumno.id=r.usuario_id LEFT JOIN correo c ON c.acceso_unico=r.id WHERE r.usuario_id=? ORDER BY r.id DESC",uid())->fetchAll();$medios=$rows?mediosDeReserva():[];if(!$rows)echo '<p>Todavía no tienes reservas. <a href="/explorar-clases.html">Explorar clases</a></p>';
 $previas=[];foreach($rows as $r){if(in_array($r['estado'],['solicitud','observada'],true)){$previas[]=$r;continue;}$i=hidden('id',$r['id']);echo '<section id="pago-'.(int)$r['id'].'"><h2>'.esc($r['titulo']).'</h2><p>'.esc(horario($r['inicio'],$r['fin']).' · '.$r['modalidad']).'</p><p>'.esc(estadoReserva($r['estado']).' · S/ '.$r['importe']).'</p>';if($r['estado']==='observada')echo '<p>'.esc(one('SELECT motivo FROM comprobante WHERE reserva_id=? ORDER BY id DESC LIMIT 1',$r['id'])['motivo']??'').'</p>';
 $turnoVencido=$r['estado']==='turno' && strtotime($r['vence'].' UTC')<=time();
 if($turnoVencido){
  echo '<p>El turno anterior venció. Si ya pagaste, no vuelvas a pagar. Conserva tu comprobante y solicita conciliación al equipo de TAYTA.</p>';
 }
 if(strtotime($r['inicio'].' UTC')>time() && (in_array($r['estado'],['solicitud','observada'])||$turnoVencido)){
  echo '<p>El cobro anterior está cerrado para nuevos pagos. Tu solicitud histórica sigue guardada.</p>';
 }elseif($r['estado']==='turno' && strtotime($r['vence'].' UTC')>time())mostrarPagoReserva($r,$medios);
 if($r['estado']==='cancelada'){echo '<p>Reserva cancelada. El acceso ya no está autorizado.</p>';$rf=one("SELECT estado,monto FROM tayta_reembolso WHERE tipo='reserva' AND entidad=?",$r['id']);if($rf)echo '<p>'.esc($rf['estado']==='pendiente'?'Reembolso pendiente':'Reembolsado').' · S/ '.esc($rf['monto']).'</p>';}
 if($r['estado']==='aprobada' && strtotime($r['fin'].' UTC')>time()){
  if($demo=m5DemoNotice($r['id']))echo '<div class="m5-demo"><strong>Acceso de prueba recibido</strong> · '.esc(m5Code($demo['id'])).'<p><a href="'.esc(urlp('m5_demo_acceso',['codigo'=>$r['codigo']])).'">'.($r['modalidad']==='presencial'?'Ver QR de asistencia':'Abrir enlace de clase simulado').'</a></p><p>Aviso entregado dentro de TAYTA. No se envió correo externo.</p></div>';
  if($r['modalidad']==='presencial'){echo '<p>'.esc($r['direccion']).'</p>';if(m5Ready()){$ref=one('SELECT referencia,foto FROM tayta_sesion_referencia WHERE sesion_id=?',$r['sesion_id']);if($ref){echo '<p>'.esc($ref['referencia']).'</p>';if($ref['foto'])echo '<img class="m5-lugar" src="'.esc(urlp('m5_foto',['id'=>$r['sesion_id']])).'" alt="Foto de referencia del lugar">';}}}
  if(strtotime($r['inicio'].' UTC')>time()+1800)echo '<div class="m5-card"><h3>Tu clase comenzará pronto</h3><p>Sala de espera. El acceso se habilita 30 minutos antes de la clase.</p></div>';
  elseif($r['modalidad']==='virtual'){if(meetValido($r['meet']??''))echo '<a href="'.esc(urlp('entrada_virtual',['codigo'=>$r['codigo']])).'">Entrar a la clase</a>';else echo '<p>El profesor aún no ha configurado el enlace de Meet.</p>';}
  elseif($r['modalidad']==='presencial'){
   // No emitir entradas nuevas desde GET; POST protegido y reservado al titular.
   if(!m5ShowCode($r)){
   $entrada=one('SELECT canjeada,HEX(token_hash) AS token_hex FROM entrada WHERE reserva_id=?',$r['id']);
   if($entrada && !$entrada['canjeada']){try{$token=tokenQR($r['id']);if(!hash_equals(strtolower($entrada['token_hex']),hash('sha256',$token)))throw new DomainException('Entrada no disponible.');echo '<canvas data-token="'.esc($token).'"></canvas><details><summary>Código de entrada</summary>'.esc($token).'</details>';}catch(Throwable $e){echo '<p>Entrada aún no disponible.</p>';}}
   elseif($entrada)echo '<p>Entrada ya utilizada.</p>';else form('mvp_emitir_entrada',$i,'Generar mi entrada presencial');}
  }
 }
 mvpFormularioReporte($r);
 if($r['estado']==='aprobada'&&strtotime($r['fin'].' UTC')<=time()&&!one('SELECT 1 FROM valoracion WHERE reserva_id=?',$r['id']))form('valorar',$i.input('Estrellas','estrellas','number','required min="1" max="5"').input('Comentario','comentario'),'Valorar clase');echo '</section>';}if($previas){echo '<details><summary>Solicitudes anteriores sin confirmar ('.count($previas).')</summary>';foreach($previas as $old){echo '<p>'.esc($old['titulo'].' · '.estadoReserva($old['estado']).' · S/ '.$old['importe']).'</p>';if($old['estado']==='observada')echo '<p>'.esc(one('SELECT motivo FROM comprobante WHERE reserva_id=? ORDER BY id DESC LIMIT 1',$old['id'])['motivo']??'').'</p>';}echo '<p>Si ya pagaste, conserva tu comprobante para conciliación. No pagues de nuevo.</p></details>';}}
else{echo '<h1>'.esc($_SESSION['name']).'</h1><p><a href="/mis-reservas.html">Mis clases</a> · <a href="'.esc(urlp('m5_mis')).'">Mis pagos</a> · <a href="'.esc(urlp('ensenar')).'">Mi perfil docente y planes</a></p>';form('logout','','Cerrar sesión');}
function fecha($s){return date('d/m/Y H:i',strtotime($s.' UTC'));}
?></main><footer><a href="/admin/login.html">Administración</a></footer></body></html>
