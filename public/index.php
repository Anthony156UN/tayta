<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
require ROOT.'/app/Controllers/Web.php';
header('Content-Type: text/html; charset=UTF-8'); if(presentationRequested())header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
header('X-Content-Type-Options: nosniff');header('Referrer-Policy: no-referrer');header('Cache-Control: no-store');header('X-Frame-Options: DENY');
ini_set('display_errors','0');date_default_timezone_set('America/Lima');
try{$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);if(!in_array($path,['/','/index.php'],true))fail(404,'No encontramos esa página.');$route=query('r')?:'inicio';if($route==='google_formpost')qaFormPostReceive();if(!presentationEntry($route,$_SERVER['REQUEST_METHOD'])){startSession();presentationActiveSession();dispatch($route);}}catch(Problem $e){page('TAYTA','<div class="card error-card" role="alert"><h2>No pudimos completar este paso</h2><p>'.h($e->getMessage()).'</p><p>Puedes volver a abrir la sección y revisar los datos.</p>'.linkTo('inicio','Ir al inicio').linkTo('perfil','Mi perfil').'</div>',null,'public',$e->status);}catch(Throwable $e){error_log('TAYTA failure: '.get_class($e).' at '.basename($e->getFile()).':'.$e->getLine());page('Servicio no disponible','<div class="card"><p>No fue posible completar la solicitud. No se muestran detalles privados.</p>'.linkTo('inicio','Volver al inicio').'</div>',null,'public',500);}
