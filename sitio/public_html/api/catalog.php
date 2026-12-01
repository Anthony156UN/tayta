<?php
require __DIR__.'/base.php';
require_once __DIR__.'/plan-docente.php';
header('Content-Type: application/json; charset=utf-8');
header("Cache-Control: private, no-store");
try {
$classes=query("SELECT s.id,t.titulo title,t.especialidad category,CONCAT(u.nombres,' ',u.apellidos) teacher,COALESCE(d.nombre,'En línea') place,s.precio price,s.inicio inicio_utc,TIMESTAMPDIFF(MINUTE,s.inicio,s.fin) duracion_minutos,IF(s.modalidad='virtual','Virtual','Presencial') mode,COALESCE(t.portada,'assets/workshop.webp') image,'center' AS `position`,COALESCE(ROUND(AVG(v.estrellas),1),'—') rating,COUNT(v.reserva_id) reviews FROM sesion s JOIN taller t ON t.id=s.taller_id JOIN usuario u ON u.id=t.maestro_id LEFT JOIN distrito d ON d.id=s.distrito_id LEFT JOIN reserva r ON r.sesion_id=s.id LEFT JOIN valoracion v ON v.reserva_id=r.id WHERE t.publicado=1 AND ".condicionVigenciaTaller()." AND s.inicio>UTC_TIMESTAMP() GROUP BY s.id,t.id,u.id,d.id ORDER BY s.inicio,s.id")->fetchAll();
$teachers=query("SELECT m.usuario_id id,CONCAT(u.nombres,' ',u.apellidos) name,m.biografia quote,m.video,m.foto image,COALESCE(MIN(t.especialidad),'Maestro de TAYTA') craft,COUNT(DISTINCT t.id) AS `classes`,'' AS `years`,COALESCE(ROUND(AVG(v.estrellas),1),'—') rating FROM maestro m JOIN usuario u ON u.id=m.usuario_id LEFT JOIN taller t ON t.maestro_id=u.id AND t.publicado=1 AND ".condicionVigenciaTaller()." LEFT JOIN sesion s ON s.taller_id=t.id LEFT JOIN reserva r ON r.sesion_id=s.id LEFT JOIN valoracion v ON v.reserva_id=r.id GROUP BY m.usuario_id,u.id ORDER BY u.apellidos,u.nombres,u.id")->fetchAll();
// Las imágenes públicas se devuelven con URL absoluta desde la raíz del sitio.
foreach($teachers as &$t){
    $foto=trim((string)($t['image']??''));
    $t['image']='/assets/profesor-sin-foto.svg';
    if(preg_match('~\A/?media/([a-f0-9]{40}\.(?:jpg|png|webp))\z~D',$foto,$m)){
        $archivo=dirname(__DIR__).'/media/'.$m[1];
        if(is_file($archivo)&&is_readable($archivo)) $t['image']='/api/foto-publica.php?f='.rawurlencode($m[1]);
    } elseif(preg_match('~\A/?assets/(teacher[123]\.webp|workshop\.webp)\z~D',$foto,$m)){
        if(is_file(dirname(__DIR__).'/assets/'.$m[1])) $t['image']='/assets/'.$m[1];
    }
}
unset($t);
echo json_encode(['classes'=>$classes,'teachers'=>$teachers,'name'=>$_SESSION['name']??'']);

} catch(Throwable $e){
 http_response_code(503);
 error_log('TAYTA catálogo: '.$e->getCode());
 echo json_encode(['error'=>'Catálogo temporalmente indisponible']);
}
