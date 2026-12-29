(() => {
 const prose=document.querySelector('article .prose')
 if(!prose)return

 // VOID notices can share a paragraph with adjacent text or other notices.
 // Split only at line breaks directly outside the shortcode, never in code.
 for(const paragraph of prose.querySelectorAll('p')){
  if(!paragraph.textContent.includes('[notice]'))continue
  let current=paragraph
  for(const br of paragraph.querySelectorAll(':scope > br')){
   const before=br.previousSibling,after=br.nextSibling
   if(!before?.data?.trimEnd().endsWith('[/notice]') &&
      !after?.data?.trimStart().startsWith('[notice]'))continue
   const next=document.createElement('p')
   while(br.nextSibling)next.append(br.nextSibling)
   br.remove()
   current.after(next)
   current=next
  }
 }

 // Work on rendered paragraphs so examples in code and inline formatting survive.
 for(const start of prose.querySelectorAll('p')){
  const first=start.firstChild
  if(first?.nodeType!==Node.TEXT_NODE)continue
  const tag=first.data.match(/^\s*\[(photos|notice)\]/)
  if(!tag)continue
  const end='[/'+tag[1]+']'
  let last=start
  while(last && !(last.lastChild?.nodeType===Node.TEXT_NODE && last.lastChild.data.trimEnd().endsWith(end))){
   last=last.nextElementSibling
   if(!last?.matches('p') || /^\s*\[(photos|notice)\]/.test(last.textContent)){last=null;break}
  }
  if(!last)continue
  first.deleteData(0,tag[0].length)
  last.lastChild.data=last.lastChild.data.trimEnd().slice(0,-end.length)
  const group=document.createElement('div')
  group.className='diary-'+tag[1]
  start.before(group)
  const range=new Range()
  range.setStartBefore(start)
  range.setEndAfter(last)
  group.append(range.extractContents())
 }

 const images=prose.querySelectorAll('img:not(.diary-emoji,.biaoqing,a img)')
 if(images.length){
  const viewer=document.createElement('dialog')
  viewer.className='image-viewer'
  viewer.setAttribute('aria-label','查看大图')
  const photo=document.createElement('img')
  const close=document.createElement('button')
  close.textContent='×'
  close.setAttribute('aria-label','关闭大图')
  viewer.append(photo,close)
  document.body.append(viewer)
  viewer.onclick=()=>viewer.close()
  for(const image of images){
   const zoom=document.createElement('button')
   zoom.type='button'
   zoom.className='image-zoom'
   zoom.setAttribute('aria-label','放大图片'+(image.alt?' · '+image.alt:''))
   image.before(zoom)
   zoom.append(image)
   zoom.onclick=()=>{
    photo.src=image.currentSrc||image.src
    photo.alt=image.alt
    viewer.showModal()
   }
  }
 }

 // Keep the text in the document even with scripts or highlighting disabled.
 const blocks=[...prose.querySelectorAll('pre > code')]
 const languages=blocks.map(code=>{
  const lang=code.className.match(/\blang(?:uage)?-([a-z0-9_+-]+)/i)?.[1]?.toLowerCase() || 'text'
  const pre=code.parentElement
  pre.dataset.lang=lang==='js'?'javascript':lang
  const lines=code.textContent.trimEnd().split('\n').length
  if(lines>1 && lines<=500){
   const numbers=document.createElement('span')
   numbers.className='line-numbers'
   numbers.setAttribute('aria-hidden','true')
   numbers.textContent=Array.from({length:lines},(_,i)=>i+1).join('\n')
   pre.prepend(numbers)
  }
  return lang
 })
 if(languages.some(lang=>lang!=='text')){
  const library=document.createElement('script')
  library.src=new URL('highlight.min.js',document.currentScript.src).href
  library.onload=()=>blocks.forEach((code,i)=>{
   const language=languages[i]
   if(language!=='text' && window.hljs?.getLanguage(language) && !code.children.length){
    code.innerHTML=hljs.highlight(code.textContent,{language,ignoreIllegals:true}).value
   }
  })
  document.head.append(library)
 }

 for(const table of prose.querySelectorAll('table')){
  const wrap=document.createElement('div')
  wrap.className='table-scroll'
  table.before(wrap)
  wrap.append(table)
 }
 const headings=[...prose.querySelectorAll(':scope > h2, :scope > h3')]
 if(headings.length<3)return
 const outline=document.createElement('aside')
 outline.className='post-outline'
 outline.setAttribute('aria-label','文章目录')
 const list=document.createElement('div')
 const links=headings.map((heading,i)=>{
  if(!heading.id)heading.id='section-'+(i+1)
  const link=document.createElement('a')
  link.textContent=heading.textContent
  link.href='#'+encodeURIComponent(heading.id)
  if(heading.tagName==='H3')link.className='subheading'
  list.append(link)
  return link
 })
 outline.append(list)
 prose.before(outline)
 function sync(){
  let current=0
  headings.forEach((h,i)=>{if(h.getBoundingClientRect().top<=100)current=i})
  if(window.innerHeight+window.scrollY>=document.documentElement.scrollHeight-2)current=links.length-1
  const active=outline.querySelector('[aria-current]')
  if(active===links[current])return
  active?.removeAttribute('aria-current')
  links[current].setAttribute('aria-current','location')
 }
 window.addEventListener('scroll',sync,{passive:true})
 sync()
})()
