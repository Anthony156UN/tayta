<?php
// MVP03: preparacion segura. No existe una ruta que confirme pagos desde el navegador.
if (!function_exists('urlp')) { http_response_code(404); exit; }
function mvp3Listo(): bool {
 static $ready=null;
 if($ready!==null)return $ready;
 try { query('SELECT periodo,normal,promocional,promocion FROM tayta_plan_precio LIMIT 1'); query('SELECT id FROM tayta_precio_historial LIMIT 1'); query('SELECT id FROM tayta_pago LIMIT 1'); return $ready=true; }
 catch(Throwable $e){error_log('TAYTA MVP03: migracion no disponible');return $ready=false;}
}
function mvp3Centimos(string $valor): int {
 $valor=trim($valor);
 if(!preg_match('/^[0-9]{1,7}(?:\.[0-9]{1,2})?$/D',$valor))throw new DomainException('Indica un importe válido con hasta dos decimales.');
 $p=explode('.',$valor);$n=(int)$p[0]*100+(int)str_pad($p[1]??'',2,'0');
 if($n<=0)throw new DomainException('El importe debe ser mayor a cero.');return $n;
}
function mvp3Decimal(int $n): string {return intdiv($n,100).'.'.str_pad((string)($n%100),2,'0',STR_PAD_LEFT);}
function mvp3Ofertas(): array {
 $base=['mensual'=>['nombre'=>'Mensual','meses'=>1,'normal'=>'15.00','promocional'=>null,'promocion'=>0], 'anual'=>['nombre'=>'Anual','meses'=>12,'normal'=>'162.00','promocional'=>null,'promocion'=>0]];
 if(mvp3Listo())foreach(query('SELECT periodo,normal,promocional,promocion FROM tayta_plan_precio')->fetchAll() as $r){if(isset($base[$r['periodo']]))$base[$r['periodo']]=array_replace($base[$r['periodo']],$r);}
 foreach($base as &$r){$r['oferta']=!empty($r['promocion'])&&$r['promocional']!==null&&(float)$r['promocional']>0&&(float)$r['promocional']<(float)$r['normal'];$r['importe']=$r['oferta']?$r['promocional']:$r['normal'];}unset($r);return $base;
}
function mvp3GuardarPrecio(): void {
 need(3);if(!mvp3Listo())throw new DomainException('Instala primero la actualización de precios.');
 $periodo=field('periodo');if(!in_array($periodo,['mensual','anual'],true))throw new DomainException('Plan inválido.');
 $normal=mvp3Centimos(field('normal'));$activar=field('promocion')==='1';$raw=trim(field('promocional'));$promo=$raw===''?null:mvp3Centimos($raw);
 if($promo!==null&&$promo>=$normal)throw new DomainException('El precio promocional debe ser menor al precio normal.');
 if($activar&&$promo===null)throw new DomainException('Indica el precio promocional.');
 $d=database();$d->beginTransaction();
 $old=one('SELECT normal,promocional,promocion FROM tayta_plan_precio WHERE periodo=? FOR UPDATE',$periodo);
 if(!$old)throw new DomainException('Falta el registro del plan.');
 $nuevo=['normal'=>mvp3Decimal($normal),'promocional'=>$promo===null?null:mvp3Decimal($promo),'promocion'=>$activar?1:0];
 query('UPDATE tayta_plan_precio SET normal=?,promocional=?,promocion=?,actualizado=UTC_TIMESTAMP(),actualizado_por=? WHERE periodo=?',$nuevo['normal'],$nuevo['promocional'],$nuevo['promocion'],uid(),$periodo);
 query('INSERT INTO tayta_precio_historial(periodo,anterior,nuevo,admin_id,creado) VALUES(?,?,?,?,UTC_TIMESTAMP())',$periodo,json_encode($old,JSON_THROW_ON_ERROR),json_encode($nuevo,JSON_THROW_ON_ERROR),uid());$d->commit();go('mvp_pagos',['ok'=>1]);
}
function mvp3AvisoPago(): void {
 echo '<p role="status"><strong>Pagos deshabilitados.</strong> No transfieras dinero. El sistema no creará una solicitud nueva hasta habilitar un entorno de prueba autorizado.</p>';
}
function mvp3PrecioHtml(array $t): string {
 return ($t['oferta']?'<del>S/ '.esc($t['normal']).'</del> &nbsp; ':'').'<strong>S/ '.esc($t['importe']).'</strong>';
}
function mvp3Nav(string $page): void {
 $items=['mvp_admin'=>'Resumen','mvp_usuarios'=>'Usuarios','m5_admin_pagos'=>'Pagos','m5_profesores'=>'Profesores','m5_reportes'=>'Reportes','mvp_pagos'=>'Configuración','mvp_historial'=>'Historial'];
 echo '<style>.mvp3-nav{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 22px}.mvp3-nav a{border:1px solid #ddcbd0;border-radius:9px;padding:10px 14px;color:#500d19;text-decoration:none;font-weight:600}.mvp3-nav a[aria-current]{background:#6f2439;color:#fff}.mvp3-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,230px),1fr));gap:12px}.mvp3-card{border:1px solid #ddcbd0;background:#fff;border-radius:12px;padding:16px;overflow-wrap:anywhere;color:#30252a}.mvp3-card h3{margin:0 0 8px}.mvp3-amount{font-size:1.65rem;color:#500d19;font-weight:700}.mvp3-muted{color:#62555a}.mvp3-card form{margin-top:12px}.mvp3-card del{color:#73656a}</style><nav class="mvp3-nav" aria-label="Administración">';
 foreach($items as $k=>$v)echo '<a href="'.esc(urlp($k)).'"'.($page===$k?' aria-current="page"':'').'>'.esc($v).'</a>';echo '</nav>';
}
function mvp3Resumen(): void {
 need(3);
 $items=[['Alumnos',"SELECT COUNT(*) n FROM usuario_rol WHERE rol_id=1"],['Profesores registrados',"SELECT COUNT(*) n FROM usuario_rol WHERE rol_id=2"],['Próximas clases publicadas',"SELECT COUNT(*) n FROM sesion s JOIN taller t ON t.id=s.taller_id WHERE t.publicado=1 AND s.inicio>UTC_TIMESTAMP() AND ".condicionVigenciaTaller()]];
 echo '<h2>Resumen general</h2><div class="mvp3-grid">';foreach($items as [$label,$sql])echo '<section class="mvp3-card"><h3>'.esc($label).'</h3><div class="mvp3-amount">'.(int)(one($sql)['n']??0).'</div></section>';
 $reportes=mvpReportesListos()?(int)(one("SELECT COUNT(*) n FROM tayta_reporte_profesor WHERE estado='pendiente'")['n']??0):null;
 $inc=m5Ready()?(int)(one("SELECT COUNT(*) n FROM tayta_pago_manual p LEFT JOIN tayta_m5_devolucion d ON d.pago_id=p.id WHERE p.estado='revision' AND d.devuelto IS NULL")['n']??0):null;
 echo '<section class="mvp3-card"><h3>Reportes pendientes</h3><div class="mvp3-amount">'.($reportes===null?'—':$reportes).'</div><a href="'.esc(urlp('m5_reportes')).'">Revisar reportes</a></section><section class="mvp3-card"><h3>Pagos por verificar</h3><div class="mvp3-amount">'.($inc===null?'—':$inc).'</div><a href="'.esc(urlp('m5_admin_pagos')).'">Ver pagos</a></section></div><section class="mvp3-card"><h3>Pagos anteriores</h3><p>Los abonos que se hicieron antes de esta actualización se conservan. Si existe un abono pendiente de conciliar, revísalo en el historial.</p><a href="'.esc(urlp('mvp_historial')).'">Consultar historial</a></section>';
}
function mvp3Pagos(): void {
 need(3);echo '<h2>Pagos y precios</h2><section class="mvp3-card"><h3>Yape manual</h3><p>Modo actual: '.esc(m5Mode()).'. Los pagos reales requieren autorización explícita y verificación del abono en Yape. No hay pasarela automática.</p></section>';
 if(!mvp3Listo()){echo '<p role="alert">Falta ejecutar la migración 02-pagos-mvp03.sql.</p>';return;}
 echo '<div class="mvp3-grid">';foreach(mvp3Ofertas() as $periodo=>$t){echo '<section class="mvp3-card"><h3>Plan '.esc($t['nombre']).'</h3><div class="mvp3-amount">'.mvp3PrecioHtml($t).'</div><p>Vigencia: '.m5Days($periodo,1).' días. Los abonos anteriores mantienen el importe original.</p>';
 form('mvp3_precio',hidden('periodo',$periodo).input('Precio normal (S/)','normal','number','required min="0.01" max="9999999.99" step="0.01" value="'.esc($t['normal']).'"').input('Precio promocional (opcional)','promocional','number','min="0.01" max="9999999.99" step="0.01" value="'.esc($t['promocional']??'').'"').'<label><input type="checkbox" name="promocion" value="1" '.($t['oferta']?'checked':'').'> Activar promoción (precio anterior real)</label>','Guardar precio');echo '</section>';}
 echo '</div><section class="mvp3-card"><h3>Incidencias de pagos</h3>';
 $rows=query("SELECT referencia,tipo,importe_centimos,incidencia,creado FROM tayta_pago WHERE estado='incidencia' ORDER BY id DESC LIMIT 50")->fetchAll();
 if(!$rows)echo '<p>No hay incidencias de la futura pasarela.</p>';foreach($rows as $r)echo '<article><strong>'.esc($r['referencia']).'</strong><p>'.esc($r['tipo']).' · S/ '.esc(mvp3Decimal((int)$r['importe_centimos'])).'</p><p>'.esc($r['incidencia']??'Requiere conciliación').'</p></article>';echo '</section>';
}
function mvp3Historial(): void {
 need(3);echo '<h2>Historial</h2><p><a href="'.esc(urlp('m5_admin_pagos')).'">Consultar pagos MVP05 confirmados</a></p><section class="mvp3-card"><h3>Operaciones anteriores a Yape automático</h3><p>Usar únicamente para conciliar abonos antiguos que realmente se hayan recibido, gestionar accesos o devoluciones. No registrar operaciones ficticias.</p><p><a href="'.esc(urlp('planes')).'">Planes anteriores y abonos pendientes</a></p><p><a href="'.esc(urlp('dashboard',['legacy'=>1])).'">Reservas anteriores y comprobantes</a></p><p><a href="'.esc(urlp('historial')).'">Historial y reembolsos anteriores</a></p><p><a href="'.esc(urlp('control')).'">Control de ingreso anterior</a></p></section>';
 if(!mvp3Listo())return;
 echo '<section class="mvp3-card"><h3>Transacciones de la futura pasarela</h3>';
 $rows=query('SELECT referencia,tipo,periodo,importe_centimos,estado,proveedor_id,creado FROM tayta_pago ORDER BY id DESC LIMIT 100')->fetchAll();
 if(!$rows)echo '<p>Todavía no hay transacciones de Culqi.</p>';foreach($rows as $r)echo '<article><strong>'.esc($r['referencia']).'</strong><p>'.esc($r['tipo'].' '.($r['periodo']??'')).' · S/ '.esc(mvp3Decimal((int)$r['importe_centimos'])).' · '.esc($r['estado']).'</p><p>'.esc($r['proveedor_id']??'Sin identificador').'</p></article>';echo '</section><section class="mvp3-card"><h3>Cambios de precios</h3>';
 $rows=query('SELECT h.*,u.nombres,u.apellidos FROM tayta_precio_historial h LEFT JOIN usuario u ON u.id=h.admin_id ORDER BY h.id DESC LIMIT 100')->fetchAll();if(!$rows)echo '<p>Sin cambios registrados.</p>';foreach($rows as $r){$a=json_decode($r['anterior'],true)?:[];$n=json_decode($r['nuevo'],true)?:[];echo '<article><strong>'.esc($r['periodo']).' · '.esc(trim(($r['nombres']??'').' '.($r['apellidos']??''))).'</strong><p>Antes: S/ '.esc($a['normal']??'—').' / promoción '.esc(!empty($a['promocion'])?($a['promocional']??'—'):'inactiva').'</p><p>Después: S/ '.esc($n['normal']??'—').' / promoción '.esc(!empty($n['promocion'])?($n['promocional']??'—'):'inactiva').'</p><small>'.esc(fecha($r['creado'])).'</small></article>';}echo '</section>';
}
