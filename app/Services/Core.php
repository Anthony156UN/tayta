<?php
declare(strict_types=1);
final class Problem extends RuntimeException { public function __construct(public readonly int $status,string $message){parent::__construct($message);} }
function env(string $key,string $default=''): string { static $values=null; if($values===null){$values=[]; $file=ROOT.'/.env'; if(is_file($file)){foreach(file($file,FILE_IGNORE_NEW_LINES)?:[] as $line){$line=trim($line); if($line===''||str_starts_with($line,'#'))continue; if(!preg_match('/^([A-Z][A-Z0-9_]*)=(.*)$/D',$line,$m))throw new RuntimeException('Configuración inválida'); $v=trim($m[2]); if(strlen($v)>=2&&(($v[0]==='"'&&str_ends_with($v,'"'))||($v[0]==="'"&&str_ends_with($v,"'"))))$v=substr($v,1,-1); $values[$m[1]]=$v;}}} $external=getenv($key);return $external!==false?$external:($values[$key]??$default); }
function enabled(string $key):bool{return env($key)==='true';}
function db():PDO {static $pdo=null;if($pdo)return $pdo;if(!in_array('mysql',PDO::getAvailableDrivers(),true)||env('DB_USER')==='')throw new Problem(503,'La conexión a la base de datos aún no está configurada.');$host=env('DB_HOST','127.0.0.1');$port=env('DB_PORT','3306');$name=env('DB_NAME','tayta_test');if(!preg_match('/^[a-zA-Z0-9_.:-]+$/D',$host)||!ctype_digit($port)||!preg_match('/^[a-zA-Z0-9_]+$/D',$name))throw new RuntimeException('Configuración DB inválida');$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC];$ca=env('DB_TLS_CA');if($ca!==''){$options[\Pdo\Mysql::ATTR_SSL_CA]=$ca;$options[\Pdo\Mysql::ATTR_SSL_VERIFY_SERVER_CERT]=true;}try{$pdo=new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4",env('DB_USER'),env('DB_PASSWORD'),$options);$pdo->exec("SET time_zone = '+00:00'");if(presentationRequested()&&(!presentationConfigValid()||!presentationDatasetValid($pdo))){$pdo=null;fail(503,'La base de la presentación no está disponible.');}if(!presentationRequested()&&env('APP_ENV')==='production'&&productionFixtureDataPresent($pdo)){$pdo=null;fail(503,'Esta base contiene datos de pruebas. No puede utilizarse como instalación real.');}}catch(PDOException $e){$pdo=null;error_log('TAYTA DB connection failed');throw new Problem(503,'La base de datos no está disponible.');}return $pdo;}
function rows(string $sql,array $args=[]):array{$s=db()->prepare($sql);$s->execute($args);return $s->fetchAll();}
function one(string $sql,array $args=[]):?array{return rows($sql,$args)[0]??null;}
function run(string $sql,array $args=[]):int{$s=db()->prepare($sql);$s->execute($args);return $s->rowCount();}
function atomic(callable $fn):mixed{$p=db();$p->beginTransaction();try{$r=$fn();$p->commit();return $r;}catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}}
function h(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function url(string $r,array $params=[]):string{return '?'.http_build_query(['r'=>$r]+$params);}
function go(string $r,array $params=[]):never{header('Location: '.url($r,$params),true,303);exit;}
function fail(int $status,string $msg):never{throw new Problem($status,$msg);}
function field(string $k):string{$v=$_POST[$k]??'';return is_string($v)?trim($v):'';}
function rawField(string $k):string{$v=$_POST[$k]??'';return is_string($v)?$v:'';}
function query(string $k):string{$v=$_GET[$k]??'';return is_string($v)?trim($v):'';}
function textLen(string $v):int{return preg_match_all('/./us',$v,$m)?:0;}
function bounded(string $v,int $min,int $max,string $label):string{if(!preg_match('//u',$v)||textLen($v)<$min||textLen($v)>$max)fail(422,"Revisa $label (entre $min y $max caracteres).");return $v;}
function positive(string $v,int $max=PHP_INT_MAX):int{if(!preg_match('/^[1-9][0-9]{0,17}$/D',$v)|| (int)$v>$max)fail(422,'Identificador o cantidad inválida.');return (int)$v;}
function cents(string $s):int{if(!preg_match('/^([0-9]{1,7})(?:[.,]([0-9]{1,2}))?$/D',$s,$m))fail(422,'Importe inválido.');return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');}
function money(int|string $v):string{return 'S/ '.number_format((int)$v/100,2,'.',',');}
function lima(string $utc):string{return (new DateTimeImmutable($utc,new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('America/Lima'))->format('d/m/Y · H:i');}
function utcFromLima(string $v):string{$d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$v,new DateTimeZone('America/Lima'));if(!$d||$d->format('Y-m-d\TH:i')!==$v)fail(422,'Fecha u hora inválida.');return $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');}
function csrf():string{return $_SESSION['csrf']??=bin2hex(random_bytes(32));}
function postGuard():void{
 if($_SERVER['REQUEST_METHOD']!=='POST')fail(405,'Método no permitido.');
 $token=$_SESSION['csrf']??null;
 if(is_string($token)&&$token!==''&&hash_equals($token,field('csrf')))return;
 if(presentationProtectedPost(query('r'))&&currentUser()===null)presentationLoginRequired('POST');
 fail(403,'El formulario venció o dejó de ser válido. Vuelve a abrirlo antes de enviar de nuevo.');
}
function tokenField():string{return '<input type="hidden" name="csrf" value="'.h(csrf()).'">';}
function flash(string $message):void{$_SESSION['flash']=$message;}
function takeFlash():string{$v=$_SESSION['flash']??'';unset($_SESSION['flash']);return $v;}
function startSession():void{if(env('APP_ENV','development')==='production'&&!str_starts_with(env('APP_URL'),'https://'))throw new RuntimeException('HTTPS requerido');ini_set('session.use_strict_mode','1');ini_set('session.use_only_cookies','1');session_cache_limiter('');session_name(presentationRequested()?'TAYTA_PRESENT_SID':'TAYTA_SID');session_set_cookie_params(['httponly'=>true,'secure'=>env('APP_ENV')==='production'||(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'),'samesite'=>'Lax','path'=>'/']);session_start();if(isset($_SESSION['uid'])&&time()-($_SESSION['last_seen']??0)>3600){$_SESSION=[];session_regenerate_id(true);}if(isset($_SESSION['uid']))$_SESSION['last_seen']=time();}
function currentUser():?array{if(empty($_SESSION['uid']))return null;$u=one('SELECT u.id,u.username,u.nombres,u.apellidos,u.correo,u.fecha_nacimiento,u.preferencias_completadas,u.estado,u.correo_verificado_en,u.clave_hash,a.nivel admin_nivel,a.cambiar_clave admin_temporal FROM usuarios u LEFT JOIN administradores a ON a.usuario_id=u.id AND a.activo=1 WHERE u.id=?',[(int)$_SESSION['uid']]);if(!$u||!migrationLoginAllowed($u)||(presentationRequested()&&!presentationAccount($u))||$u['estado']!=='habilitado'||!hash_equals($_SESSION['auth_stamp']??'',authStamp($u['clave_hash']??null,$u['admin_nivel']??null,(bool)($u['admin_temporal']??false)))){$_SESSION=[];session_regenerate_id(true);return null;}unset($u['clave_hash']);return $u;}
function authStamp(?string $hash,?string $role=null,bool $temporary=false):string{return hash('sha256',($hash??'google-only').'|'.($role??'user').'|'.(int)$temporary);}
function user():array{return currentUser()??fail(401,'Inicia sesión para continuar.');}
function admin(array $u):array{return one('SELECT nivel,cambiar_clave FROM administradores WHERE usuario_id=? AND activo=1',[$u['id']])??fail(403,'Acceso administrativo restringido.');}
function adminReady(array $u):array{$a=admin($u);if($a['cambiar_clave'])fail(403,'Cambia tu contraseña temporal desde Mi perfil.');return $a;}
function suspended(int $id):bool{return one("SELECT id FROM sanciones WHERE usuario_id=? AND tipo='suspension' AND revocado_en IS NULL AND inicio_en<=UTC_TIMESTAMP(6) AND vence_en>UTC_TIMESTAMP(6) LIMIT 1",[$id])!==null;}
function activeTeacher(int $id):bool{return one("SELECT p.id FROM ciclos_docentes c JOIN ".migrationPeriodTable()." p ON p.ciclo_id=c.id WHERE c.docente_id=? AND c.estado='abierto' AND p.inicio_en<=UTC_TIMESTAMP(6) AND p.vence_en>UTC_TIMESTAMP(6) LIMIT 1",[$id])!==null;}
function audit(int $uid,string $action,string $entity,int $id):void{run('INSERT INTO auditoria(actor_id,accion,entidad,entidad_id) VALUES(?,?,?,?)',[$uid,$action,$entity,$id]);}
