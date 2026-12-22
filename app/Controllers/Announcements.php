<?php
declare(strict_types=1);

const ANNOUNCEMENT_GET=['admin_anuncios','admin_anuncio','admin_anuncio_imagen'];
const ANNOUNCEMENT_POST=['admin_anuncio_guardar','admin_anuncio_ocultar'];

function announcementNavigation():string {
 return match(strtolower((string)($_SERVER['HTTP_SEC_FETCH_SITE']??''))){
  'none','cross-site','same-site'=>'entry',
  'same-origin'=>'internal',
  default=>'unknown',
 };
}
function announcementCards(bool $publicOnly=false):string {
 $list=visibleAnnouncements($publicOnly);
 if(!$list)return '';
 $cards='';$art='';
 foreach($list as $row){
  $title=h($row['titulo']);$message=nl2br(h($row['mensaje']));
  if($row['imagen_ruta']===null){
   $cards.='<article class="card"><h3>'.$title.'</h3><p>'.$message.'</p></article>';
   continue;
  }
  $src=h(url($publicOnly?'anuncio_publico_imagen':'anuncio_imagen',['id'=>$row['id']]));
  $art.='<figure class="announcement-artwork"><img src="'.$src.'" alt="'.h($row['texto_alternativo']).'" loading="lazy"><figcaption><h3>'.$title.'</h3><p>'.$message.'</p></figcaption></figure>';
 }
 $b='<section class="announcements" aria-label="Anuncios de TAYTA">'.$cards;
 if($art!==''){
  $b.='<button type="button" class="btn" data-announcement-open aria-haspopup="dialog" aria-controls="tayta-announcement" hidden>Ver anuncios de TAYTA</button>';
  $b.='<dialog id="tayta-announcement" data-announcement-modal aria-labelledby="tayta-announcement-title"><div class="announcement-panel"><div class="announcement-toolbar"><h2 id="tayta-announcement-title">Anuncios de TAYTA</h2><button type="button" class="btn small" data-announcement-close autofocus>Cerrar <span aria-hidden="true">×</span></button></div>'.$art.'</div></dialog>';
  $b.='<noscript><details><summary>Ver anuncios de TAYTA</summary>'.$art.'</details></noscript>';
 }
 return $b.'</section>';
}
function announcementLocalInput(?string $date):string {
 return $date===null?'':(new DateTimeImmutable($date,new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('America/Lima'))->format('Y-m-d\TH:i');
}
function announcementFields(array $row):string {
 $id=$row['id'];$b='<div class="card narrow"><p>El anuncio se mostrará según su horario. Solo se verá sin iniciar sesión si autorizas su publicación en portada. Horarios de Lima. Deja la fecha de inicio en blanco para publicar de inmediato y el cierre en blanco si no lo necesitas.</p>';
 if($row['estado']==='visible')$b.='<p class="notice">Guardar como borrador retirará el anuncio; Publicar o programar conservará su visibilidad según las fechas elegidas.</p>';
 $b.='<form method="post" enctype="multipart/form-data" action="'.h(url('admin_anuncio_guardar')).'">'.tokenField().($id?hidden('id',$id).hidden('revision',$row['revision']):'');
 $b.=inputField('titulo','Título','text',$row['titulo'],true,'maxlength="120"').area('mensaje','Mensaje',$row['mensaje'],true);
 if($row['imagen_ruta']!==null)$b.='<img loading="lazy" class="photo" src="'.h(url('admin_anuncio_imagen',['id'=>$id])).'" alt="'.h($row['texto_alternativo']).'"><label><input type="checkbox" name="retirar" value="1"> Quitar la imagen actual</label>';
 $b.='<label>Imagen opcional (JPG, PNG o WebP, hasta 2 MB)<input type="file" name="foto" accept="image/jpeg,image/png,image/webp"></label>';
 $b.=inputField('texto_alternativo','Descripción breve de la imagen (obligatoria si hay imagen)','text',$row['texto_alternativo']??'',false,'maxlength="180"');
 $b.=inputField('publica_en','Inicio (hora de Lima)','datetime-local',announcementLocalInput($row['publica_en']),false).inputField('termina_en','Cierre opcional (hora de Lima)','datetime-local',announcementLocalInput($row['termina_en']),false);
 if(announcementsPublicSchema())$b.='<label class="check"><input type="checkbox" name="publica_portada" value="1" '.(!empty($row['publica_portada'])?'checked':'').'> Mostrar en la portada pública. Confirma que el texto y la imagen no contienen datos privados ni material de ensayo.</label>';
 $b.='<div class="row actions"><button class="btn" name="accion" value="borrador">Guardar borrador</button><button class="btn primary" name="accion" value="publicar">Publicar o programar</button></div></form>';
 if($id&&$row['estado']!=='oculto')$b.=formStart('admin_anuncio_ocultar').hidden('id',$id).hidden('revision',$row['revision']).'<button class="btn">Ocultar anuncio</button></form>';
 return $b.linkTo('admin_anuncios','Volver a anuncios').'</div>';
}
function announcementGet(string $route,array $u):void {

 announcementAdmin($u);requireAnnouncements();
 if($route==='admin_anuncio_imagen')serveStoredMedia(announcementEdit(positive(query('id')))['imagen_ruta']);
 if($route==='admin_anuncio'){
  $id=query('id')===''?null:positive(query('id'));
  page($id===null?'Nuevo anuncio':'Editar anuncio',announcementFields(announcementEdit($id)),$u);return;
 }
 $p=listPage();$off=($p-1)*20;
 $list=rows("SELECT id,titulo,estado,publica_en,termina_en,actualizado_en,UTC_TIMESTAMP(6) ahora FROM anuncios_administrativos ORDER BY actualizado_en DESC,id DESC LIMIT 21 OFFSET $off");
 $b='<div class="card"><p>Gestiona avisos con imagen, publicaciones programadas y borradores. No se envía correo ni se modifican los avisos personales.</p>'.linkTo('admin_anuncio','Nuevo anuncio',[],'btn primary').'</div>';
 foreach(array_slice($list,0,20) as $row){
  $b.='<article class="card"><div class="row"><h2>'.h($row['titulo']).'</h2><span class="pill">'.h(announcementStatus($row,$row['ahora'])).'</span></div>';
  if($row['publica_en']!==null)$b.='<p>Inicio: '.h(lima($row['publica_en'])).($row['termina_en']!==null?' · Cierre: '.h(lima($row['termina_en'])):'').'</p>';
  $b.=linkTo('admin_anuncio','Editar anuncio',['id'=>$row['id']]).'</article>';
 }
 if(!$list)$b.='<div class="card empty">Todavía no hay anuncios en esta página.</div>';
 page('Anuncios',$b.pager('admin_anuncios',$p,count($list)>20,[]),$u);
}
function announcementPost(string $route,array $u):never {
 $idRaw=field('id');$id=$idRaw===''?null:positive($idRaw);
 $revision=$id===null?0:positive(field('revision'),4294967294);
 if($route==='admin_anuncio_ocultar'){
  if($id===null)fail(422,'Selecciona un anuncio.');
  hideAnnouncement($u,$id,$revision);flash('Anuncio oculto.');go('admin_anuncio',['id'=>$id]);
 }
 $action=field('accion');$id=saveAnnouncement($u,$id,$revision,$action);
 flash($action==='publicar'?'Anuncio listo según el horario elegido.':'Borrador guardado.');
 go('admin_anuncio',['id'=>$id]);
}

