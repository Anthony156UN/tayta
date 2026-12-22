<?php
declare(strict_types=1);

function accessDecorateGoogle(string $control):string {
 if($control==='')return '';
 $mark='<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 48 48" aria-hidden="true" focusable="false"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/><path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.25 5.48-4.76 7.18l7.72 5.99c4.51-4.17 7.08-10.31 7.08-17.64z"/><path fill="#FBBC05" d="M10.53 28.59A14.42 14.42 0 0 1 9.75 24c0-1.59.28-3.13.77-4.59l-7.98-6.19A23.89 23.89 0 0 0 0 24c0 3.88.93 7.54 2.55 10.78l7.98-6.19z"/><path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.9-5.81l-7.72-5.99c-2.15 1.45-4.92 2.3-8.18 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/></svg>';
 $control=str_replace('<button class="btn">Continuar con Google</button>','<button class="btn block access-google">Continuar con Google</button>',$control);
 return str_replace('>Continuar con Google</','>'.$mark.' <span>Continuar con Google</span></',$control);
}

function accessStatusLinks(bool $practice,?string $googleControl=null):string {
 $links='';
 if($practice){
  $googleControl??=function_exists('qaFormPostButton')?qaFormPostButton():'';
  $links.='<p class="access-divider" role="separator"><span>o</span></p>';
  $links.=$googleControl!==''?accessDecorateGoogle($googleControl):'<p class="access-option-note">Google no está disponible en esta presentación.</p>';
  $links.=presentationRegistrationEnabled()
      ?'<p class="access-switch">¿No tienes cuenta? '.linkTo(PRESENTATION_REGISTRATION_ROUTE,'Crear cuenta',[],'textlink access-create').'</p>'
      :'<p class="access-option-note">Crear cuenta requiere invitación.</p>';
 }else{
  $links.='<p class="access-divider" role="separator"><span>o</span></p>';
  $links.=googleReady()
      ?'<p>'.accessDecorateGoogle(linkTo('google','Continuar con Google',[],'btn block access-google')).'</p>'
      :'<p class="access-option-note">Google está temporalmente desactivado.</p>';
  $links.=termsReady()
      ?'<p class="access-switch">¿No tienes cuenta? '.linkTo('registro','Crear cuenta',[],'textlink access-create').'</p>'
      :'<p class="access-option-note">El registro se habilitará cuando se aprueben los términos.</p>';
 }
 return '<div class="access-options" aria-label="Opciones de acceso">'.$links.'</div>';
}
function accessForm(bool $practice,?string $googleControl=null):string {
 $intro=$practice?'<p class="access-note">Acceso para la demostración.</p>':'';
 $recovery=$practice
      ?(presentationRecoveryDirectory()!==null
            ?linkTo('recuperar_presentacion','¿Olvidaste tu contraseña?',[],'textlink access-recovery')
            :'<p class="access-option-note">La recuperación está temporalmente desactivada.</p>')
      :(accountMailReady()
            ?linkTo('recuperar_clave','¿Olvidaste tu contraseña?',[],'textlink access-recovery')
            :'<p class="access-option-note">La recuperación por correo está temporalmente desactivada.</p>');
 return $intro.formStart('login').inputField('identity','Usuario o correo','text','',true,'maxlength="254" autocomplete="username"')
     .inputField('password','Contraseña','password','',true,'maxlength="72" autocomplete="current-password"')
     .'<button class="btn primary block">Iniciar sesión</button></form><div class="access-help">'.$recovery.'</div>'.accessStatusLinks($practice,$googleControl);
}
function accessTopLink(?array $user,string $route,int $status):string {
 if($user!==null||$status!==200||in_array($route,['login','registro','registro_google','registro_presentacion','recuperar_presentacion','restablecer_presentacion','recuperar_clave','restablecer_clave'],true))return '';
 if(presentationRequested()&&!presentationConfigValid())return '';
 return '<div class="account top-access">'.linkTo('login','Iniciar sesión',[],'btn small').'</div>';
}
function accessPane(string $route,string $title,string $body):string {
 return '<section data-access-pane="'.h($route).'" data-access-title="'.h($title).'"'.($route!=='login'?' hidden':'').'>'.$body
    .($route!=='login'?'<p class="access-switch">'.linkTo('login','Volver al inicio de sesión',[],'textlink').'</p>':'').'</section>';
}
function accessDialog(?array $user,string $route,int $status):string {
 if(accessTopLink($user,$route,$status)==='')return '';
 $practice=presentationRequested();
 $body=accessPane('login','Iniciar sesión',accessForm($practice));
 if($practice&&presentationRegistrationEnabled())$body.=accessPane(PRESENTATION_REGISTRATION_ROUTE,'Crear cuenta',presentationRegistrationForm());
 if($practice&&presentationRecoveryDirectory()!==null)$body.=accessPane('recuperar_presentacion','Recuperar contraseña',presentationRecoveryForm());
 return '<dialog class="access-modal" id="tayta-access-dialog" data-access-dialog aria-labelledby="tayta-access-title">'
     .'<div class="access-modal-body"><h2 id="tayta-access-title">Iniciar sesión</h2>'
     .'<button type="button" class="access-close" data-access-close aria-label="Cerrar ventana de acceso">×</button>'
     .$body.'</div></dialog>';
}
