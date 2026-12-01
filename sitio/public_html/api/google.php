<?php
declare(strict_types=1);
require __DIR__.'/base.php';
require_once __DIR__.'/google-verificador.php';
header('Cache-Control: private, no-store');header('Referrer-Policy: strict-origin-when-cross-origin');header('Cross-Origin-Opener-Policy: same-origin-allow-popups');header('X-Content-Type-Options: nosniff');
function tgDestino($raw): string {
 if(!is_string($raw)||strlen($raw)>300)return '/api/panel.php?p=cuenta';
 if($raw==='/quiero-ensenar.html')return '/api/panel.php?p=ensenar';
 if($raw==='/mis-reservas.html')return '/api/panel.php?p=reservas';
 if(preg_match('~^/reserva\.html\?s=([1-9][0-9]{0,9})$~D',$raw,$m))return '/api/panel.php?p=reserva&s='.$m[1];
 return '/api/panel.php?p=cuenta';
}
function tgAdmin(int $id): bool {return (bool)one('SELECT 1 FROM usuario_rol WHERE usuario_id=? AND rol_id=3',$id);}
function tgVinculoPendiente(): ?array {
 $p=$_SESSION['tg_pending']??null;
 if(!is_array($p)||$p['vence']<time()||$p['intentos']>=5){unset($_SESSION['tg_pending']);return null;}
 $p['marca']??=bin2hex(random_bytes(32));$_SESSION['tg_pending']['marca']=$p['marca'];
 return $p;
}
function tgNuevoIntento(string $next): string {
 $intentos=array_filter($_SESSION['tg_intentos']??[],static fn($i)=>$i['at']>=time()-600);
 $nonce=bin2hex(random_bytes(32));
 $intentos[$nonce]=['at'=>time(),'next'=>$next];
 $_SESSION['tg_intentos']=array_slice($intentos,-20,null,true);
 return $nonce;
}
function tgCompletar(array $u): void {
 if(tgAdmin((int)$u['id']))throw new DomainException('Las cuentas administrativas deben utilizar su acceso habitual.');
 $next=$_SESSION['tg_next']??'/api/panel.php?p=cuenta';
 unset($_SESSION['tg_intentos'],$_SESSION['tg_pending'],$_SESSION['tg_next'],$_SESSION['booking']);
 session_regenerate_id(true);$_SESSION['csrf']=bin2hex(random_bytes(32));$_SESSION['uid']=$u['id'];$_SESSION['name']=$u['nombres'];$_SESSION['auth_google']=true;
 header('Location: '.$next,true,303);exit;
}
function tgNombre($v,string $fallback): string {
 $s=is_string($v)?trim(preg_replace('/[\x00-\x1F\x7F]/u','',$v)??''):'';if($s==='')$s=$fallback;
 // Limitar por bytes sin cortar UTF-8. Compatible con instalaciones sin mbstring.
 if(strlen($s)>70){$s=substr($s,0,70);while(!preg_match('//u',$s))$s=substr($s,0,-1);}return $s;
}
// Bootstrap de GIS para el modal, sin navegar a una pantalla intermedia.
if($_SERVER['REQUEST_METHOD']==='GET' && ($_GET['init']??null)==='1'){
 header('Content-Type: application/json; charset=utf-8');
 // El encabezado personalizado exige una petición fetch del mismo origen (sin CORS).
 if(($_SERVER['HTTP_X_TAYTA_GOOGLE']??'')!=='inline' || !in_array($_SERVER['HTTP_SEC_FETCH_SITE']??'same-origin',['same-origin','none'],true)){
  http_response_code(403);echo json_encode(['error'=>'Solicitud no permitida.']);exit;
 }
 try{
  if(uid())throw new DomainException('Ya tienes una sesión abierta. Recarga la página.');
  database();query('SELECT google_sub,usuario_id FROM tayta_google_cuenta LIMIT 0');
  $_SESSION['csrf']??=bin2hex(random_bytes(32));
  if(tgVinculoPendiente()){http_response_code(409);echo json_encode(['error'=>'Hay una vinculación pendiente. Continúala en el acceso alternativo.']);exit;}
  $nonce=tgNuevoIntento(tgDestino($_GET['next']??''));
  echo json_encode(['client'=>TAYTA_GOOGLE_ID,'nonce'=>$nonce,'csrf'=>$_SESSION['csrf']]);
 }catch(Throwable $e){http_response_code($e instanceof DomainException?409:503);echo json_encode(['error'=>'No se pudo preparar Google. Puedes entrar con tu contraseña.']);}
 exit;
}
$error='';$ready=true;$next=tgDestino($_GET['next']??'');
try{
 database();query('SELECT google_sub,usuario_id FROM tayta_google_cuenta LIMIT 0');
 if($_SERVER['REQUEST_METHOD']==='GET'){
  if(uid()&&tgAdmin(uid()))throw new DomainException('Las cuentas administrativas deben utilizar su acceso habitual.');
  if(uid()){header('Location: '.tgDestino($_GET['next']??''),true,303);exit;}

 }elseif($_SERVER['REQUEST_METHOD']==='POST'){
  if(uid())throw new DomainException('Ya tienes una sesión abierta.');
  $csrf=$_POST['csrf']??null;if(!is_string($csrf)||!is_string($_SESSION['csrf']??null)||!hash_equals($_SESSION['csrf'],$csrf))throw new DomainException('Recarga la página e inténtalo nuevamente.');
  $a=$_POST['action']??'';
  if($a==='google'){
   if(tgVinculoPendiente())throw new DomainException('Termina la vinculación que ya comenzaste.');
   $nonce=$_POST['intento']??null;
   if(!is_string($nonce)||!preg_match('/^[a-f0-9]{64}$/D',$nonce)||!is_string($_POST['credential']??null))throw new DomainException('La sesión venció. Vuelve a iniciar con Google.');
   $intento=$_SESSION['tg_intentos'][$nonce]??null;unset($_SESSION['tg_intentos'][$nonce]);
   if(!is_array($intento)||$intento['at']<time()-600)throw new DomainException('La sesión venció. Vuelve a iniciar con Google.');
   $next=$intento['next'];
   $c=tgVerificar($_POST['credential'],$nonce);$_SESSION['tg_next']=$next;
   database()->beginTransaction();
   $u=one('SELECT u.* FROM tayta_google_cuenta g JOIN usuario u ON u.id=g.usuario_id WHERE g.google_sub=? FOR UPDATE',$c['sub']);
   if($u){if(tgAdmin((int)$u['id']))throw new DomainException('Las cuentas administrativas deben utilizar su acceso habitual.');$db->commit();tgCompletar($u);}
   $email=strtolower($c['email']);
   $u=one('SELECT * FROM usuario WHERE correo=? FOR UPDATE',$email);
   if($u){
    if(tgAdmin((int)$u['id']))throw new DomainException('Las cuentas administrativas deben utilizar su acceso habitual.');
    if(one('SELECT usuario_id FROM tayta_google_cuenta WHERE usuario_id=?',$u['id']))throw new DomainException('Esta cuenta ya está vinculada a otra identidad de Google.');
    $_SESSION['tg_pending']=['id'=>(int)$u['id'],'sub'=>$c['sub'],'email'=>$email,'vence'=>time()+300,'intentos'=>0,'marca'=>bin2hex(random_bytes(32))];$db->commit();
   }else{
    // Google es autoridad del correo Gmail y de cuentas Workspace con hd.
    if(!str_ends_with($email,'@gmail.com')&&!str_ends_with($email,'@googlemail.com')&&(!is_string($c['hd']??null)||$c['hd']===''))throw new DomainException('Para este correo externo crea primero una cuenta normal de TAYTA y después vincúlala.');
    $nombre=tgNombre($c['given_name']??$c['name']??null,'Estudiante');$apellido=tgNombre($c['family_name']??null,'Google');
    query('INSERT INTO usuario(nombres,apellidos,correo,clave_hash,verificado_en) VALUES(?,?,?,?,UTC_TIMESTAMP())',$nombre,$apellido,$email,password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT));
    $id=(int)$db->lastInsertId();query('INSERT INTO usuario_rol(usuario_id,rol_id) VALUES(?,1)',$id);query('INSERT INTO tayta_google_cuenta(google_sub,usuario_id) VALUES(?,?)',$c['sub'],$id);
    $db->commit();tgCompletar(['id'=>$id,'nombres'=>$nombre]);
   }
  }elseif($a==='vincular'){
   $p=tgVinculoPendiente();if(!$p)throw new DomainException('La vinculación venció. Inicia nuevamente con Google.');
   $marca=$_POST['vinculo']??null;
   if(!is_string($marca)||!is_string($p['marca']??null)||!hash_equals($p['marca'],$marca))throw new DomainException('Continúa desde el formulario de vinculación actual.');
   $_SESSION['tg_pending']['intentos']++;
   database()->beginTransaction();$u=one('SELECT * FROM usuario WHERE id=? FOR UPDATE',$p['id']);
   if(!$u||strtolower($u['correo'])!==$p['email']||tgAdmin((int)$u['id'])||!is_string($_POST['pass']??null)||!password_verify($_POST['pass'],$u['clave_hash']))throw new DomainException('La contraseña de tu cuenta TAYTA no es correcta.');
   if(one('SELECT usuario_id FROM tayta_google_cuenta WHERE google_sub=? OR usuario_id=? FOR UPDATE',$p['sub'],$u['id'])){unset($_SESSION['tg_pending']);throw new DomainException('La identidad ya fue vinculada. Inicia nuevamente.');}
   query('INSERT INTO tayta_google_cuenta(google_sub,usuario_id) VALUES(?,?)',$p['sub'],$u['id']);$db->commit();tgCompletar($u);
  }else{throw new DomainException('Operación no permitida.');}
 }else{http_response_code(405);exit;}
}catch(Throwable $e){if($db instanceof PDO&&$db->inTransaction())$db->rollBack();$error=$e instanceof DomainException?$e->getMessage():'No se pudo completar el acceso con Google. Usa tu cuenta de TAYTA o vuelve a intentarlo.';if(!($e instanceof DomainException)){error_log('TAYTA Google: '.get_class($e));if($_SERVER['REQUEST_METHOD']==='GET')$ready=false;}}
$_SESSION['csrf']??=bin2hex(random_bytes(32));
$pending=tgVinculoPendiente();
if(uid())$ready=false;
$nonce=$ready&&!$pending?tgNuevoIntento($next):'';
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>TAYTA · Acceso con Google</title><link rel="stylesheet" href="/css/panel.css?v=donweb6"><link rel="icon" href="/assets/tayta-icon-v6.svg"><style>.tg{max-width:460px;margin:2rem auto}.tg #tg-button{display:flex;justify-content:center;margin:1.2rem 0}.tg a{display:inline-block;margin-top:1rem}.tg #tg-status:empty,.tg form[hidden]{display:none!important}</style></head><body><header class="v6-brandbar"><a class="v6-brand" href="/"><span class="v6-brand-mark">T</span><span><strong>TAYTA</strong><small>EL QUE SABE, ENSEÑA</small></span></a></header><main><section class="tg"><h1>Continuar con Google</h1><?php if($error):?><p role="alert"><?=esc($error)?></p><?php endif;?>
<?php if($ready&&$pending):?><h2>Vincula tu cuenta existente</h2><p>Ya tienes una cuenta de TAYTA con <?=esc($pending['email'])?>. Ingresa su contraseña una sola vez para conservar tus clases y planes.</p><form method="post" action="/api/google.php"><input type="hidden" name="csrf" value="<?=esc($_SESSION['csrf'])?>"><input type="hidden" name="action" value="vincular"><input type="hidden" name="vinculo" value="<?=esc($pending['marca'])?>"><label>Contraseña de TAYTA<input type="password" name="pass" autocomplete="current-password" required></label><button>Vincular y entrar</button></form>
<?php elseif($ready):?><p>Accede o crea una cuenta de estudiante con tu cuenta de Google.</p><div id="tg-button" data-client="<?=esc(TAYTA_GOOGLE_ID)?>" data-nonce="<?=esc($nonce)?>"></div><p id="tg-status" role="status">Cargando acceso seguro…</p><form id="tg-form" method="post" action="/api/google.php" hidden><input type="hidden" name="csrf" value="<?=esc($_SESSION['csrf'])?>"><input type="hidden" name="action" value="google"><input type="hidden" name="intento" value="<?=esc($nonce)?>"><input type="hidden" name="credential"></form><script defer src="https://accounts.google.com/gsi/client?hl=es"></script><script defer src="/js/google-mvp04.js"></script><?php endif;?><a href="/api/panel.php?p=login">Volver al inicio con contraseña</a></section></main></body></html>
