<?php
declare(strict_types=1);

function taytaFooterInfo():array {
 return [
  'contacto'=>['Contacto','Por ahora no hay un formulario público. Si fuiste invitado, usa el canal por el que recibiste la invitación.'],
  'terminos'=>['Términos','Esta presentación está destinada a la revisión académica. La apertura del registro público queda pendiente de los términos definitivos.'],
  'privacidad'=>['Aviso de privacidad','Para ver esta portada no necesitas aportar datos personales. No envíes documentos ni comprobantes reales durante la demostración. La información de los paneles no se muestra aquí.'],
 ];
}
function taytaPrototypeFooter():string {
 $exp=presentationRequested()?'explorar_publico':'explorar';
 $teacher=presentationRequested()?'quiero_ensenar':'docente';
 $nav=linkTo('inicio','Inicio',[],'tayta-foot-link').linkTo($exp,'Explorar clases',[],'tayta-foot-link').linkTo($teacher,'Quiero enseñar',[],'tayta-foot-link');
 $links='';$dialogs='';
 foreach(taytaFooterInfo() as $key=>[$title,$body]){
  if($key==='terminos'&&!presentationRequested()&&termsReady()){$links.=linkTo('terminos',$title);continue;}
  $links.='<a href="'.h(url('inicio').'#'.$key).'" data-tayta-info="'.h($key).'">'.h($title).'</a>';
  $dialogs.='<dialog class="tayta-info-dialog" id="tayta-info-'.h($key).'" aria-labelledby="tayta-info-title-'.h($key).'"><div class="tayta-info-content"><h2 id="tayta-info-title-'.h($key).'">'.h($title).'</h2><button type="button" class="tayta-info-close" data-tayta-info-close aria-label="Cerrar">×</button><p>'.h($body).'</p></div></dialog>';
 }
 return '<footer class="tayta-proto-footer"><div class="tayta-foot-shell"><div class="tayta-footer-grid"><div><h2>TAYTA</h2><p>La experiencia se comparte.</p></div><div><strong>Explora</strong>'.$nav.'</div><div><strong>Información</strong>'.$links.'</div></div><div class="tayta-foot-base">© '.h(date('Y')).' TAYTA</div></div></footer>'.$dialogs;
}
function taytaProfileAvatar(array $u):string{
 $user=(string)$u['username'];
 return '<a class="tayta-proto-avatar" href="'.h(url('perfil')).'" title="'.h('@'.$user).'" aria-label="'.h('Mi perfil @'.$user).'">'.h(strtoupper(substr($user,0,1))).'</a>';
}
function taytaPublicPageLabel(string $route):string {
 return match($route){'explorar_publico'=>'Explorar','quiero_ensenar'=>'Quiero enseñar',default=>'Inicio'};
}
function taytaPublicBottomNav(string $route,?array $u):string {
 $items=[
  'inicio'=>['Inicio','M3 10 12 3 21 10V20H15V14H9V20H3Z'],
  'explorar_publico'=>['Explorar','M17 10a7 7 0 1 1-14 0 7 7 0 1 1 14 0M15 15l6 6'],
  'quiero_ensenar'=>['Enseñar','M12 6Q8 3 2 5V19Q8 17 12 20Q16 17 22 19V5Q16 3 12 6V20'],
 ];
 if($u!==null)$items['perfil']=['Mi perfil','M16 7a4 4 0 1 1-8 0 4 4 0 1 1 8 0M4 21v-2a8 5 0 0 1 16 0v2'];
 elseif(!presentationAccountsExpired())$items['login']=['Entrar','M14 3h5a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-5M3 12h12M10 7l5 5-5 5'];
 $b='<nav class="public-bottom" aria-label="Navegación móvil">';
 foreach($items as $key=>[$label,$path]){
  $b.='<a href="'.h(url($key)).'"'.($key===$route?' aria-current="page"':'').'><span class="tab-symbol"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="'.h($path).'"/></svg></span><span>'.h($label).'</span></a>';
 }
 return $b.'</nav>';
}
