document.querySelector('[data-menu]')?.addEventListener('click',()=>document.body.classList.toggle('nav-open'));
document.addEventListener('click',(event)=>{if(document.body.classList.contains('nav-open')&&!event.target.closest('.sidebar')&&!event.target.closest('[data-menu]'))document.body.classList.remove('nav-open')});
// Confirmations and print live here, not in inline handlers: the CSP blocks inline handlers (29 Nov 2026).
document.addEventListener('submit',(event)=>{const m=event.target.dataset?.confirm;if(m&&!window.confirm(m))event.preventDefault()});
document.querySelectorAll('[data-print]').forEach((b)=>b.addEventListener('click',()=>window.print()));
