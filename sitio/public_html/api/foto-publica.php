<?php
// Sirve exclusivamente imágenes públicas generadas por uploadFile; nunca comprobantes.
declare(strict_types=1);
ini_set('display_errors','0');
function fotoNoDisponible(): void {
    http_response_code(404);
    header('Cache-Control: no-store');
    exit;
}
$nombre=$_GET['f']??'';
if(!is_string($nombre)||!preg_match('/\A[a-f0-9]{40}\.(jpg|png|webp)\z/D',$nombre)) fotoNoDisponible();
$directorio=realpath(dirname(__DIR__).'/media');
if($directorio===false) fotoNoDisponible();
$ruta=realpath($directorio.DIRECTORY_SEPARATOR.$nombre);
if($ruta===false || dirname($ruta)!==$directorio || !is_file($ruta) || !is_readable($ruta)) fotoNoDisponible();
$size=filesize($ruta);
if($size===false || $size<1 || $size>8*1024*1024) fotoNoDisponible();
$tipos=['jpg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp'];
$esperado=$tipos[pathinfo($nombre,PATHINFO_EXTENSION)];
$info=@getimagesize($ruta);
if($info===false || ($info['mime']??'')!==$esperado) fotoNoDisponible();
header('Content-Type: '.$esperado);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=3600');
header('Content-Length: '.$size);
readfile($ruta);
