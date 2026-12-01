<?php
// Verificador limitado a ID tokens RS256 de Google. No acepta claves del token.
declare(strict_types=1);
const TAYTA_GOOGLE_ID='1087374646286-aescbj041avmh5p8mt5cu88o3r8eb3es.apps.googleusercontent.com';
function tgDecode(string $s): string {
 if(!preg_match('/^[A-Za-z0-9_-]+$/D',$s)||strlen($s)%4===1)throw new DomainException('Credencial de Google inválida.');
 $d=base64_decode(strtr($s,'-_','+/').str_repeat('=',(4-strlen($s)%4)%4),true);
 if($d===false||rtrim(strtr(base64_encode($d),'+/','-_'),'=')!==$s)throw new DomainException('Credencial de Google inválida.');return $d;
}
function tgCertificados(): array {
 $url='https://www.googleapis.com/oauth2/v1/certs';$raw=false;
 if(function_exists('curl_init')){
  $c=curl_init($url);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>8,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
  $raw=curl_exec($c);$status=curl_getinfo($c,CURLINFO_HTTP_CODE);curl_close($c);if($status!==200)$raw=false;
 }else{
  $raw=@file_get_contents($url,false,stream_context_create(['http'=>['timeout'=>8,'follow_location'=>0],'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]),0,65536);
 }
 if(!is_string($raw)||strlen($raw)>65536)throw new RuntimeException('No hay conexión HTTPS con las claves públicas de Google.');
 $certs=json_decode($raw,true);if(!is_array($certs)||!$certs)throw new RuntimeException('Claves de Google no disponibles.');return $certs;
}
function tgVerificar(string $jwt,string $nonce,?callable $certProvider=null,?int $ahora=null): array {
 if(strlen($jwt)>16384||$nonce==='')throw new DomainException('Credencial de Google inválida.');
 $p=explode('.',$jwt);if(count($p)!==3)throw new DomainException('Credencial de Google inválida.');
 $h=json_decode(tgDecode($p[0]),true);$c=json_decode(tgDecode($p[1]),true);$sig=tgDecode($p[2]);
 if(!is_array($h)||!is_array($c)||($h['alg']??null)!=='RS256'||!is_string($h['kid']??null)||isset($h['crit']))throw new DomainException('Credencial de Google inválida.');
 $certs=($certProvider??'tgCertificados')();$pem=$certs[$h['kid']]??null;
 if(!is_string($pem)||!function_exists('openssl_verify')||openssl_verify($p[0].'.'.$p[1],$sig,$pem,OPENSSL_ALGO_SHA256)!==1)throw new DomainException('No se pudo verificar la firma de Google. Vuelve a intentarlo.');
 $now=$ahora??time();
 if(!in_array($c['iss']??null,['https://accounts.google.com','accounts.google.com'],true)||($c['aud']??null)!==TAYTA_GOOGLE_ID||(isset($c['azp'])&&$c['azp']!==TAYTA_GOOGLE_ID)||!is_int($c['exp']??null)||$c['exp']<=$now||!is_int($c['iat']??null)||$c['iat']>$now+60||$c['iat']<$now-600||(isset($c['nbf'])&&(!is_int($c['nbf'])||$c['nbf']>$now+60))||!is_string($c['nonce']??null)||!hash_equals($nonce,$c['nonce']))throw new DomainException('La sesión de Google venció o no corresponde a TAYTA.');
 if(!is_string($c['sub']??null)||!preg_match('/^[A-Za-z0-9_-]{1,255}$/D',$c['sub'])||!is_string($c['email']??null)||strlen($c['email'])>190||!filter_var($c['email'],FILTER_VALIDATE_EMAIL)||($c['email_verified']??false)!==true)throw new DomainException('Google no verificó el correo de esta cuenta.');
 return $c;
}
