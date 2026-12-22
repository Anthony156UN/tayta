<?php
declare(strict_types=1);
// All economic writes serialize on a DB-scoped advisory lock. Class lifecycle writers
// must acquire the same lock or lock the same class/user rows before changing eligibility.
function economicTransaction(callable $fn):mixed {
 $name='tayta_econ_'.substr(hash('sha256',env('DB_NAME','tayta_test')),0,40);
 if((int)(one('SELECT GET_LOCK(?,5) acquired',[$name])['acquired']??0)!==1)fail(503,'Operaciones ocupadas. Vuelve a intentar.');
 try{db()->exec("SET TRANSACTION ISOLATION LEVEL READ COMMITTED");return atomic($fn);}finally{one('SELECT RELEASE_LOCK(?)',[$name]);}
}
function financialAdmin(array $u,bool $principal=false):void{
 $a=adminReady($u);if($principal&&$a['nivel']!=='principal')fail(403,'Solo el administrador principal puede realizar esta acción.');
 if(!financialEnvironmentAllowed())fail(403,'Entorno financiero no autorizado.');if(!enabled('PAYMENT_RECORDING_ENABLED'))fail(403,'El registro financiero está deshabilitado.');
}
function paymentDestination():string{$v=env('PAYMENT_DESTINATION_KEY');if(!preg_match('/^[a-zA-Z0-9_-]{1,40}$/D',$v))fail(503,'Destino de pago no configurado.');return $v;}
function bankReference(string $v):string{if(!preg_match('/^[A-Za-z0-9-]{1,100}$/D',$v))fail(422,'Referencia bancaria inválida.');return strtoupper($v);}
function operationCode(string $type,int $id):string{if(!in_array($type,['ALU','PRO'],true)||$id<1)fail(422,'Operación inválida.');return 'TAYTA-'.$type.'-'.str_pad((string)$id,6,'0',STR_PAD_LEFT);}
function classCode(int $id):string{return 'CL-'.str_pad((string)$id,6,'0',STR_PAD_LEFT);}
function periodDays(int $days,int $qty):int{if(!(($days===30&&$qty>=1&&$qty<=11)||($days===365&&$qty===1)))fail(422,'Cantidad de períodos inválida.');return $days*$qty;}
function paymentAmount(string $v):int{$n=cents($v);if($n<1)fail(422,'El importe debe ser mayor a cero.');return $n;}
function utcNow():string{return gmdate('Y-m-d H:i:s');}
function paymentDate(string $v):string{if(strlen($v)===16)$v.=':00';$d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s',$v,new DateTimeZone('America/Lima'));if(!$d||$d->format('Y-m-d\TH:i:s')!==$v)fail(422,'Fecha de transferencia inválida.');if($d->getTimestamp()>time())fail(422,'El abono o transferencia no puede tener fecha futura.');return $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');}
function qrInfo():?array{
 $path=env('PAYMENT_QR_PATH');$real=$path!==''?realpath($path):false;$public=realpath(ROOT.'/public');
 if(!$real||!$public||pathWithin($real,$public)||!is_file($real)||!is_readable($real)||filesize($real)>2097152)return null;
 if(env('APP_ENV','development')==='development'){$fixture=ROOT.'/qa/nonpayable-qr.png';if(!is_file($fixture)||!hash_equals(hash_file('sha256',$fixture),hash_file('sha256',$real)))return null;}$mime=(new finfo(FILEINFO_MIME_TYPE))->file($real);if(!in_array($mime,['image/png','image/jpeg','image/webp'],true))return null;return [$real,$mime];
}
function paymentsReady():bool{return enabled('PAYMENTS_ENABLED')&&financialEnvironmentAllowed()&&filter_var(env('PAYMENT_EMAIL'),FILTER_VALIDATE_EMAIL)!==false&&(env('APP_ENV')==='production'||str_ends_with(strtolower(env('PAYMENT_EMAIL')),'.invalid'))&&preg_match('/^[a-zA-Z0-9_-]{1,40}$/D',env('PAYMENT_DESTINATION_KEY'))===1&&qrInfo()!==null;}
function gmailDraft(string $subject,string $body):string{return 'https://mail.google.com/mail/?'.http_build_query(['view'=>'cm','fs'=>'1','to'=>env('PAYMENT_EMAIL'),'su'=>$subject,'body'=>$body],'','&',PHP_QUERY_RFC3986);}
function notifyUser(int $uid,string $kind,string $title,string $message,string $key,?int $op=null,?int $class=null,?int $inscription=null):void{
 try{run('INSERT INTO notificaciones(usuario_id,tipo,titulo,mensaje,clave_evento,operacion_id,clase_id,inscripcion_id) VALUES(?,?,?,?,?,?,?,?)',[$uid,$kind,$title,$message,$key,$op,$class,$inscription]);}
 catch(PDOException $e){
  if(($e->errorInfo[1]??0)!==1062)throw $e;
  // A retry of the SAME event keeps its read/resolved state; never conceal a key collision.
  $old=one('SELECT usuario_id,tipo,titulo,mensaje,operacion_id,clase_id,inscripcion_id FROM notificaciones WHERE clave_evento=? FOR UPDATE',[$key]);
  if(!$old)throw $e;foreach(['usuario_id'=>$uid,'operacion_id'=>$op,'clase_id'=>$class,'inscripcion_id'=>$inscription] as $field=>$value)if(($old[$field]===null?null:(int)$old[$field])!==$value)fail(409,'La clave del aviso corresponde a otro evento.');
  foreach(['tipo'=>$kind,'titulo'=>$title,'mensaje'=>$message] as $field=>$value)if($old[$field]!==$value)fail(409,'La clave del aviso corresponde a otro evento.');
 }
}
function financialAudit(int $uid,string $action,string $entity,int $id,string $reason='',?int $op=null):void{run('INSERT INTO auditoria(actor_id,accion,entidad,entidad_id,motivo,operacion_id) VALUES(?,?,?,?,?,?)',[$uid,$action,$entity,$id,$reason?:null,$op]);}
function accountForPayment(int $id):array{return one('SELECT id,username,nombres,apellidos,estado FROM usuarios WHERE id=?',[$id])??fail(404,'Usuario no encontrado.');}
function tariff(int $id,bool $onlyActive=false):array{return one('SELECT * FROM tarifas_docentes WHERE id=?'.($onlyActive?' AND activo=1 AND vigente_desde<=UTC_TIMESTAMP(6) AND (vigente_hasta IS NULL OR vigente_hasta>UTC_TIMESTAMP(6))':''),[$id])??fail(404,'Tarifa no disponible.');}
function tariffsActive():array{return rows('SELECT * FROM tarifas_docentes WHERE activo=1 AND vigente_desde<=UTC_TIMESTAMP(6) AND (vigente_hasta IS NULL OR vigente_hasta>UTC_TIMESTAMP(6)) ORDER BY dias');}
function planInfo(int $id):?array{return one("SELECT c.id,c.estado,MAX(p.vence_en) vence_en FROM ciclos_docentes c LEFT JOIN periodos_docentes p ON p.ciclo_id=c.id WHERE c.docente_id=? GROUP BY c.id,c.estado ORDER BY c.id DESC LIMIT 1",[$id]);}
function paymentClass(int $id,bool $lock=false):array{return one('SELECT c.*,u.nombres,u.apellidos,u.username,u.estado docente_estado FROM clases c JOIN usuarios u ON u.id=c.docente_id WHERE c.id=?'.($lock?' FOR UPDATE':''),[$id])??fail(404,'Clase no encontrada.');}
function enrollmentBlock(array $c,int $uid):?string{
 if((int)$c['docente_id']===$uid)return 'No puedes inscribirte en tu propia clase.';
 if($c['estado']!=='publicada'||strtotime($c['inicio_en'].' UTC')<=time())return 'La clase ya no admite inscripciones.';
 if($c['docente_estado']!=='habilitado'||!activeTeacher((int)$c['docente_id'])||suspended((int)$c['docente_id']))return 'El profesor no admite nuevas inscripciones.';
 if(one("SELECT id FROM inscripciones WHERE clase_id=? AND alumno_id=? AND estado='confirmada'",[$c['id'],$uid]))return 'El alumno ya está inscrito.';
 if((int)one("SELECT COUNT(*) n FROM inscripciones WHERE clase_id=? AND estado='confirmada'",[$c['id']])['n']>=(int)$c['capacidad'])return 'Cupos agotados.';return null;
}
function quotePayment(array $u,string $type,int $id,int $qty=1):array{
 if(!paymentsReady())fail(503,'Los pagos no están habilitados actualmente.');
 if(suspended((int)$u['id']))fail(403,'Tu cuenta no admite nuevas operaciones.');
 $info="Usuario: @{$u['username']}\nID de usuario: {$u['id']}\nNombre: {$u['nombres']} {$u['apellidos']}\n";
 if($type==='ALU'){$c=paymentClass($id);if($why=enrollmentBlock($c,(int)$u['id']))fail(409,$why);$amount=(int)$c['precio_centimos'];if(!$amount)fail(422,'Clase gratuita no habilitada.');$title=$c['titulo'];$sub='[TAYTA - ALUMNO] Inscripción '.classCode($id);$info.="Clase: {$c['titulo']}\nCódigo de clase: ".classCode($id)."\nProfesor: {$c['nombres']} {$c['apellidos']}\nFecha: ".lima($c['inicio_en'])."\n";}
 elseif($type==='PRO'){$t=tariff($id,true);$days=periodDays((int)$t['dias'],$qty);$amount=(int)$t['importe_centimos']*$qty;$concept=activeTeacher((int)$u['id'])?'Renovación':(planInfo((int)$u['id'])?'Reactivación':'Activación');$title=$concept.' · Plan '.$t['periodo'];$sub='[TAYTA - PROFE] '.$concept;$info.="Plan: {$t['periodo']}\nID tarifa: {$t['id']}\nPeríodos: $qty\nDías: $days\n";}else fail(422,'Tipo inválido.');
 $info.='Importe: '.money($amount)."\n\nAdjunta tu comprobante de Yape antes de enviar. La inscripción o plan se confirma después de verificar el abono.";
 return ['title'=>$title,'amount'=>$amount,'gmail'=>gmailDraft($sub,$info),'body'=>$info];
}
// Admin records a genuinely verified incoming transfer; no automatic Gmail ingestion.
// Wrong amount or unavailable service remains observed, with money preserved.
function recordPayment(array $adminUser):array{
 financialAdmin($adminUser);$actor=(int)$adminUser['id'];$uid=positive(field('usuario'));$type=field('tipo');$target=positive(field('objetivo'));$qty=$type==='ALU'?1:positive(field('cantidad'),11);
 $amount=paymentAmount(field('importe'));$ref=bankReference(field('referencia'));$when=paymentDate(field('recibido'));$note=bounded(field('observacion'),0,1000,'observación');if(field('verificado')!=='1')fail(422,'Confirma la verificación real del abono.');$dest=paymentDestination();
 try{return economicTransaction(function()use($actor,$uid,$type,$target,$qty,$amount,$ref,$when,$note,$dest){
  financialAdmin(['id'=>$actor]);$u=accountForPayment($uid);
  if(one("SELECT id FROM abonos WHERE medio='yape' AND destino_clave=? AND referencia_bancaria=?",[$dest,$ref]))fail(409,'Esta referencia ya fue registrada. Consulta el historial.');
  $class=null;$tar=null;$days=null;
  if($type==='ALU'){$c=paymentClass($target);$class=$target;$unit=(int)$c['precio_centimos'];if($unit<1)fail(422,'Clase sin precio válido.');}
  elseif($type==='PRO'){$t=tariff($target);$tar=$target;$days=(int)$t['dias'];periodDays($days,$qty);$unit=(int)$t['importe_centimos'];}else fail(422,'Tipo inválido.');
  // Reuse an existing unresolved request only if it has no abono and all contracted facts match.
  $s=one("SELECT s.id FROM solicitudes_pago s WHERE s.usuario_id=? AND s.tipo=? AND s.clase_id <=> ? AND s.tarifa_id <=> ? AND s.cantidad=? AND s.unidad_centimos=? AND s.estado IN ('revision','observada') AND NOT EXISTS(SELECT 1 FROM abonos a WHERE a.solicitud_id=s.id) ORDER BY s.id DESC LIMIT 1 FOR UPDATE",[$uid,$type,$class,$tar,$qty,$unit]);
  if($s)$sid=(int)$s['id'];else{run('INSERT INTO solicitudes_pago(usuario_id,tipo,clase_id,tarifa_id,cantidad,unidad_centimos,dias_por_unidad,clave_idempotencia) VALUES(?,?,?,?,?,?,?,?)',[$uid,$type,$class,$tar,$qty,$unit,$days,bin2hex(random_bytes(20))]);$sid=(int)db()->lastInsertId();}
  run('INSERT INTO abonos(usuario_id,solicitud_id,destino_clave,referencia_bancaria,importe_centimos,recibido_en,verificado_por,observacion) VALUES(?,?,?,?,?,?,?,?)',[$uid,$sid,$dest,$ref,$amount,$when,$actor,$note?:null]);$aid=(int)db()->lastInsertId();financialAudit($actor,'registrar_abono','abono',$aid,$note);
  return applyAbonoLocked($actor,$aid);
 });}catch(PDOException $e){if(($e->errorInfo[1]??null)===1062)fail(409,'Registro duplicado. Comprueba el historial antes de repetir.');throw $e;}
}
function applyAbonoLocked(int $actor,int $aid):array{
 $s=one('SELECT s.*,a.importe_centimos,a.id abono_id,a.recibido_en FROM abonos a JOIN solicitudes_pago s ON s.id=a.solicitud_id WHERE a.id=? FOR UPDATE',[$aid])??fail(404,'Abono sin solicitud.');
 if(!in_array($s['estado'],['revision','observada'],true)||one('SELECT id FROM operaciones WHERE abono_id=?',[$aid]))fail(409,'El abono ya fue resuelto.');
 if(one("SELECT id FROM devoluciones WHERE abono_id=? AND estado IN ('pendiente','realizada')",[$aid]))fail(409,'Existe una devolución pendiente o realizada para este abono.');
 $uid=(int)$s['usuario_id'];$teacherId=$s['tipo']==='ALU'?(int)paymentClass((int)$s['clase_id'])['docente_id']:$uid;
 // Stable lock order, shared with class creation; read eligibility after locks.
 $ids=array_values(array_unique([$uid,$teacherId]));sort($ids);foreach($ids as $id)one('SELECT id FROM usuarios WHERE id=? FOR UPDATE',[$id]);
 $u=accountForPayment($uid);$why=null;$c=null;$plan=null;
 if((int)$s['importe_centimos']!==(int)$s['unidad_centimos']*(int)$s['cantidad'])$why='Importe distinto al contratado.';
 elseif($u['estado']!=='habilitado'||suspended($uid))$why='La cuenta no admite nuevas operaciones.';
 elseif($s['tipo']==='ALU'){$c=paymentClass((int)$s['clase_id'],true);$why=enrollmentBlock($c,$uid);if(!$why&&(int)$c['precio_centimos']!==(int)$s['unidad_centimos'])$why='El precio de la clase cambió; requiere conciliación.';}
 else{$t=tariff((int)$s['tarifa_id']);$received=$s['recibido_en'];if(!tariffAtTime($t,$received))$why='Tarifa fuera de vigencia al recibir el abono.';}
 if($why){run("UPDATE solicitudes_pago SET estado='observada' WHERE id=?",[$s['id']]);financialAudit($actor,'observar_abono','abono',$aid,$why);return ['abono'=>$aid,'code'=>null,'why'=>$why];}
 $now=utcNow();$concept='inscripcion';$cycle=null;$start=$now;
 if($s['tipo']==='PRO'){
  $plan=planInfo($uid);$active=$plan&&$plan['estado']==='abierto'&&strtotime($plan['vence_en'].' UTC')>time();
  $concept=$active?'renovacion':($plan?'reactivacion':'activacion');
  if($active){$cycle=(int)$plan['id'];$start=$plan['vence_en'];}
  else{run('INSERT IGNORE INTO perfiles_docentes(usuario_id) VALUES(?)',[$uid]);run("UPDATE ciclos_docentes SET estado='cerrado' WHERE docente_id=? AND estado='abierto'",[$uid]);run('INSERT INTO ciclos_docentes(docente_id) VALUES(?)',[$uid]);$cycle=(int)db()->lastInsertId();}
 }
 run('INSERT INTO operaciones(solicitud_id,abono_id,tipo,concepto,confirmado_por) VALUES(?,?,?,?,?)',[$s['id'],$aid,$s['tipo'],$concept,$actor]);$op=(int)db()->lastInsertId();$code=operationCode($s['tipo'],$op);
 if($c){run('INSERT INTO inscripciones(clase_id,alumno_id,operacion_id) VALUES(?,?,?)',[$c['id'],$uid,$op]);$i=(int)db()->lastInsertId();run('INSERT INTO asistencia(inscripcion_id) VALUES(?)',[$i]);notifyUser($uid,'inscripcion','Inscripción confirmada','Tu inscripción está confirmada: '.$c['titulo'].'. '.$code,'alu-'.$op.'-alumno',$op,(int)$c['id'],$i);notifyUser((int)$c['docente_id'],'inscripcion','Nuevo alumno inscrito','Tienes un nuevo inscrito en '.$c['titulo'].'.','alu-'.$op.'-profe',$op,(int)$c['id'],$i);}
 else{$days=periodDays((int)$s['dias_por_unidad'],(int)$s['cantidad']);$end=(new DateTimeImmutable($start,new DateTimeZone('UTC')))->modify("+$days days")->format('Y-m-d H:i:s.u');run('INSERT INTO periodos_docentes(ciclo_id,operacion_id,inicio_en,vence_en) VALUES(?,?,?,?)',[$cycle,$op,$start,$end]);notifyUser($uid,'plan','Plan docente confirmado','Vigencia hasta '.lima($end).'. '.$code,'pro-'.$op,$op);}
 run("UPDATE solicitudes_pago SET estado='aplicada' WHERE id=?",[$s['id']]);financialAudit($actor,'confirmar_operacion','operacion',$op,'',$op);return ['abono'=>$aid,'code'=>$code,'why'=>null];
}
function retryAbono(array $u):array{financialAdmin($u);$id=positive(field('abono'));return economicTransaction(function()use($u,$id){financialAdmin($u);return applyAbonoLocked((int)$u['id'],$id);});}
function cancellationTarget(int $op):array{
 $o=one('SELECT o.id,o.tipo,s.usuario_id,i.id inscripcion_id,i.estado inscripcion_estado,c.estado clase_estado,cd.id ciclo_id,cd.estado ciclo_estado,p.vence_en FROM operaciones o JOIN solicitudes_pago s ON s.id=o.solicitud_id LEFT JOIN inscripciones i ON i.operacion_id=o.id LEFT JOIN clases c ON c.id=i.clase_id LEFT JOIN periodos_docentes p ON p.operacion_id=o.id LEFT JOIN ciclos_docentes cd ON cd.id=p.ciclo_id WHERE o.id=?',[$op])??fail(404,'Operación no encontrada.');
 if($o['tipo']==='ALU'){
  if($o['inscripcion_estado']!=='confirmada'||!in_array($o['clase_estado'],['publicada','en_curso','no_realizada'],true))fail(409,'La inscripción ya no admite cancelación.');return ['inscripcion_id'=>(int)$o['inscripcion_id'],'uid'=>(int)$o['usuario_id']];
 }
 if($o['ciclo_estado']!=='abierto'||strtotime($o['vence_en'].' UTC')<=time()||one('SELECT id FROM periodos_docentes WHERE ciclo_id=? AND (vence_en>? OR (vence_en=? AND operacion_id>?)) LIMIT 1',[$o['ciclo_id'],$o['vence_en'],$o['vence_en'],$op]))fail(409,'Es un período anterior o vencido. No puede cancelar la vigencia actual.');
 return ['ciclo_id'=>(int)$o['ciclo_id'],'uid'=>(int)$o['usuario_id']];
}
function requestCancellation(array $u,bool $adminRequest=false):int{
 $actor=(int)$u['id'];$reason=bounded(field('motivo'),3,1000,'motivo');$op=field('operacion')!==''?positive(field('operacion')):null;$class=field('clase')!==''?positive(field('clase')):null;
 if(($op===null)===($class===null))fail(422,'Selecciona un único objetivo.');if($adminRequest)financialAdmin($u,true);
 try{return economicTransaction(function()use($actor,$reason,$op,$class,$adminRequest,$u){
  if($adminRequest)financialAdmin($u,true);$ins=null;$cycle=null;
  if($op){$t=cancellationTarget($op);if(!$adminRequest&&$t['uid']!==$actor)fail(403,'Operación ajena.');$ins=$t['inscripcion_id']??null;$cycle=$t['ciclo_id']??null;}
  else{$c=paymentClass($class,true);if(!$adminRequest&&(int)$c['docente_id']!==$actor)fail(403,'Clase ajena.');if(!in_array($c['estado'],['publicada','en_curso','no_realizada'],true))fail(409,'Clase no cancelable.');}
  $existing=one("SELECT id FROM cancelaciones WHERE estado='pendiente' AND ((clase_id IS NOT NULL AND clase_id=?) OR (inscripcion_id IS NOT NULL AND inscripcion_id=?) OR (ciclo_id IS NOT NULL AND ciclo_id=?))",[$class,$ins,$cycle]);if($existing)return (int)$existing['id'];
  run('INSERT INTO cancelaciones(clase_id,inscripcion_id,ciclo_id,operacion_origen_id,solicitado_por,motivo) VALUES(?,?,?,?,?,?)',[$class,$ins,$cycle,$op,$actor,$reason]);$id=(int)db()->lastInsertId();financialAudit($actor,'solicitar_cancelacion','cancelacion',$id,$reason,$op);return $id;
 });}catch(PDOException $e){if(($e->errorInfo[1]??null)===1062)fail(409,'Ya existe una cancelación.');throw $e;}
}
function resolveCancellation(array $u):void{
 financialAdmin($u,true);$actor=(int)$u['id'];$id=positive(field('cancelacion'));$reason=bounded(field('motivo'),3,1000,'motivo');$decision=field('decision');if(!in_array($decision,['aprobada','rechazada'],true))fail(422,'Decisión inválida.');
 economicTransaction(function()use($u,$actor,$id,$reason,$decision){financialAdmin($u,true);$r=one('SELECT * FROM cancelaciones WHERE id=? FOR UPDATE',[$id])??fail(404,'Solicitud no encontrada.');if($r['estado']!=='pendiente')fail(409,'Solicitud ya resuelta.');
  if($decision==='aprobada'){
   if($r['operacion_origen_id']){$t=cancellationTarget((int)$r['operacion_origen_id']);if(($t['inscripcion_id']??null)!==($r['inscripcion_id']===null?null:(int)$r['inscripcion_id'])||($t['ciclo_id']??null)!==($r['ciclo_id']===null?null:(int)$r['ciclo_id']))fail(409,'El objetivo cambió.');}
   if($r['ciclo_id']){$c=one('SELECT * FROM ciclos_docentes WHERE id=? FOR UPDATE',[$r['ciclo_id']]);one('SELECT id FROM usuarios WHERE id=? FOR UPDATE',[$c['docente_id']]);if($c['estado']!=='abierto')fail(409,'Plan ya cerrado.');run("UPDATE ciclos_docentes SET estado='cancelado' WHERE id=?",[$c['id']]);notifyUser((int)$c['docente_id'],'cancelacion','Plan cancelado','No podrás crear nuevas clases ni recibir nuevos inscritos. Las clases comprometidas se conservan.','cancel-'.$id.'-plan');}
   elseif($r['inscripcion_id']){$i=one('SELECT i.*,c.docente_id,c.estado clase_estado FROM inscripciones i JOIN clases c ON c.id=i.clase_id WHERE i.id=? FOR UPDATE',[$r['inscripcion_id']]);if($i['estado']!=='confirmada'||!in_array($i['clase_estado'],['publicada','en_curso','no_realizada'],true))fail(409,'Inscripción ya no cancelable.');cancelEnrollment($i,$id);}
   else{$c=paymentClass((int)$r['clase_id'],true);if(!in_array($c['estado'],['publicada','en_curso','no_realizada'],true))fail(409,'Clase ya no cancelable.');run("UPDATE clases SET estado='cancelada' WHERE id=?",[$c['id']]);foreach(rows("SELECT i.*,? docente_id FROM inscripciones i WHERE clase_id=? AND estado='confirmada' FOR UPDATE",[$c['docente_id'],$c['id']]) as $i)cancelEnrollment($i,$id,false);notifyUser((int)$c['docente_id'],'cancelacion','Clase cancelada','Administración canceló '.$c['titulo'].'.','cancel-'.$id.'-clase',null,(int)$c['id']);}
  }
  run('UPDATE cancelaciones SET estado=?,resuelto_por=?,resuelto_en=UTC_TIMESTAMP(6),motivo_resolucion=? WHERE id=?',[$decision,$actor,$reason,$id]);notifyUser((int)$r['solicitado_por'],'cancelacion','Solicitud '.$decision,'Tu solicitud de cancelación fue '.$decision.'. Consulta el historial.','cancel-'.$id.'-solicitante');financialAudit($actor,'resolver_cancelacion','cancelacion',$id,$reason,$r['operacion_origen_id']?(int)$r['operacion_origen_id']:null);
 });
}
function cancelEnrollment(array $i,int $cancel,bool $notifyTeacher=true):void{
 run("UPDATE inscripciones SET estado='cancelada' WHERE id=?",[$i['id']]);
 notifyUser((int)$i['alumno_id'],'cancelacion','Inscripción cancelada','Tu acceso fue revocado. Administración evaluará si corresponde una devolución.','cancel-'.$cancel.'-i-'.$i['id'],(int)$i['operacion_id'],(int)$i['clase_id'],(int)$i['id']);
 if($notifyTeacher)notifyUser((int)$i['docente_id'],'cancelacion','Inscripción cancelada','Se canceló una inscripción de tu clase.','cancel-'.$cancel.'-docente-'.$i['id'],(int)$i['operacion_id'],(int)$i['clase_id'],(int)$i['id']);
}
function abonoBalance(int $aid):array{
 $a=one('SELECT a.*,s.estado solicitud_estado,o.id operacion_id,o.tipo,i.id inscripcion_id,i.estado inscripcion_estado,cd.estado ciclo_estado FROM abonos a LEFT JOIN solicitudes_pago s ON s.id=a.solicitud_id LEFT JOIN operaciones o ON o.abono_id=a.id LEFT JOIN inscripciones i ON i.operacion_id=o.id LEFT JOIN periodos_docentes p ON p.operacion_id=o.id LEFT JOIN ciclos_docentes cd ON cd.id=p.ciclo_id WHERE a.id=?',[$aid])??fail(404,'Abono no encontrado.');
 $refund=(int)one("SELECT COALESCE(SUM(importe_centimos),0) n FROM devoluciones WHERE abono_id=? AND estado IN ('pendiente','realizada')",[$aid])['n'];$paid=$a['inscripcion_id']?(int)one('SELECT COALESCE(SUM(importe_centimos),0) n FROM liquidacion_detalles WHERE inscripcion_id=?',[$a['inscripcion_id']])['n']:0;
 $a['saldo']=(int)$a['importe_centimos']-$refund-$paid;$a['devoluciones']=$refund;$a['liquidado']=$paid;return $a;
}
function createRefund(array $u):void{
 financialAdmin($u,true);$id=positive(field('abono'));$amount=paymentAmount(field('importe'));$reason=bounded(field('motivo'),3,1000,'motivo');
 economicTransaction(function()use($u,$id,$amount,$reason){financialAdmin($u,true);one('SELECT id FROM abonos WHERE id=? FOR UPDATE',[$id]);$a=abonoBalance($id);if($a['operacion_id']&&$a['inscripcion_estado']!=='cancelada'&&$a['ciclo_estado']!=='cancelado')fail(409,'Cancela primero el servicio correspondiente.');if($amount>$a['saldo'])fail(409,'La devolución supera el saldo no comprometido.');run('INSERT INTO devoluciones(abono_id,importe_centimos,motivo,registrado_por) VALUES(?,?,?,?)',[$id,$amount,$reason,$u['id']]);$rid=(int)db()->lastInsertId();financialAudit((int)$u['id'],'solicitar_devolucion','devolucion',$rid,$reason,$a['operacion_id']?(int)$a['operacion_id']:null);notifyUser((int)$a['usuario_id'],'devolucion','Devolución pendiente','Administración registró una devolución por '.money($amount).'.','refund-'.$rid.'-pending');});
}
function resolveRefund(array $u):void{
 financialAdmin($u,true);$id=positive(field('devolucion'));$decision=field('decision');$reason=bounded(field('motivo'),3,1000,'motivo');if(!in_array($decision,['realizada','descartada'],true))fail(422,'Decisión inválida.');$ref=$decision==='realizada'?bankReference(field('referencia')):null;$when=$decision==='realizada'?paymentDate(field('transferido')):null;if($decision==='realizada'&&field('verificado')!=='1')fail(422,'Confirma la salida real.');
 try{economicTransaction(function()use($u,$id,$decision,$reason,$ref,$when){financialAdmin($u,true);$r=one('SELECT * FROM devoluciones WHERE id=? FOR UPDATE',[$id])??fail(404,'Devolución no encontrada.');if($r['estado']!=='pendiente')fail(409,'Devolución ya resuelta.');one('SELECT id FROM abonos WHERE id=? FOR UPDATE',[$r['abono_id']]);$a=abonoBalance((int)$r['abono_id']);if($a['saldo']<0)fail(409,'Saldo inconsistente. Requiere conciliación.');if($decision==='realizada'){run("INSERT INTO salidas_dinero(tipo,referencia_salida,importe_centimos,transferido_en,registrado_por) VALUES('devolucion',?,?,?,?)",[$ref,$r['importe_centimos'],$when,$u['id']]);$sid=(int)db()->lastInsertId();run("UPDATE devoluciones SET estado='realizada',salida_id=?,ejecutado_por=?,ejecutado_en=UTC_TIMESTAMP(6) WHERE id=?",[$sid,$u['id'],$id]);}else run("UPDATE devoluciones SET estado='descartada' WHERE id=?",[$id]);financialAudit((int)$u['id'],'resolver_devolucion','devolucion',$id,$reason);notifyUser((int)$a['usuario_id'],'devolucion','Devolución '.$decision,'Consulta tu historial de operaciones.','refund-'.$id.'-resolved');});}catch(PDOException $e){if(($e->errorInfo[1]??null)===1062)fail(409,'Referencia de salida duplicada.');throw $e;}
}
function recordLiquidation(array $u):void{
 financialAdmin($u,true);if(!enabled('TEACHER_PAYOUTS_ENABLED'))fail(403,'Política de liquidación pendiente de aprobación.');$i=positive(field('inscripcion'));$amount=paymentAmount(field('importe'));$ref=bankReference(field('referencia'));$when=paymentDate(field('transferido'));$reason=bounded(field('motivo'),3,1000,'motivo');if(field('verificado')!=='1')fail(422,'Confirma la transferencia real.');
 try{economicTransaction(function()use($u,$i,$amount,$ref,$when,$reason){financialAdmin($u,true);$r=one('SELECT i.id,i.estado,c.docente_id,c.estado clase_estado,o.abono_id FROM inscripciones i JOIN clases c ON c.id=i.clase_id JOIN operaciones o ON o.id=i.operacion_id WHERE i.id=? FOR UPDATE',[$i])??fail(404,'Inscripción no encontrada.');if($r['estado']!=='confirmada'||$r['clase_estado']!=='finalizada'||one("SELECT id FROM reportes WHERE inscripcion_id=? AND estado='pendiente'",[$i]))fail(409,'Inscripción no elegible para liquidación.');one('SELECT id FROM abonos WHERE id=? FOR UPDATE',[$r['abono_id']]);$a=abonoBalance((int)$r['abono_id']);if($amount>$a['saldo'])fail(409,'La liquidación supera el saldo disponible.');run("INSERT INTO salidas_dinero(tipo,referencia_salida,importe_centimos,transferido_en,registrado_por) VALUES('liquidacion',?,?,?,?)",[$ref,$amount,$when,$u['id']]);$sid=(int)db()->lastInsertId();run('INSERT INTO liquidaciones(docente_id,salida_id,observacion) VALUES(?,?,?)',[$r['docente_id'],$sid,$reason]);$lid=(int)db()->lastInsertId();run('INSERT INTO liquidacion_detalles(liquidacion_id,inscripcion_id,importe_centimos) VALUES(?,?,?)',[$lid,$i,$amount]);financialAudit((int)$u['id'],'registrar_liquidacion','liquidacion',$lid,$reason);notifyUser((int)$r['docente_id'],'liquidacion','Liquidación registrada','Se registró una transferencia de '.money($amount).'.','liq-'.$lid);});}catch(PDOException $e){if(($e->errorInfo[1]??null)===1062)fail(409,'Referencia de salida duplicada.');throw $e;}
}
function changeTariff(array $u):void{
 $a=adminReady($u);if($a['nivel']!=='principal')fail(403,'Solo administrador principal.');$period=field('periodo');if(!in_array($period,['mensual','anual'],true))fail(422,'Período inválido.');$price=paymentAmount(field('importe'));
 economicTransaction(function()use($u,$period,$price){if(adminReady($u)['nivel']!=='principal')fail(403,'Solo administrador principal.');run('UPDATE tarifas_docentes SET activo=0,vigente_hasta=UTC_TIMESTAMP(6) WHERE periodo=? AND activo=1',[$period]);run('INSERT INTO tarifas_docentes(periodo,dias,importe_centimos,vigente_desde,activo,creado_por) VALUES(?,?,?,UTC_TIMESTAMP(6),1,?)',[$period,$period==='mensual'?30:365,$price,$u['id']]);financialAudit((int)$u['id'],'actualizar_tarifa','tarifa',(int)db()->lastInsertId());});
}

function tariffAtTime(array $tariff,string $received):bool{
 $tz=new DateTimeZone('UTC');$at=new DateTimeImmutable($received,$tz);$from=new DateTimeImmutable($tariff['vigente_desde'],$tz);$until=$tariff['vigente_hasta']===null?null:new DateTimeImmutable($tariff['vigente_hasta'],$tz);return $at>=$from&&($until===null||$at<$until);
}

