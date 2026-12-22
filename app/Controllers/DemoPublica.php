<?php
declare(strict_types=1);

function demoPracticeInitial(): array {
    return [
        'role' => 'inicio',
        'teacher' => false,
        'learner' => false,
        'plan' => null,
        'planStatus' => 'none',
        'class' => false,
        'enrollment' => 'none',
        'attendance' => false,
        'stars' => 0,
    ];
}

/** Pure, isolated practice state machine; no persistent records or real operations. */
function demoPracticeTransition(array $s, string $action, array $p = []): array {
    if ($action === 'reset') return demoPracticeInitial();

    foreach (demoPracticeInitial() as $key => $default) {
        if (!array_key_exists($key, $s)) throw new DomainException('La práctica debe reiniciarse.');
    }
    $validRole = in_array($s['role'], ['inicio', 'profesor', 'alumno', 'admin'], true);
    $validStatus = in_array($s['planStatus'], ['none', 'pending', 'approved'], true)
        && in_array($s['enrollment'], ['none', 'pending', 'approved'], true);
    if (!$validRole || !$validStatus || !in_array($s['plan'], [null, 'mensual', 'anual'], true)
        || !is_bool($s['teacher']) || !is_bool($s['learner']) || !is_bool($s['class']) || !is_bool($s['attendance'])
        || !is_int($s['stars']) || $s['stars'] < 0 || $s['stars'] > 5
        || ($s['role'] === 'profesor' && !$s['teacher']) || ($s['role'] === 'alumno' && !$s['learner'])
        || ($s['plan'] !== null && !$s['teacher']) || ($s['planStatus'] !== 'none' && $s['plan'] === null)
        || ($s['class'] && $s['planStatus'] !== 'approved')
        || ($s['enrollment'] !== 'none' && (!$s['learner'] || !$s['class']))
        || ($s['attendance'] && $s['enrollment'] !== 'approved') || ($s['stars'] !== 0 && !$s['attendance'])) {
        throw new DomainException('La práctica debe reiniciarse.');
    }

    switch ($action) {
        case 'teacher':
            $s['role'] = 'profesor';
            $s['teacher'] = true;
            break;
        case 'learner':
            $s['role'] = 'alumno';
            $s['learner'] = true;
            break;
        case 'admin':
            $s['role'] = 'admin';
            break;
        case 'monthly':
        case 'annual':
            if ($s['role'] !== 'profesor' || $s['planStatus'] !== 'none') throw new DomainException('Elige el plan desde Profesor, antes de enviarlo.');
            $s['plan'] = $action === 'monthly' ? 'mensual' : 'anual';
            break;
        case 'submit_plan':
            if ($s['role'] !== 'profesor' || $s['plan'] === null || $s['planStatus'] !== 'none') throw new DomainException('Elige un plan de práctica antes de enviar su comprobante.');
            $s['planStatus'] = 'pending';
            break;
        case 'approve_plan':
            if ($s['role'] !== 'admin' || $s['planStatus'] !== 'pending') throw new DomainException('No hay un plan pendiente para aprobar.');
            $s['planStatus'] = 'approved';
            break;
        case 'publish':
            if ($s['role'] !== 'profesor' || $s['planStatus'] !== 'approved' || $s['class']) throw new DomainException('La clase requiere un plan aprobado y se publica una sola vez.');
            $s['class'] = true;
            break;
        case 'submit_enrollment':
            if ($s['role'] !== 'alumno' || !$s['class'] || $s['enrollment'] !== 'none') throw new DomainException('No hay una clase disponible para una nueva inscripción.');
            $s['enrollment'] = 'pending';
            break;
        case 'approve_enrollment':
            if ($s['role'] !== 'admin' || $s['enrollment'] !== 'pending') throw new DomainException('No hay una inscripción pendiente para aprobar.');
            $s['enrollment'] = 'approved';
            break;
        case 'attend':
            if ($s['role'] !== 'profesor' || $s['enrollment'] !== 'approved' || $s['attendance']) throw new DomainException('Solo Profesor registra una vez la asistencia de una inscripción aprobada.');
            $s['attendance'] = true;
            break;
        case 'rate':
            $stars = $p['stars'] ?? null;
            if ($s['role'] !== 'alumno' || !$s['attendance'] || $s['stars'] !== 0 || !in_array($stars, [1,2,3,4,5,'1','2','3','4','5'], true)) {
                throw new DomainException('Solo Alumno puede valorar una vez, con 1 a 5 estrellas y después de la asistencia.');
            }
            $s['stars'] = (int)$stars;
            break;
        default:
            throw new DomainException('Acción de práctica no disponible.');
    }

    return $s;
}

function demoPracticeAction(string $action,string $label,string $style='btn',string $fields=''):string{
 return '<form method="post" action="?r=demo_academica">'.tokenField().hidden('accion',$action).$fields.'<button type="submit" class="'.h($style).'">'.h($label).'</button></form>';
}
function demoPracticeGmail(string $ref,string $sum):string{
 return 'https://mail.google.com/mail/?'.http_build_query(['view'=>'cm','fs'=>'1','to'=>'practica-tayta@example.invalid','su'=>'TAYTA · Comprobante ficticio '.$ref,'body'=>"Práctica académica TAYTA\nReferencia: ".$ref."\nImporte de referencia: ".$sum."\nNo se realizó ninguna transferencia."],'','&',PHP_QUERY_RFC3986);
}
function demoPracticePayment(string $ref,string $amount,string $action):string{
 $qr='data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 29 29" shape-rendering="crispEdges"><path fill="#fff" d="M0 0h29v29H0z"/><path d="M4 4h1v1h-1zM5 4h1v1h-1zM6 4h1v1h-1zM7 4h1v1h-1zM8 4h1v1h-1zM9 4h1v1h-1zM10 4h1v1h-1zM14 4h1v1h-1zM16 4h1v1h-1zM18 4h1v1h-1zM19 4h1v1h-1zM20 4h1v1h-1zM21 4h1v1h-1zM22 4h1v1h-1zM23 4h1v1h-1zM24 4h1v1h-1zM4 5h1v1h-1zM10 5h1v1h-1zM16 5h1v1h-1zM18 5h1v1h-1zM24 5h1v1h-1zM4 6h1v1h-1zM6 6h1v1h-1zM7 6h1v1h-1zM8 6h1v1h-1zM10 6h1v1h-1zM12 6h1v1h-1zM14 6h1v1h-1zM18 6h1v1h-1zM20 6h1v1h-1zM21 6h1v1h-1zM22 6h1v1h-1zM24 6h1v1h-1zM4 7h1v1h-1zM6 7h1v1h-1zM7 7h1v1h-1zM8 7h1v1h-1zM10 7h1v1h-1zM16 7h1v1h-1zM18 7h1v1h-1zM20 7h1v1h-1zM21 7h1v1h-1zM22 7h1v1h-1zM24 7h1v1h-1zM4 8h1v1h-1zM6 8h1v1h-1zM7 8h1v1h-1zM8 8h1v1h-1zM10 8h1v1h-1zM13 8h1v1h-1zM16 8h1v1h-1zM18 8h1v1h-1zM20 8h1v1h-1zM21 8h1v1h-1zM22 8h1v1h-1zM24 8h1v1h-1zM4 9h1v1h-1zM10 9h1v1h-1zM13 9h1v1h-1zM14 9h1v1h-1zM15 9h1v1h-1zM18 9h1v1h-1zM24 9h1v1h-1zM4 10h1v1h-1zM5 10h1v1h-1zM6 10h1v1h-1zM7 10h1v1h-1zM8 10h1v1h-1zM9 10h1v1h-1zM10 10h1v1h-1zM12 10h1v1h-1zM14 10h1v1h-1zM16 10h1v1h-1zM18 10h1v1h-1zM19 10h1v1h-1zM20 10h1v1h-1zM21 10h1v1h-1zM22 10h1v1h-1zM23 10h1v1h-1zM24 10h1v1h-1zM12 11h1v1h-1zM14 11h1v1h-1zM15 11h1v1h-1zM4 12h1v1h-1zM5 12h1v1h-1zM6 12h1v1h-1zM8 12h1v1h-1zM9 12h1v1h-1zM10 12h1v1h-1zM11 12h1v1h-1zM12 12h1v1h-1zM14 12h1v1h-1zM16 12h1v1h-1zM17 12h1v1h-1zM18 12h1v1h-1zM22 12h1v1h-1zM7 13h1v1h-1zM9 13h1v1h-1zM11 13h1v1h-1zM13 13h1v1h-1zM15 13h1v1h-1zM18 13h1v1h-1zM19 13h1v1h-1zM22 13h1v1h-1zM24 13h1v1h-1zM6 14h1v1h-1zM7 14h1v1h-1zM9 14h1v1h-1zM10 14h1v1h-1zM11 14h1v1h-1zM13 14h1v1h-1zM16 14h1v1h-1zM19 14h1v1h-1zM22 14h1v1h-1zM24 14h1v1h-1zM4 15h1v1h-1zM8 15h1v1h-1zM9 15h1v1h-1zM12 15h1v1h-1zM13 15h1v1h-1zM15 15h1v1h-1zM16 15h1v1h-1zM17 15h1v1h-1zM19 15h1v1h-1zM20 15h1v1h-1zM21 15h1v1h-1zM23 15h1v1h-1zM24 15h1v1h-1zM4 16h1v1h-1zM5 16h1v1h-1zM9 16h1v1h-1zM10 16h1v1h-1zM11 16h1v1h-1zM13 16h1v1h-1zM15 16h1v1h-1zM16 16h1v1h-1zM18 16h1v1h-1zM19 16h1v1h-1zM20 16h1v1h-1zM24 16h1v1h-1zM12 17h1v1h-1zM13 17h1v1h-1zM14 17h1v1h-1zM15 17h1v1h-1zM16 17h1v1h-1zM18 17h1v1h-1zM20 17h1v1h-1zM22 17h1v1h-1zM4 18h1v1h-1zM5 18h1v1h-1zM6 18h1v1h-1zM7 18h1v1h-1zM8 18h1v1h-1zM9 18h1v1h-1zM10 18h1v1h-1zM12 18h1v1h-1zM16 18h1v1h-1zM17 18h1v1h-1zM18 18h1v1h-1zM19 18h1v1h-1zM23 18h1v1h-1zM4 19h1v1h-1zM10 19h1v1h-1zM12 19h1v1h-1zM14 19h1v1h-1zM17 19h1v1h-1zM20 19h1v1h-1zM4 20h1v1h-1zM6 20h1v1h-1zM7 20h1v1h-1zM8 20h1v1h-1zM10 20h1v1h-1zM12 20h1v1h-1zM13 20h1v1h-1zM14 20h1v1h-1zM15 20h1v1h-1zM18 20h1v1h-1zM21 20h1v1h-1zM4 21h1v1h-1zM6 21h1v1h-1zM7 21h1v1h-1zM8 21h1v1h-1zM10 21h1v1h-1zM14 21h1v1h-1zM20 21h1v1h-1zM21 21h1v1h-1zM22 21h1v1h-1zM23 21h1v1h-1zM4 22h1v1h-1zM6 22h1v1h-1zM7 22h1v1h-1zM8 22h1v1h-1zM10 22h1v1h-1zM12 22h1v1h-1zM13 22h1v1h-1zM17 22h1v1h-1zM21 22h1v1h-1zM22 22h1v1h-1zM24 22h1v1h-1zM4 23h1v1h-1zM10 23h1v1h-1zM12 23h1v1h-1zM13 23h1v1h-1zM15 23h1v1h-1zM16 23h1v1h-1zM17 23h1v1h-1zM19 23h1v1h-1zM20 23h1v1h-1zM21 23h1v1h-1zM22 23h1v1h-1zM23 23h1v1h-1zM24 23h1v1h-1zM4 24h1v1h-1zM5 24h1v1h-1zM6 24h1v1h-1zM7 24h1v1h-1zM8 24h1v1h-1zM9 24h1v1h-1zM10 24h1v1h-1zM12 24h1v1h-1zM14 24h1v1h-1zM15 24h1v1h-1zM16 24h1v1h-1zM17 24h1v1h-1zM20 24h1v1h-1zM21 24h1v1h-1zM22 24h1v1h-1zM24 24h1v1h-1z"/></svg>');
 return '<section class="card narrow"><h2>Yape · práctica</h2><img width="148" height="148" src="'.h($qr).'" alt="QR no cobrable: TAYTA DEMO SIN PAGO"><p><strong>'.h($amount).'</strong> de referencia · <strong>S/0.00 recibido</strong>.</p><div class="row actions">'.demoPracticeAction($action,'Generar comprobante ficticio','btn primary').'<a class="btn" target="_blank" rel="noopener noreferrer" href="'.h(demoPracticeGmail($ref,$amount)).'">Abrir borrador de Gmail</a></div></section>';
}
function demoPracticePlacement(string $role):string{
 return match($role){'profesor'=>'quiero_ensenar','alumno'=>'explorar_publico',default=>'inicio'};
}
function demoPracticeStored():array{
 $stored=$_SESSION['tayta_demo_publica_academica']??null;
 return is_array($stored)&&is_int($stored['expires']??null)&&$stored['expires']>time()&&is_array($stored['state']??null)?$stored['state']:demoPracticeInitial();
}
function demoPracticeValid():bool{return presentationRequested()&&presentationConfigValid();}
function demoPracticeForward(array $s):never{
 header('Location: ?r='.demoPracticePlacement($s['role']).'&practica=1#practica-tayta',true,303);
 exit;
}
function demoPracticeDispatch(string $method):void{
 if(!demoPracticeValid())fail(404,'La práctica académica no está disponible.');
 $key='tayta_demo_publica_academica';$noticeKey=$key.'_notice';$s=demoPracticeStored();
 if($method==='POST'){
  postGuard();$action=field('accion');
  try{
   $s=demoPracticeTransition($s,$action,['stars'=>field('stars')]);
   $_SESSION[$key]=['expires'=>time()+3600,'state'=>$s];
   $_SESSION[$noticeKey]=$action==='reset'?'Se reinició solo esta práctica.':'Paso de práctica guardado.';
  }catch(DomainException $e){$_SESSION[$noticeKey]='No se puede realizar ese paso todavía. Revisa el estado de la práctica.';}
 }
 demoPracticeForward($s);
}
function demoPracticeSection(string $route,?array $u):string{
 $entry=['inicio'=>'Iniciar práctica','explorar_publico'=>'Practicar como alumno','quiero_ensenar'=>'Practicar como docente'];
 if($u!==null||!isset($entry[$route])||!demoPracticeValid())return '';
 if(query('practica')!=='1')return '<section class="public-section"><a class="btn" href="?r='.h($route).'&amp;practica=1#practica-tayta">'.h($entry[$route]).'</a></section>';
 $s=demoPracticeStored();
 $noticeKey='tayta_demo_publica_academica_notice';
 $notice=$_SESSION[$noticeKey]??'';unset($_SESSION[$noticeKey]);
 if(demoPracticePlacement($s['role'])!==$route)$s['role']='inicio';
 $role=$s['role'];$labels=['inicio'=>'Inicio','profesor'=>'Profesor de práctica','alumno'=>'Alumno de práctica','admin'=>'Administración simulada'];
 $plans=['mensual'=>'S/15.00','anual'=>'S/162.00'];$plan=$s['plan']??null;$price=$plan===null?'':$plans[$plan];
 $b='<section class="card"><h2>Prueba TAYTA</h2><p>Perfiles ficticios, sin datos personales ni transferencias. Solo este navegador conserva tu práctica durante una hora desde la última acción.</p><div class="row actions">'
 .demoPracticeAction('teacher',$s['teacher']?'Ir a mi perfil docente de práctica':'Crear profesor de práctica',$role==='profesor'?'btn primary':'btn')
 .demoPracticeAction('learner',$s['learner']?'Ir a mi perfil de alumno de práctica':'Crear alumno de práctica',$role==='alumno'?'btn primary':'btn')
 .demoPracticeAction('admin','Abrir administración simulada',$role==='admin'?'btn primary':'btn')
 .demoPracticeAction('reset','Reiniciar mi práctica','btn').'</div></section>';
 if($notice!=='')$b.='<p class="notice" role="status">'.h($notice).'</p>';
 $b.='<section class="card"><h2>'.h($labels[$role]).'</h2><p><strong>Recorrido:</strong> elige un plan como profesor, apruébalo como administrador, publica la clase, inscríbete como alumno, aprueba la inscripción, registra asistencia y vuelve como alumno para valorar.</p></section>';
 if($role==='profesor'){
  $b.='<div class="grid two"><section class="card"><h3>Plan mensual</h3><strong class="price">S/15.00</strong><p>30 días · Publicación de clases y gestión de asistencia.</p>'.($s['planStatus']==='none'?demoPracticeAction('monthly','Elegir plan mensual'):'').'</section><section class="card"><h3>Plan anual</h3><strong class="price">S/162.00</strong><p>365 días · Los mismos beneficios durante un año.</p>'.($s['planStatus']==='none'?demoPracticeAction('annual','Elegir plan anual'):'').'</section></div>';
  if($plan&&$s['planStatus']==='none')$b.=demoPracticePayment('DEMO-PRO',$price,'submit_plan');
  if($s['planStatus']==='pending')$b.='<p class="notice">Comprobante ficticio DEMO-PRO · pendiente de aprobación manual.</p>';
  if($s['planStatus']==='approved'){
   $b.='<section class="card"><h3>Plan docente aprobado · práctica</h3>';
   $b.=!$s['class']?demoPracticeAction('publish','Publicar clase ficticia de dibujo','btn primary'):'<p>Clase de dibujo publicada en esta práctica.</p>';
   if($s['enrollment']==='approved'&&!$s['attendance'])$b.=demoPracticeAction('attend','Marcar asistencia y finalizar la clase','btn primary');
   if($s['attendance'])$b.='<p>Asistencia registrada y clase finalizada.</p>';
   if($s['stars'])$b.='<p>Valoración recibida: '.h((string)$s['stars']).' de 5 estrellas.</p>';
   $b.='</section>';
  }
 }elseif($role==='alumno'){
  if(!$s['class'])$b.='<p class="notice">Aún no hay clases en tu práctica. Publica una desde el perfil docente.</p>';
  else{
   $b.='<section class="card"><h3>Clase ficticia de dibujo</h3><p>Sesión de práctica · S/12.00 de referencia.</p></section>';
   if($s['enrollment']==='none')$b.=demoPracticePayment('DEMO-ALU','S/12.00','submit_enrollment');
   if($s['enrollment']==='pending')$b.='<p class="notice">Comprobante ficticio DEMO-ALU · pendiente de aprobación manual.</p>';
   if($s['enrollment']==='approved')$b.='<p class="notice">Inscripción aprobada'.($s['attendance']?' · Asistencia registrada, clase finalizada.':'.').'</p>';
   if($s['attendance']&&!$s['stars'])$b.='<section class="card"><h3>Valora al profesor</h3>'.demoPracticeAction('rate','Guardar valoración','btn primary','<label>Estrellas <select name="stars" required><option value="">Selecciona</option><option value="1">1</option><option value="2">2</option><option value="3">3</option><option value="4">4</option><option value="5">5</option></select></label>').'</section>';
   if($s['stars'])$b.='<p class="notice">Registraste '.h((string)$s['stars']).' de 5 estrellas.</p>';
  }
 }elseif($role==='admin'){
  $b.='<section class="card"><h3>Comprobantes de esta práctica</h3>';
  if($s['planStatus']==='pending')$b.='<p>DEMO-PRO · Plan '.h((string)$plan).' · '.h($price).'</p>'.demoPracticeAction('approve_plan','Confirmar plan de práctica','btn primary');
  if($s['enrollment']==='pending')$b.='<p>DEMO-ALU · Clase de dibujo · S/12.00 de referencia</p>'.demoPracticeAction('approve_enrollment','Confirmar inscripción de práctica','btn primary');
  if($s['planStatus']==='approved')$b.='<p>Plan docente aprobado.</p>';
  if($s['enrollment']==='approved')$b.='<p>Inscripción aprobada.</p>';
  if($s['planStatus']==='none'&&$s['enrollment']==='none')$b.='<p>No hay comprobantes todavía.</p>';
  $b.='</section>';
 }
 return '<section id="practica-tayta" class="public-section" aria-label="Práctica académica">'.$b.'</section>';
}
