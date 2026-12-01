<?php
declare(strict_types=1);
ini_set('display_errors','0');
session_set_cookie_params(['httponly'=>true,'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off','samesite'=>'Lax','path'=>'/']);
session_start();
$config=require dirname(__DIR__,2).'/tayta-config.php';
$db=null;
require_once __DIR__.'/actualizacion-tayta.php';
function database(){
 global $db,$config;
 if($db instanceof PDO)return $db;
 try{
  $conexion=new PDO($config['dsn'],$config['user'],$config['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
  $conexion->exec("SET time_zone='+00:00'");
  try{actualizarTayta($conexion);}catch(Throwable $e){error_log("TAYTA actualización v5: ".$e->getMessage());throw new DomainException("No se pudo completar la actualización segura de TAYTA.");}
  $db=$conexion;
  return $db;
 }catch(PDOException $e){
  error_log("TAYTA MySQL: ".$e->getCode());
  throw new DomainException("No se pudo conectar con la base de datos. El administrador debe revisar los datos MySQL del hosting en tayta-config.php.");
 }
}
date_default_timezone_set('America/Lima');
function query($sql,...$args){ $q=database()->prepare($sql);$q->execute($args);return $q;}
function one($sql,...$args){return query($sql,...$args)->fetch();}
function esc($s){return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function uid(){return (int)($_SESSION['uid']??0);}
function role($n){if((int)$n===3&&!empty($_SESSION['auth_google']))return false;return one('SELECT 1 FROM usuario_rol WHERE usuario_id=? AND rol_id=?',uid(),$n);}
function need($n){if(!role($n))throw new DomainException('Inicia sesión con el perfil correspondiente.');}
function field($k){return trim($_POST[$k]??'');}
function uploadFile($k,$types,$limit,$private=false){
 $f=$_FILES[$k]??null;if(!$f || $f['error']===UPLOAD_ERR_NO_FILE)return null;
 if($f['error']!==UPLOAD_ERR_OK || $f['size']>$limit)throw new DomainException('El archivo supera el límite del servidor o la subida falló.');
 $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);if(!isset($types[$mime]))throw new DomainException('Formato de archivo no permitido.');
 $name=bin2hex(random_bytes(20)).'.'.$types[$mime];$dir=$private?dirname(__DIR__,2).'/tayta-comprobantes':dirname(__DIR__).'/media';
 if(!is_dir($dir)&&!mkdir($dir,0750,true))throw new RuntimeException();
 if(!move_uploaded_file($f['tmp_name'],$dir.'/'.$name))throw new RuntimeException();
 return $private?$name:'media/'.$name;
}

// El cron privado existente sigue apuntando al mismo archivo. No se mueve ni se reemplaza.
if(PHP_SAPI==='cli' && realpath($_SERVER['SCRIPT_FILENAME']??'')===realpath(dirname(__DIR__,2).'/tayta-correo.php') && is_file(dirname(__DIR__,2).'/tayta-correo.php')){
 define('TAYTA_CORREO_INTERNO',true);
 require __DIR__.'/correo-interno.php';
 exit;
}
