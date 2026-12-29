(() => {
 const prose=document.querySelector('article .prose')
 if(!prose)return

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
