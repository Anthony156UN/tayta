<?php
declare(strict_types=1);

const PRESENTATION_RECOVERY_GET=['recuperar_presentacion','restablecer_presentacion'];
const PRESENTATION_RECOVERY_POST=['solicitar_clave_presentacion','restablecer_presentacion'];

const PRESENTATION_RECOVERY_MARKER='tayta-presentation-recovery-v1';

function presentationRecoveryMarkerReady(string $private,string $public):bool {
 $marker=ROOT.'/storage/private/presentation-recovery.enabled';
 if(is_link($marker)||!is_file($marker)||!is_readable($marker)||filesize($marker)!==strlen(PRESENTATION_RECOVERY_MARKER))return false;
 $actual=realpath($marker);
 if($actual===false||!pathWithin($actual,$private)||pathWithin($actual,$public))return false;
 if(PHP_OS_FAMILY!=='Windows'){
  $fileMode=fileperms($actual);$dirMode=fileperms($private);
  if($fileMode===false||$dirMode===false||($fileMode&0022)!==0||($dirMode&0022)!==0)return false;
 }
 $content=file_get_contents($actual,false,null,0,strlen(PRESENTATION_RECOVERY_MARKER)+1);
 return is_string($content)&&$content===PRESENTATION_RECOVERY_MARKER;
}
function presentationRecoveryDirectory():?string {
 if(!presentationRequested()||!presentationConfigValid()||!function_exists('passwordNew'))return null;
 // Host-only academic recovery uses the same private storage used for rate limits.
 if(env('APP_ENV')==='production'){
  if(PHP_OS_FAMILY==='Windows'||env('DB_NAME')!==PRESENTATION_DB)return null;
  $pub=realpath(ROOT.'/public');$base=env('STORAGE_PATH')?:ROOT.'/storage';
  if($pub===false||is_link($base))return null;
  $root=realpath($base);
  if($root===false||pathWithin($root,$pub)||pathWithin($pub,$root))return null;
  try{$dir=privateStorageDir('private/recovery');}catch(Throwable $e){error_log('TAYTA academic recovery storage could not initialize');return null;}
  if(!is_dir($dir)||is_link($dir)||!is_writable($dir)||!pathWithin($dir,$root)||pathWithin($dir,$pub))return null;
  $mode=fileperms($dir);$owner=fileowner($dir);
  if($mode===false||$owner===false||($mode&0777)!==0700)return null;
  if(function_exists('posix_geteuid')&&$owner!==posix_geteuid())return null;
  return $dir;
 }
 $root=realpath(ROOT);$public=realpath(ROOT.'/public');$private=realpath(ROOT.'/storage/private');
 $intended=ROOT.'/storage/private/presentation-recovery';
 if($root===false||$public===false||$private===false||!is_dir($private)
    ||!pathWithin($private,$root)||pathWithin($private,$public)
    ||is_link(ROOT.'/storage')||is_link(ROOT.'/storage/private')||is_link($intended))return null;
 if(PHP_OS_FAMILY==='Windows'&&env('APP_ENV')!=='development')return null;
 $markerReady=presentationRecoveryMarkerReady($private,$public);
 if(env('APP_ENV')==='production'&&!$markerReady)return null;
 if(!is_dir($intended)){
  if(file_exists($intended)||!$markerReady)return null;
  // Only trusted operator metadata can opt in. Creation never changes an existing path's mode.
  if(!@mkdir($intended,0700,false)&&!is_dir($intended))return null;
  clearstatcache(true,$intended);
 }
 if(is_link($intended))return null;
 $dir=realpath($intended);
 if($dir===false||!is_dir($dir)||!is_writable($dir)||!pathWithin($dir,$private)||pathWithin($dir,$public))return null;
 if(PHP_OS_FAMILY!=='Windows'){
  $perms=fileperms($dir);if($perms===false||($perms&0777)!==0700)return null;
 }
 return $dir;
}
function presentationRecoveryRoute(string $route):bool {
 return in_array($route,[...PRESENTATION_RECOVERY_GET,...PRESENTATION_RECOVERY_POST],true);
}
function presentationRecoveryActor():?array {
 $name=PRESENTATION_REGISTRATION_USER;
 $u=one("SELECT u.id,u.clave_hash FROM usuarios u WHERE u.username=? AND u.correo=? AND u.estado='habilitado' AND u.terminos_version='qa-presentacion' AND u.correo_verificado_en IS NULL AND u.clave_hash IS NOT NULL AND NOT EXISTS(SELECT 1 FROM administradores a WHERE a.usuario_id=u.id) LIMIT 1 FOR UPDATE",[$name,$name.'@presentacion.invalid']);
 return $u?:null;
}
function presentationRecoveryRead($state):array {
 if(!rewind($state))return [];
 $raw=stream_get_contents($state,1024);
 $record=is_string($raw)?json_decode($raw,true):null;
 return is_array($record)?$record:[];
}
function presentationRecoveryWrite($handle,string $data):void {
 if(!rewind($handle)||!ftruncate($handle,0)||fwrite($handle,$data)!==strlen($data)||!fflush($handle))
  throw new RuntimeException('Private recovery state unavailable');
}
function presentationRecoveryFile(string $dir,string $name) {
 $file=$dir.'/'.$name;
 if(is_link($file))throw new RuntimeException('Private recovery file linked');
 if(file_exists($file)&&PHP_OS_FAMILY!=='Windows'){
  $perms=fileperms($file);
  if($perms===false||($perms&0077)!==0)throw new RuntimeException('Private recovery file permissions');
 }
 return openPrivateStateFile($file);
}
function presentationRecoveryLocked(string $dir,callable $f):mixed {
 $state=presentationRecoveryFile($dir,'state.json');
 try{
  if(!flock($state,LOCK_EX))throw new RuntimeException('Private recovery lock unavailable');
  return $f($state);
 }finally{flock($state,LOCK_UN);fclose($state);}
}
const PRESENTATION_RECOVERY_MAIL_MARKER='tayta-academic-recovery-email-once-v1';
const PRESENTATION_RECOVERY_MAIL_FROM='remitente@example.invalid';
const PRESENTATION_RECOVERY_MAIL_TO='destinatario@example.invalid';
function presentationRecoveryMailApproval(string $dir,?callable $transport):?string {
 // Only the HTTP production route can use native mail. The injected probe is local-only.
 if($transport!==null){
  if(env('APP_ENV')!=='development'||env('DB_NAME')!==PRESENTATION_LOCAL_DB)return null;
 }elseif(env('APP_ENV')!=='production'||PHP_OS_FAMILY==='Windows'||env('DB_NAME')!==PRESENTATION_DB)return null;
 if(presentationRecoveryDirectory()!==$dir)return null;
 $marker=$dir.'/send-recovery-once.enabled';$used=$dir.'/send-recovery-once.attempted';
 clearstatcache(true,$marker);clearstatcache(true,$used);
 if(file_exists($used)||is_link($used)||is_link($marker)||!is_file($marker)||!is_readable($marker))return null;
 $actual=realpath($marker);
 if($actual===false||dirname($actual)!==$dir||filesize($actual)!==strlen(PRESENTATION_RECOVERY_MAIL_MARKER)+65)return null;
 $before=null;
 if(PHP_OS_FAMILY!=='Windows'){
  $directory=@lstat($dir);$before=@lstat($actual);
  if(!is_array($directory)||!is_array($before)||($directory['mode']&0170777)!==0040700
     ||($before['mode']&0170000)!==0100000||$before['uid']!==$directory['uid']||(int)$before['nlink']!==1
     ||(function_exists('posix_geteuid')&&$directory['uid']!==posix_geteuid()))return null;
 }
 $prefix=PRESENTATION_RECOVERY_MAIL_MARKER."\n";
 $contents=@file_get_contents($actual,false,null,0,strlen($prefix)+65);
 $header=$_SERVER['HTTP_X_TAYTA_RECOVERY_APPROVAL']??'';
 if(!is_string($contents)||!str_starts_with($contents,$prefix)||!is_string($header)||!preg_match('/^[a-f0-9]{64}$/D',$header))return null;
 $digest=substr($contents,strlen($prefix));
 if(!preg_match('/^[a-f0-9]{64}$/D',$digest)||!hash_equals($digest,hash('sha256',$header)))return null;
 if($before!==null){
  // Normalize a provider-created marker only after exact secret approval, then verify the same file.
  clearstatcache(true,$actual);
  $current=@lstat($actual);
  if(!is_array($current)||$current['dev']!==$before['dev']||$current['ino']!==$before['ino']
     ||$current['uid']!==$before['uid']||(int)$current['nlink']!==1||($current['mode']&0170000)!==0100000)return null;
  if(($current['mode']&07777)!==0600&&!@chmod($actual,0600))return null;
  clearstatcache(true,$actual);
  $after=@lstat($actual);
  if(!is_array($after)||$after['dev']!==$before['dev']||$after['ino']!==$before['ino']
     ||$after['uid']!==$before['uid']||(int)$after['nlink']!==1||($after['mode']&0177777)!==0100600
     ||@file_get_contents($actual,false,null,0,strlen($prefix)+65)!==$contents)return null;
 }
 return $actual;
}
function presentationRecoveryConsumeMailApproval(string $dir,?callable $transport):bool {
 $marker=presentationRecoveryMailApproval($dir,$transport);if($marker===null)return false;
 $used=$dir.'/send-recovery-once.attempted';
 // Exclusive receipt creation is the irreversible one-shot barrier. Do not remove it even on failure.
 $previous=umask(0077);
 try{$receipt=@fopen($used,'x+b');}finally{umask($previous);}
 if($receipt===false)return false;
 try{
  if(!function_exists('fsync')||!@chmod($used,0600))return false;
  $record="tayta-academic-recovery-attempted-v1\n".gmdate('Y-m-d\TH:i:s\Z')."\n";
  if(fwrite($receipt,$record)!==strlen($record)||!fflush($receipt)||!fsync($receipt))return false;
 }finally{fclose($receipt);}
 // A retry, crash or ambiguous transport result is never a reason to send again.
 return @unlink($marker);
}
function presentationRecoveryEmailDeliver(string $code,int $expiry,?callable $transport):bool {
 if(!preg_match('/^[a-f0-9]{64}$/D',$code)||$expiry<=time())return false;
 $subject='TAYTA: codigo de recuperacion academica';
 $body="Recuperacion de acceso de practica de TAYTA.\n\nCodigo de un solo uso: ".$code."\nVence (UTC): ".gmdate('Y-m-d H:i:s',$expiry).".\n\nAbre https://tayta.alwaysdata.net/?r=restablecer_presentacion e introduce el codigo en el formulario. No lo compartas. Si no pediste este cambio, ignora este mensaje.";
 $headers=['From'=>'TAYTA <'.PRESENTATION_RECOVERY_MAIL_FROM.'>','Content-Type'=>'text/plain; charset=UTF-8','Auto-Submitted'=>'auto-generated'];
 return $transport!==null?(bool)$transport(PRESENTATION_RECOVERY_MAIL_TO,$subject,$body,$headers):@mail(PRESENTATION_RECOVERY_MAIL_TO,$subject,$body,$headers,'-f'.PRESENTATION_RECOVERY_MAIL_FROM);
}
function presentationRecoveryQueue(string $dir,string $claim,?callable $transport=null):void {
 // Every public response is the same, even for an unsupported identity or error.
 if($claim!==PRESENTATION_REGISTRATION_USER && $claim!==PRESENTATION_REGISTRATION_USER.'@presentacion.invalid')return;
 try{
  presentationRecoveryLocked($dir,function($state)use($dir,$transport){
   atomic(function()use($dir,$state,$transport){
    $u=presentationRecoveryActor();if(!$u)return;
    $old=presentationRecoveryRead($state);$now=time();$stamp=hash('sha256',$u['clave_hash']);
    if(presentationRecoveryMailApproval($dir,$transport)===null&&($old['vence']??0)>$now&&((($old['entrega']??null)==='correo')||($old['emitido']??0)>$now-120)&&($old['uid']??0)===(int)$u['id']
       &&is_string($old['stamp']??null)&&hash_equals($old['stamp'],$stamp))return;
    $raw=bin2hex(random_bytes(32));$valid=$now+900;
    $next=['uid'=>(int)$u['id'],'stamp'=>$stamp,'digest'=>bin2hex(accountTokenHash($raw)),'emitido'=>$now,'vence'=>$valid];
    if(presentationRecoveryConsumeMailApproval($dir,$transport)){
     $next['entrega']='correo';
     presentationRecoveryWrite($state,json_encode($next,JSON_THROW_ON_ERROR));
     try{$delivered=presentationRecoveryEmailDeliver($raw,$valid,$transport);}
     catch(Throwable $e){$delivered=false;}
     if($delivered){
      // An older operator code was superseded by the email; never publish the mailed code to that spool.
      try{
       if(is_file($dir.'/buzon-operador.txt')){
        $prior=presentationRecoveryFile($dir,'buzon-operador.txt');
        try{if(!flock($prior,LOCK_EX))throw new RuntimeException('Private mailbox lock unavailable');presentationRecoveryWrite($prior,'');}
        finally{flock($prior,LOCK_UN);fclose($prior);}
       }
      }catch(Throwable $e){error_log('TAYTA academic mailbox cleanup unavailable');}
      return;
     }
     // Transport failure consumes the authorization; the same code remains available to the private operator.
     $next['entrega']='operador';
     error_log('TAYTA academic recovery mail unavailable');
    }
    $box=presentationRecoveryFile($dir,'buzon-operador.txt');
    try{
     if(!flock($box,LOCK_EX))throw new RuntimeException('Private mailbox lock unavailable');
     presentationRecoveryWrite($state,json_encode($next,JSON_THROW_ON_ERROR));
     try{
      presentationRecoveryWrite($box,"TAYTA · código único de práctica (no enviar por correo).
Vence UTC: ".gmdate('Y-m-d H:i:s',$valid)."
Código: ".$raw."
");
     }catch(Throwable $e){presentationRecoveryWrite($state,'');throw $e;}
    }finally{flock($box,LOCK_UN);fclose($box);}
   });
  });
 }catch(Throwable $e){error_log('TAYTA academic mailbox unavailable');}
}
function presentationRecoveryConsume(string $dir,string $raw,string $password):void {
 $digest=bin2hex(accountTokenHash($raw));$new=passwordNew($password);
 presentationRecoveryLocked($dir,function($state)use($dir,$digest,$new){
  $current=presentationRecoveryRead($state);
  if(!is_int($current['vence']??null)||$current['vence']<=time()
    ||!is_string($current['digest']??null)||!hash_equals($current['digest'],$digest))
    fail(422,'Código inválido, vencido o utilizado.');
  atomic(function()use($current,$new){
   $u=presentationRecoveryActor();
   if(!$u||($current['uid']??0)!==(int)$u['id']||!is_string($current['stamp']??null)
     ||!hash_equals($current['stamp'],hash('sha256',$u['clave_hash'])))fail(422,'Código inválido, vencido o utilizado.');
   if(run("UPDATE usuarios SET clave_hash=? WHERE id=? AND username=? AND correo=? AND estado='habilitado'",[$new,$u['id'],PRESENTATION_REGISTRATION_USER,PRESENTATION_REGISTRATION_USER.'@presentacion.invalid'])!==1)
    fail(422,'Código inválido, vencido o utilizado.');
  });
  // If best-effort spool cleanup fails, the changed password stamp still prevents replay.
  try{
   presentationRecoveryWrite($state,'');
   $box=presentationRecoveryFile($dir,'buzon-operador.txt');
   try{if(!flock($box,LOCK_EX))throw new RuntimeException('Private mailbox lock unavailable');presentationRecoveryWrite($box,'');}
   finally{flock($box,LOCK_UN);fclose($box);}
  }catch(Throwable $e){error_log('TAYTA academic mailbox cleanup unavailable');}
 });
}
function presentationRecoveryForm():string{
 return '<p>Solo para la cuenta ficticia de registro. No escribas un correo personal. El operador gestiona el código por el canal autorizado.</p>'
      .formStart('solicitar_clave_presentacion').inputField('identity','Usuario de práctica','text','',true,'maxlength="80" autocomplete="off"')
      .'<button class="btn primary block">Solicitar código de práctica</button></form><p>'.linkTo('restablecer_presentacion','Tengo un código de práctica',[],'textlink').'</p>';
}
function presentationRecoveryDispatch(string $route,string $method,?array $u):void {
 $dir=presentationRecoveryDirectory();if($dir===null)fail(404,'Recuperación académica no disponible.');
 if($u)fail(403,'Cierra sesión antes de solicitar recuperación.');
 if($method==='GET'){
  if($route==='recuperar_presentacion'){
   page('Recuperar acceso de práctica','<section class="card narrow">'.presentationRecoveryForm().'</section>');return;
  }
  if($route==='restablecer_presentacion'){
   $b='<section class="card narrow">'.formStart('restablecer_presentacion')
      .inputField('token','Código de práctica','password','',true,'maxlength="64" autocomplete="off"')
      .inputField('password','Contraseña nueva de práctica','password','',true,'minlength="12" maxlength="72" autocomplete="new-password"')
      .inputField('confirm_password','Repetir contraseña','password','',true,'minlength="12" maxlength="72" autocomplete="new-password"')
      .'<button class="btn primary block">Restablecer acceso</button></form></section>';
   page('Restablecer acceso de práctica',$b);return;
  }
 }
 if($method==='POST'&&$route==='solicitar_clave_presentacion'){
  limitLogin('presentation-recovery-issue',5);
  $claim=field('identity');if(strlen($claim)<=80)presentationRecoveryQueue($dir,strtolower($claim));
  flash('Si la solicitud corresponde a la cuenta de práctica, sigue las indicaciones del operador para recibir el código.');
  go('recuperar_presentacion');
 }
 if($method==='POST'&&$route==='restablecer_presentacion'){
  limitLogin('presentation-recovery-consume',8);
  $password=rawField('password');if($password!==rawField('confirm_password'))fail(422,'Las contraseñas no coinciden.');
  presentationRecoveryConsume($dir,rawField('token'),$password);
  $_SESSION=[];session_regenerate_id(true);
  flash('Contraseña de práctica actualizada. Inicia sesión.');
  go('login');
 }
 fail(405,'Método no permitido.');
}
