<?php
declare(strict_types=1);
// Native mail is deliberately opt-in. Payment Gmail drafts do not use this transport.
function accountMailReady():bool{return env('MAIL_TRANSPORT')==='native'&&filter_var(env('MAIL_FROM'),FILTER_VALIDATE_EMAIL)!==false&&preg_match('~^https://[a-zA-Z0-9.-]+(?::[0-9]+)?/?$~D',env('APP_URL'))===1;}
function accountTokenHash(string $token):string{if(!preg_match('/^[a-f0-9]{64}$/D',$token))fail(422,'Enlace inválido o vencido.');return hash('sha256',$token,true);}
function issueAccountToken(int $id, string $purpose, ?callable $transport = null): void {
 if ($transport === null && !accountMailReady()) {
  fail(503, 'El envío de correo de cuentas aún no está habilitado.');
 }
 if ($transport !== null && (PHP_SAPI !== 'cli' || env('APP_ENV') !== 'development'
     || !financialEnvironmentAllowed()
     || !str_ends_with(strtolower(env('MAIL_FROM')), '.invalid')
     || appOrigin(env('APP_URL'), true) === null)) {
  fail(403, 'El transporte de prueba requiere un entorno local aislado.');
 }

 if(!in_array($purpose,['verificar_correo','recuperar_clave'],true))fail(422,'Solicitud inválida.');
 $token=bin2hex(random_bytes(32));$hash=accountTokenHash($token);
 $mail=atomic(function()use($id,$purpose,$hash){$u=one('SELECT id,correo,estado,clave_hash,correo_verificado_en FROM usuarios WHERE id=? FOR UPDATE',[$id]);if(!$u||$u['estado']!=='habilitado')return null;
 if($purpose==='recuperar_clave'&&(!$u['clave_hash']||!$u['correo_verificado_en']||one('SELECT usuario_id FROM administradores WHERE usuario_id=?',[$id])))return null;
 if($purpose==='verificar_correo'&&$u['correo_verificado_en'])return null;
 if(one('SELECT token_hash FROM tokens_cuenta WHERE usuario_id=? AND finalidad=? AND usado_en IS NULL AND vence_en>DATE_ADD(UTC_TIMESTAMP(6),INTERVAL 28 MINUTE) LIMIT 1',[$id,$purpose]))return null;
 run('UPDATE tokens_cuenta SET usado_en=UTC_TIMESTAMP(6) WHERE usuario_id=? AND finalidad=? AND usado_en IS NULL',[$id,$purpose]);run('INSERT INTO tokens_cuenta(token_hash,usuario_id,finalidad,vence_en) VALUES(?,?,?,DATE_ADD(UTC_TIMESTAMP(6),INTERVAL 30 MINUTE))',[$hash,$id,$purpose]);return $u['correo'];});
 if(!$mail)return;$route=$purpose==='verificar_correo'?'verificar_correo':'restablecer_clave';$link=rtrim(env('APP_URL'),'/').'/'.url($route,['token'=>$token]);$subject=$purpose==='verificar_correo'?'TAYTA - Verificar correo':'TAYTA - Recuperar clave';
 $body = "Abre este enlace de TAYTA. Caduca en 30 minutos y solo se puede usar una vez.\n\n$link\n\nSi no lo solicitaste, ignora este mensaje.";
 $headers = 'From: '.env('MAIL_FROM')."\r\nContent-Type: text/plain; charset=UTF-8";
 $sent = false;
 try {
  $sent = ($transport ?? 'mail')($mail, $subject, $body, $headers) === true;
 } catch (Throwable) {
  // The public response stays generic. Never log the token or transport details.
 }
 if (!$sent) {
  run('UPDATE tokens_cuenta SET usado_en=UTC_TIMESTAMP(6) WHERE token_hash=? AND usado_en IS NULL', [$hash]);
  error_log('TAYTA account mail delivery failed');
 }
}
function consumeAccountToken(string $token,string $purpose,?string $password=null):void{
 $hash=accountTokenHash($token);$new=$purpose==='recuperar_clave'?passwordNew($password??''):null;
 atomic(function()use($hash,$purpose,$new){$t=one('SELECT usuario_id FROM tokens_cuenta WHERE token_hash=? AND finalidad=?',[$hash,$purpose]);if(!$t)fail(422,'Enlace inválido o vencido.');$id=(int)$t['usuario_id'];$u=one('SELECT estado,correo_verificado_en,clave_hash FROM usuarios WHERE id=? FOR UPDATE',[$id]);$valid=one('SELECT usuario_id FROM tokens_cuenta WHERE token_hash=? AND finalidad=? AND usado_en IS NULL AND vence_en>UTC_TIMESTAMP(6) FOR UPDATE',[$hash,$purpose]);if(!$valid||!$u||$u['estado']!=='habilitado')fail(422,'Enlace inválido o vencido.');
 if($purpose==='recuperar_clave'){if(!$u['correo_verificado_en']||!$u['clave_hash']||one('SELECT usuario_id FROM administradores WHERE usuario_id=?',[$id]))fail(403,'La recuperación de esta cuenta requiere soporte privado.');run('UPDATE usuarios SET clave_hash=? WHERE id=?',[$new,$id]);}else{run('UPDATE usuarios SET correo_verificado_en=COALESCE(correo_verificado_en,UTC_TIMESTAMP(6)) WHERE id=?',[$id]);}
 run('UPDATE tokens_cuenta SET usado_en=UTC_TIMESTAMP(6) WHERE usuario_id=? AND finalidad=? AND usado_en IS NULL',[$id,$purpose]);audit($id,$purpose,'usuario',$id);});
}
