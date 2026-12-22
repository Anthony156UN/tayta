<?php
declare(strict_types=1);
function googleRedirectValid():bool{$origin=appOrigin(env('APP_URL'),env('APP_ENV')==='production');return $origin!==null&&in_array(env('GOOGLE_REDIRECT_URI'),[$origin.'/?r=google_callback',$origin.'/index.php?r=google_callback'],true);}
function googleStateValid(mixed $saved,string $state,string $code,int $now):bool{return is_array($saved)&&is_string($saved['state']??null)&&is_string($saved['verifier']??null)&&is_int($saved['expires']??null)&&$saved['expires']>$now&&preg_match('/^[a-f0-9]{64}$/D',$saved['state'])===1&&preg_match('/^[a-f0-9]{96}$/D',$saved['verifier'])===1&&hash_equals($saved['state'],$state)&&$code!==''&&strlen($code)<=4096&&!preg_match('/[\x00-\x20\x7f]/',$code);}
function googleReady():bool{return enabled('GOOGLE_ENABLED')&&extension_loaded('curl')&&env('GOOGLE_CLIENT_ID')!==''&&env('GOOGLE_CLIENT_SECRET')!==''&&googleRedirectValid();}
function googleStart():never{if(currentUser())fail(409,'Para vincular Google utiliza Mi perfil.');googleAuthorize('login');}
function googleAuthorize(string $purpose,?array $u=null):never{
 if(!googleReady())fail(503,'Google aún no está configurado.');limitLogin('google-start',12);unset($_SESSION['google_pending'],$_SESSION['google_link_pending']);$state=bin2hex(random_bytes(32));$verifier=bin2hex(random_bytes(48));
 $_SESSION['oauth']=['state'=>$state,'verifier'=>$verifier,'expires'=>time()+600,'purpose'=>$purpose,'uid'=>$u?(int)$u['id']:null,'stamp'=>$u?($_SESSION['auth_stamp']??''):null];
 // Chrome aplica form-action también a redirecciones posteriores a un POST.
 if($purpose==='link')go('continuar_google');
 header('Location: '.googleAuthorizationUrl($state,$verifier),true,303);exit;
}
function googleAuthorizationUrl(string $state,string $verifier,?array $config=null):string{
 $challenge=rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'=');
 return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query(['client_id'=>$config['id']??env('GOOGLE_CLIENT_ID'),'redirect_uri'=>$config['callback']??env('GOOGLE_REDIRECT_URI'),'response_type'=>'code',...($config!==null?['response_mode'=>'form_post']:[]),'scope'=>'openid email','state'=>$state,'code_challenge'=>$challenge,'code_challenge_method'=>'S256','prompt'=>'select_account'],'','&',PHP_QUERY_RFC3986);
}
function googleLinkContinueView(array $u):void{
 if(!googleReady())fail(503,'Google no disponible.');
 $intent=$_SESSION['oauth']??null;
 if(!is_array($intent)||!googleLinkIntentValid($intent,$u,time())||!is_string($intent['state']??null)||!is_string($intent['verifier']??null)||!preg_match('/^[a-f0-9]{64}$/D',$intent['state'])||!preg_match('/^[a-f0-9]{96}$/D',$intent['verifier']))fail(403,'La vinculación venció. Vuelve a iniciarla desde Mi perfil.');
 $href=h(googleAuthorizationUrl($intent['state'],$intent['verifier']));
 page('Continuar con Google','<section class="card narrow"><h2>Vincular mi cuenta con Google</h2><p>Elige en Google la cuenta con el mismo correo. La vinculación no se guardará hasta que la confirmes en TAYTA.</p><a class="btn primary" rel="noreferrer" href="'.$href.'">Continuar con Google</a>'.formStart('cancelar_google').'<button class="btn">Cancelar vinculación</button></form></section>',$u);
}
function googleLinkStart(array $u):never{
 limitLogin('google-link-password',8);$auth=one('SELECT clave_hash FROM usuarios WHERE id=? AND estado=\'habilitado\'',[$u['id']]);if(!currentPasswordMatches($auth['clave_hash']??null,rawField('old_password')))fail(403,'Verifica tu contraseña actual para vincular Google.');
 if(one('SELECT usuario_id FROM identidades_google WHERE usuario_id=?',[$u['id']]))fail(409,'Tu cuenta ya tiene Google vinculado.');googleAuthorize('link',$u);
}
function googleLinkIntentValid(array $intent,array $u,int $now):bool{return ($intent['purpose']??'')==='link'&&($intent['uid']??null)===(int)$u['id']&&($intent['expires']??0)>$now&&is_string($intent['stamp']??null)&&hash_equals($_SESSION['auth_stamp']??'',$intent['stamp']);}
function prepareGoogleLink(array $u,array $info,array $intent):void{
 if(!googleLinkIntentValid($intent,$u,time()))fail(403,'La vinculación venció o cambió tu sesión. Vuelve a Mi perfil.');
 if(email($info['email'])!==email($u['correo']))fail(409,'Selecciona la cuenta Google con el mismo correo de tu cuenta TAYTA. No se ha vinculado ninguna cuenta.');
 $_SESSION['google_link_pending']=['uid'=>(int)$u['id'],'sub'=>$info['sub'],'email'=>email($info['email']),'stamp'=>$intent['stamp'],'expires'=>min($intent['expires'],time()+300),'purpose'=>'link'];
}
function confirmGoogleLink(array $u):void{
 $p=$_SESSION['google_link_pending']??null;unset($_SESSION['google_link_pending']);if(!is_array($p)||!googleLinkIntentValid($p,$u,time()))fail(403,'La confirmación venció. Vuelve a iniciar la vinculación desde Mi perfil.');
 try{atomic(function()use($u,$p){$a=one("SELECT u.estado,u.correo,u.clave_hash,a.nivel,a.cambiar_clave FROM usuarios u LEFT JOIN administradores a ON a.usuario_id=u.id AND a.activo=1 WHERE u.id=? FOR UPDATE",[$u['id']]);
 if(!$a||$a['estado']!=='habilitado'||email($a['correo'])!==$p['email']||!hash_equals($p['stamp'],authStamp($a['clave_hash']??null,$a['nivel']??null,(bool)($a['cambiar_clave']??false))))fail(403,'Tu cuenta cambió. Inicia sesión nuevamente antes de vincular.');
 if(one('SELECT usuario_id FROM identidades_google WHERE google_sub=? OR usuario_id=?',[$p['sub'],$u['id']]))fail(409,'La identidad Google o esta cuenta ya está vinculada. No se ha unido ni reemplazado ninguna cuenta.');
 run('INSERT INTO identidades_google(google_sub,usuario_id) VALUES(?,?)',[$p['sub'],$u['id']]);audit((int)$u['id'],'vincular_google','usuario',(int)$u['id']);
 });}catch(PDOException $e){if($e->getCode()==='23000')fail(409,'Esta vinculación ya cambió. No se unieron cuentas.');throw $e;}
 session_regenerate_id(true);$_SESSION['csrf']=bin2hex(random_bytes(32));
}
function googleLinkConfirmView(array $u):void{$p=$_SESSION['google_link_pending']??null;if(!is_array($p)||!googleLinkIntentValid($p,$u,time()))fail(403,'La confirmación venció. Vuelve a Mi perfil.');page('Confirmar vinculación Google','<section class="card narrow"><h2>Conservar mi cuenta TAYTA</h2><p>Vas a añadir acceso con Google a @'.h($u['username']).' usando '.h($p['email']).'. Tu historial no cambia y no se unen otras cuentas.</p>'.formStart('confirmar_google').'<button class="btn primary">Confirmar vinculación</button></form>'.formStart('cancelar_google').'<button class="btn">Volver sin confirmar</button></form>'.'</section>',$u);}
function initialPhotoView(array $u):void{$form=mediaForm('perfil');$form=str_replace('</form>',hidden('onboarding','1').'</form>',$form);page('Tu foto inicial es opcional','<section class="card narrow"><h2>Haz tu cuenta más personal</h2><p>Puedes elegir una fotografía de tu dispositivo o continuar sin ella. No descargamos imágenes de Google automáticamente.</p>'.$form.linkTo('preferencias','Continuar sin añadir foto').'</section>',$u);}
function googleJson(string $url, array $options): array {
    $body = '';
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_TIMEOUT => 15,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
            if (strlen($body) + strlen($chunk) > 65536) {
                return 0;
            }
            $body .= $chunk;
            return strlen($chunk);
        },
    ] + $options);
    $success = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $decoded = $success && $status === 200 ? json_decode($body, true, 16) : null;
    if (!is_array($decoded)) {
        fail(502, 'No fue posible verificar la identidad con Google.');
    }
    return $decoded;
}
function googleCallback():never{if(!googleReady())fail(503,'Google no disponible.');$saved=$_SESSION['oauth']??null;unset($_SESSION['oauth'],$_SESSION['google_pending'],$_SESSION['google_link_pending']);$current=currentUser();if(!googleStateValid($saved,query('state'),query('code'),time()))fail(403,'La solicitud Google caducó o no es válida.');limitLogin('google-callback',12);$info=googleIdentity(query('code'),$saved['verifier']);$mail=email($info['email']);if(($saved['purpose']??'login')==='link'){if(!$current)fail(403,'Inicia sesión nuevamente para vincular Google.');prepareGoogleLink($current,$info,$saved);go('confirmar_google');}if($current)fail(409,'Para vincular Google utiliza Mi perfil.');$u=one('SELECT u.id,u.estado FROM identidades_google g JOIN usuarios u ON u.id=g.usuario_id WHERE g.google_sub=?',[$info['sub']]);if($u){if($u['estado']!=='habilitado')fail(403,'Cuenta deshabilitada.');signedIn((int)$u['id']);go('inicio');}if(one('SELECT id FROM usuarios WHERE correo=?',[$mail]))fail(409,'Ya existe una cuenta con este correo. Por seguridad, inicia sesión con tu método original; después puedes solicitar la vinculación explícita desde Mi perfil.');$_SESSION['google_pending']=['sub'=>$info['sub'],'email'=>$mail,'nombres'=>is_string($info['given_name']??null)?$info['given_name']:'','apellidos'=>is_string($info['family_name']??null)?$info['family_name']:'','expires'=>time()+600];go('registro_google');}

// Callable is a CLI test seam only; HTTP request parameters cannot select a transport.
function googleIdentity(string $code,string $verifier,?callable $request=null,?array $config=null):array{$request??='googleJson';$token=$request('https://oauth2.googleapis.com/token',[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query(['code'=>$code,'client_id'=>$config['id']??env('GOOGLE_CLIENT_ID'),'client_secret'=>$config['secret']??env('GOOGLE_CLIENT_SECRET'),'redirect_uri'=>$config['callback']??env('GOOGLE_REDIRECT_URI'),'grant_type'=>'authorization_code','code_verifier'=>$verifier]),CURLOPT_HTTPHEADER=>['Content-Type: application/x-www-form-urlencoded']]);$access=$token['access_token']??'';if(!is_string($access)||strlen($access)>8192||!preg_match('#^[A-Za-z0-9._+\/=~-]+$#D',$access))fail(502,'Token Google inválido.');$info=$request('https://openidconnect.googleapis.com/v1/userinfo',[CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$access]]);if(($info['email_verified']??false)!==true||!is_string($info['sub']??null)||!preg_match('/^[\x21-\x7e]{1,255}$/D',$info['sub'])||!is_string($info['email']??null))fail(403,'Google no proporcionó una identidad verificada.');return $config===null?$info:['sub'=>$info['sub']];}
