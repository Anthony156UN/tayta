'use strict';
document.addEventListener('DOMContentLoaded',()=>{
 document.querySelectorAll('input[data-m5-unit]').forEach(el=>{const total=el.form.querySelector('[data-m5-total]');const update=()=>{const n=Number(el.value);total.textContent=Number.isInteger(n)&&n>=1&&n<=11?'S/ '+(Number(el.dataset.m5Unit)*n/100).toFixed(2):'Cantidad inválida';};el.addEventListener('input',update);update();});
 document.querySelectorAll('form select[name="modalidad"]').forEach(el=>{const f=el.form;if(!f.querySelector('[name="hora_inicio"]'))return;const update=()=>{const visible=el.value==='presencial';['distrito','direccion','referencia','foto_lugar'].forEach(n=>{const x=f.elements[n];if(x){x.disabled=!visible;x.closest('label').hidden=!visible;if(n==='direccion')x.required=visible;}});};el.addEventListener('change',update);update();});
});
document.addEventListener('DOMContentLoaded',()=>{
 document.querySelectorAll('[data-m5-gmail]').forEach(a=>{const original=a.href;a.addEventListener('click',()=>{const op=a.closest('section')?.querySelector('input[name="operacion"]')?.value.trim();const u=new URL(original);if(op)u.searchParams.set('body',(u.searchParams.get('body')||'')+'\nNúmero de operación: '+op);a.href=u.href;});});
});
