<?php
// Incluido desde panel.php. No publicar información de contacto ni enlaces privados.
if (!defined('PHP_VERSION') || !function_exists('urlp')) {http_response_code(404);exit;}
function mvpFoto($path){
 $p=ltrim((string)$path,'/');
 if(!preg_match('~^(?:media|assets)/[a-zA-Z0-9_./-]+\.(?:png|jpe?g|webp)$~iD',$p)||str_contains($p,'..'))return;
 echo '<img class="mvp-foto" alt="Fotografía" loading="lazy" src="/'.esc($p).'">';
}
function mvpClase($r){
 $libres=max(0,(int)$r['cupos']-cuposOcupados($r['id']));
 echo '<article class="mvp-tarjeta">';mvpFoto($r['portada']??'');
 echo '<h3>'.esc($r['titulo']).'</h3><p>'.esc($r['especialidad']).' · '.esc(ucfirst($r['modalidad'])).' · '.esc($r['distrito']??'En línea').'</p><p>'.esc(horario($r['inicio'],$r['fin'])).'</p><p>S/ '.esc($r['precio']).' · '.($libres?$libres.' cupos disponibles':'Agotado').'</p><a href="'.esc(urlp('clase_publica',['id'=>$r['id']])).'">Ver clase</a></article>';
}
?><style>.mvp-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,230px),1fr));gap:1rem}.mvp-tarjeta{padding:1rem;border:1px solid #ddcbd0;border-radius:12px;background:#fff;overflow-wrap:anywhere}.mvp-foto{width:100%;max-width:260px;max-height:180px;object-fit:cover;border-radius:10px}.mvp-foto-perfil .mvp-foto{width:96px;height:96px;border-radius:50%}.mvp-tarjeta h3{margin:.5rem 0}.mvp-tarjeta a{font-weight:bold}.mvp-bio{white-space:pre-wrap;overflow-wrap:anywhere}</style><?php
try{
 $id=(int)($_GET['id']??0);
 $where="t.publicado=1 AND ".condicionVigenciaTaller()." AND s.inicio>UTC_TIMESTAMP()";
 $sql="SELECT s.id,s.modalidad,s.inicio,s.fin,s.cupos,s.precio,t.titulo,t.descripcion,t.especialidad,t.portada,t.maestro_id,d.nombre distrito FROM sesion s JOIN taller t ON t.id=s.taller_id LEFT JOIN distrito d ON d.id=s.distrito_id WHERE $where";
 if($page==='profesores_publicos'){
  echo '<h1>Profesores</h1><p>Conoce a nuestros docentes y sus próximas clases.</p>';
  $q=trim(is_string($_GET['q']??null)?$_GET['q']:'');$q=substr($q,0,150);
  echo '<form method="get"><input type="hidden" name="p" value="profesores_publicos"><label>Buscar por nombre o especialidad<input name="q" value="'.esc($q).'" placeholder="Cerámica, Rosa..."></label><button>Buscar</button></form><div class="mvp-grid">';
  $rows=query("SELECT m.usuario_id,m.foto,CONCAT(u.nombres,' ',u.apellidos) nombre,MIN(t.especialidad) especialidad,COUNT(DISTINCT s.id) clases FROM maestro m JOIN usuario u ON u.id=m.usuario_id JOIN taller t ON t.maestro_id=m.usuario_id JOIN sesion s ON s.taller_id=t.id WHERE $where AND (CONCAT(u.nombres,' ',u.apellidos) LIKE ? OR t.especialidad LIKE ?) GROUP BY m.usuario_id,m.foto,u.nombres,u.apellidos ORDER BY nombre LIMIT 100",'%'.$q.'%','%'.$q.'%')->fetchAll();
  foreach($rows as $r){echo '<article class="mvp-tarjeta"><div class="mvp-foto-perfil">';mvpFoto($r['foto']);echo '</div><h3>'.esc($r['nombre']).'</h3><p>'.esc($r['especialidad']).' · '.(int)$r['clases'].' próximas clases</p><a href="'.esc(urlp('perfil_publico',['id'=>$r['usuario_id']])).'">Ver perfil</a></article>';}
  if(!$rows)echo '<p>No encontramos profesores con próximas clases.</p>';echo '</div>';
 }elseif($page==='perfil_publico'){
  $r=one("SELECT m.foto,m.biografia,CONCAT(u.nombres,' ',u.apellidos) nombre FROM maestro m JOIN usuario u ON u.id=m.usuario_id WHERE m.usuario_id=?",$id);
  if(!$r){echo '<h1>Profesor no encontrado</h1>';return;}
  echo '<a href="'.esc(urlp('profesores_publicos')).'">← Profesores</a><section><div class="mvp-foto-perfil">';mvpFoto($r['foto']);echo '</div><h1>'.esc($r['nombre']).'</h1><p class="mvp-bio">'.esc($r['biografia']).'</p></section><h2>Próximas clases</h2><div class="mvp-grid">';
  $rows=query($sql.' AND t.maestro_id=? ORDER BY s.inicio LIMIT 100',$id)->fetchAll();foreach($rows as $c)mvpClase($c);if(!$rows)echo '<p>Este profesor no tiene clases próximas publicadas.</p>';echo '</div>';
 }else{
  $r=one($sql.' AND s.id=?',$id);if(!$r){echo '<h1>Clase no disponible</h1><a href="/explorar-clases.html">Explorar clases</a>';return;}
  $p=one("SELECT CONCAT(u.nombres,' ',u.apellidos) nombre,m.foto FROM usuario u JOIN maestro m ON m.usuario_id=u.id WHERE u.id=?",$r['maestro_id']);
  echo '<section>';mvpFoto($r['portada']);echo '<h1>'.esc($r['titulo']).'</h1><p>'.esc($r['especialidad']).'</p><div class="mvp-foto-perfil">';mvpFoto($p['foto']??'');echo '</div><p>Docente: <a href="'.esc(urlp('perfil_publico',['id'=>$r['maestro_id']])).'">'.esc($p['nombre']??'Ver profesor').'</a></p><h2>Sobre la clase</h2><p class="mvp-bio">'.esc($r['descripcion']).'</p><p>'.esc(ucfirst($r['modalidad'])).' · '.esc($r['distrito']??'Google Meet').'</p><p>'.esc(horario($r['inicio'],$r['fin'])).'</p><p>S/ '.esc($r['precio']).'</p>';
  if(m5Ready()){$m=one('SELECT materiales FROM tayta_sesion_referencia WHERE sesion_id=?',$r['id']);if(!empty($m['materiales']))echo '<h2>Materiales</h2><p>'.esc($m['materiales']).'</p>';}$libres=max(0,(int)$r['cupos']-cuposOcupados($r['id']));echo '<p>'.($libres?$libres.' cupos disponibles':'Agotado').'</p>';if($libres)echo '<a href="'.esc(urlp('reserva',['s'=>$id])).'">Reservar clase</a>';echo '</section>';
 }
}catch(Throwable $e){error_log('TAYTA perfil público: '.$e->getMessage());echo '<p role="alert">No se pudo consultar el catálogo. Inténtalo nuevamente.</p>';}
