<?php
declare(strict_types=1);

const PRESENTATION_DB='tayta_academic_present07';
const PRESENTATION_LOCAL_DB='tayta_test_presentacion_host07';
const PRESENTATION_HOST='tayta.alwaysdata.net';
const PRESENTATION_REQUIRED_USERS=['tayta_presenta_alumno'=>'inicio','tayta_presenta_docente'=>'docente','tayta_presenta_admin'=>'admin'];
const PRESENTATION_REGISTRATION_USER='tayta_presenta_registro';
const PRESENTATION_REGISTRATION_ROUTE='registro_presentacion';
const PRESENTATION_USERS=[...PRESENTATION_REQUIRED_USERS,PRESENTATION_REGISTRATION_USER=>'inicio'];

function presentationRequested():bool{
 return enabled('PRESENTATION_MODE')||in_array(env('DB_NAME'),[PRESENTATION_DB,PRESENTATION_LOCAL_DB],true);
}
function presentationHostConfigValid():bool{
 if(!enabled('PRESENTATION_MODE')||migrationMode()||enabled('PAYMENTS_ENABLED')||enabled('PAYMENT_RECORDING_ENABLED')||enabled('TEACHER_PAYOUTS_ENABLED')||enabled('GOOGLE_ENABLED')||env('MAIL_TRANSPORT','disabled')!=='disabled')return false;
 foreach(['GOOGLE_CLIENT_ID','GOOGLE_CLIENT_SECRET','GOOGLE_REDIRECT_URI','PAYMENT_QR_PATH','PAYMENT_EMAIL','ACADEMIC_GMAIL_RECIPIENT'] as $name)if(env($name)!=='')return false;
 $db=env('DB_NAME');$host=env('DB_HOST');
 if(env('APP_ENV','development')==='development'){
  return $db===PRESENTATION_LOCAL_DB&&in_array($host,['127.0.0.1','localhost','::1'],true)&&preg_match('~^http://127\.0\.0\.1:[0-9]{1,5}$~D',appOrigin(env('APP_URL'))??'')===1;
 }
 return env('APP_ENV')==='production'&&$db===PRESENTATION_DB&&$host!==''&&appOrigin(env('APP_URL'),true)==='https://'.PRESENTATION_HOST&&is_file(env('DB_TLS_CA'))&&is_readable(env('DB_TLS_CA'))&&strtolower($_SERVER['HTTP_HOST']??'')===PRESENTATION_HOST&&in_array(strtolower((string)($_SERVER['HTTPS']??'')),['on','1'],true);
}
function presentationExpiry():?int{
 $raw=env('PRESENTATION_EXPIRES_UTC');$expires=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z',$raw,new DateTimeZone('UTC'));
 if(!$expires||$expires->format('Y-m-d\TH:i:s\Z')!==$raw||$expires->getTimestamp()>time()+7*86400)return null;
 return $expires->getTimestamp();
}
function presentationConfigValid():bool{
 $expiry=presentationExpiry();
 return presentationHostConfigValid()&&$expiry!==null&&$expiry>time();
}
function presentationAccountsExpired():bool{
 $expiry=presentationExpiry();
 return presentationHostConfigValid()&&$expiry!==null&&$expiry<=time();
}
function presentationEntry(string $route,string $method):bool{
 if(!presentationRequested()||presentationConfigValid())return false;
 // Never open a prior session, or a DB connection, on a retired instance.
 if(in_array($route,['inicio','explorar_publico','quiero_ensenar'],true)&&$method==='GET'&&presentationAccountsExpired()){
  $_SESSION=[];visualPublicPage($route);return true;
 }
 fail(503,'El acceso a la presentación no está disponible.');
}
function presentationActiveSession():void{
 if(!presentationRequested()||!isset($_SESSION['uid']))return;
 if(($_SESSION['presentation_expires']??null)!==presentationExpiry()){$_SESSION=[];session_regenerate_id(true);}
}
function presentationIdentity(array $row):bool{
 $name=$row['username']??'';
 return isset(PRESENTATION_USERS[$name])&&($row['correo']??'')===$name.'@presentacion.invalid';
}
function presentationAccount(array $row):bool{
 if(!presentationIdentity($row))return false;
 return $row['username']==='tayta_presenta_admin'?($row['admin_nivel']??null)==='principal'&&!($row['admin_temporal']??true):($row['admin_nivel']??null)===null;
}
function presentationDatasetValid(PDO $connection):bool{
 $s=$connection->query("SELECT u.username,u.correo,u.terminos_version,u.clave_hash,a.nivel admin_nivel,a.cambiar_clave admin_temporal FROM usuarios u LEFT JOIN administradores a ON a.usuario_id=u.id AND (a.activo=1 OR u.username='tayta_presenta_registro') LIMIT 5")->fetchAll();
 if(count($s)<count(PRESENTATION_REQUIRED_USERS)||count($s)>count(PRESENTATION_USERS))return false;
 $seen=[];
 foreach($s as $row){
  if(!presentationAccount($row)||isset($seen[$row['username']])||$row['terminos_version']!=='qa-presentacion'||!is_string($row['clave_hash'])||$row['clave_hash']==='')return false;
  $seen[$row['username']]=true;
 }
 foreach(PRESENTATION_REQUIRED_USERS as $name=>$_)if(!isset($seen[$name]))return false;
 $b=$connection->query("SELECT EXISTS(SELECT 1 FROM identidades_google) OR EXISTS(SELECT 1 FROM tokens_cuenta) OR EXISTS(SELECT 1 FROM solicitudes_pago) OR EXISTS(SELECT 1 FROM abonos) OR EXISTS(SELECT 1 FROM salidas_dinero) OR EXISTS(SELECT 1 FROM tarifas_docentes) OR EXISTS(SELECT 1 FROM operaciones WHERE solicitud_academica_id IS NULL)")->fetchColumn();
 return !(int)$b;
}
function presentationProtectedPost(string $route):bool{
 if(!presentationRequested()||!presentationConfigValid())return false;
 return in_array($route,['admin_especialidades','logout','preferencias','crear_clase','valorar','leer_aviso','leer_avisos',...ACADEMIC_POST,...EXPERIENCE_POST,...ANNOUNCEMENT_POST],true);
}
function presentationLoginRequired(string $method):never{
 flash($method==='POST'?'Vuelve a iniciar sesión y abre el formulario de nuevo. No se guardó esta solicitud.':'Inicia sesión para acceder a esta sección.');
 go('login');
}
function presentationBeforeRouting(string $route,string $method):void{
 if(!presentationRequested())return;
 if(!presentationConfigValid())fail(503,'La presentación no está disponible.');
 if(presentationRecoveryRoute($route)){if(presentationRecoveryDirectory()===null)fail(404,'Recuperación académica no disponible.');return;}
 if($route===PRESENTATION_REGISTRATION_ROUTE){if(!presentationRegistrationEnabled())fail(404,'Registro académico no disponible.');return;}
 $gets=['inicio','explorar_publico','quiero_ensenar','login','preferencias','perfil','explorar','clase','profesor','profesores','mis_clases','avisos','docente','crear_clase','admin','admin_usuarios','admin_operaciones','planes','mis_operaciones','mis_liquidaciones','admin_clases','docente_clases','admin_auditoria','admin_usuario','admin_especialidades','anuncio_imagen','anuncio_publico_imagen'];
 $posts=['admin_especialidades','login','logout','preferencias','crear_clase','valorar','leer_aviso','leer_avisos'];
 if($method==='GET'&&!in_array($route,[...$gets,...ACADEMIC_GET,...EXPERIENCE_GET,...ANNOUNCEMENT_GET],true))fail(404,'Página no disponible en la presentación.');
 if($method==='POST'&&!in_array($route,[...$posts,...ACADEMIC_POST,...EXPERIENCE_POST,...ANNOUNCEMENT_POST],true))fail(404,'Acción no disponible en la presentación.');
}
function presentationRequireSession(string $route,string $method,?array $u):void{
 if(!presentationRequested())return;
 if($u){
  if($u['username']===PRESENTATION_REGISTRATION_USER){
   $studentGets=['inicio','login','preferencias','perfil','explorar','clase','profesor','profesores','mis_clases','mis_reportes','avisos','fotos','foto','anuncio_imagen','anuncio_publico_imagen','solicitar_academico','comprobante_academico','mis_solicitudes_academicas','mis_operaciones','qr_academico','acceso_clase','estado_clase_alumno'];
   $studentPosts=['logout','preferencias','valorar','leer_aviso','leer_avisos','enviar_solicitud_academica','subir_foto','cerrar_operacion_academica'];
   if(($route==='solicitar_academico'&&query('tipo')!=='ALU')||($route==='enviar_solicitud_academica'&&field('tipo')!=='ALU'))fail(403,'Esta cuenta solo puede solicitar inscripciones de alumno.');
   if($method==='POST'&&$route==='subir_foto'&&(field('tipo')!=='perfil'||array_key_exists('id',$_POST)))fail(403,'Esta cuenta solo puede cambiar su propia foto de perfil.');
   if($method==='POST'&&$route==='cerrar_operacion_academica'&&field('accion')!=='solicitar_cancelacion')fail(403,'Esta cuenta solo puede solicitar la cancelación de su inscripción.');
   if($route!==PRESENTATION_REGISTRATION_ROUTE&&!in_array($route,$method==='GET'?$studentGets:$studentPosts,true))fail(403,'Esta cuenta de registro solo tiene acceso de alumno.');
  }
  return;
 }
 if(presentationRecoveryRoute($route)&&presentationRecoveryDirectory()!==null)return;
 if($route===PRESENTATION_REGISTRATION_ROUTE&&presentationRegistrationEnabled())return;
 if($method==='GET'&&in_array($route,['inicio','explorar_publico','quiero_ensenar','login','anuncio_publico_imagen'],true))return;
 if($method==='POST'&&$route==='login')return;
 presentationLoginRequired($method);
}
function presentationPublicHref(string $key):string {
 return match($key){
  'portada_explorar'=>url('explorar_publico'),
  'portada_ensenar'=>url('quiero_ensenar'),
  'portada_crear'=>url('inicio').'#crear-cuenta',
  default=>url($key),
 };
}
function presentationPublicCatalog():array{
 $empty=['especialidad'=>[],'docente'=>[],'clase'=>[]];
 if(!presentationConfigValid())return $empty;
 try{
  if(!one("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='portada_publica' AND TABLE_TYPE='BASE TABLE'"))return $empty;
  foreach(array_keys($empty) as $kind)
   $empty[$kind]=rows("SELECT titulo,resumen,empieza_en FROM portada_publica WHERE tipo=? AND publicada=1 AND (tipo<>'clase' OR (empieza_en>UTC_TIMESTAMP(6) AND LOWER(TRIM(titulo)) NOT REGEXP '^qa[[:space:]]|[[:space:]]qa$')) ORDER BY CASE WHEN tipo='clase' THEN empieza_en END,orden,id LIMIT 6",[$kind]);
  return $empty;
 }catch(Problem $e){if($e->status!==503)throw $e;return ['especialidad'=>[],'docente'=>[],'clase'=>[]];}
}
function presentationPublicCards(array $list,string $title,string $none):string{
 $b='<section><h3>'.h($title).'</h3>';
 if(!$list)return $b.'<div class="empty public-empty"><span aria-hidden="true">○</span><p>'.h($none).'</p></div></section>';
 $b.='<div class="grid two">';
 foreach($list as $entry)$b.='<article class="card"><h4>'.h($entry['titulo']).'</h4><p>'.nl2br(h($entry['resumen'])).'</p>'.($entry['empieza_en']===null?'':'<p class="muted">'.h(lima($entry['empieza_en'])).' (Lima)</p>').'</article>';
 return $b.'</div></section>';
}
function presentationLanding():void{
 $catalog=presentationPublicCatalog();
 $b='<section class="hero public-hero"><div class="hero-copy"><h1>La experiencia<br>se comparte.</h1><p>Aprende de quienes tienen una vida de conocimientos para compartir.</p><div class="row actions">'.linkTo('explorar_publico','Descubrir experiencias',[],'btn primary').'</div></div>'.visualImage('hero','Una persona mayor comparte conocimientos de tejido').'</section>';
 $b.='<section class="tayta-prototipo-about"><h2>¿Qué es TAYTA?</h2><p>TAYTA conecta a personas que desean aprender con adultos mayores que comparten sus conocimientos, oficios y experiencias. Así, el saber pasa de una generación a otra.</p></section>';
 $b.='<section class="public-sections" id="explorar" aria-label="Explorar">'.presentationPublicCards($catalog['especialidad'],'Especialidades y oficios','Las especialidades estarán disponibles a medida que se incorporen nuestros profes.').presentationPublicCards($catalog['docente'],'Conoce a nuestros profes','Pronto conocerás a nuestros primeros profesores.').presentationPublicCards($catalog['clase'],'Próximas clases','Aún no hay clases publicadas.').'</section>';
 $b.='<section class="tayta-prototipo-teacher" id="ensenar"><div><h2>Comparte tus conocimientos</h2><p>Tu experiencia puede inspirar a nuevas generaciones.</p></div>'.linkTo('quiero_ensenar','Convertirme en Profe TAYTA',[],'btn primary').'</section>';
 foreach(taytaFooterInfo() as $id=>[$title,$text])$b.='<section class="card tayta-info-fallback" id="'.h($id).'"><h2>'.h($title).'</h2><p>'.h($text).'</p></section>';
 if(presentationAccountsExpired())$b.='<p class="muted">El acceso temporal a los paneles ha finalizado.</p>';
 $b.=announcementCards(true);
 page('La experiencia se comparte',$b);
}
function presentationLogin(?string $googleControl=null):void{
 $notice=query('motivo')==='google_vencido'?'<p class="notice" role="status">El intento con Google venció o el navegador perdió la verificación. Vuelve a pulsar Continuar con Google en esta ventana.</p>':'';
 page('Iniciar sesión','<div class="card narrow access-direct">'.$notice.accessForm(true,$googleControl).'</div>');
}
function presentationRegistrationDigest():?string{
 $root=realpath(ROOT);$public=realpath(ROOT.'/public');
 $dir=realpath(ROOT.'/storage/private');$file=ROOT.'/storage/private/presentation-invite.sha256';
 if($root===false||$public===false||$dir===false||!pathWithin($dir,$root)||pathWithin($dir,$public)
    ||is_link(ROOT.'/storage')||is_link(ROOT.'/storage/private')||is_link($file)
    ||!is_file($file)||!is_readable($file)||filesize($file)!==64)return null;
 $actual=realpath($file);
 if($actual===false||!pathWithin($actual,$dir)||pathWithin($actual,$public))return null;
 $raw=file_get_contents($actual,false,null,0,65);
 return is_string($raw)&&preg_match('/^[a-f0-9]{64}$/D',$raw)===1?$raw:null;
}
function presentationRegistrationEnabled():bool{
 return presentationRequested()&&presentationConfigValid()&&presentationRegistrationDigest()!==null;
}
function presentationRegistrationForm():string{
 $terms='Solo para la presentación académica de TAYTA. Usa una contraseña exclusiva de práctica. No escribas ni subas datos personales, fotos identificables ni comprobantes reales. No hay cobros ni transferencias. La sesión y la cuenta son temporales y no habilitan el registro al público general.';
 return '<p>Demostración por invitación. No uses datos personales.</p>'
    .'<details><summary>Leer términos de práctica</summary><p>'.nl2br(h($terms)).'</p></details>'
    .formStart(PRESENTATION_REGISTRATION_ROUTE)
    .inputField('invitacion','Invitación de práctica','password','',true,'maxlength="64" autocomplete="off"')
    .inputField('password','Contraseña','password','',true,'minlength="12" maxlength="72" autocomplete="new-password"')
    .'<label><input type="checkbox" name="terms" value="1" required> Acepto los términos de práctica</label>'
    .'<button class="btn primary block">Crear cuenta</button></form>';
}
function presentationRegistrationView():void{
 if(!presentationRegistrationEnabled())fail(404,'Registro académico no disponible.');
 page('Crear cuenta','<section class="card narrow">'.presentationRegistrationForm().'</section>');
}
function presentationRegistrationPost():never{
 if(!presentationRegistrationEnabled())fail(404,'Registro académico no disponible.');
 // No accepts names, mail, username, roles or any other caller-supplied account fields.
 foreach(array_keys($_POST) as $key)if(!in_array($key,['csrf','invitacion','password','terms'],true))fail(422,'El formulario académico solo acepta sus campos de práctica.');
 limitLogin('presentation-invite-registration',8);
 $invite=rawField('invitacion');
 $digest=presentationRegistrationDigest();
 if($digest===null||!preg_match('/^[a-f0-9]{64}$/D',$invite)||!hash_equals($digest,hash('sha256',$invite)))fail(403,'La invitación no es válida.');
 if(field('terms')!=='1')fail(422,'Acepta los términos de la práctica.');
 $hash=passwordNew(rawField('password'));$name=PRESENTATION_REGISTRATION_USER;$mail=$name.'@presentacion.invalid';
 try{
  $id=atomic(function()use($hash,$name,$mail):int{
   run("INSERT INTO usuarios(username,nombres,apellidos,correo,clave_hash,terminos_version,terminos_aceptados_en) VALUES(?,'Alumno','Demostración',?,?, 'qa-presentacion', UTC_TIMESTAMP(6))",[$name,$mail,$hash]);
   return (int)db()->lastInsertId();
  });
 }catch(PDOException $e){
  if($e->getCode()==='23000')fail(409,'La cuenta de práctica ya fue creada. Inicia sesión con sus credenciales.');
  throw $e;
 }
 signedIn($id,$hash);
 $_SESSION['presentation_expires']=presentationExpiry();
 go('preferencias');
}