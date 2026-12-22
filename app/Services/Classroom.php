<?php
declare(strict_types=1);
function classTimes(array $c):array { $s=strtotime($c['inicio_en'].' UTC'); return [$s-1800,$s,$s+(int)$c['duracion_min']*60,$s+(int)$c['duracion_min']*60+3600]; }
function classWindow(array $c,int $now):bool {[$early,$start,$end,$late]=classTimes($c);return ($c['estado']==='publicada'&&$now>=$early&&$now<$end)||($c['estado']==='en_curso'&&$now>=$early&&$now<$late);}
function attendanceWindow(array $c,int $now):bool{[,$start,,$late]=classTimes($c);return $c['estado']==='en_curso'&&$now>=$start&&$now<$late;}
function safeMeet(string $v):string{if(!preg_match('~^https://meet\.google\.com/[a-z]{3}-[a-z]{4}-[a-z]{3}$~D',$v))fail(422,'Enlace Google Meet inválido.');return $v;}
function ownClass(array $u,int $id,bool $lock=false):array{$c=paymentClass($id,$lock);if((int)$c['docente_id']!==(int)$u['id'])fail(403,'Clase ajena.');return $c;}
function classRoster(int $id):array{return rows("SELECT i.id,i.alumno_id,i.operacion_id,i.estado,u.nombres,u.apellidos,u.username,a.estado asistencia FROM inscripciones i JOIN usuarios u ON u.id=i.alumno_id LEFT JOIN asistencia a ON a.inscripcion_id=i.id WHERE i.clase_id=? ORDER BY i.estado DESC,u.apellidos,u.id",[$id]);}
function finishClassLocked(array $c,?int $actor,string $state):void{
 $id=(int)$c['id'];if($state==='finalizada')run("UPDATE clases SET estado='finalizada',finalizada_en=UTC_TIMESTAMP(6) WHERE id=?",[$id]);else run("UPDATE clases SET estado='no_realizada' WHERE id=?",[$id]);
 foreach(classRoster($id) as $i){if($i['estado']!=='confirmada')continue;$iid=(int)$i['id'];$uid=(int)$i['alumno_id'];$title=$state==='finalizada'?'Clase finalizada':'Clase no realizada';notifyUser($uid,'clase',$title,$c['titulo'].($state==='finalizada'?' terminó. Consulta tu historial.':' no comenzó. Administración revisará la incidencia.'),'clase-'.$id.'-'.$state.'-'.$iid,null,$id,$iid);if($state==='finalizada'&&$i['asistencia']==='presente')notifyUser($uid,'valoracion','Valora tu clase','¿Cómo fue tu experiencia? Califica con 1 a 5 estrellas.','valorar-'.$iid,null,$id,$iid);}
 notifyUser((int)$c['docente_id'],'clase',$state==='finalizada'?'Clase finalizada':'Clase no realizada',$c['titulo'].' · consulta la lista y el historial.','clase-'.$id.'-'.$state.'-docente',null,$id);
 run('INSERT INTO auditoria(actor_id,accion,entidad,entidad_id) VALUES(?,?,?,?)',[$actor,$state,'clase',$id]);
}
function refreshClass(int $id):void{ if(migrationMode())return; $c=paymentClass($id);[,,$end,$late]=classTimes($c);if(!(($c['estado']==='publicada'&&time()>=$end)||($c['estado']==='en_curso'&&time()>=$late)))return;economicTransaction(function()use($id){$c=paymentClass($id,true);[,,$end,$late]=classTimes($c);if($c['estado']==='publicada'&&time()>=$end)finishClassLocked($c,null,'no_realizada');elseif($c['estado']==='en_curso'&&time()>=$late)finishClassLocked($c,null,'finalizada');});}
function transitionClass(array $u,int $id,string $action):void{ownClass($u,$id);refreshClass($id);economicTransaction(function()use($u,$id,$action){$c=ownClass($u,$id,true);[,$start,$end,$late]=classTimes($c);$now=time();if($action==='iniciar'){if($c['estado']!=='publicada'||$now<$start||$now>=$end)fail(409,'Solo puedes iniciar dentro del horario programado.');if(suspended((int)$u['id']))fail(403,'Administración debe revisar tus clases comprometidas durante la suspensión.');run("UPDATE clases SET estado='en_curso',iniciada_en=UTC_TIMESTAMP(6) WHERE id=?",[$id]);foreach(classRoster($id) as $i)if($i['estado']==='confirmada')notifyUser((int)$i['alumno_id'],'clase','Tu clase comenzó',$c['titulo'].' ya está en curso.','inicio-'.$i['id'],null,$id,(int)$i['id']);audit((int)$u['id'],'iniciar_clase','clase',$id);}elseif($action==='finalizar'){if($c['estado']!=='en_curso'||$now>=$late)fail(409,'La clase no está en curso.');finishClassLocked($c,(int)$u['id'],'finalizada');}else fail(422,'Acción inválida.');});}
function enrollmentForClass(array $u,int $id):array{return one('SELECT i.*,c.titulo,c.estado clase_estado,c.modalidad,c.inicio_en,c.duracion_min,c.meet_url,c.direccion,c.referencia_lugar,c.docente_id FROM inscripciones i JOIN clases c ON c.id=i.clase_id WHERE i.id=? AND i.alumno_id=?',[$id,$u['id']])??fail(404,'Inscripción no encontrada.');}
function attendanceCode(int $id):string{$key=env('APP_KEY');if(strlen($key)<32)fail(503,'Código presencial pendiente de configuración.');return strtoupper(substr(hash_hmac('sha256','tayta-presencial-'.$id,$key),0,12));}
function codeDigest(string $code):string{return hash_hmac('sha256','validacion-'.$code,env('APP_KEY'),true);}
function studentAccess(array $u,int $iid):array{$i=enrollmentForClass($u,$iid);refreshClass((int)$i['clase_id']);return economicTransaction(function()use($u,$iid){$i=enrollmentForClass($u,$iid);$c=paymentClass((int)$i['clase_id'],true);if($i['estado']!=='confirmada'||!classWindow($c,time()))fail(403,'Acceso disponible 30 minutos antes y durante la clase.');if($c['modalidad']==='virtual')return ['class'=>$c,'code'=>null,'used'=>false];$code=attendanceCode($iid);$old=one('SELECT usado_en FROM codigos_asistencia WHERE inscripcion_id=?',[$iid]);if(!$old){[,,,$late]=classTimes($c);run('INSERT INTO codigos_asistencia(inscripcion_id,codigo_hmac,vence_en) VALUES(?,?,?)',[$iid,codeDigest($code),gmdate('Y-m-d H:i:s',$late)]);}return ['class'=>$c,'code'=>$old&&$old['usado_en']?null:$code,'used'=>!empty($old['usado_en'])];});}
function markAttendance(array $u,int $iid,string $state,?string $code=null):void{$r=one('SELECT clase_id FROM inscripciones WHERE id=?',[$iid])??fail(404,'Inscripción no encontrada.');ownClass($u,(int)$r['clase_id']);refreshClass((int)$r['clase_id']);economicTransaction(function()use($u,$iid,$state,$code,$r){$c=ownClass($u,(int)$r['clase_id'],true);$i=one('SELECT * FROM inscripciones WHERE id=? FOR UPDATE',[$iid]);if(!$i||$i['estado']!=='confirmada'||!attendanceWindow($c,time()))fail(409,'Solo inscritos confirmados en una clase en curso.');if(!in_array($state,['pendiente','presente','ausente'],true))fail(422,'Asistencia inválida.');if($code!==null){if($c['modalidad']!=='presencial'||$state!=='presente'||!preg_match('/^[A-F0-9]{12}$/D',$code)||!hash_equals(attendanceCode($iid),$code))fail(422,'Código incorrecto.');if(run('UPDATE codigos_asistencia SET usado_en=UTC_TIMESTAMP(6) WHERE inscripcion_id=? AND codigo_hmac=? AND usado_en IS NULL AND vence_en>UTC_TIMESTAMP(6)',[$iid,codeDigest($code)])!==1)fail(409,'Código vencido, no emitido o ya utilizado.');}elseif($c['modalidad']==='presencial'&&$state==='presente'&&!one('SELECT inscripcion_id FROM codigos_asistencia WHERE inscripcion_id=? AND usado_en IS NOT NULL',[$iid]))fail(422,'Valida el código presencial para marcar presente.');run('INSERT INTO asistencia(inscripcion_id,estado,registrado_por) VALUES(?,?,?) ON DUPLICATE KEY UPDATE estado=VALUES(estado),registrado_por=VALUES(registrado_por)',[$iid,$state,$u['id']]);audit((int)$u['id'],'asistencia_'.$state,'inscripcion',$iid);});}
function classCommitted(int $id):bool{return one('SELECT id FROM inscripciones WHERE clase_id=? LIMIT 1',[$id])!==null||one('SELECT id FROM solicitudes_pago WHERE clase_id=? LIMIT 1',[$id])!==null||(academicReady()&&one("SELECT id FROM solicitudes_academicas WHERE clase_id=? AND estado='pendiente' LIMIT 1",[$id])!==null);}
function editClass(array $u,int $id):void{economicTransaction(function()use($u,$id){
 // Same global financial lock as enrollment/payment; no stale pre-check outside it.
 one('SELECT id FROM usuarios WHERE id=? FOR UPDATE',[$u['id']]);$c=ownClass($u,$id,true);
 if($c['estado']!=='publicada'||strtotime($c['inicio_en'].' UTC')<=time()||suspended((int)$u['id']))fail(409,'Esta clase ya no permite editar sus datos.');
 $cap=positive(field('capacidad'),500);$title=bounded(field('titulo'),3,150,'título');$desc=bounded(field('descripcion'),10,3000,'descripción');$mat=bounded(field('materiales'),0,2000,'materiales');$start=utcFromLima(field('inicio'));$dur=positive(field('duracion'),480);$price=academicReady()?(int)$c['precio_centimos']:paymentAmount(field('precio'));
 // Legacy callers that do not supply the new fields retain their original values.
 $special=array_key_exists('especialidad',$_POST)?positive(field('especialidad')):(int)$c['especialidad_id'];$mode=array_key_exists('modalidad',$_POST)?field('modalidad'):$c['modalidad'];
 if(!in_array($mode,['virtual','presencial'],true))fail(422,'Elige Virtual o Presencial.');
 $meet=$mode==='virtual'?safeMeet(field('meet')):null;$district=$mode==='presencial'?(array_key_exists('distrito',$_POST)?positive(field('distrito')):(int)$c['distrito_id']):null;
 $address=$mode==='presencial'?bounded(array_key_exists('direccion',$_POST)?field('direccion'):($c['direccion']??''),4,240,'dirección'):null;
 $ref=$mode==='presencial'?bounded(array_key_exists('referencia',$_POST)?field('referencia'):($c['referencia_lugar']??''),0,500,'referencia'):null;
 if(classCommitted($id)){
  if($cap<(int)$c['capacidad']||$title!==$c['titulo']||$desc!==$c['descripcion']||$mat!==($c['materiales']??'')||substr($start,0,16)!==substr($c['inicio_en'],0,16)||$dur!==(int)$c['duracion_min']||$price!==(int)$c['precio_centimos']||$special!==(int)$c['especialidad_id']||$mode!==$c['modalidad']||$district!==($c['distrito_id']===null?null:(int)$c['distrito_id'])||$address!==$c['direccion']||($ref??'')!==($c['referencia_lugar']??''))fail(409,'Hay compromisos: conserva los datos contratados. Solo puedes aumentar cupos o actualizar Meet.');
  run('UPDATE clases SET capacidad=?,meet_url=? WHERE id=?',[$cap,$meet,$id]);
 }else{
  if(!activeTeacher((int)$u['id'])||strtotime($start.' UTC')<=time())fail(403,'Necesitas un plan activo y una fecha futura.');
  if(!one('SELECT id FROM especialidades WHERE id=? AND activo=1',[$special]))fail(422,'Especialidad no disponible.');
  if($district&&!one('SELECT id FROM distritos WHERE id=? AND activo=1',[$district]))fail(422,'Distrito no disponible.');
  $end=gmdate('Y-m-d H:i:s',strtotime($start.' UTC')+$dur*60);if(one("SELECT id FROM clases WHERE docente_id=? AND id<>? AND estado IN ('publicada','en_curso') AND inicio_en<? AND DATE_ADD(inicio_en,INTERVAL duracion_min MINUTE)>?",[$u['id'],$id,$end,$start]))fail(409,'Este horario coincide con otra de tus clases. Elige otro horario.');
  if(academicReady()&&!classCommitted($id))run('UPDATE clases SET precio_referencia_centimos=? WHERE id=?',[classReferenceInput(),$id]);
  run('UPDATE clases SET titulo=?,descripcion=?,materiales=?,inicio_en=?,duracion_min=?,precio_centimos=?,capacidad=?,meet_url=?,especialidad_id=?,modalidad=?,distrito_id=?,direccion=?,referencia_lugar=? WHERE id=?',[$title,$desc,$mat?:null,$start,$dur,$price,$cap,$meet,$special,$mode,$district,$address,$ref?:null,$id]);
 }
 if($meet!==$c['meet_url']){$event=bin2hex(random_bytes(8));foreach(classRoster($id) as $i)if($i['estado']==='confirmada')notifyUser((int)$i['alumno_id'],'clase','Enlace actualizado','Consulta el nuevo acceso en Mis clases.','meet-'.$event.'-'.$i['id'],null,$id,(int)$i['id']);}
 audit((int)$u['id'],'editar_clase','clase',$id);
});}

function refreshUserClasses(int $uid,bool $teacher=false):void{$sql=$teacher?"SELECT c.id FROM clases c WHERE c.docente_id=?":"SELECT DISTINCT c.id FROM clases c JOIN inscripciones i ON i.clase_id=c.id WHERE i.alumno_id=? AND i.estado='confirmada'";foreach(rows($sql." AND ((c.estado='publicada' AND DATE_ADD(c.inicio_en, INTERVAL c.duracion_min MINUTE)<=UTC_TIMESTAMP()) OR (c.estado='en_curso' AND DATE_ADD(DATE_ADD(c.inicio_en,INTERVAL c.duracion_min MINUTE),INTERVAL 60 MINUTE)<=UTC_TIMESTAMP())) LIMIT 20",[$uid]) as $c)refreshClass((int)$c['id']);}
/** In-app academic reminders are evaluated on an eligible authenticated visit; no email or cron. */
function academicUpcomingNotices(array $viewer):void {
 if(!presentationRequested()||!presentationConfigValid()||!academicReady()||($viewer['estado']??null)!=='habilitado')return;
 $uid=(int)$viewer['id'];
 // Atomically select recipients from authoritative memberships. Unique keys make races and reloads no-ops.
 $classDue="c.estado='publicada' AND c.inicio_en>UTC_TIMESTAMP(6) AND c.inicio_en<=DATE_ADD(UTC_TIMESTAMP(6),INTERVAL 24 HOUR)";
 $date="DATE_FORMAT(DATE_SUB(c.inicio_en,INTERVAL 5 HOUR),'%d/%m/%Y %H:%i')";
 $occurrence="DATE_FORMAT(c.inicio_en,'%Y%m%d%H%i%s%f')";
 $studentKey="CONCAT('recordatorio-clase-alumno-',i.id,'-',$occurrence)";
 $teacherKey="CONCAT('recordatorio-clase-docente-',c.id,'-',$occurrence)";
 $noticeColumns='(usuario_id,tipo,titulo,mensaje,clave_evento,clase_id,inscripcion_id)';
 run("INSERT INTO notificaciones $noticeColumns
  SELECT i.alumno_id,'recordatorio_clase','Tu próxima clase',CONCAT(c.titulo,' · ',$date,' (hora de Lima).'),$studentKey,c.id,i.id
  FROM inscripciones i JOIN clases c ON c.id=i.clase_id
  WHERE i.alumno_id=? AND i.estado='confirmada' AND $classDue
   AND NOT EXISTS(SELECT 1 FROM notificaciones n WHERE n.clave_evento=$studentKey)
  ORDER BY c.inicio_en,c.id LIMIT 20 ON DUPLICATE KEY UPDATE id=notificaciones.id",[$uid]);
 run("INSERT INTO notificaciones $noticeColumns
  SELECT c.docente_id,'recordatorio_clase','Tu próxima clase docente',CONCAT(c.titulo,' · ',$date,' (hora de Lima).'),$teacherKey,c.id,NULL
  FROM clases c
  WHERE c.docente_id=? AND $classDue
   AND NOT EXISTS(SELECT 1 FROM notificaciones n WHERE n.clave_evento=$teacherKey)
  ORDER BY c.inicio_en,c.id LIMIT 20 ON DUPLICATE KEY UPDATE id=notificaciones.id",[$uid]);
 // An already renewed plan is measured at the end of its complete academic cycle, not its first period.
 run("INSERT INTO notificaciones (usuario_id,tipo,titulo,mensaje,clave_evento)
  SELECT v.docente_id,'recordatorio_plan','Vence tu plan docente',
   CONCAT('Vigente hasta ',DATE_FORMAT(DATE_SUB(v.vence_en,INTERVAL 5 HOUR),'%d/%m/%Y %H:%i'),' (hora de Lima).'),
   CONCAT('recordatorio-plan-',v.id,'-',DATE_FORMAT(v.vence_en,'%Y%m%d%H%i%s%f'))
  FROM (
   SELECT d.id,d.docente_id,MAX(p.vence_en) AS vence_en
   FROM ciclos_docentes d JOIN periodos_docentes p ON p.ciclo_id=d.id
   WHERE d.docente_id=? AND d.estado='abierto' GROUP BY d.id,d.docente_id
   HAVING MAX(p.inicio_en<=UTC_TIMESTAMP(6) AND p.vence_en>UTC_TIMESTAMP(6))=1
  ) v
  WHERE v.vence_en>UTC_TIMESTAMP(6) AND v.vence_en<=DATE_ADD(UTC_TIMESTAMP(6),INTERVAL 72 HOUR)
   AND NOT EXISTS(SELECT 1 FROM notificaciones n WHERE n.clave_evento=CONCAT('recordatorio-plan-',v.id,'-',DATE_FORMAT(v.vence_en,'%Y%m%d%H%i%s%f')))
  ORDER BY v.id DESC LIMIT 1 ON DUPLICATE KEY UPDATE id=notificaciones.id",[$uid]);
}
