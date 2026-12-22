<?php
declare(strict_types=1);

function taytaNoticeAction(array $notice,array $viewer):?array {
 if(!isset($notice['usuario_id'])||(int)$notice['usuario_id']!==(int)$viewer['id'])return null;
 if($notice['tipo']==='recordatorio_plan'&&str_starts_with((string)($notice['clave_evento']??''),'recordatorio-plan-'))
  return ['route'=>'planes','params'=>[],'label'=>'Ver mi plan'];
 if($notice['tipo']==='recordatorio_clase'){
  $key=(string)($notice['clave_evento']??'');
  if(str_starts_with($key,'recordatorio-clase-alumno-')&&(int)($notice['inscripcion_id']??0)>0)
   return ['route'=>'mis_clases','params'=>[],'label'=>'Ver mis clases'];
  if(str_starts_with($key,'recordatorio-clase-docente-')&&(int)($notice['clase_id']??0)>0)
   return ['route'=>'clase_docente','params'=>['id'=>(int)$notice['clase_id']],'label'=>'Ver clase docente'];
 }
 if($notice['tipo']==='valoracion'&&empty($notice['resuelto_en'])&&(int)($notice['inscripcion_id']??0)>0)
  return ['route'=>'mis_clases','params'=>['valorar'=>(int)$notice['inscripcion_id']],'label'=>'Valorar clase'];
 if(function_exists('academicNoticeDestination')&&($link=academicNoticeDestination($notice,$viewer)))return $link;
 return null;
}
function taytaNoticeLink(array $notice,array $viewer):string {
 $action=taytaNoticeAction($notice,$viewer);
 return $action?linkTo($action['route'],$action['label'],$action['params'],'textlink'):'';
}
function taytaNoticeBell(array $viewer,int $unread):string {
 $latest=rows("SELECT id,usuario_id,tipo,titulo,mensaje,inscripcion_id,operacion_id,clase_id,clave_evento,leido_en,resuelto_en,creado_en FROM notificaciones WHERE usuario_id=? ORDER BY (tipo='valoracion' AND resuelto_en IS NULL) DESC,creado_en DESC,id DESC LIMIT 5",[(int)$viewer['id']]);
 $count=$unread>99?'99+':(string)$unread;
 $label=$unread?'Notificaciones, '.$unread.' sin leer':'Notificaciones, ninguna sin leer';
 $icon='<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12a2 2 0 0 0 4 0"/></svg>';
 $html='<details class="tayta-avisos" data-tayta-avisos><summary aria-label="'.h($label).'">'.$icon.($unread?'<span class="tayta-avisos-count" aria-hidden="true">'.h($count).'</span>':'').'</summary><section class="tayta-avisos-list" aria-label="Notificaciones"><h2>Notificaciones</h2>';
 foreach($latest as $item){
  $html.='<article class="tayta-aviso'.(!$item['leido_en']?' unread':'').'"><p class="tayta-aviso-title">'.h($item['titulo']).'</p><small>'.h($item['mensaje']).'</small><div class="row">'.taytaNoticeLink($item,$viewer).'</div></article>';
 }
 $mark=$unread?formStart('leer_avisos').'<button class="tayta-avisos-mark">Marcar como leídas</button></form>':'';
 return $html.(!$latest?'<p class="muted">Aún no tienes notificaciones.</p>':'').'<div class="tayta-avisos-actions">'.$mark.linkTo('avisos','Ver todas las notificaciones',[],'textlink').'</div></section></details>';
}