<?php
declare(strict_types=1);
// Filesystem helpers for the existing Fase 06 modules; no hosted academic mode.
function pathWithin(string $path,string $root):bool{$p=rtrim(str_replace('\\','/',$path),'/');$r=rtrim(str_replace('\\','/',$root),'/');if(PHP_OS_FAMILY==='Windows'){$p=strtolower($p);$r=strtolower($r);}return $p===$r||str_starts_with($p,$r.'/');}
function privateStorageDir(string $child): string {
    if (!preg_match('~^[a-z]+(?:/[a-z]+)*$~D', $child)) {
        fail(503, 'Directorio privado no válido.');
    }
    $base = env('STORAGE_PATH') ?: ROOT.'/storage';
    $public = realpath(ROOT.'/public');
    if ($public === false || is_link($base)) {
        fail(503, 'Almacenamiento privado no válido.');
    }
    // Resolve an existing ancestor before creating anything.
    $ancestor = $base;
    while (!file_exists($ancestor) && dirname($ancestor) !== $ancestor) {
        $ancestor = dirname($ancestor);
    }
    $resolved = realpath($ancestor);
    if ($resolved === false || pathWithin($resolved, $public)) {
        fail(503, 'El almacenamiento debe estar fuera de public.');
    }
    if (!is_dir($base) && !@mkdir($base, 0700, true) && !is_dir($base)) {
        fail(503, 'Almacenamiento no disponible.');
    }
    $root = realpath($base);
    if ($root === false || pathWithin($root, $public)) {
        fail(503, 'Almacenamiento privado no válido.');
    }
    $path = $root;
    foreach (explode('/', $child) as $part) {
        $next = $path.'/'.$part;
        if (is_link($next)) {
            fail(503, 'Directorio privado enlazado no permitido.');
        }
        if (!is_dir($next) && !@mkdir($next, 0700) && !is_dir($next)) {
            fail(503, 'Almacenamiento no disponible.');
        }
        $path = realpath($next);
        if ($path === false || !pathWithin($path, $root)) {
            fail(503, 'Directorio fuera del almacenamiento.');
        }
    }
    return $path;
}

/** @return resource Regular private file used with flock by the caller. */
function openPrivateStateFile(string $path) {
    if (is_link($path) || (file_exists($path) && !is_file($path))) {
        fail(503, 'Archivo privado no válido.');
    }
    $previous = umask(0077);
    try {
        $handle = @fopen($path, 'c+b');
    } finally {
        umask($previous);
    }
    if ($handle === false) {
        fail(503, 'Archivo privado no disponible.');
    }
    return $handle;
}
function storedMediaPath(string $name):?string{if(!mediaName($name))return null;$dir=mediaDir();$path=$dir.'/'.$name;if(is_link($path)||!is_file($path))return null;$real=realpath($path);return $real&&dirname($real)===$dir?$real:null;}
function withMediaWriteLock(callable $action):mixed{$dir=privateStorageDir('private');$path=$dir.'/media.lock';$h=openPrivateStateFile($path);try{if(!flock($h,LOCK_EX|LOCK_NB))fail(409,'Otra imagen se está procesando. Reintenta.');return $action();}finally{flock($h,LOCK_UN);fclose($h);}}
function mediaQuotaAvailable(int $extra=0):bool{$total=$extra;$dir=mediaDir();$count=0;foreach(new DirectoryIterator($dir) as $entry){if($entry->isDot())continue;if(++$count>100000)return false;if($entry->isLink())return false;if($entry->isFile()&&mediaName($entry->getFilename()))$total+=$entry->getSize();if($total>104857600)return false;}return true;}
function imageMemoryAllowed(int $width,int $height):bool{$limit=ini_get('memory_limit');$bytes=$limit==='-1'?134217728:(int)$limit*(match(strtolower(substr($limit,-1))){'g'=>1073741824,'m'=>1048576,'k'=>1024,default=>1});$ratio=min(1,1200/max(1,$width,$height));$needed=$width*$height*12+(int)($width*$height*$ratio*$ratio)*8+16777216;return memory_get_usage(true)+$needed<min($bytes,134217728);}
function appOrigin(string $value,bool $httpsOnly=false):?string{if(preg_match('/[\x00-\x20\x7f]/',$value))return null;$p=parse_url($value);if(!$p||!in_array($p['scheme']??'',['http','https'],true)||($httpsOnly&&$p['scheme']!=='https')||empty($p['host'])||isset($p['user'],$p['pass'])||isset($p['user'])||isset($p['pass'])||isset($p['query'])||isset($p['fragment'])||!in_array($p['path']??'',['','/'],true))return null;return $p['scheme'].'://'.strtolower($p['host']).(isset($p['port'])?':'.$p['port']:'');}
function financialEnvironmentAllowed():bool{
 $mode=env('APP_ENV','development');$name=env('DB_NAME');$dest=env('PAYMENT_DESTINATION_KEY');
 if($mode==='development')return in_array(env('DB_HOST'),['127.0.0.1','localhost','::1'],true)&&preg_match('/^tayta_test(?:_[a-zA-Z0-9_]+)?$/D',$name)===1&&$dest==='qa';
 if($mode!=='production')return false;
 return appOrigin(env('APP_URL'),true)!==null&&!preg_match('/^tayta_(?:test|academic)(?:_|$)/i',$name)&&!preg_match('/^(?:qa|academic)(?:_|$)/i',$dest)&&$name!==''&&$dest!==''&&is_file(env('DB_TLS_CA'));
}

// Refuse accidental relabeling of QA data as production, including read-only dashboards.
// This is a fail-closed fixture detector, not a migration/import or a shared academic mode.
function productionFixtureDataPresent(PDO $connection):bool{
 $q=$connection->query("SELECT EXISTS(SELECT 1 FROM usuarios WHERE correo LIKE '%.invalid' OR terminos_version REGEXP '^qa([-_]|$)') OR EXISTS(SELECT 1 FROM abonos WHERE destino_clave REGEXP '^(qa|academic)([_-]|$)') AS found");return (int)$q->fetchColumn()===1;
}
