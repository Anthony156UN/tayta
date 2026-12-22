<?php
declare(strict_types=1);

function announcementsAvailable():bool {
 if(migrationMode())return false;
 static $available=null;
 return $available??=one("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='anuncios_administrativos' AND TABLE_TYPE='BASE TABLE'")!==null;
}
function requireAnnouncements():void { if(!announcementsAvailable())fail(503,'La gestión de anuncios no está habilitada en esta instalación.'); }
function announcementAdmin(array $u,bool $lock=false):void {
 $a=$lock?one("SELECT a.nivel,a.cambiar_clave FROM administradores a JOIN usuarios u ON u.id=a.usuario_id WHERE a.usuario_id=? AND u.estado='habilitado' AND a.activo=1 FOR UPDATE",[$u['id']]):adminReady($u);
 if(!$a||$a['nivel']!=='principal'||$a['cambiar_clave'])fail(403,'Solo el administrador principal puede gestionar anuncios.');
}
function announcementDate(string $input):?string {
 if($input==='')return null;
 $utc=utcFromLima($input);
 if($utc<'1000-01-01 00:00:00'||$utc>'9999-12-31 23:59:59')fail(422,'Fecha fuera del calendario disponible.');
 return $utc;
}
function announcementWindow(string $action,?string $start,?string $end,string $now):array {
 if(!in_array($action,['borrador','publicar'],true))fail(422,'Acción de anuncio no permitida.');
 if($action==='publicar')$start??=$now;
 if($end!==null&&(($start!==null&&$end<=$start)||($action==='publicar'&&$end<=$now)))fail(422,'El cierre debe ser posterior al inicio y no puede haber vencido al publicar.');
 return [$start,$end];
}
function announcementStatus(array $row,string $now):string {
 return match($row['estado']){
  'borrador'=>'Borrador','oculto'=>'Oculto',
  'visible'=>($row['termina_en']!==null&&$row['termina_en']<=$now)?'Finalizado':(($row['publica_en']??'')>$now?'Programado':'Publicado'),
  default=>'No disponible',
 };
}
function announcementsVisibleCondition():string {
 return "estado='visible' AND publica_en<=UTC_TIMESTAMP(6) AND (termina_en IS NULL OR termina_en>UTC_TIMESTAMP(6))";
}
function announcementsPublicSchema():bool {
 if(!announcementsAvailable())return false;
 static $available;
 return $available??=one("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='anuncios_administrativos' AND COLUMN_NAME='publica_portada'")!==null;
}
function visibleAnnouncements(bool $publicOnly=false):array {
 if($publicOnly){
  if(presentationRequested()&&!presentationConfigValid())return [];
  try{
   if(!announcementsPublicSchema())return [];
   return rows('SELECT id,titulo,mensaje,imagen_ruta,texto_alternativo FROM anuncios_administrativos WHERE '.announcementsVisibleCondition().' AND publica_portada=1 ORDER BY publica_en DESC,id DESC LIMIT 3');
  }catch(Problem $e){if($e->status!==503)throw $e;return [];}
 }
 if(!announcementsAvailable())return [];
 return rows('SELECT id,titulo,mensaje,imagen_ruta,texto_alternativo FROM anuncios_administrativos WHERE '.announcementsVisibleCondition().' ORDER BY publica_en DESC,id DESC LIMIT 3');
}
function announcementImageForViewer(int $id,bool $publicOnly=false):?string {
 if($publicOnly&&!announcementsPublicSchema())return null;
 if($publicOnly)return one('SELECT imagen_ruta FROM anuncios_administrativos WHERE id=? AND '.announcementsVisibleCondition().' AND publica_portada=1',[$id])['imagen_ruta']??null;
 if(!announcementsAvailable())return null;
 return one('SELECT imagen_ruta FROM anuncios_administrativos WHERE id=? AND '.announcementsVisibleCondition(),[$id])['imagen_ruta']??null;
}
function announcementEdit(?int $id,bool $lock=false):array {
 if($id===null)return ['id'=>null,'revision'=>0,'titulo'=>'','mensaje'=>'','imagen_ruta'=>null,'texto_alternativo'=>null,'publica_portada'=>0,'estado'=>'borrador','publica_en'=>null,'termina_en'=>null];
 return one('SELECT * FROM anuncios_administrativos WHERE id=?'.($lock?' FOR UPDATE':''),[$id])??fail(404,'No encontramos ese anuncio.');
}
function saveAnnouncement(array $u,?int $id,int $revision,string $action):int {
 announcementAdmin($u);requireAnnouncements();
 if(!in_array($action,['borrador','publicar'],true))fail(422,'Acción de anuncio no permitida.');
 $title=bounded(field('titulo'),3,120,'el título');
 $message=bounded(field('mensaje'),1,1200,'el mensaje');
 $alt=bounded(field('texto_alternativo'),0,180,'el texto alternativo');
 $start=announcementDate(field('publica_en'));$end=announcementDate(field('termina_en'));
 $file=$_FILES['foto']??null;$replace=$file!==null;
 if(is_array($file)&&($file['error']??null)===UPLOAD_ERR_NO_FILE)$replace=false;
 $remove=field('retirar')==='1';
 $publicSchema=announcementsPublicSchema();$public=field('publica_portada')==='1';
 if($public&&!$publicSchema)fail(503,'La publicación en portada no está habilitada.');
 if($replace&&$remove)fail(422,'Elige reemplazar o quitar la imagen, no ambas opciones.');
 $save=static function()use($u,$id,$revision,$action,$title,$message,$alt,$start,$end,$replace,$remove,$publicSchema,$public):int {
  $new=$replace?prepareImage():null;
  try{
   [$saved,$old]=atomic(static function()use($u,$id,$revision,$action,$title,$message,$alt,$start,$end,$new,$remove,$publicSchema,$public):array {
    announcementAdmin($u,true);
    $row=announcementEdit($id,true);
    if((int)$row['revision']!==$revision)fail(409,'El anuncio cambió. Vuelve a abrirlo antes de guardar.');
    $actual=$new??($remove?null:$row['imagen_ruta']);
    if($actual!==null)$text=bounded($alt,3,180,'el texto alternativo');else $text=null;
    [$publish,$finish]=announcementWindow($action,$start,$end,(string)one('SELECT UTC_TIMESTAMP(6) ahora')['ahora']);
    $state=$action==='publicar'?'visible':'borrador';
    $data=[$title,$message,$actual,$text,$state,$publish,$finish,$u['id']];
    if($id===null){
     run('INSERT INTO anuncios_administrativos(titulo,mensaje,imagen_ruta,texto_alternativo,estado,publica_en,termina_en,actualizado_por,creado_por) VALUES(?,?,?,?,?,?,?,?,?)',[...$data,$u['id']]);
     $saved=(int)db()->lastInsertId();
    }else{
     run('UPDATE anuncios_administrativos SET titulo=?,mensaje=?,imagen_ruta=?,texto_alternativo=?,estado=?,publica_en=?,termina_en=?,actualizado_por=?,actualizado_en=UTC_TIMESTAMP(6),revision=revision+1 WHERE id=?',[...$data,$id]);
     $saved=$id;
    }
    if($publicSchema)run('UPDATE anuncios_administrativos SET publica_portada=? WHERE id=?',[(int)$public,$saved]);audit((int)$u['id'],$action==='publicar'?'publicar_anuncio':'guardar_borrador_anuncio','anuncio',$saved);
    return [$saved,$actual===$row['imagen_ruta']?null:$row['imagen_ruta']];
   });
  }catch(Throwable $e){removeMedia($new);throw $e;}
  removeMedia($old);
  return $saved;
 };
 return $replace||$remove?withMediaWriteLock($save):$save();
}
function hideAnnouncement(array $u,int $id,int $revision):void {
 announcementAdmin($u);requireAnnouncements();
 atomic(static function()use($u,$id,$revision):void {
  announcementAdmin($u,true);
  $row=announcementEdit($id,true);
  if((int)$row['revision']!==$revision||$row['estado']==='oculto')fail(409,'El anuncio cambió o ya está oculto. Vuelve a abrirlo.');
  run("UPDATE anuncios_administrativos SET estado='oculto',actualizado_por=?,actualizado_en=UTC_TIMESTAMP(6),revision=revision+1 WHERE id=?",[$u['id'],$id]);
  audit((int)$u['id'],'ocultar_anuncio','anuncio',$id);
 });
}

