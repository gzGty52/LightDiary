(() => {
 const menu=document.getElementById('menu')
 const button=document.querySelector('button[aria-controls="menu"]')
 const header=button.closest('header')
 function show(open){
  menu.hidden=!open
  button.setAttribute('aria-expanded',String(open))
 }
 button.addEventListener('click',()=>show(menu.hidden))
 document.addEventListener('click',e=>{
  if(!menu.hidden && !button.contains(e.target))show(false)
 })
 document.addEventListener('focusin',e=>{
  if(!menu.hidden && !header.contains(e.target))show(false)
 })
 document.addEventListener('keydown',e=>{
  if(e.key==='Escape' && !menu.hidden){show(false);button.focus()}
 })
 window.addEventListener('hashchange',()=>show(false))
})()
