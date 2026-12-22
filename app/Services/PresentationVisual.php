<?php
declare(strict_types=1);
function visualImage(string $id,string $alt,bool $illustration=false):string{
 return '<figure class="public-visual"><img src="assets/tayta-'.h($id).'.webp" alt="'.h($alt).'" '.($id==='hero'?'fetchpriority="high"':'loading="lazy"').' decoding="async">'.($illustration?'<figcaption>Imagen ilustrativa</figcaption>':'').'</figure>';
}
/** Historical editorial reference only. Do not reuse these labels for commerce or ledger calculations. */
function academicPlanEditorialMarkup(int $days):string {
 $label=match($days){30=>'S/ 15.00',365=>'S/ 162.00',default=>null};
 if($label===null)return '';
 return '<p class="muted">Precio de referencia: '.h($label).'</p>'
     .'<p>Publica clases virtuales o presenciales, administra tus cupos, registra asistencia y consulta tus valoraciones.</p>';
}
function visualPublicPage(string $route,?array $u=null):void{
 if($route==='inicio'){presentationLanding();return;}
 if($route==='quiero_ensenar'){
    $dest=$u?'planes':'login';$params=$u?[]:['acceso'=>'docente'];
  $b='<section class="public-subhero public-teach"><div><h1>Tu experiencia tiene mucho que enseñar</h1><p>Comparte tus conocimientos, conserva nuestras tradiciones e inspira a nuevas generaciones.</p>'.(presentationAccountsExpired()?'<p>El acceso temporal ha finalizado.</p>':linkTo($dest,'Convertirme en Profe TAYTA',$params,'btn primary')).'</div>'.visualImage('quiero-ensenar','Ilustración de adultos mayores con la pancarta Somos profes TAYTA',true).'</section><section class="public-section"><h2>¿Cómo funciona?</h2><ol class="teacher-steps" role="list"><li><span aria-hidden="true">1</span><div><h3>Crea tu perfil</h3><p>Cuéntanos qué oficio dominas y qué te gustaría enseñar.</p></div></li><li><span aria-hidden="true">2</span><div><h3>Elige tu plan</h3><p>Elige el plan mensual o anual. Administración revisará tu solicitud y confirmará la activación.</p></div></li><li><span aria-hidden="true">3</span><div><h3>Publica tu clase</h3><p>Con tu plan activo, define el horario, la modalidad y los cupos.</p></div></li></ol></section><section class="public-section"><h2>Planes docentes</h2><p>Acceso sin cobro.</p><div class="grid two">';
  foreach([30=>'mensual',365=>'anual'] as $days=>$plan){
   $b.='<article class="card"><h3>Plan '.h($plan).'</h3><p>'.h($days).' días</p>'
      .academicPlanEditorialMarkup($days)
      .(presentationAccountsExpired()?'':linkTo($dest,'Consultar plan',$params,'btn')).'</article>';
  }
  $b.='</div></section>';page('Tu experiencia tiene mucho que enseñar',$b,$u);return;
 }
 $labels=['q'=>'¿Qué quieres aprender?','prof'=>'Buscar profesor','categoria'=>'Categoría','min'=>'Precio mínimo (S/)','max'=>'Precio máximo (S/)','dur'=>'Duración máxima (minutos)','fecha'=>'Fecha (Lima)'];
 $f=[];foreach($labels as $k=>$label)$f[$k]=bounded(query($k),0,100,$label);
 $f['modo']=query('modo');$f['cupos']=query('cupos');$f['orden']=query('orden');$modes=['virtual'=>'Virtual','presencial'=>'Presencial'];$sort=['relevancia'=>'Relevancia','precio_asc'=>'Precio ascendente','precio_desc'=>'Precio descendente','fecha'=>'Próxima fecha','valoracion'=>'Valoración'];
 choice($f['modo'],array_keys($modes),'modalidad');choice($f['orden'],array_keys($sort),'orden');choice($f['cupos'],['1'],'cupos');
 foreach(['min','max','dur'] as $k)if($f[$k]!==''&&!preg_match('/^\d{1,7}(?:\.\d{1,2})?$/D',$f[$k]))fail(422,'Usa números válidos.');
 if($f['min']!==''&&$f['max']!==''&&(float)$f['min']>(float)$f['max'])fail(422,'El precio mínimo no puede superar al máximo.');
 if($f['fecha']!==''&&(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$f['fecha'])||!checkdate((int)substr($f['fecha'],5,2),(int)substr($f['fecha'],8,2),(int)$f['fecha'])))fail(422,'Fecha no válida.');
 $b='<section class="public-subhero"><div><h1>Aprende de quienes tienen mucho que compartir</h1><p>Cada experiencia tiene algo nuevo que enseñarnos.</p></div>'.visualImage('explorar','Ilustración grupal de oficios peruanos',true).'</section><section class="card public-search"><form method="get">'.hidden('r','explorar_publico').'<div class="public-search-grid">'.inputField('q',$labels['q'],'search',$f['q'],false).inputField('prof',$labels['prof'],'search',$f['prof'],false).'</div><details'.(array_filter(array_diff_key($f,['q'=>1,'prof'=>1,'orden'=>1]))?' open':'').'><summary>Filtros y orden</summary>';
 foreach(array_slice($labels,2,null,true)as $k=>$label)$b.=inputField($k,$label,match($k){'fecha'=>'date','min','max','dur'=>'number',default=>'search'},$f[$k],false,in_array($k,['min','max'],true)?'min="0" step="0.01"':($k==='dur'?'min="0" step="1"':''));
 $b.=selectField('modo','Modalidad',[''=>'Todas']+$modes,$f['modo']).selectField('cupos','Cupos',[''=>'Todos','1'=>'Con cupos disponibles'],$f['cupos']).selectField('orden','Ordenar',$sort,$f['orden']).'</details><div class="row actions"><button class="btn primary">Buscar</button>'.linkTo('explorar_publico','Limpiar filtros').'</div></form></section>';
 $out=visualEditorialSearch($f);
 foreach(['docente'=>'Profesores','clase'=>'Clases']as $kind=>$label){
  $b.='<section><h2>'.h($label).'</h2>';if(!$out[$kind])$b.='<p class="muted">No hay resultados publicados que coincidan.</p>';
  else{$b.='<div class="grid two">';foreach($out[$kind]as $row){
   $m=json_decode((string)($row['metadatos']??''),true)??[];$meta=[];
   foreach(['categoria','docente','modalidad']as $k)if(is_string($m[$k]??null))$meta[]=h($m[$k]);
   if(is_numeric($m['duracion']??null))$meta[]=h($m['duracion'].' min');
   if(is_numeric($m['cupos']??null))$meta[]=h($m['cupos'].' cupos');
   if(is_numeric($m['precio_centimos']??null))$meta[]=h(money((int)$m['precio_centimos']));
   if(is_numeric($m['valoracion']??null)&&is_numeric($m['resenas']??null)&&(int)$m['resenas']>0)$meta[]=h($m['valoracion'].' · '.$m['resenas'].' valoraciones');
   $b.='<article class="card"><h3>'.h($row['titulo']).'</h3>'.($meta?'<p class="muted">'.implode(' · ',$meta).'</p>':'').($row['empieza_en']?'<p>'.h(lima($row['empieza_en'])).'</p>':'').'<details><summary>'.($kind==='docente'?'Ver perfil':'Ver clase').'</summary><p>'.nl2br(h($row['resumen'])).'</p></details></article>';
  }$b.='</div>';}$b.='</section>';
 }
 page('Aprende de quienes tienen mucho que compartir',$b,$u);
}
function visualEditorialSearch(array $f):array{
 $out=['docente'=>[],'clase'=>[]];
 if(!presentationConfigValid())return $out;
 try{
  if(!one("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='portada_publica' AND COLUMN_NAME='metadatos'"))return $out;
  $v=static fn($k)=>"JSON_UNQUOTE(JSON_EXTRACT(metadatos, '$.".$k."'))";
  $cat=$v('categoria');$prof=$v('docente');$mode=$v('modalidad');$price=$v('precio_centimos');$duration=$v('duracion');$seats=$v('cupos');$rating=$v('valoracion');
  foreach(array_keys($out)as $kind){
   $w=["tipo=?","publicada=1","(tipo<>'clase' OR (empieza_en>UTC_TIMESTAMP(6) AND LOWER(TRIM(titulo)) NOT REGEXP '^qa[[:space:]]|[[:space:]]qa$'))"];$a=[$kind];
   if($f['q']!==''){$w[]="CONCAT_WS(' ',titulo,resumen,$cat) LIKE ? ESCAPE '!'";$a[]=searchLike($f['q']);}
   if($f['prof']!==''){$w[]=($kind==='docente'?"CONCAT_WS(' ',titulo,$cat)":"CONCAT_WS(' ',$prof,$cat)")." LIKE ? ESCAPE '!'";$a[]=searchLike($f['prof']);}
   if($f['categoria']!==''){$w[]="$cat LIKE ? ESCAPE '!'";$a[]=searchLike($f['categoria']);}
   if($kind==='clase'){
    if($f['modo']!==''){$w[]="$mode=?";$a[]=$f['modo'];}
    foreach(['min'=>[$price,'>=',true],'max'=>[$price,'<=',true],'dur'=>[$duration,'<=',false]]as $k=>[$expr,$op,$cents])if($f[$k]!==''){$w[]="$expr REGEXP '^[0-9]+$' AND CAST($expr AS UNSIGNED)$op?";$a[]=$cents?(int)round((float)$f[$k]*100):(int)$f[$k];}
    if($f['fecha']!==''){$w[]='DATE(DATE_SUB(empieza_en,INTERVAL 5 HOUR))=?';$a[]=$f['fecha'];}
    if($f['cupos']!=='')$w[]="$seats REGEXP '^[0-9]+$' AND CAST($seats AS UNSIGNED)>0";
   }
   $order=match($f['orden']){'precio_asc'=>"$price IS NULL,CAST($price AS UNSIGNED) ASC,", 'precio_desc'=>"$price IS NULL,CAST($price AS UNSIGNED) DESC,", 'fecha'=>'empieza_en ASC,','valoracion'=>"$rating IS NULL,CAST($rating AS DECIMAL(5,2)) DESC,",default=>''};
   $out[$kind]=rows("SELECT titulo,resumen,empieza_en,metadatos FROM portada_publica WHERE ".implode(' AND ',$w)." ORDER BY ".$order."orden,id LIMIT 24",$a);
  }return $out;
 }catch(Problem $e){if($e->status!==503)throw $e;return ['docente'=>[],'clase'=>[]];}
}
