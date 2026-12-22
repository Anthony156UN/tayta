<?php
declare(strict_types=1);
function username(string $v):string{$v=strtolower($v);if(!preg_match('/^[a-z0-9_]{3,40}$/D',$v))fail(422,'Usuario: usa 3 a 40 letras sin tildes, números o guiones bajos.');return $v;}
function email(string $v):string{$v=strtolower($v);if(strlen($v)>254||!filter_var($v,FILTER_VALIDATE_EMAIL))fail(422,'Correo inválido.');return $v;}
function passwordNew(string $v):string{if(strlen($v)<12||strlen($v)>72||str_contains($v,"\0"))fail(422,'Usa una contraseña de 12 a 72 bytes.');return password_hash($v,PASSWORD_DEFAULT);}
function birth(string $v):?string{if($v==='')return null;$d=DateTimeImmutable::createFromFormat('!Y-m-d',$v);if(!$d||$d->format('Y-m-d')!==$v||$v>date('Y-m-d')||$v<'1900-01-01')fail(422,'Fecha de nacimiento inválida.');return $v;}
function termsReady():bool{$f=env('TERMS_FILE');return env('TERMS_VERSION')!==''&&$f!==''&&is_file($f)&&is_readable($f)&&!pathWithin(realpath($f)?:'',realpath(ROOT.'/public'));}
function acceptTerms():void{if(!termsReady())fail(503,'El registro se habilitará cuando se configure el documento de términos aprobado.');if(field('terms')!=='1')fail(422,'Debes aceptar los términos vigentes.');}
// Never issue a session stamped with a password different from the one just verified.
function verifiedAuthSnapshot(?array $auth,?string $expectedHash=null):array{
 if(!$auth||$auth['estado']!=='habilitado'||($expectedHash!==null&&!hash_equals($expectedHash,$auth['clave_hash']??'')))fail(401,'Las credenciales cambiaron. Inicia sesión nuevamente.');
 return $auth;
}
function signedIn(int $id,?string $expectedHash=null):void{$auth=verifiedAuthSnapshot(one('SELECT u.estado,u.clave_hash,a.nivel,a.cambiar_clave FROM usuarios u LEFT JOIN administradores a ON a.usuario_id=u.id AND a.activo=1 WHERE u.id=?',[$id]),$expectedHash);$_SESSION=[];session_regenerate_id(true);$_SESSION['uid']=$id;$_SESSION['auth_stamp']=authStamp($auth['clave_hash']??null,$auth['nivel']??null,(bool)($auth['cambiar_clave']??false));$_SESSION['last_seen']=time();csrf();}
function registerAccount(?array $google=null):int{acceptTerms();$n=bounded(field('nombres'),1,80,'nombres');$a=bounded(field('apellidos'),1,100,'apellidos');$u=username(field('username'));$mail=email($google?$google['email']:field('correo'));$hash=$google?null:passwordNew(rawField('password'));try{return atomic(function()use($n,$a,$u,$mail,$hash,$google){run('INSERT INTO usuarios(username,nombres,apellidos,correo,clave_hash,correo_verificado_en,terminos_version,terminos_aceptados_en) VALUES(?,?,?,?,?,?,?,UTC_TIMESTAMP(6))',[$u,$n,$a,$mail,$hash,$google?gmdate('Y-m-d H:i:s'):null,env('TERMS_VERSION')]);$id=(int)db()->lastInsertId();if($google)run('INSERT INTO identidades_google(google_sub,usuario_id) VALUES(?,?)',[$google['sub'],$id]);return $id;});}catch(PDOException $e){if($e->getCode()==='23000')fail(409,'El usuario o correo ya está registrado. No se vinculará una cuenta automáticamente.');throw $e;}}
// File-backed rate limiting scoped to the private installation.
function limitLogin(string $scope,int $limit=8):void{$dir=privateStorageDir('private/limits');$key=hash('sha256',$scope.'|'.($_SERVER['REMOTE_ADDR']??'cli'));$file=$dir.'/'.$key;$f=openPrivateStateFile($file);try{if(!flock($f,LOCK_EX))fail(503,'Control de acceso no disponible.');$s=json_decode(stream_get_contents($f),true);$now=time();if(!is_array($s)||($s['until']??0)<=$now)$s=['until'=>$now+900,'count'=>0];if($s['count']>=$limit)fail(429,'Demasiados intentos. Intenta nuevamente más tarde.');$s['count']++;rewind($f);ftruncate($f,0);fwrite($f,json_encode($s));fflush($f);}finally{flock($f,LOCK_UN);fclose($f);}}
function loginAccount():void{limitLogin('login');$identifier=strtolower(field('identity'));$p=rawField('password');if(strlen($identifier)>254||strlen($p)>72||str_contains($p,"\0"))fail(401,'Credenciales incorrectas.');$u=one('SELECT id,username,correo,clave_hash,estado FROM usuarios WHERE username=? OR correo=? LIMIT 1',[$identifier,$identifier]);if($u&&(!migrationLoginAllowed($u)||(presentationRequested()&&!presentationIdentity($u))))$u=null;$hash=$u['clave_hash']??'[HASH_FICTICIO_OMITIDO]';$ok=password_verify($p,$hash);if(!$u||!$u['clave_hash']||!$ok||$u['estado']!=='habilitado')fail(401,'Credenciales incorrectas.');signedIn((int)$u['id'],$u['clave_hash']);}
function saveProfile(array $u):void{$n=bounded(field('nombres'),1,80,'nombres');$a=bounded(field('apellidos'),1,100,'apellidos');$name=username(field('username'));$b=birth(field('fecha_nacimiento'));try{run('UPDATE usuarios SET nombres=?,apellidos=?,username=?,fecha_nacimiento=? WHERE id=?',[$n,$a,$name,$b,$u['id']]);}catch(PDOException $e){if($e->getCode()==='23000')fail(409,'Ese username no está disponible.');throw $e;}}
function savePrefs(array $u):void{
 $id=(int)$u['id'];
 if(field('skip')==='1'){
  atomic(function()use($id){
   if(!one("SELECT id FROM usuarios WHERE id=? AND estado='habilitado' FOR UPDATE",[$id]))fail(403,'Cuenta no disponible.');
   run('UPDATE usuarios SET preferencias_completadas=1 WHERE id=?',[$id]);
  });
  return;
 }
 $ids=$_POST['intereses']??[];
 if(!is_array($ids))fail(422,'Preferencias inválidas.');
 $ids=array_values(array_unique(array_map(fn($x)=>positive(is_string($x)?$x:''),$ids)));
 if(count(specialties())<3)fail(422,'Todavía no hay suficientes especialidades disponibles. Puedes pulsar Omitir.');
 if(count($ids)!==3)fail(422,'Elige tres especialidades o pulsa Omitir.');
 atomic(function()use($id,$ids){
  if(!one("SELECT id FROM usuarios WHERE id=? AND estado='habilitado' FOR UPDATE",[$id]))fail(403,'Cuenta no disponible.');
  sort($ids,SORT_NUMERIC);
  foreach($ids as $specialty)if(!one('SELECT id FROM especialidades WHERE id=? AND activo=1 FOR UPDATE',[$specialty]))fail(422,'Especialidad no disponible.');
  run('DELETE FROM preferencias_usuario WHERE usuario_id=?',[$id]);
  foreach($ids as $specialty)run('INSERT INTO preferencias_usuario(usuario_id,especialidad_id) VALUES(?,?)',[$id,$specialty]);
  run('UPDATE usuarios SET preferencias_completadas=1 WHERE id=?',[$id]);
 });
}
function currentPasswordMatches(?string $hash,string $password):bool{return $hash!==null&&strlen($password)<=72&&!str_contains($password,"\0")&&password_verify($password,$hash);}
function changePassword(array $u):void{
 limitLogin('password');$old=rawField('old_password');$hash=passwordNew(rawField('password'));
 atomic(function()use($u,$hash,$old){
  $a=one('SELECT clave_hash,estado FROM usuarios WHERE id=? FOR UPDATE',[$u['id']]);
  if(!$a||$a['estado']!=='habilitado'||!currentPasswordMatches($a['clave_hash'],$old))fail(403,'Contraseña actual incorrecta.');
  run('UPDATE usuarios SET clave_hash=? WHERE id=?',[$hash,$u['id']]);
  run("UPDATE tokens_cuenta SET usado_en=UTC_TIMESTAMP(6) WHERE usuario_id=? AND finalidad='recuperar_clave' AND usado_en IS NULL",[$u['id']]);
  run('UPDATE administradores SET cambiar_clave=0 WHERE usuario_id=?',[$u['id']]);
  audit((int)$u['id'],'cambio_clave','usuario',(int)$u['id']);
 });signedIn((int)$u['id'],$hash);
}
