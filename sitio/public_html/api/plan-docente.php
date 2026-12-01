<?php
// Los talleres anteriores a los planes conservan sus reservas y su catálogo.
function condicionVigenciaTaller(){
 return "(NOT EXISTS (SELECT 1 FROM plan_docente pd WHERE pd.usuario_id=t.maestro_id AND (pd.estado='aprobado' OR (pd.estado='cancelado' AND pd.medio IS NOT NULL))) OR EXISTS (SELECT 1 FROM plan_docente pd WHERE pd.usuario_id=t.maestro_id AND pd.estado='aprobado' AND pd.vence>UTC_TIMESTAMP()))";
}
function planActivo($usuario=null){
 return one("SELECT importe,vence FROM plan_docente WHERE usuario_id=? AND estado='aprobado' AND vence>UTC_TIMESTAMP() ORDER BY vence DESC LIMIT 1",$usuario??uid());
}
function exigirPlan(){
 need(2);
 if(!planActivo())throw new DomainException('Activa tu plan docente para publicar clases.');
}
// Los importes guardados identifican las dos tarifas, incluidas las solicitudes mensuales anteriores.
function tarifasDocentes(){
 return [
  'mensual'=>['nombre'=>'Mensual','importe'=>15,'meses'=>1],
  'anual'=>['nombre'=>'Anual','importe'=>162,'meses'=>12],
 ];
}
function tarifaGuardada($importe){
 foreach(tarifasDocentes() as $tarifa){
  if((float)$importe===(float)$tarifa['importe'])return $tarifa;
 }
 throw new DomainException('El importe de esta solicitud requiere revisión.');
}
// Las solicitudes del parche anterior tenían vence=NULL; conservan tres días desde su creación.
function limitePendiente($alias=''){
 $prefijo=$alias===''?'':$alias.'.';
 return "COALESCE({$prefijo}vence,DATE_ADD({$prefijo}creado,INTERVAL 3 DAY))";
}
function solicitarPlan($manual=false){
 if($manual)need(3);
 $usuario=$manual?(int)field('usuario_id'):uid();
 $tarifa=tarifasDocentes()[field('periodo')]??null;
 if(!$tarifa)throw new DomainException('Elige tu plan mensual o anual.');
 database()->beginTransaction();
 if(!one('SELECT id FROM usuario WHERE id=? FOR UPDATE',$usuario))throw new DomainException('La cuenta seleccionada ya no existe.');
 if(planActivo($usuario))throw new DomainException('Esta cuenta ya tiene un plan activo.');
 $limite=limitePendiente();
 $pendiente=one("SELECT id,$limite>UTC_TIMESTAMP() AS vigente FROM plan_docente WHERE usuario_id=? AND estado='pendiente' FOR UPDATE",$usuario);
 if($manual && $pendiente && $pendiente['vigente'])throw new DomainException('La solicitud ya está en Pendientes. Revisa el plan y su importe antes de aprobar.');
 if(!one('SELECT 1 FROM usuario_rol WHERE usuario_id=? AND rol_id=2',$usuario)){
  query('INSERT INTO usuario_rol(usuario_id,rol_id) VALUES(?,2)',$usuario);
 }
 if($pendiente){
  query('UPDATE plan_docente SET importe=?,vence=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 3 DAY) WHERE id=?',$tarifa['importe'],$pendiente['id']);historial('plan',$pendiente['id'],'solicitud actualizada',$tarifa['nombre']);
 }else{
  query('INSERT INTO plan_docente(usuario_id,importe,vence) VALUES(?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 3 DAY))',$usuario,$tarifa['importe']);historial('plan',database()->lastInsertId(),'solicitud registrada',$tarifa['nombre']);
 }
 database()->commit();
 if($manual)go('planes',['ok'=>1]);
 go('ensenar',['paso'=>'pago']);
}
function revisarPlan($id){
 need(3);
 $estado=field('decision');
 $titular=one('SELECT usuario_id FROM plan_docente WHERE id=?',$id);
 if(!$titular)throw new DomainException('Solicitud no encontrada.');
 database()->beginTransaction();
 one('SELECT id FROM usuario WHERE id=? FOR UPDATE',$titular['usuario_id']);
 $limite=limitePendiente();
 $plan=one("SELECT id,importe FROM plan_docente WHERE id=? AND estado='pendiente' AND $limite>UTC_TIMESTAMP() FOR UPDATE",$id);
 if(!$plan)throw new DomainException('La solicitud venció o ya fue atendida. Si el pago llegó tarde, usa «Agregar a pendientes».');
 if((string)field('importe_visto')!==(string)$plan['importe'])throw new DomainException('El plan cambió. Revisa el nuevo importe antes de continuar.');
 if($estado==='aprobado'){
  $medio=field('medio');$op=strtoupper(trim(field('operacion')));
  if(!in_array($medio,['Yape','Transferencia'],true)||!preg_match('/^[A-Z0-9-]{3,80}$/D',$op))throw new DomainException('Indica el medio y el número de operación verificado.');
  $meses=tarifaGuardada($plan['importe'])['meses'];registrarOperacion($medio,$op,'plan',$id);
  try{query("UPDATE plan_docente SET estado='aprobado',medio=?,operacion=?,decidido=UTC_TIMESTAMP(),vence=DATE_ADD(UTC_TIMESTAMP(),INTERVAL ? MONTH),revisor_id=? WHERE id=?",$medio,$op,$meses,uid(),$id);}
  catch(PDOException $e){if($e->getCode()==='23000')throw new DomainException('Esa operación ya se utilizó para otro plan.');throw $e;}
 }elseif($estado==='observado' && field('motivo')){
  query("UPDATE plan_docente SET estado='observado',motivo=?,decidido=UTC_TIMESTAMP(),revisor_id=? WHERE id=?",field('motivo'),uid(),$id);
 }else throw new DomainException('Indica el motivo de la observación.');
 historial('plan',$id,$estado==='aprobado'?'pago confirmado':'pago observado',field('motivo'));database()->commit();if($estado==='aprobado')go('planes',['estado'=>'aprobado','ok'=>1]);go('historial',['tipo'=>'plan','estado'=>'observado','ok'=>1]);
}
function enlaceGmailComprobante(string $asunto,string $mensaje): string {
 return 'https://mail.google.com/mail/?'.http_build_query(
  ['view'=>'cm','fs'=>'1','to'=>'comprobantes@example.invalid','su'=>$asunto,'body'=>$mensaje],
  '','&',PHP_QUERY_RFC3986);
}
function mostrarPlan(){
 $activo=planActivo();
 if($activo)echo '<section class="plan-pago"><h1>Tu plan está activo</h1><p>Puedes publicar clases hasta el '.esc(fecha($activo['vence'])).' (hora de Lima).</p></section>';
 m5PlanOptions($activo);return (bool)$activo;
}
function guardarDestinoDocente(){
 need(3);
 $medio=field('medio');$titular=field('titular');$numero=field('numero');
 if(!in_array($medio,['Yape','Transferencia'],true)||!$titular||!$numero||stripos($numero,'DEMO')!==false)throw new DomainException('Completa el titular y un número de pago real.');
 if($medio==='Yape'&&!preg_match('/^9[0-9]{8}$/D',$numero))throw new DomainException('El número de Yape debe tener nueve dígitos.');
 database()->beginTransaction();
 $id=(int)field('id');
 if($id){
  if(!one('SELECT id FROM destino_pago WHERE id=? AND medio=? FOR UPDATE',$id,$medio))throw new DomainException('Revisa el destino.');
  query('UPDATE destino_pago SET titular=?,qr=IF(numero=?,qr,NULL),numero=? WHERE id=?',$titular,$numero,$numero,$id);
 }else{
  if(one('SELECT id FROM destino_pago WHERE medio=? FOR UPDATE',$medio))throw new DomainException('Recarga la lista de medios de pago.');
  query('INSERT INTO destino_pago(medio,titular,numero) VALUES(?,?,?)',$medio,$titular,$numero);
 }
 database()->commit();go('planes',['ok'=>1]);
}
function recuperarPagosTardios(){
 $buscar=isset($_GET['recuperar']);
 echo '<details'.($buscar?' open':'').'><summary>Agregar a pendientes · pago tardío</summary><p>Busca la cuenta y selecciona el plan que figura en el comprobante.</p>';
 echo '<form method="get">'.hidden('p','planes').hidden('recuperar',1);
 $filtros=[];$args=[];
 foreach(['nombres'=>'Nombre','apellidos'=>'Apellido','correo'=>'Correo'] as $campo=>$titulo){
  $valor=trim($_GET['buscar_'.$campo]??'');
  echo input($titulo,'buscar_'.$campo,'search','value="'.esc($valor).'"');
  if($valor!==''){$filtros[]="u.$campo LIKE ?";$args[]='%'.$valor.'%';}
 }
 echo '<button>Buscar cuenta</button></form>';
 if($buscar && !$filtros)echo '<p>Escribe al menos un nombre, apellido o correo.</p>';
 if($buscar && $filtros){
  $filas=query('SELECT u.id,u.nombres,u.apellidos,u.correo FROM usuario u WHERE '.implode(' AND ',$filtros).' ORDER BY u.apellidos,u.nombres,u.id LIMIT 21',...$args)->fetchAll();
  if(!$filas)echo '<p>No encontramos esa cuenta.</p>';
  if(count($filas)>20)echo '<p>Se muestran 20 coincidencias. Añade el apellido o el correo para precisar la búsqueda.</p>';
  foreach(array_slice($filas,0,20) as $fila){
   echo '<article><strong>'.esc($fila['nombres'].' '.$fila['apellidos']).'</strong><p>'.esc($fila['correo']).'</p>';
   $opciones='<label>Plan pagado<select name="periodo" required><option value="">Elegir plan</option>';
   foreach(tarifasDocentes() as $periodo=>$tarifa)$opciones.='<option value="'.$periodo.'">'.$tarifa['nombre'].' · S/ '.$tarifa['importe'].'</option>';
   form('agregar_pendiente',hidden('usuario_id',$fila['id']).$opciones.'</select></label>','Agregar a pendientes');
   echo '</article>';
  }
 }
 echo '</details>';
}
function panelPlanes($historico=false){
 need(3);
 if(!$historico){echo '<p>Solo pagos anteriores efectivamente recibidos. Las nuevas compras con Yape están deshabilitadas.</p>';recuperarPagosTardios();}
 echo '<h2>'.($historico?'Historial de planes docentes':'Planes docentes').'</h2>';
 $route=$historico?'historial':'planes';$estado=adminParam('estado',$historico?'todos':'pendiente');$tabs=$historico?['todos'=>'Todos los planes','observado'=>'Observados','vencido'=>'Solicitudes vencidas','cancelado'=>'Cancelados','reembolsos'=>'Reembolsos']:['pendiente'=>'Pago pendiente','aprobado'=>'Pago confirmado'];if(!isset($tabs[$estado]))$estado=$historico?'todos':'pendiente';
 echo '<nav class="tayta-tabs v6-tabs" aria-label="Estados de planes">';foreach($tabs as $k=>$v)echo '<a href="'.esc(urlp($route,['estado'=>$k]+($historico?['tipo'=>'plan']:[]))).'"'.($k===$estado?' aria-current="page"':'').'>'.esc($v).'</a>';echo '</nav>';
 echo '<form method="get" class="v6-search">'.hidden('p',$route).hidden('estado',$estado).($historico?hidden('tipo','plan'):'').'<div class="v6-searchbar">'.input('Buscar docente','q','search','placeholder="Nombre, apellido o correo" value="'.esc(adminParam('q')).'"').'<button>Buscar</button><a href="'.esc(urlp($route,['estado'=>$estado]+($historico?['tipo'=>'plan']:[]))).'">Limpiar</a></div></form>';
 $where=[];$params=[];adminBusqueda($where,$params);
 if($estado==='reembolsos')$where[]="EXISTS(SELECT 1 FROM tayta_reembolso f WHERE f.tipo='plan' AND f.entidad=p.id)";elseif($estado!=='todos'){$where[]='p.estado=?';$params[]=$estado==='vencido'?'pendiente':$estado;}
 if($estado==='vencido')$where[]=limitePendiente('p').'<=UTC_TIMESTAMP()';
 if($estado==='pendiente')$where[]=limitePendiente('p').'>UTC_TIMESTAMP()';
 $rows=query('SELECT p.*,u.nombres,u.apellidos,u.correo FROM plan_docente p JOIN usuario u ON u.id=p.usuario_id '.($where?'WHERE '.implode(' AND ',$where):'').' ORDER BY p.id DESC',...$params)->fetchAll();
 if(!$rows)echo '<p>No hay solicitudes para esta búsqueda.</p>';
 else echo '<div class="tayta-table"><table><thead><tr><th>Docente / correo</th><th>Plan / monto</th><th>Acciones e historial</th></tr></thead><tbody>';
 foreach($rows as $r){
  $manual=m5Ready()?one('SELECT periodo,cantidad FROM tayta_pago_manual WHERE plan_id=?',$r['id']):null;try{$tarifa=$manual?['nombre'=>ucfirst($manual['periodo']).' × '.$manual['cantidad'],'importe'=>$r['importe']]:tarifaGuardada($r['importe']);}catch(DomainException $e){$tarifa=['nombre'=>'Plan histórico','importe'=>$r['importe']];}
  echo '<tr><td><strong>'.esc($r['nombres'].' '.$r['apellidos']).'</strong><br>'.esc($r['correo']).'</td><td>PLAN-'.(int)$r['id'].'<br>'.esc($tarifa['nombre']).' · S/ '.esc($r['importe']).'</td><td>';
  if(!$historico&&$estado==='pendiente'){
   echo '<details><summary>Revisar pago</summary>';
   $id=hidden('id',$r['id']).hidden('importe_visto',$r['importe']);
   form('revisar_plan',$id.hidden('decision','aprobado').'<label>Medio verificado<select name="medio"><option>Yape</option><option>Transferencia</option></select></label>'.input('Número de operación del abono recibido','operacion'),'Confirmar pago de S/ '.$tarifa['importe']);
   form('revisar_plan',$id.hidden('decision','observado').input('Motivo de la observación','motivo','text','required maxlength="255"'),'Observar pago');echo '</details>';
  }else echo '<p>'.esc($r['estado']==='aprobado'&&strtotime($r['vence'].' UTC')<=time()?'Plan vencido':($r['motivo']?:($r['vence']?'Fecha de vigencia / límite: '.fecha($r['vence']):$r['estado']))).'</p>';
  accionesCancelar('plan',$r['id'],$r['estado']);mostrarHistorial('plan',$r['id']);echo '</td></tr>';
 }
 if($rows)echo '</tbody></table></div>';
}
