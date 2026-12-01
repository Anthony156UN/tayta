<?php
// Requiere panel.php. No ejecutar directamente.
if (!function_exists('urlp')) {http_response_code(404);exit;}
function mvpReporteCategorias(): array {
 return ['inasistencia'=>'Profesor no se presentó','acceso'=>'Problema de acceso a la clase','contenido'=>'Clase distinta a la anunciada','trato'=>'Comportamiento inapropiado','otro'=>'Otro problema'];
}
function mvpReportesListos(): bool {
 static $ready=null;if($ready!==null)return $ready;
 try { query('SELECT id FROM tayta_reporte_profesor LIMIT 1'); return $ready=true; }
 catch(Throwable $e){error_log('TAYTA reportes: tabla no disponible');return $ready=false;}
}
function mvpReporteAlumno(int $id): void {
 need(1); if(!mvpReportesListos())throw new DomainException('El módulo de reportes todavía no está disponible.');
 $cat=field('categoria');$texto=trim(field('descripcion'));
 if(!isset(mvpReporteCategorias()[$cat])||$texto===''||strlen($texto)>2000)throw new DomainException('Selecciona un motivo y describe el problema (máximo 2000 bytes).');
 $db=database();$db->beginTransaction();
 $r=one("SELECT r.id,t.maestro_id FROM reserva r JOIN sesion s ON s.id=r.sesion_id JOIN taller t ON t.id=s.taller_id WHERE r.id=? AND r.usuario_id=? AND r.estado='aprobada' FOR UPDATE",$id,uid());
 if(!$r|| (int)$r['maestro_id']===(int)uid())throw new DomainException('No puedes reportar esta inscripción.');
 if(one('SELECT id FROM tayta_reporte_profesor WHERE reserva_id=?',$id))throw new DomainException('Ya enviaste un reporte para esta clase.');
 query('INSERT INTO tayta_reporte_profesor(reserva_id,reportante_id,profesor_id,categoria,descripcion) VALUES(?,?,?,?,?)',$id,uid(),$r['maestro_id'],$cat,$texto);
 $db->commit();go('reservas',['ok'=>1]);
}
function mvpResolverReporte(int $id): void {
 need(3); if(!mvpReportesListos())throw new DomainException('El módulo de reportes todavía no está disponible.');
 $estado=field('estado');$nota=trim(field('nota'));
 if(!in_array($estado,['resuelto','descartado'],true)||$nota===''||strlen($nota)>2000)throw new DomainException('Indica la decisión y su motivo.');
 $db=database();$db->beginTransaction();
 $n=query("UPDATE tayta_reporte_profesor SET estado=?,nota=?,revisor_id=?,resuelto_en=UTC_TIMESTAMP() WHERE id=? AND estado='pendiente'",$estado,$nota,uid(),$id)->rowCount();
 if($n!==1)throw new DomainException('El reporte ya fue atendido o no existe.');
 $db->commit();go('m5_reportes',['ok'=>1]);
}
function mvpFormularioReporte(array $r): void {
 if($r['estado']!=='aprobada'||!mvpReportesListos())return;
 $prev=one('SELECT estado FROM tayta_reporte_profesor WHERE reserva_id=?',(int)$r['id']);
 if($prev){echo '<p>Reporte enviado · '.esc($prev['estado']).'</p>';return;}
 $opts='';foreach(mvpReporteCategorias() as $k=>$v)$opts.='<option value="'.esc($k).'">'.esc($v).'</option>';
 echo '<details><summary>Reportar al profesor</summary>';
 form('mvp_reportar',hidden('id',$r['id']).'<label>Motivo<select name="categoria" required>'.$opts.'</select></label><label>Descripción<textarea name="descripcion" required maxlength="1000" rows="4"></textarea></label>','Enviar reporte');echo '</details>';
}
function mvpAdmin(bool $soloReportes=false): void {
 need(3);$cats=mvpReporteCategorias();
 if(!$soloReportes){echo '<h2>Usuarios</h2>';echo '<form method="get" class="m5-search">'.hidden('p','mvp_usuarios');foreach(['nombres'=>'Nombres','apellidos'=>'Apellidos','correo'=>'Correo'] as $k=>$v)echo input($v,$k,'search','value="'.esc(adminParam($k)).'"');$tipo=adminParam('tipo');echo '<label>Tipo<select name="tipo">';foreach([''=>'Todos','alumno'=>'Alumnos','profesor'=>'Profesores'] as $k=>$v)echo '<option value="'.esc($k).'"'.($tipo===$k?' selected':'').'>'.esc($v).'</option>';echo '</select></label><button>Buscar</button></form>';
 $w=['EXISTS(SELECT 1 FROM usuario_rol x WHERE x.usuario_id=u.id AND x.rol_id IN(1,2))'];$args=[];adminBusqueda($w,$args);if(in_array($tipo,['alumno','profesor'],true))$w[]='EXISTS(SELECT 1 FROM usuario_rol x WHERE x.usuario_id=u.id AND x.rol_id='.($tipo==='alumno'?1:2).')';
 $rows=query("SELECT u.id,u.nombres,u.apellidos,u.correo,EXISTS(SELECT 1 FROM usuario_rol x WHERE x.usuario_id=u.id AND x.rol_id=1) alumno,EXISTS(SELECT 1 FROM usuario_rol x WHERE x.usuario_id=u.id AND x.rol_id=2) profesor FROM usuario u WHERE ".implode(' AND ',$w).' ORDER BY u.apellidos,u.nombres LIMIT 100',...$args)->fetchAll();
 foreach($rows as $u){echo '<section class="m5-card"><strong>'.esc($u['nombres'].' '.$u['apellidos']).'</strong><p>'.esc($u['correo']).'</p>';if($u['alumno'])echo '<a href="'.esc(urlp('m5_admin_pagos',['tipo'=>'clase','usuario'=>$u['id']])).'">Pagos de alumno</a> ';if($u['profesor'])echo '<a href="'.esc(urlp('m5_admin_pagos',['tipo'=>'plan','usuario'=>$u['id']])).'">Pagos de profesor</a> · <a href="'.esc(urlp('perfil_publico',['id'=>$u['id']])).'">Perfil público</a>';echo '</section>';}
 if(!$rows)echo '<p>No se encontraron usuarios.</p>';return;}
 echo '<h2>Reportes recibidos</h2><form method="get" class="m5-search">'.hidden('p','m5_reportes').input('Alumno o profesor (nombre, apellido o correo)','q','search','value="'.esc(adminParam('q')).'"').'<label>Estado<select name="estado">';foreach([''=>'Todos','pendiente'=>'Pendientes','resuelto'=>'Resueltos','descartado'=>'Descartados'] as $k=>$v)echo '<option value="'.esc($k).'"'.(adminParam('estado')===$k?' selected':'').'>'.esc($v).'</option>';echo '</select></label><button>Buscar</button></form>';
 if(!mvpReportesListos()){echo '<p>Falta instalar la tabla de reportes.</p>';return;}
 $w=["CONCAT_WS(' ',a.nombres,a.apellidos,a.correo,d.nombres,d.apellidos,d.correo) LIKE ?"];$params=['%'.adminParam('q').'%'];$estado=adminParam('estado');if(in_array($estado,['pendiente','resuelto','descartado'],true)){$w[]='rp.estado=?';$params[]=$estado;}
 $rows=query("SELECT rp.*,CONCAT(a.nombres,' ',a.apellidos) alumno,CONCAT(d.nombres,' ',d.apellidos) profesor,t.titulo FROM tayta_reporte_profesor rp JOIN usuario a ON a.id=rp.reportante_id JOIN usuario d ON d.id=rp.profesor_id JOIN reserva r ON r.id=rp.reserva_id JOIN sesion s ON s.id=r.sesion_id JOIN taller t ON t.id=s.taller_id WHERE ".implode(' AND ',$w)." ORDER BY (rp.estado='pendiente') DESC,rp.id DESC LIMIT 100",...$params)->fetchAll();
 foreach($rows as $r){echo '<section class="m5-card"><strong>'.esc($r['alumno'].' reportó a '.$r['profesor']).'</strong><p>'.esc($cats[$r['categoria']]??$r['categoria']).' · '.esc($r['estado']).'</p><details><summary>Revisar reporte</summary><p>Clase: '.esc($r['titulo']).'</p><p>'.esc($r['descripcion']).'</p><p>'.esc(fecha($r['creado'])).'</p>';if($r['estado']==='pendiente')form('mvp_resolver_reporte',hidden('id',$r['id']).'<label>Decisión<select name="estado"><option value="resuelto">Resolver</option><option value="descartado">Descartar</option></select></label><label>Motivo de la decisión<textarea name="nota" required maxlength="1000"></textarea></label>','Guardar decisión');else echo '<p>Decisión: '.esc($r['nota']).'</p>';echo '</details></section>';}
 if(!$rows)echo '<p>No hay reportes registrados.</p>';
}
