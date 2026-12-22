<?php
declare(strict_types=1);
function specialties():array{return rows('SELECT id,nombre FROM especialidades WHERE activo=1 ORDER BY nombre');}
function catalog(?array $u,array $f):array{$where=["c.estado='publicada'","c.inicio_en>UTC_TIMESTAMP(6)","u.estado='habilitado'","EXISTS(SELECT 1 FROM ciclos_docentes cd JOIN ".migrationPeriodTable()." pd ON pd.ciclo_id=cd.id WHERE cd.docente_id=c.docente_id AND cd.estado='abierto' AND pd.inicio_en<=UTC_TIMESTAMP(6) AND pd.vence_en>UTC_TIMESTAMP(6))","NOT EXISTS(SELECT 1 FROM sanciones s WHERE s.usuario_id=c.docente_id AND s.tipo='suspension' AND s.revocado_en IS NULL AND s.inicio_en<=UTC_TIMESTAMP(6) AND s.vence_en>UTC_TIMESTAMP(6))"];if(presentationRequested())$where[]="LOWER(TRIM(c.titulo)) NOT REGEXP '^qa[[:space:]]|[[:space:]]qa$'";$args=[];if($f['q']!==''){$q=bounded($f['q'],1,100,'búsqueda');$like='%'.strtr($q,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';$where[]="(c.titulo LIKE ? ESCAPE '!' OR CONCAT(u.nombres,' ',u.apellidos) LIKE ? ESCAPE '!' OR u.username LIKE ? ESCAPE '!' OR e.nombre LIKE ? ESCAPE '!' OR CONCAT('CL-',LPAD(c.id,GREATEST(6,CHAR_LENGTH(c.id)),'0'))=?)";array_push($args,$like,$like,$like,$like,strtoupper($q));}if($f['special']!==''){$where[]='c.especialidad_id=?';$args[]=positive($f['special']);}if(in_array($f['modality'],['virtual','presencial'],true)){$where[]='c.modalidad=?';$args[]=$f['modality'];}if(($f['price']??'')==='hasta20')$where[]='c.precio_centimos<=2000';elseif(($f['price']??'')==='mas20')$where[]='c.precio_centimos>2000';if(($f['date']??'')!==''){$d=utcFromLima($f['date'].'T00:00');$where[]='c.inicio_en>=? AND c.inicio_en<DATE_ADD(?,INTERVAL 1 DAY)';array_push($args,$d,$d);}if($f['tab']==='para-ti'&&$u&&one('SELECT usuario_id FROM preferencias_usuario WHERE usuario_id=? LIMIT 1',[$u['id']])){$where[]='EXISTS(SELECT 1 FROM preferencias_usuario p WHERE p.usuario_id=? AND p.especialidad_id=c.especialidad_id)';$args[]=$u['id'];}if(($f['docente']??'')!==''){$where[]='c.docente_id=?';$args[]=positive($f['docente']);}if(choice($f['cupos']??'',['disponibles'],'cupos')!=='')$where[]="(SELECT COUNT(*) FROM inscripciones i WHERE i.clase_id=c.id AND i.estado='confirmada')<c.capacidad";choice($f['modality'],['virtual','presencial'],'modalidad');choice($f['price']??'',['hasta20','mas20'],'precio');$offset=($f['page']-1)*12;$sql='SELECT c.id,c.docente_id,c.foto_ruta,c.titulo,c.modalidad,c.inicio_en,c.duracion_min,c.precio_centimos,c.precio_referencia_centimos,c.capacidad,u.nombres,u.apellidos,u.username,e.nombre especialidad,v.promedio,v.total_valoraciones,(SELECT COUNT(*) FROM inscripciones i WHERE i.clase_id=c.id AND i.estado=\'confirmada\') inscritos FROM clases c JOIN usuarios u ON u.id=c.docente_id JOIN especialidades e ON e.id=c.especialidad_id LEFT JOIN v_valoracion_docente v ON v.docente_id=c.docente_id WHERE '.implode(' AND ',$where)." ORDER BY c.inicio_en,c.id LIMIT 13 OFFSET $offset";return rows($sql,$args);}
function classDetail(int $id):array{return one("SELECT c.id,c.foto_ruta,c.docente_id,c.titulo,c.descripcion,c.materiales,c.modalidad,c.inicio_en,c.duracion_min,c.precio_centimos,c.precio_referencia_centimos,c.capacidad,c.estado,u.nombres,u.apellidos,u.username,e.nombre especialidad,d.nombre distrito,v.promedio,v.total_valoraciones,(SELECT COUNT(*) FROM inscripciones i WHERE i.clase_id=c.id AND i.estado='confirmada') inscritos FROM clases c JOIN usuarios u ON u.id=c.docente_id JOIN especialidades e ON e.id=c.especialidad_id LEFT JOIN distritos d ON d.id=c.distrito_id LEFT JOIN v_valoracion_docente v ON v.docente_id=c.docente_id WHERE c.id=? AND c.estado='publicada' AND c.inicio_en>UTC_TIMESTAMP(6) AND u.estado='habilitado'",[$id])??fail(404,'La clase no está disponible.');}
function teacherProfile(int $id):array{return one('SELECT p.usuario_id,p.biografia,p.portada_ruta,u.foto_ruta,u.nombres,u.apellidos,u.username,v.promedio,v.total_valoraciones FROM perfiles_docentes p JOIN usuarios u ON u.id=p.usuario_id LEFT JOIN v_valoracion_docente v ON v.docente_id=p.usuario_id WHERE u.estado=\'habilitado\' AND p.usuario_id=?',[$id])??fail(404,'Profesor no encontrado.');}
function classReferenceInput():?int{$v=field('precio_referencia');return $v===''?null:cents($v);}
function classDisplayPrice(array $c):string{if(!academicReady())return money($c['precio_centimos']);$n=$c['precio_referencia_centimos']??null;return $n===null?money(0):'Referencia: '.money($n);}
function createClass(array $u):int {
 if(($_FILES['foto']['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)return createClassWithPhoto($u,null);
 return withMediaWriteLock(function()use($u){$photo=prepareImage();try{return createClassWithPhoto($u,$photo);}catch(Throwable $e){removeMedia($photo);throw $e;}});
}
function createClassWithPhoto(array $u,?string $photo):int{$id=(int)$u['id'];$title=bounded(field('titulo'),3,150,'título');$desc=bounded(field('descripcion'),10,3000,'descripción');$mat=bounded(field('materiales'),0,2000,'materiales');$special=positive(field('especialidad'));$mode=field('modalidad');$start=utcFromLima(field('inicio'));$duration=positive(field('duracion'),480);$capacity=positive(field('capacidad'),500);$academic=academicReady();$reference=$academic?classReferenceInput():null;$price=$academic?0:cents(field('precio'));if(!$academic&&$price===0)fail(422,'Las clases gratuitas aún no están habilitadas.');if(strtotime($start.' UTC')<=time())fail(422,'La clase debe ser futura.');$meet=null;$district=null;$address=null;$ref=null;if($mode==='virtual'){$meet=field('meet');if(!preg_match('~^https://meet\.google\.com/[a-z]{3}-[a-z]{4}-[a-z]{3}$~D',$meet))fail(422,'Ingresa un enlace Google Meet válido.');}elseif($mode==='presencial'){$district=positive(field('distrito'));$address=bounded(field('direccion'),4,240,'dirección');$ref=bounded(field('referencia'),0,500,'referencia');}else fail(422,'Modalidad inválida.');return economicTransaction(function()use($id,$title,$desc,$mat,$special,$mode,$start,$duration,$capacity,$price,$meet,$district,$address,$ref,$reference,$photo){one('SELECT id FROM usuarios WHERE id=? FOR UPDATE',[$id]);if(suspended($id)||!activeTeacher($id))fail(403,'Necesitas un plan activo y una cuenta no suspendida.');if(!one('SELECT id FROM especialidades WHERE activo=1 AND id=?',[$special]))fail(422,'Especialidad no disponible.');if($district&&!one('SELECT id FROM distritos WHERE activo=1 AND id=?',[$district]))fail(422,'Distrito no disponible.');$end=gmdate('Y-m-d H:i:s',strtotime($start.' UTC')+$duration*60);if(one("SELECT id FROM clases WHERE docente_id=? AND estado IN ('publicada','en_curso') AND inicio_en<? AND DATE_ADD(inicio_en, INTERVAL duracion_min MINUTE)>? LIMIT 1",[$id,$end,$start]))fail(409,'La clase se cruza con otra sesión.');run("INSERT INTO clases(docente_id,especialidad_id,titulo,descripcion,materiales,modalidad,distrito_id,direccion,referencia_lugar,meet_url,inicio_en,duracion_min,precio_centimos,capacidad,estado) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,'publicada')",[$id,$special,$title,$desc,$mat?:null,$mode,$district,$address,$ref,$meet,$start,$duration,$price,$capacity]);$new=(int)db()->lastInsertId();if($reference!==null||$photo!==null){run("UPDATE clases SET precio_referencia_centimos=?,foto_ruta=? WHERE id=?",[$reference,$photo,$new]);}audit($id,'publicar_clase','clase',$new);return $new;});}
function myClasses(int $id,?array $f=null):array{$where=['i.alumno_id=?'];$args=[$id];$limit='LIMIT 100';if($f!==null){[$extra,$values]=classListFilters($f);$where=array_merge($where,$extra);$args=array_merge($args,$values);$off=(listPage()-1)*12;$limit="LIMIT 13 OFFSET $off";}return rows("SELECT i.id inscripcion_id,i.estado inscripcion_estado,c.id,c.titulo,c.estado,c.inicio_en,c.duracion_min,c.docente_id,u.nombres,u.apellidos,a.estado asistencia,v.estrellas FROM inscripciones i JOIN clases c ON c.id=i.clase_id JOIN especialidades e ON e.id=c.especialidad_id JOIN usuarios u ON u.id=c.docente_id LEFT JOIN asistencia a ON a.inscripcion_id=i.id LEFT JOIN valoraciones v ON v.inscripcion_id=i.id WHERE ".implode(' AND ',$where)." ORDER BY c.inicio_en DESC,c.id DESC $limit",$args);}
function pendingRatings(int $id,?int $exact=null):array{
 $filter=$exact===null?'':' AND i.id=?';$params=$exact===null?[$id]:[$id,$exact];$limit=$exact===null?10:1;
 return rows("SELECT i.id,c.titulo,u.nombres,u.apellidos FROM inscripciones i JOIN clases c ON c.id=i.clase_id JOIN usuarios u ON u.id=c.docente_id JOIN asistencia a ON a.inscripcion_id=i.id LEFT JOIN valoraciones v ON v.inscripcion_id=i.id WHERE i.alumno_id=? AND i.estado='confirmada' AND c.estado='finalizada' AND a.estado='presente' AND v.inscripcion_id IS NULL$filter ORDER BY c.finalizada_en DESC,i.id DESC LIMIT $limit",$params);
}
function rateClass(array $u):void{$id=positive(field('inscripcion'));$stars=positive(field('estrellas'),5);$comment=bounded(field('comentario'),0,1200,'comentario');atomic(function()use($u,$id,$stars,$comment){$i=one("SELECT i.id FROM inscripciones i JOIN clases c ON c.id=i.clase_id JOIN asistencia a ON a.inscripcion_id=i.id WHERE i.id=? AND i.alumno_id=? AND i.estado='confirmada' AND c.estado='finalizada' AND a.estado='presente' FOR UPDATE",[$id,$u['id']]);if(!$i)fail(403,'Esta inscripción no permite valorar.');if(one('SELECT inscripcion_id FROM valoraciones WHERE inscripcion_id=?',[$id]))fail(409,'Ya enviaste tu valoración.');run('INSERT INTO valoraciones(inscripcion_id,estrellas,comentario) VALUES(?,?,?)',[$id,$stars,$comment?:null]);run("UPDATE notificaciones SET resuelto_en=UTC_TIMESTAMP(6),leido_en=COALESCE(leido_en,UTC_TIMESTAMP(6)) WHERE usuario_id=? AND inscripcion_id=? AND tipo='valoracion'",[$u['id'],$id]);});}

// Selected specialties belong to the permanent teacher profile, not to a plan period.
function specialtyIds(mixed $input):array {
 if(!is_array($input)||count($input)>100)fail(422,'Selección de especialidades inválida.');
 $ids=[];foreach($input as $value){if(!is_string($value))fail(422,'Especialidad inválida.');$ids[]=positive($value);}
 $ids=array_values(array_unique($ids));sort($ids,SORT_NUMERIC);return $ids;
}
function teacherSpecialties(int $uid):array{return rows('SELECT e.id,e.nombre FROM docente_especialidades d JOIN especialidades e ON e.id=d.especialidad_id WHERE d.docente_id=? AND e.activo=1 ORDER BY e.nombre',[$uid]);}
function saveTeacherSpecialties(array $u):void{
 $id=(int)$u['id'];$ids=specialtyIds($_POST['especialidades']??[]);
 economicTransaction(function()use($id,$ids){if(suspended($id)||!activeTeacher($id))fail(403,'Necesitas un plan docente activo.');
  one('SELECT usuario_id FROM perfiles_docentes WHERE usuario_id=? FOR UPDATE',[$id])??fail(409,'Perfil docente no disponible.');
  foreach($ids as $s)if(!one('SELECT id FROM especialidades WHERE id=? AND activo=1',[$s]))fail(422,'Especialidad no disponible.');
  run('DELETE FROM docente_especialidades WHERE docente_id=?',[$id]);foreach($ids as $s)run('INSERT INTO docente_especialidades(docente_id,especialidad_id) VALUES(?,?)',[$id,$s]);audit($id,'editar_especialidades','usuario',$id);
 });
}
// All filters are independent, and values are always bound; historical classes remain searchable.
function adminClassFilters(array $f):array{
 $where=['1=1'];$args=[];$q=$f['q']??'';$state=$f['estado']??'';$mode=$f['modalidad']??'';$special=$f['especialidad']??'';$date=$f['fecha']??'';$availability=$f['cupos']??'';$teacher=$f['docente']??'';
 if($q!==''){$q=bounded($q,1,100,'búsqueda');$like='%'.strtr($q,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';$where[]="(c.titulo LIKE ? ESCAPE '!' OR u.username LIKE ? ESCAPE '!' OR CONCAT(u.nombres,' ',u.apellidos) LIKE ? ESCAPE '!' OR CONCAT('CL-',LPAD(c.id,GREATEST(6,CHAR_LENGTH(c.id)),'0'))=?)";array_push($args,$like,$like,$like,strtoupper($q));}
 if($state!==''){if(!in_array($state,['borrador','publicada','en_curso','finalizada','cancelada','no_realizada'],true))fail(422,'Estado inválido.');$where[]='c.estado=?';$args[]=$state;}
 if($mode!==''){if(!in_array($mode,['virtual','presencial'],true))fail(422,'Modalidad inválida.');$where[]='c.modalidad=?';$args[]=$mode;}
 if($special!==''){$where[]='c.especialidad_id=?';$args[]=positive($special);}
 if($teacher!==''){$where[]='c.docente_id=?';$args[]=positive($teacher);}
 if($date!==''){$start=utcFromLima($date.'T00:00');$where[]='c.inicio_en>=? AND c.inicio_en<DATE_ADD(?,INTERVAL 1 DAY)';array_push($args,$start,$start);}
 if($availability!==''){
  if(!in_array($availability,['disponibles','agotados','cerradas'],true))fail(422,'Filtro de cupos inválido.');
  $open=adminClassOpenSql();
  $count="(SELECT COUNT(*) FROM inscripciones i WHERE i.clase_id=c.id AND i.estado='confirmada')";
  $where[]=$availability==='cerradas'?'NOT '.$open:$open.' AND '.$count.($availability==='disponibles'?'<':'>=').'c.capacidad';
 }
 return [implode(' AND ',$where),$args];
}


function adminClassOpenSql():string{return "(c.estado='publicada' AND c.inicio_en>UTC_TIMESTAMP(6) AND u.estado='habilitado' AND EXISTS(SELECT 1 FROM ciclos_docentes cd JOIN ".migrationPeriodTable()." pd ON pd.ciclo_id=cd.id WHERE cd.docente_id=c.docente_id AND cd.estado='abierto' AND pd.inicio_en<=UTC_TIMESTAMP(6) AND pd.vence_en>UTC_TIMESTAMP(6)) AND NOT EXISTS(SELECT 1 FROM sanciones sa WHERE sa.usuario_id=c.docente_id AND sa.tipo='suspension' AND sa.revocado_en IS NULL AND sa.inicio_en<=UTC_TIMESTAMP(6) AND sa.vence_en>UTC_TIMESTAMP(6)))";}

/** The catalogue is managed by the principal; historical links keep their original ID. */
function specialtyAdmin(array $u,bool $lock=false):void{
 if(migrationMode())fail(403,'El historial es de solo lectura.');
 $a=$lock?one("SELECT a.nivel,a.cambiar_clave FROM administradores a JOIN usuarios u ON u.id=a.usuario_id WHERE a.usuario_id=? AND a.activo=1 AND u.estado='habilitado' FOR UPDATE",[$u['id']]):adminReady($u);
 if(!$a||$a['nivel']!=='principal'||$a['cambiar_clave'])fail(403,'Solo el administrador principal puede gestionar categorías y especialidades.');
}
function specialtyAdminRevision(array $row):string{
 return hash('sha256',json_encode([(int)$row['id'],(string)$row['nombre'],(int)$row['activo']],JSON_THROW_ON_ERROR));
}
function specialtyAdminPost(array $u):never{
 specialtyAdmin($u);
 $action=field('accion');
 if(!in_array($action,['crear','editar','desactivar','reactivar'],true))fail(422,'Acción no válida.');
 $id=$action==='crear'?0:positive(field('id'));
 $name=in_array($action,['crear','editar'],true)?bounded(field('nombre'),2,100,'el nombre'):null;
 if($name!==null&&(preg_match('/\p{C}/u',$name)||!preg_match('/[\p{L}\p{N}]/u',$name)))fail(422,'Escribe un nombre válido.');
 $revision=field('revision');
 try{
  atomic(function()use($u,$action,$id,$name,$revision):void{
   specialtyAdmin($u,true);
   if($action==='crear'){
    $base=trim(preg_replace('/[^a-z0-9]+/','-',strtolower($name))??'','-');
    $slug=substr($base!==''?$base:'especialidad',0,98).'-'.bin2hex(random_bytes(8));
    run('INSERT INTO especialidades(nombre,slug,activo) VALUES(?,?,1)',[$name,$slug]);
    audit((int)$u['id'],'crear_especialidad','especialidad',(int)db()->lastInsertId());return;
   }
   $row=one('SELECT id,nombre,activo FROM especialidades WHERE id=? FOR UPDATE',[$id])??fail(404,'Especialidad no encontrada.');
   if(!hash_equals(specialtyAdminRevision($row),$revision))fail(409,'La especialidad cambió. Vuelve a abrir el formulario.');
   if($action==='editar'){
    if($name===$row['nombre'])return;
    run('UPDATE especialidades SET nombre=? WHERE id=?',[$name,$id]);
   }else{
    $active=$action==='reactivar'?1:0;
    if($active===(int)$row['activo'])return;
    run('UPDATE especialidades SET activo=? WHERE id=?',[$active,$id]);
   }
   audit((int)$u['id'],$action.'_especialidad','especialidad',$id);
  });
 }catch(PDOException $e){
  if((int)($e->errorInfo[1]??0)===1062)fail(409,'Ya existe una especialidad con ese nombre.');
  throw $e;
 }
 flash(match($action){'crear'=>'Especialidad creada.','editar'=>'Nombre actualizado.','desactivar'=>'Especialidad desactivada; se conserva su historial.',default=>'Especialidad reactivada.'});
 go('admin_especialidades');
}
function specialtyAdminGet(array $u):void{
 specialtyAdmin($u);
 $id=query('id')===''?0:positive(query('id'));$r='admin_especialidades';
 if($id){
  $row=one('SELECT id,nombre,activo FROM especialidades WHERE id=?',[$id])??fail(404,'Especialidad no encontrada.');
  $fields=hidden('id',$row['id']).hidden('revision',specialtyAdminRevision($row));
  $b='<section class="card narrow"><h2>Editar especialidad</h2><p>Los cambios no eliminan las clases ni el historial existentes.</p>'
   .formStart($r).$fields.hidden('accion','editar').inputField('nombre','Nombre','text',$row['nombre'],true,'maxlength="100"')
   .'<div class="row actions"><button class="btn primary">Guardar nombre</button>'.linkTo($r,'Volver').'</div></form><div class="line"></div>'
   .formStart($r).$fields.hidden('accion',$row['activo']?'desactivar':'reactivar')
   .'<button class="btn">'.($row['activo']?'Desactivar especialidad':'Reactivar especialidad').'</button></form></section>';
 }else{
  $p=listPage();$off=($p-1)*24;
  $list=rows("SELECT id,nombre,activo FROM especialidades ORDER BY activo DESC,nombre,id LIMIT 25 OFFSET $off");
  $b='<section class="card"><h2>Nueva especialidad</h2>'.formStart($r).hidden('accion','crear')
   .inputField('nombre','Nombre','text','',true,'maxlength="100"').'<button class="btn primary">Crear especialidad</button></form></section>'
   .'<section><h2>Especialidades registradas</h2>';
  if(!$list)$b.='<p class="muted">Todavía no hay especialidades.</p>';
  foreach(array_slice($list,0,24) as $row)$b.='<article class="card"><div class="row"><h3>'.h($row['nombre']).'</h3><span class="pill">'.($row['activo']?'Activa':'Inactiva').'</span></div>'.linkTo($r,'Editar',['id'=>$row['id']],'btn small').'</article>';
  $b.='<div class="row actions">'.($p>1?linkTo($r,'Anterior',['page'=>$p-1]):'').(count($list)>24?linkTo($r,'Siguiente',['page'=>$p+1]):'').'</div></section>';
 }
 page('Categorías y especialidades',$b,$u);
}
