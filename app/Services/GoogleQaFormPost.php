<?php
declare(strict_types=1);

// Private single-learner sign-in, with no registration, identity writes or role changes.
function googleQaHostedConfig():array {
 static $cached=null;
 if($cached!==null)return $cached;
 $cached=[];
 $public=realpath(ROOT.'/public');
 if($public===false||PHP_OS_FAMILY==='Windows')return $cached;
 try{$private=privateStorageDir('private/oauth');}catch(Throwable $e){return $cached;}
 if(is_link($private)||pathWithin($private,$public)||pathWithin($public,$private))return $cached;
 $dirMode=@fileperms($private);$owner=@fileowner($private);
 if($dirMode===false||($dirMode&0777)!==0700||$owner===false
   ||(function_exists('posix_geteuid')&&$owner!==posix_geteuid()))return $cached;
 $candidate=$private.'/presentation-google.json';$path=realpath($candidate);
 if(is_link($candidate)||$path===false||dirname($path)!==$private||!is_file($path)||!is_readable($path)||fileowner($path)!==$owner)return $cached;
 $permissions=@fileperms($path);
 if($permissions===false)return $cached;
 if(($permissions&0777)!==0600){if(!@chmod($path,0600))return $cached;clearstatcache(true,$path);}
 $permissions=@fileperms($path);if($permissions===false||($permissions&0777)!==0600)return $cached;

 $json=@file_get_contents($path,false,null,0,8193);
 if(!is_string($json)||strlen($json)>8192)return $cached;
 $data=json_decode($json,true,8);
 $fields=['enabled','log_policy_approved','id','secret','callback','sub_sha256','learner_username'];
 if(!is_array($data)||count($data)!==count($fields)||array_diff($fields,array_keys($data)))return $cached;
 if(($data['learner_username']??null)!=='tayta_presenta_alumno'||$data['enabled']!==true||$data['log_policy_approved']!==true)return $cached;
 if(!is_string($data['id'])||preg_match('/^[A-Za-z0-9._-]{1,255}$/D',$data['id'])!==1
  ||!is_string($data['secret'])||preg_match('/^[A-Za-z0-9._-]{1,255}$/D',$data['secret'])!==1
  ||!is_string($data['callback'])||!in_array($data['callback'],['https://'.PRESENTATION_HOST.'/?r=google_formpost'],true)
  ||!is_string($data['sub_sha256'])||preg_match('/^[a-f0-9]{64}$/D',$data['sub_sha256'])!==1)return $cached;
 return $cached=$data;
}

function googleQaHostedReady():bool {
 return env('APP_ENV')==='production'&&env('DB_NAME')===PRESENTATION_DB&&presentationConfigValid()
  && extension_loaded('curl')&&!enabled('NOTIFICATION_EMAIL_ENABLED')&&googleQaHostedConfig()!==[];
}

const QA_POST_COOKIE='__Host-TAYTA_OAUTH_POST';
function qaFormPostRoute(string $r,string $method):bool {
 return googleQaHostedReady()&&(($r==='google_qa_start'&&$method==='POST')||($method==='GET'&&in_array($r,['google_qa_prompt','google_qa_final'],true)));
}
function qaFormPostBinding():string {
 if(session_status()!==PHP_SESSION_ACTIVE||session_id()===''||isset($_SESSION['uid']))fail(403,'Inicia la prueba sin otra cuenta abierta.');
 return hash('sha256',session_id().'|'.csrf().'|'.presentationExpiry());
}
function qaFormPostSignIn(array $config,?callable $lookup=null):void {
 if(isset($_SESSION['uid'])||($config['learner_username']??null)!=='tayta_presenta_alumno')fail(403,'Cuenta no autorizada.');
 $lookup??='one'; $u=$lookup("SELECT id,username,correo,clave_hash,estado,terminos_version FROM usuarios WHERE username=? AND NOT EXISTS(SELECT 1 FROM administradores WHERE usuario_id=usuarios.id) AND NOT EXISTS(SELECT 1 FROM perfiles_docentes WHERE usuario_id=usuarios.id)",[$config['learner_username']]);
 if(!$u||$u['username']!==$config['learner_username']||!presentationIdentity($u)||$u['estado']!=='habilitado'||$u['terminos_version']!=='qa-presentacion'||!is_string($u['clave_hash'])||$u['clave_hash']==='')fail(403,'Cuenta academica no autorizada.');
 $_SESSION=[];if(!session_regenerate_id(true))fail(503,'No se pudo iniciar la sesion.');
 $_SESSION['uid']=(int)$u['id'];$_SESSION['auth_stamp']=authStamp($u['clave_hash'],null,false);$_SESSION['last_seen']=time();$_SESSION['presentation_expires']=presentationExpiry();csrf();
}
function qaFormPostConfigBinding(array $c):string{return hash('sha256',$c['id'].'|'.$c['callback'].'|'.$c['sub_sha256'].'|'.$c['learner_username']);}function qaFormPostState(string $key,callable $work):mixed {
 if(preg_match('/^[a-f0-9]{64}$/D',$key)!==1)fail(403,'Sesión de verificación no válida.');
 $f=openPrivateStateFile(privateStorageDir('private').'/google-formpost-'.$key.'.json');
 try{if(!flock($f,LOCK_EX))fail(503,'Verificacion no disponible.');
 $st=json_decode((string)stream_get_contents($f,16384),true,8);[$next,$result]=$work(is_array($st)?$st:[]);
 rewind($f);if(!ftruncate($f,0)||fwrite($f,json_encode($next,JSON_THROW_ON_ERROR))===false||!fflush($f))fail(503,'Verificacion no disponible.');return $result;
 }finally{fclose($f);}
}
function qaFormPostCookie(string $v,int $expires):void{
 setcookie(QA_POST_COOKIE,$v,['expires'=>$expires,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'None']);
}
function qaFormPostBody():array{
 if($_SERVER['REQUEST_METHOD']!=='POST'||array_keys($_GET)!==['r']||strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE']??'')[0]))!=='application/x-www-form-urlencoded'
 ||($_SERVER['HTTP_ORIGIN']??'')!=='https://accounts.google.com'||(int)($_SERVER['CONTENT_LENGTH']??0)>8192)fail(403,'Respuesta Google no valida.');
 foreach(['state','code','iss'] as $k)if(!is_string($_POST[$k]??null))fail(403,'Respuesta Google no valida.');
 if($_POST['iss']!=='https://accounts.google.com')fail(403,'Emisor Google no valido.');
 return [$_POST['state'],$_POST['code']];
}
function qaFormPostReceive():never {
 if(!googleQaHostedReady())fail(404,'Verificacion no disponible.');
 [$state,$code]=qaFormPostBody();$cookie=$_COOKIE[QA_POST_COOKIE]??'';
 if(!is_string($cookie)||preg_match('/^[a-f0-9]{64}$/D',$cookie)!==1)go('login',['motivo'=>'google_vencido']);
 $config=googleQaHostedConfig();$cb=qaFormPostConfigBinding($config);
 $key=hash('sha256',$cookie);
 try{qaFormPostAccept($key,$state,$code,$cookie,$config,$cb);}catch(Problem $e){
  if($e->status!==410)throw $e;
  qaFormPostCookie('',time()-3600);go('login',['motivo'=>'google_vencido']);
 }
 qaFormPostCookie('',time()-3600);
 go('google_qa_final');
}
function qaFormPostAccept(string $key,string $state,string $code,string $cookie,array $config,string $cb,?callable $transport=null):void {
 $intent=qaFormPostState($key,static function(array $p)use($state,$code,$cookie,$cb){
  if(!hash_equals($p['config']??'',$cb)||!hash_equals($p['cookie']??'',hash('sha256',$cookie)))return [$p,null];
  $now=time();$until=$p['expires']??null;
  if(is_int($until)&&$until<=$now&&googleStateValid($p,$state,$code,$until-1))return [[],false];
  if(!googleStateValid($p,$state,$code,$now))return [$p,null];
  return [[], $p];
 });
 if($intent===false)fail(410,'El intento con Google venció.');
 if(!$intent)fail(403,'Verificación de Google no válida. Inicia un intento nuevo.');
 $id=googleIdentity($code,$intent['verifier'],$transport,$config);
 if(!hash_equals($config['sub_sha256'],hash('sha256',$id['sub'])))fail(403,'Cuenta Google no autorizada.');
 qaFormPostState($key,static fn(array $p)=>$p!==[]?[$p,false]:[['result'=>true,'binding'=>$intent['binding'],'config'=>$intent['config'],'expires'=>time()+60],true]);
}
function qaFormPostDispatch(string $route):never {
 $bind=qaFormPostBinding();$config=googleQaHostedConfig();$cb=qaFormPostConfigBinding($config);
 if($route==='google_qa_start'){
  limitLogin('google-formpost-start',8);$cookie=bin2hex(random_bytes(32));
  $key=hash('sha256',$cookie);$_SESSION['google_qa_intent_key']=$key;
  qaFormPostState($key,static fn(array $p)=>[['binding'=>$bind,'config'=>$cb,'expires'=>time()+300,'state'=>bin2hex(random_bytes(32)),'verifier'=>bin2hex(random_bytes(48)),'cookie'=>hash('sha256',$cookie)],true]);
  qaFormPostCookie($cookie,time()+300);go('google_qa_prompt');
 }
 $key=$_SESSION['google_qa_intent_key']??'';
 if(!is_string($key)||preg_match('/^[a-f0-9]{64}$/D',$key)!==1)go('login',['motivo'=>'google_vencido']);
 $intent=qaFormPostState($key,static function(array $p)use($bind,$route,$cb){
  if(($p['expires']??0)<=time()||!hash_equals($p['binding']??'',$bind)||!hash_equals($p['config']??'',$cb))return [$p,null];
  if($route==='google_qa_final'&&($p['result']??null)!==true)return [$p,null];
  return [$route==='google_qa_final'?[]:$p,$p];
 });
 if(!$intent)go('login',['motivo'=>'google_vencido']);
 if($route==='google_qa_final'){
  unset($_SESSION['google_qa_intent_key']);
  if(($intent['result']??null)!==true)fail(403,'No hay verificacion pendiente.');
  qaFormPostSignIn($config);go('inicio');
 }
 if(!isset($intent['state'],$intent['verifier']))go('login',['motivo'=>'google_vencido']);
 $url=googleAuthorizationUrl($intent['state'],$intent['verifier'],googleQaHostedConfig());
 presentationLogin('<a rel="noreferrer" class="btn" href="'.h($url).'">Continuar con Google</a>');exit;
}
function qaFormPostButton():string {
 return googleQaHostedReady()?formStart('google_qa_start').'<button class="btn">Continuar con Google</button></form>':'';
}