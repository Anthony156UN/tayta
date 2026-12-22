<?php
declare(strict_types=1);

/* The 61-table snapshot remains read-only and closed outside the local lab. */
function migrationMode(): bool { return enabled('TAYTA_MIGRATION_61_QA'); }
function migrationPreflight(): void {
    if (!migrationMode()) return;
    if (env('APP_ENV') !== 'development' || env('DB_HOST') !== '127.0.0.1'
        || env('DB_PORT') !== '33187' || !in_array(env('DB_NAME'), ['tayta_test_funcional61_1912','tayta_test_funcional61_http'], true)
        || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true)
        || !in_array(env('APP_URL'), ['https://localhost:8461','http://127.0.0.1:8961'], true)
        || enabled('GOOGLE_ENABLED') || enabled('PAYMENTS_ENABLED')
        || enabled('PAYMENT_RECORDING_ENABLED') || enabled('TEACHER_PAYOUTS_ENABLED')
        || env('MAIL_TRANSPORT') !== 'disabled') fail(503, 'Ensayo de solo lectura no disponible fuera del laboratorio autorizado.');
}
function migrationLoginAllowed(array $row): bool {
    return !migrationMode() || str_starts_with((string)($row['username'] ?? ''),'qa61_')
        && str_ends_with((string)($row['correo'] ?? ''),'@example.invalid');
}
function migrationPeriodTable(): string { return migrationMode() ? 'v_migracion_periodos_vigentes' : 'periodos_docentes'; }
function migrationScope(string $route): ?string {
    return match($route) {
        'admin_usuarios','admin_usuario'=>'usuarios.ver',
        'admin_clases','admin_lista'=>'clases.ver',
        'admin_operaciones','admin_abono'=>'pagos.ver',
        'admin_registrar','admin_preparaciones'=>'pagos.preparar',
        'admin_devoluciones','admin_caso_dev'=>'devoluciones.revisar',
        'admin_liquidaciones','admin_lote'=>'liquidaciones.revisar',
        'admin_reportes','admin_sanciones'=>'reportes.revisar',
        'admin_exportar'=>'exportar',
        default=>null,
    };
}
function migrationCanAdmin(?array $u, string $route): bool {
    if (!$u || empty($u['admin_nivel']) || !empty($u['admin_temporal'])) return false;
    if ($u['admin_nivel']==='principal') return true;
    if ($route==='admin') return (bool)one('SELECT 1 FROM permisos_administrativos WHERE usuario_id=? LIMIT 1',[$u['id']]);
    $scope=migrationScope($route);
    return $scope!==null && (bool)one('SELECT 1 FROM permisos_administrativos WHERE usuario_id=? AND permiso=?',[$u['id'],$scope]);
}
function migrationRequest(string $route,string $method): void {
    if (!migrationMode()) {
        if (in_array(env('DB_NAME'), ['tayta_test_funcional61_1912','tayta_test_funcional61_http'], true))
            fail(503, 'La base histórica requiere el modo de ensayo de solo lectura.');
        return;
    }
    migrationPreflight();
    if ($method==='POST' && !in_array($route,['login','logout'],true))
        fail(403,'La copia histórica es de solo lectura; no genera movimientos, avisos ni cambios.');
    if (str_starts_with($route,'admin_')||$route==='admin') {
        if (!migrationCanAdmin(user(),$route)) fail(403,'No tienes este permiso administrativo.');
    }
    if (in_array($route,['qr_pago','pago','acceso_clase','google','google_callback','recuperar_clave','restablecer_clave','verificar_correo'],true))
        fail(403,'La copia histórica no inicia operaciones, integra proveedores ni activa clases.');
}
function migrationBadge(): string {
    return '<p class="notice">Historial académico de solo lectura. Las cifras de simulación no son ingresos, cobros ni disponibilidades reales.</p>';
}
function migrationPrivateRoute(string $route, ?array $u): bool {
    if (!migrationMode()) return false;
    if (!in_array($route,['admin','admin_usuario','admin_operaciones','admin_abono','admin_cancelaciones','admin_devoluciones','admin_liquidaciones','admin_preparaciones','admin_registrar','admin_exportar','mis_operaciones','mis_liquidaciones','planes'],true)) return false;
    $u=$u??user();
    $uid=(int)$u['id'];
    if ($route==='admin') {
        $b=migrationBadge().'<div class="grid two">';
        foreach(['admin_usuarios'=>'Usuarios','admin_clases'=>'Clases','admin_operaciones'=>'Operaciones','admin_preparaciones'=>'Preparaciones de pago','admin_devoluciones'=>'Devoluciones','admin_liquidaciones'=>'Liquidaciones','admin_reportes'=>'Reportes','admin_exportar'=>'Exportar historial'] as $r=>$label)
            if(migrationCanAdmin($u,$r))$b.='<article class="card"><h2>'.h($label).'</h2>'.linkTo($r,'Consultar').'</article>';
        page('Administración',$b.'</div>',$u);
        return true;
    }
    if ($route==='admin_usuario') {
        $id=positive(query('id'));$a=one('SELECT id,username,nombres,apellidos,estado FROM usuarios WHERE id=?',[$id])??fail(404,'Usuario no encontrado.');
        $b=migrationBadge().'<article class="card"><h2>'.h($a['nombres'].' '.$a['apellidos']).'</h2><p>'.h('@'.$a['username'].' · '.$a['estado']).'</p>';
        if(migrationCanAdmin($u,'admin_operaciones'))$b.=linkTo('admin_operaciones','Historial de operaciones',['usuario'=>$id]);
        page('Usuario',$b.'</article>',$u);return true;
    }
    if ($route==='planes') {
        $p=rows("SELECT p.inicio_en,p.vence_en,p.estado_integral,c.estado,o.id,o.tipo FROM periodos_docentes p JOIN ciclos_docentes c ON c.id=p.ciclo_id JOIN operaciones o ON o.id=p.operacion_id WHERE c.docente_id=? ORDER BY p.inicio_en DESC,p.id DESC",[$uid]);
        $b=migrationBadge().'<div class="card"><h2>'.(activeTeacher($uid)?'Plan activo':'Sin plan activo').'</h2></div>';
        foreach($p as $x)$b.='<article class="card"><h3>'.h(operationCode('PRO',(int)$x['id'])).'</h3><p>'.h(lima($x['inicio_en']).' — '.lima($x['vence_en'])).'</p><p>'.h($x['estado_integral'].' · '.$x['estado']).'</p></article>';
        page('Mi plan docente',$b,$u);return true;
    }
    if ($route==='admin_abono') {
        $id=positive(query('id'));$x=one("SELECT a.id,a.importe_centimos,a.recibido_en,s.estado,COALESCE(ap.importe_centimos,0) aplicado FROM abonos a LEFT JOIN solicitudes_pago s ON s.id=a.solicitud_id LEFT JOIN (SELECT abono_id,SUM(importe_centimos) importe_centimos FROM aplicaciones_abonos GROUP BY abono_id) ap ON ap.abono_id=a.id WHERE a.id=?",[$id])??fail(404,'Abono no encontrado.');
        $b=migrationBadge().'<article class="card"><h2>Abono #'.h($id).'</h2><p>Simulado: '.h(money($x['importe_centimos'])).'</p><p>Aplicación histórica: '.h(money($x['aplicado'])).'</p><p>'.h($x['estado']??'Sin solicitud').'</p></article>';
        page('Detalle del abono',$b,$u);return true;
    }
    $page=listPage();$offset=($page-1)*20;$params=[];$b=migrationBadge();
    if ($route==='admin_cancelaciones') {
        if(!migrationCanAdmin($u,'admin_devoluciones'))fail(403,'No tienes este permiso administrativo.');
        $list=rows("SELECT id,estado,creado_en fecha FROM cancelaciones ORDER BY id DESC LIMIT 21 OFFSET $offset");$title='Cancelaciones';
    } elseif ($route==='admin_devoluciones') {
        $list=rows("SELECT id,estado,solicitado_en fecha FROM casos_devolucion ORDER BY id DESC LIMIT 21 OFFSET $offset");$title='Expedientes de devolución';
    } elseif ($route==='admin_preparaciones'||$route==='admin_registrar') {
        $list=rows("SELECT id,estado,creado_en fecha FROM preparaciones_pago ORDER BY id DESC LIMIT 21 OFFSET $offset");$title='Preparaciones de pago';
    } elseif ($route==='admin_liquidaciones') {
        $list=rows("SELECT id,estado,neto_centimos importe,creado_en fecha FROM lotes_liquidacion ORDER BY id DESC LIMIT 21 OFFSET $offset");$title='Liquidaciones';
    } else {
        $where=['1=1'];$own=$route==='mis_operaciones'||$route==='mis_liquidaciones';
        if($own){$where[]='usuario_id=?';$params[]=$uid;}
        if($route==='mis_liquidaciones')$where[]="tipo='LIQ'";
        if(!$own && query('usuario')!==''){$where[]='usuario_id=?';$params[]=positive(query('usuario'));}
        $type=choice(query('tipo'),['ALU','PRO','DEV','LIQ'],'tipo');
        if($type!==''){$where[]='tipo=?';$params[]=$type;}
        $q=bounded(query('q'),0,100,'búsqueda');
        if($q!==''){$where[]="codigo LIKE ? ESCAPE '!'";$params[]=searchLike($q);}
        if($route==='admin_exportar'){
            // No personal names, bank references, recipient data or formula-capable cells.
            header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="tayta-historial-academico.csv"');
            $f=fopen('php://output','wb');fputcsv($f,['codigo','tipo','centimos_simulados','precisa_conciliacion','fecha_utc','clasificacion'],',','"','');
            foreach(rows('SELECT codigo,tipo,importe,pendiente,fecha FROM v_migracion_historial_economico WHERE '.implode(' AND ',$where).' ORDER BY id DESC LIMIT 5000',$params) as $x)
                fputcsv($f,[$x['codigo'],$x['tipo'],$x['importe'],$x['pendiente'],$x['fecha'],'academico_no_real'],',','"','');
            fclose($f);return true;
        }
        $list=rows('SELECT id,codigo,tipo,importe,fecha,pendiente FROM v_migracion_historial_economico WHERE '.implode(' AND ',$where)." ORDER BY id DESC LIMIT 21 OFFSET $offset",$params);
        $title=match($route){'mis_operaciones'=>'Mis operaciones','mis_liquidaciones'=>'Mis liquidaciones',default=>'Operaciones'};
        if ($route==='mis_operaciones') {
            $abonos=rows("SELECT a.id,a.importe_centimos,COALESCE(ap.importe_centimos,0) aplicado FROM abonos a LEFT JOIN (SELECT abono_id,SUM(importe_centimos) importe_centimos FROM aplicaciones_abonos GROUP BY abono_id) ap ON ap.abono_id=a.id WHERE a.usuario_id=? ORDER BY a.id DESC LIMIT 20",[$uid]);
            if($abonos){$b.='<section class="card"><h2>Abonos registrados</h2>';foreach($abonos as $a)$b.='<p>Abono #'.h($a['id']).' · registrado '.h(money($a['importe_centimos'])).' · aplicación '.h(money($a['aplicado'])).'</p>';$b.='</section>';}
            $cases=rows('SELECT id,estado,solicitado_en FROM casos_devolucion WHERE usuario_id=? ORDER BY id DESC LIMIT 20',[$uid]);
            if($cases){$b.='<section class="card"><h2>Expedientes de devolución</h2>';foreach($cases as $c)$b.='<p>Expediente #'.h($c['id']).' · '.h($c['estado'].' · '.lima($c['solicitado_en'])).'</p>';$b.='</section>';}
        }
        if(!$own && migrationCanAdmin($u,'admin_exportar'))$b.=linkTo('admin_exportar','Exportar historial académico');
    }
    foreach(array_slice($list,0,20) as $x){
        $b.='<article class="card"><h2>'.h($x['codigo']??('#'.$x['id'])).'</h2>';
        if(isset($x['importe']))$b.='<p class="price">'.h(money($x['importe'])).'</p>';
        if(!empty($x['pendiente']))$b.='<p>Por conciliar: no se calcula un importe faltante.</p>';
        if(isset($x['estado']))$b.='<p>'.h($x['estado']).'</p>';
        if(isset($x['fecha']))$b.='<p>'.h(lima($x['fecha'])).'</p>';
        $b.='</article>';
    }
    if(!$list)$b.='<div class="card empty">No hay registros con estos filtros.</div>';
    $f=['q'=>query('q'),'tipo'=>query('tipo'),'usuario'=>query('usuario')];
    page($title,$b.pager($route,$page,count($list)>20,$f),$u);
    return true;
}