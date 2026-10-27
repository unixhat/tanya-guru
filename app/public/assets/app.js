document.querySelector('[data-menu]')?.addEventListener('click',()=>document.body.classList.toggle('nav-open'));
document.addEventListener('click',(event)=>{if(document.body.classList.contains('nav-open')&&!event.target.closest('.sidebar')&&!event.target.closest('[data-menu]'))document.body.classList.remove('nav-open')});
