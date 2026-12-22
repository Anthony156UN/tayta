<?php
declare(strict_types=1);
function academicCanRun():bool {
 if(!enabled('ACADEMIC_FLOWS_ENABLED')||enabled('PAYMENTS_ENABLED')||enabled('PAYMENT_RECORDING_ENABLED')||enabled('TEACHER_PAYOUTS_ENABLED')||migrationMode())return false;
 if(presentationRequested())return presentationConfigValid();$mode=env('APP_ENV','development');$db=env('DB_NAME');$host=env('DB_HOST');
 if($mode==='development')return in_array($host,['127.0.0.1','localhost','::1'],true)&&preg_match('/^tayta_test_[a-zA-Z0-9_]+$/D',$db)===1;
 return $mode==='production'&&appOrigin(env('APP_URL'),true)==='https://tayta.alwaysdata.net'&&($db==='tayta_academic_launch07')&&$host!==''&&is_file(env('DB_TLS_CA'));
}
function academicReady():bool {
 if(!academicCanRun())return false;
 static $schema;
 return $schema??=one("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='operaciones' AND COLUMN_NAME='solicitud_academica_id' AND EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='solicitudes_academicas')")!==null;
}
function academicGuard():void {if(!academicReady())fail(403,'Esta operación académica no está habilitada.');}
function academicTarget(string $type,int $target):array {
 if($type==='ALU')return [$target,null];
 if($type==='PRO'&&in_array($target,[30,365],true))return [null,$target];
 fail(422,'Selecciona una clase o un período válido.');
}
function academicEligible(int $uid,?int $cid,bool $lock=false):?array {
 $account=accountForPayment($uid);
 if($account['estado']!=='habilitado'||suspended($uid))fail(403,'Tu cuenta no puede realizar esta solicitud.');
 if($cid===null)return null;
 $c=paymentClass($cid,$lock);
 if($why=enrollmentBlock($c,$uid))fail(409,$why);
 return $c;
}
function academicPlanRevision(int $uid):int {
 return (int)one('SELECT COALESCE(MAX(p.operacion_id),0) ultima FROM periodos_docentes p JOIN ciclos_docentes c ON c.id=p.ciclo_id WHERE c.docente_id=?',[$uid])['ultima'];
}
function academicTokenIssue(string $type,int $target,int $uid):string {
 $key=bin2hex(random_bytes(16));$issued=$_SESSION['academic_request_tokens']??[];
 $issued=array_filter($issued,static fn($a)=>$a[2]>=time());
 $issued=array_slice($issued,-11,null,true);$issued[$key]=[$type,$target,time()+900,$type==='PRO'?academicPlanRevision($uid):0];
 $_SESSION['academic_request_tokens']=$issued;return $key;
}
function academicSubmit(array $u,string $type,int $target,string $key):int {
 academicGuard();
 [$cid,$days]=academicTarget($type,$target);$uid=(int)$u['id'];
 if(!preg_match('/^[a-f0-9]{32}$/D',$key))fail(422,'Vuelve a abrir la solicitud.');
 $previous=one('SELECT id FROM solicitudes_academicas WHERE clave=? AND usuario_id=?',[$key,$uid]);
 if($previous)return (int)$previous['id'];
 $token=$_SESSION['academic_request_tokens'][$key]??null;
 if(!$token||$token[0]!==$type||$token[1]!==$target||$token[2]<time())fail(422,'Vuelve a abrir la solicitud.');
 return withMediaWriteLock(function()use($uid,$cid,$days,$type,$key,$token):int {
  $image=prepareImage();
  try {
   [$saved,$new]=economicTransaction(function()use($uid,$cid,$days,$type,$key,$image,$token):array {
    one('SELECT id FROM usuarios WHERE id=? FOR UPDATE',[$uid]);academicEligible($uid,$cid,true);
    $pending=one('SELECT id FROM solicitudes_academicas WHERE usuario_id=? AND tipo=? AND pendiente_target=? FOR UPDATE',[$uid,$type,$cid??0]);
    if($pending)return [(int)$pending['id'],false];
    if($type==='PRO'&&($token[3]??null)!==academicPlanRevision($uid))fail(409,'Tu plan cambió. Revisa su vigencia antes de enviar otra solicitud.');
    run('INSERT INTO solicitudes_academicas(usuario_id,tipo,clase_id,dias,comprobante,clave,precio_referencia_centimos) VALUES(?,?,?,?,?,?,?)',[$uid,$type,$cid,$days,$image,$key,$cid===null?null:(one("SELECT precio_referencia_centimos FROM clases WHERE id=?",[$cid])["precio_referencia_centimos"]??null)]);
    $id=(int)db()->lastInsertId();financialAudit($uid,'solicitar_acceso_academico','solicitud_academica',$id);
    academicNotifyPrincipals('operacion','Solicitud académica por revisar','Hay un comprobante de práctica pendiente de revisión. No hubo transferencia.','solicitud-academica-revision-'.$id,null,$cid);
    return [$id,true];
   });
  }catch(Throwable $e){removeMedia($image);throw $e;}
  if(!$new)removeMedia($image);
  unset($_SESSION['academic_request_tokens'][$key]);return $saved;
 });
}
function academicFind(int $id):array {
 return one("SELECT s.*,u.username,u.nombres,u.apellidos,c.titulo,o.id operacion_id,o.concepto FROM solicitudes_academicas s JOIN usuarios u ON u.id=s.usuario_id LEFT JOIN clases c ON c.id=s.clase_id LEFT JOIN operaciones o ON o.solicitud_academica_id=s.id WHERE s.id=?",[$id])??fail(404,'Solicitud no encontrada.');
}
function academicReviewer(array $u,bool $lock=false):void {
 $a=$lock?one("SELECT a.nivel,a.cambiar_clave FROM administradores a JOIN usuarios u ON u.id=a.usuario_id WHERE a.usuario_id=? AND u.estado='habilitado' AND a.activo=1 FOR UPDATE",[$u['id']]):adminReady($u);
 if(!$a||$a['nivel']!=='principal'||$a['cambiar_clave'])fail(403,'Acceso administrativo requerido.');
}
function academicResolveReviewNotices(int $id):void {
 run("UPDATE notificaciones SET resuelto_en=COALESCE(resuelto_en,UTC_TIMESTAMP(6)),leido_en=COALESCE(leido_en,UTC_TIMESTAMP(6)) WHERE tipo='operacion' AND clave_evento=CONCAT(?,usuario_id)",['solicitud-academica-revision-'.$id.'-']);
}
function academicReview(array $admin,int $id,bool $accept):?string {
 academicGuard();academicReviewer($admin);$actor=(int)$admin['id'];
 return economicTransaction(function()use($admin,$actor,$id,$accept):?string{
  academicReviewer($admin,true);
  $s=one('SELECT * FROM solicitudes_academicas WHERE id=? FOR UPDATE',[$id])??fail(404,'Solicitud no encontrada.');
  if($s['estado']!=='pendiente')fail(409,'La solicitud ya fue revisada.');
  $uid=(int)$s['usuario_id'];$cid=$s['clase_id']!==null?(int)$s['clase_id']:null;
  if(!$accept){
   run("UPDATE solicitudes_academicas SET estado='rechazada',resuelto_en=UTC_TIMESTAMP(6),resuelto_por=? WHERE id=?",[$actor,$id]);
   financialAudit($actor,'rechazar_acceso_academico','solicitud_academica',$id);
    academicResolveReviewNotices($id);
   notifyUser($uid,'operacion','Solicitud académica rechazada','Consulta el estado de tu solicitud. No hubo transferencia.','solicitud-academica-rechazada-'.$id,null,$cid);
   return null;
  }
  one('SELECT id FROM usuarios WHERE id=? FOR UPDATE',[$uid]);
  $c=academicEligible($uid,$cid,true);$concept='inscripcion';$cycle=null;$start=utcNow();
  if($cid===null){
   $p=planInfo($uid);$active=$p&&$p['estado']==='abierto'&&strtotime($p['vence_en'].' UTC')>time();
   $concept=$active?'renovacion':($p?'reactivacion':'activacion');
   if($active){$cycle=(int)$p['id'];$start=$p['vence_en'];}
   else{run('INSERT IGNORE INTO perfiles_docentes(usuario_id) VALUES(?)',[$uid]);run("UPDATE ciclos_docentes SET estado='cerrado' WHERE docente_id=? AND estado='abierto'",[$uid]);run('INSERT INTO ciclos_docentes(docente_id) VALUES(?)',[$uid]);$cycle=(int)db()->lastInsertId();}
  }
  run('INSERT INTO operaciones(solicitud_academica_id,tipo,concepto,confirmado_por) VALUES(?,?,?,?)',[$id,$s['tipo'],$concept,$actor]);
  $op=(int)db()->lastInsertId();$code=operationCode($s['tipo'],$op);
  if($c){
   run('INSERT INTO inscripciones(clase_id,alumno_id,operacion_id) VALUES(?,?,?)',[$cid,$uid,$op]);
   $i=(int)db()->lastInsertId();run('INSERT INTO asistencia(inscripcion_id) VALUES(?)',[$i]);
   notifyUser($uid,'inscripcion','Inscripción confirmada',$c['titulo'].' · '.$code,'academica-alu-'.$op.'-alumno',$op,$cid,$i);
   notifyUser((int)$c['docente_id'],'inscripcion','Nuevo alumno inscrito','Tienes un nuevo inscrito en '.$c['titulo'].'.','academica-alu-'.$op.'-profe',$op,$cid,$i);
  }else{
   $days=periodDays((int)$s['dias'],1);$end=(new DateTimeImmutable($start,new DateTimeZone('UTC')))->modify("+$days days")->format('Y-m-d H:i:s.u');
   run('INSERT INTO periodos_docentes(ciclo_id,operacion_id,inicio_en,vence_en) VALUES(?,?,?,?)',[$cycle,$op,$start,$end]);
   notifyUser($uid,'plan','Plan docente confirmado','Vigencia hasta '.lima($end).'. '.$code,'academica-pro-'.$op,$op);
  }
  run("UPDATE solicitudes_academicas SET estado='confirmada',resuelto_en=UTC_TIMESTAMP(6),resuelto_por=? WHERE id=?",[$actor,$id]);
   academicResolveReviewNotices($id);
  financialAudit($actor,'confirmar_acceso_academico','solicitud_academica',$id,'Acceso de S/ 0; no existió abono ni transferencia.',$op);
  return $code;
 });
}
function academicPresentationReceiptRecipient(string $raw):?string {
 if(strlen($raw)>2048)return null;
 $data=json_decode($raw,true,4);
 if(!is_array($data)||count($data)!==2||($data['enabled']??null)!==true||!is_string($data['recipient']??null))return null;
 $to=$data['recipient'];
 if(strlen($to)>254||!filter_var($to,FILTER_VALIDATE_EMAIL)||preg_match('/[\x00-\x20\x7f]/',$to))return null;
 return $to;
}
function academicPresentationReceiptConfig():?string {
 if(env('APP_ENV')!=='production'||PHP_OS_FAMILY==='Windows')return null;
 try{$dir=privateStorageDir('private/receipts');}catch(Throwable $e){return null;}
 $owner=@fileowner($dir);$dm=@fileperms($dir);
 if(is_link($dir)||$owner===false||$dm===false||($dm&0777)!==0700||(function_exists('posix_geteuid')&&$owner!==posix_geteuid()))return null;
 $candidate=$dir.'/academic-gmail.json';$path=realpath($candidate);
 if(is_link($candidate)||$path===false||dirname($path)!==$dir||!is_file($path))return null;
 $file=@fopen($path,'rb');if($file===false)return null;
 try{
  $st=fstat($file);$cur=@lstat($candidate);
  if(!$st||!$cur||$st['uid']!==$owner||($st['mode']&0170777)!==0100600||$st['nlink']!==1||$st['dev']!==$cur['dev']||$st['ino']!==$cur['ino']||($cur['mode']&0170000)!==0100000||$st['size']>2048)return null;
  $raw=stream_get_contents($file,2049);
  return is_string($raw)?academicPresentationReceiptRecipient($raw):null;
 }finally{fclose($file);}
}
function academicPresentationReceiptDraft(int $id,?string $to):?string {
 if($id<1)return null;
 $subject="[TAYTA] Comprobante academico #{$id}";
 $body="Solicitud #{$id}\nImporte: S/ 0.00\nComprobante academico. No se realizo ninguna transferencia.";
 return 'https://mail.google.com/mail/?'.http_build_query(['view'=>'cm','fs'=>'1','to'=>$to??'comprobantes@example.invalid','su'=>$subject,'body'=>$body],'','&',PHP_QUERY_RFC3986);
}

function academicDraft(array $r):?string {
 // In academic presentation the draft opens only on the owner's authenticated receipt.
 // Strip any personal data and use a non-deliverable address rather than a real mailbox.
 if(presentationRequested()){
  if(!presentationConfigValid())return null;
  return academicPresentationReceiptDraft((int)($r['id']??0),academicPresentationReceiptConfig());
 }
 $to=env('ACADEMIC_GMAIL_RECIPIENT');
 if(!filter_var($to,FILTER_VALIDATE_EMAIL)||(env('APP_ENV','development')==='development'&&!str_ends_with(strtolower($to),'.invalid')))return null;
 $body="Solicitud #{$r['id']}\nUsuario: @{$r['username']}\nImporte: S/ 0.00\nNo se realizó ninguna transferencia.";
 return 'https://mail.google.com/mail/?'.http_build_query(['view'=>'cm','fs'=>'1','to'=>$to,'su'=>'[TAYTA] Comprobante académico #'.$r['id'],'body'=>$body],'','&',PHP_QUERY_RFC3986);
}
function academicClosureReady():bool {
 static $ready=null;
 return $ready??=academicReady()&&one("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='cierres_academicos'")!==null;
}
function academicClosure(array $u,int $request,string $action):void {
 if(!academicClosureReady())fail(403,'Cierre académico no disponible.');
 $actor=(int)$u['id'];$isOwnerAction=$action==='solicitar_cancelacion';
 if(!$isOwnerAction)academicReviewer($u);
 economicTransaction(function()use($u,$actor,$request,$action,$isOwnerAction){
  if(!$isOwnerAction)academicReviewer($u,true);
  $a=one("SELECT o.id operacion_id,s.usuario_id,i.id inscripcion_id,i.estado,c.estado clase_estado,c.id clase_id,c.docente_id,at.estado asistencia FROM solicitudes_academicas s JOIN operaciones o ON o.solicitud_academica_id=s.id JOIN inscripciones i ON i.operacion_id=o.id JOIN clases c ON c.id=i.clase_id LEFT JOIN asistencia at ON at.inscripcion_id=i.id WHERE s.id=? AND s.estado='confirmada' AND o.tipo='ALU' AND o.abono_id IS NULL AND o.solicitud_id IS NULL FOR UPDATE",[$request])??fail(404,'Inscripción académica no encontrada.');
  if($isOwnerAction&&(int)$a['usuario_id']!==$actor)fail(404,'Inscripción académica no encontrada.');
  $op=(int)$a['operacion_id'];$ins=(int)$a['inscripcion_id'];
  $rows=rows('SELECT id,tipo,estado FROM cierres_academicos WHERE operacion_id=? FOR UPDATE',[$op]);
  $by=array_column($rows,null,'tipo');$cancel=$by['cancelacion']??null;
  $open=$a['estado']==='confirmada'&&in_array($a['clase_estado'],['publicada','en_curso','no_realizada'],true);
  switch($action){
   case 'solicitar_cancelacion':
    if($cancel)return;
    if(!$open||isset($by['liquidacion']))fail(409,'La inscripción ya no se puede cancelar.');
    run("INSERT INTO cierres_academicos(operacion_id,tipo,estado,solicitado_por) VALUES(?,'cancelacion','pendiente',?)",[$op,$actor]);
    break;
   case 'aprobar_cancelacion':
   case 'rechazar_cancelacion':
    $status=$action==='aprobar_cancelacion'?'aprobada':'rechazada';
    if(($cancel['estado']??null)===$status)return;
    if(($cancel['estado']??null)!=='pendiente')fail(409,'No hay una cancelación pendiente.');
    if($status==='aprobada'){
     if(!$open||isset($by['liquidacion']))fail(409,'La inscripción ya no se puede cancelar.');
     run("UPDATE inscripciones SET estado='cancelada' WHERE id=?",[$ins]);
    }
    run('UPDATE cierres_academicos SET estado=?,resuelto_por=?,resuelto_en=UTC_TIMESTAMP(6) WHERE id=?',[$status,$actor,$cancel['id']]);
    break;
   case 'devolucion':
   case 'liquidacion':
    if(isset($by[$action]))return;
    if($action==='devolucion'&&(($cancel['estado']??null)!=='aprobada'||$a['estado']!=='cancelada'))fail(409,'Primero aprueba la cancelación académica.');
    if($action==='liquidacion'&&($a['estado']!=='confirmada'||$a['clase_estado']!=='finalizada'||$a['asistencia']!=='presente'||($cancel['estado']??null)==='pendiente'||one("SELECT id FROM reportes WHERE inscripcion_id=? AND estado='pendiente' LIMIT 1",[$ins])))fail(409,'La inscripción no está lista para liquidación académica.');
    run("INSERT INTO cierres_academicos(operacion_id,tipo,estado,solicitado_por,resuelto_por,resuelto_en) VALUES(?,?,'aprobada',?,?,UTC_TIMESTAMP(6))",[$op,$action,$actor,$actor]);
    break;
   default:fail(422,'Acción académica inválida.');
  }
  financialAudit($actor,'academico_'.$action,'operacion',$op,'S/ 0.00; no existió transferencia.',$op);
  $prefix='cierre-academico-'.$op.'-';$classId=(int)$a['clase_id'];
  switch($action){
   case 'solicitar_cancelacion':
    academicNotifyPrincipals('cancelacion','Cancelación académica por revisar','Se solicitó cancelar una inscripción de S/ 0.00.',$prefix.'revision-cancelacion',$op,$classId,$ins);break;
   case 'aprobar_cancelacion':
    notifyUser((int)$a['usuario_id'],'cancelacion','Inscripción académica cancelada','Tu acceso a esta clase fue cancelado. No hubo transferencia.',$prefix.'cancelacion-aprobada',$op,$classId,$ins);
    notifyUser((int)$a['docente_id'],'cancelacion','Inscripción académica cancelada','Se actualizó la lista de inscritos de tu clase.',$prefix.'cancelacion-docente',$op,$classId,$ins);
    academicNotifyPrincipals('devolucion','Devolución académica por revisar','La cancelación aprobada admite registrar una devolución de S/ 0.00.',$prefix.'revision-devolucion',$op,$classId,$ins);break;
   case 'rechazar_cancelacion':
    notifyUser((int)$a['usuario_id'],'cancelacion','Cancelación académica rechazada','Tu inscripción conserva su estado.',$prefix.'cancelacion-rechazada',$op,$classId,$ins);break;
   case 'devolucion':
    notifyUser((int)$a['usuario_id'],'devolucion','Devolución académica registrada','Importe: S/ 0.00. No hubo transferencia.',$prefix.'devolucion-alumno',$op,$classId,$ins);break;
   case 'liquidacion':
    notifyUser((int)$a['docente_id'],'liquidacion','Liquidación académica registrada','Importe: S/ 0.00. No hubo transferencia.',$prefix.'liquidacion-docente',$op,$classId,$ins);break;
  }
 });
}

function academicNotifyPrincipals(string $type,string $title,string $message,string $event,?int $op=null,?int $class=null,?int $inscription=null):void {
 foreach(rows("SELECT a.usuario_id FROM administradores a JOIN usuarios u ON u.id=a.usuario_id WHERE a.nivel='principal' AND a.activo=1 AND a.cambiar_clave=0 AND u.estado='habilitado' ORDER BY a.usuario_id") as $principal){
  $id=(int)$principal['usuario_id'];
  notifyUser($id,$type,$title,$message,$event.'-'.$id,$op,$class,$inscription);
 }
}
function academicNoticeDestination(array $notice,array $viewer):?array {
 $uid=(int)$viewer['id'];$key=(string)($notice['clave_evento']??'');
 if(str_starts_with($key,'reporte-academico-revision-')){
  if(!presentationRequested()||!academicReady()||(int)($notice['usuario_id']??0)!==$uid||!empty($notice['resuelto_en'])||!preg_match('/^reporte-academico-revision-([1-9][0-9]*)-([1-9][0-9]*)$/D',$key,$m)||$uid!==(int)$m[2])return null;
  $review=one("SELECT r.id FROM reportes r JOIN inscripciones i ON i.id=r.inscripcion_id JOIN operaciones o ON o.id=i.operacion_id JOIN administradores a ON a.usuario_id=? JOIN usuarios u ON u.id=a.usuario_id WHERE r.id=? AND r.estado='pendiente' AND o.solicitud_academica_id IS NOT NULL AND a.nivel='principal' AND a.activo=1 AND a.cambiar_clave=0 AND u.estado='habilitado'",[$uid,(int)$m[1]]);
  return $review?['route'=>'admin_reportes','params'=>['reporte'=>(int)$review['id']],'label'=>'Revisar reporte']:null;
 }
 if(str_starts_with($key,'solicitud-academica-rechazada-')){
  if((int)($notice['usuario_id']??0)!==$uid||!academicReady()||!preg_match('/^solicitud-academica-rechazada-([1-9][0-9]*)$/D',$key,$m))return null;
  $request=one("SELECT id FROM solicitudes_academicas WHERE id=? AND usuario_id=? AND estado='rechazada'",[(int)$m[1],$uid]);
  return $request?['route'=>'comprobante_academico','params'=>['id'=>(int)$request['id']],'label'=>'Ver mi solicitud']:null;
 }
 if(!str_starts_with($key,'cierre-academico-')&&!str_starts_with($key,'solicitud-academica-revision-'))return null;
 if((int)($notice['usuario_id']??0)!==$uid||!academicReady())return null;
 $admin=one("SELECT 1 FROM administradores a JOIN usuarios u ON u.id=a.usuario_id WHERE a.usuario_id=? AND u.estado='habilitado' AND a.activo=1 AND a.nivel='principal' AND a.cambiar_clave=0",[$uid]);
 if(preg_match('/^solicitud-academica-revision-([1-9][0-9]*)-([1-9][0-9]*)$/D',$key,$m)){
  if(!$admin||$uid!==(int)$m[2]||!empty($notice['resuelto_en']))return null;
  return ['route'=>'admin_solicitud_academica','params'=>['id'=>(int)$m[1]],'label'=>'Revisar solicitud'];
 }
 $op=(int)($notice['operacion_id']??0);if(!$op)return null;
 $x=one('SELECT s.id,s.usuario_id,c.id clase_id,c.docente_id FROM operaciones o JOIN solicitudes_academicas s ON s.id=o.solicitud_academica_id LEFT JOIN clases c ON c.id=s.clase_id WHERE o.id=?',[$op]);
 if(!$x)return null;
 $prefix='cierre-academico-'.$op.'-';
 if(!str_starts_with($key,$prefix))return null;
 $event=substr($key,strlen($prefix));
 if($event==='revision-cancelacion-'.$uid||$event==='revision-devolucion-'.$uid)return $admin?['route'=>'admin_solicitud_academica','params'=>['id'=>(int)$x['id']],'label'=>'Revisar solicitud']:null;
 if($event==='liquidacion-docente')return (int)$x['docente_id']===$uid?['route'=>'liquidaciones_academicas','params'=>[],'label'=>'Ver liquidaciones']:null;
 if($event==='cancelacion-docente')return (int)$x['docente_id']===$uid?['route'=>'clase_docente','params'=>['id'=>(int)$x['clase_id']],'label'=>'Ver clase']:null;
 if(in_array($event,['cancelacion-aprobada','cancelacion-rechazada','devolucion-alumno'],true)&&(int)$x['usuario_id']===$uid)return ['route'=>'comprobante_academico','params'=>['id'=>(int)$x['id']],'label'=>'Ver mi solicitud'];
 return null;
}
