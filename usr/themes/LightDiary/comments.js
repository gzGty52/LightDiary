(() => {
 const form=document.querySelector('#comment-form')
 if(!form)return
 const toggle=form.querySelector('.emoji-toggle')
 const panel=form.querySelector('#comment-emoji')
 const field=form.elements.text
 const catalog=toggle.dataset.catalog
 const fallback={
  Emoji:Array.from('😀😄😂😊😉😍😘😋😎🥳🤔😅😳😴😭😱😡🙈👍👏🙏💪🎉🔥🍿🎬📚☕🍉🌙🌸✨'),
  '颜文字':['(≧▽≦)','(￣▽￣)','(ง •̀_•́)ง','(๑•̀ㅂ•́)و✧','╮(╯▽╰)╭','(｡•́︿•̀｡)','( ˘ω˘ )','(・ω・)ノ']
 }
 function close(){
  panel.hidden=true
  toggle.setAttribute('aria-expanded','false')
 }
 function insert(value){
  field.setRangeText(value,field.selectionStart,field.selectionEnd,'end')
  field.dispatchEvent(new Event('input',{bubbles:true}))
  close()
  field.focus()
 }
 function button(label,action){
  const b=document.createElement('button')
  b.type='button'
  b.textContent=label
  b.onclick=action
  return b
 }
 function validChoice(entry){
  if(typeof entry==='string')return entry.length>0
  return Array.isArray(entry) && typeof entry[0]==='string' && typeof entry[1]==='string'
   && /^[a-z0-9]+\/[a-z0-9_]+\.png$/i.test(entry[1])
 }
 async function build(){
  let groups=fallback
  if(catalog){
   try {
    const r=await fetch(catalog)
    if(r.ok){
     const data=await r.json()
     const valid=Object.entries(data).filter(([,choices])=>
      Array.isArray(choices) && choices.length && choices.every(validChoice))
     if(valid.length)groups=Object.fromEntries(valid)
    }
   }catch{ /* Keep the built-in choices if the local image list is unavailable. */ }
  }
  const tabs=document.createElement('div')
  tabs.className='emoji-groups'
  const items=document.createElement('div')
  items.className='emoji-items'
  function show(tab,choices){
   for(const b of tabs.children)b.setAttribute('aria-pressed',String(b===tab))
   items.replaceChildren()
   for(const entry of choices){
    if(typeof entry==='string'){
     items.append(button(entry,()=>insert(entry)))
     continue
    }
    const [code,file]=entry
    const b=button('',()=>insert(code))
    const image=document.createElement('img')
    image.alt=b.title=code.slice(3,-1).split('_').pop()
    image.loading='lazy'
    image.src=new URL(file,catalog).href
    b.append(image)
    items.append(b)
   }
   items.scrollTop=0
  }
  for(const [name,choices] of Object.entries(groups)){
   const tab=button(name,()=>show(tab,choices))
   tabs.append(tab)
  }
  panel.replaceChildren(tabs,items)
  tabs.firstChild.click()
 }
 let ready
 toggle.hidden=false
 toggle.onclick=async()=>{
  if(!panel.hidden)return close()
  toggle.setAttribute('aria-expanded','true')
  panel.hidden=false
  ready ??= build()
  await ready
  if(!panel.hidden)panel.scrollIntoView({block:'nearest'})
 }
 document.addEventListener('click',e=>{
  if(!panel.hidden && !panel.contains(e.target) && !toggle.contains(e.target))close()
 })
 form.addEventListener('keydown',e=>{
  if(e.key==='Escape' && !panel.hidden){
   close()
   toggle.focus()
  }
 })
})()
