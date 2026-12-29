const $=q=>document.querySelector(q), main=$('main'), dialog=$('dialog')
const paths={
 search:'<circle cx="10.5" cy="10.5" r="6.8"/><path d="m16 16 5 5"/>',
 close:'<path d="m6 6 12 12M6 18 18 6"/>',
 shuffle:'<path d="M3 6h2c5 0 8 12 13 12h3m-3-3 3 3-3 3M3 18h2c1.7 0 3-1 4.5-3.1M14 9c1.1-1.6 2.3-3 4-3h3m-3-3 3 3-3 3"/>',
 star:'<path fill="currentColor" stroke="none" d="m12 1 3.4 7 7.6 1-5.5 5.4 1.3 7.6-6.8-3.6L5.2 22l1.3-7.6L1 9l7.6-1z"/>',
 edit:'<path d="m3 21 5-1 13-13-4-4L4 16zM14 6l4 4"/>'
}
function ico(k,s=20){return '<svg aria-hidden="true" width="'+s+'" height="'+s+'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">'+paths[k]+'</svg>'}
const esc=s=>String(s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]))

const data=JSON.parse($('#diary-data').textContent)
const {films,controls}=data, owner=!!controls
// Older snapshots can contain viewing records without their movie.
data.logs=data.logs.filter(log=>films[log.id])
const day=()=>data.today
const year=day().slice(0,4)
function poster(id){
 const film=films[id]
 return film.poster?'<img loading="lazy" decoding="async" class="poster" alt="" src="'+esc(film.poster)+'">':
  '<span class="poster missing" aria-hidden="true">'+esc([...film.title][0]||'映')+'</span>'
}
async function submit(op,fields,button){
 if(button.disabled)return
 button.disabled=true
 try{
  const body=new URLSearchParams({op,csrf:controls.csrf,...fields})
  const response=await fetch(controls.endpoint,{method:'POST',mode:'same-origin',body})
  const result=await response.json()
  if(!response.ok||result.error)throw new Error(result.error||'记录失败，请刷新后重试。')
  location.reload()
 }catch(err){
  button.disabled=false
  const warn=$('#warn')
  if(warn)warn.textContent=err.message
  else alert(err.message)
 }
}
const action=(a,text,cls='quiet')=>'<button type="button" class="'+cls+'" data-a="'+a+'">'+text+'</button>'
const dateLabel=d=>d?d.replace(/^(\d+)-(\d+)-(\d+)$/,'$1 年 $2 月 $3 日').replace(/^(\d+)$/,'$1 年'):'日期不详'
// ISO dates sort newest first. Year-only entries follow dated entries of that year.
// Equal dates keep the database order (latest submission first), unknown dates go last.
const historyByDate=[...data.logs].sort((a,b)=>a.d===b.d?0:a.d<b.d?1:-1)
const watchedIds=new Set(data.logs.map(l=>l.id))
const colors=['#48789d','#704331','#b85629','#636b7b','#9e2443','#046071','#404c93','#486e8c','#9e643c','#917148','#9c626e','#215745']
const meta=id=>[films[id].year,films[id].minutes?films[id].minutes+' 分钟':''].filter(Boolean).map(esc).join(' · ')
const searchField=(id,hidden=false)=>'<input type="search" autocomplete="off" id="'+id+'" aria-label="按片名、导演或类型搜索" placeholder="片名、导演或类型"'+(hidden?' hidden':'')+'>'
const pageHead=(name,tools='')=>'<div class="page-head"><h1>'+name+'</h1>'+
 (tools?'<div class="page-tools">'+tools+'</div>':'')+'</div>'
const stars=r=>Number.isInteger(r)&&r>=1&&r<=5?'<span class="stars" aria-label="'+r+' 星">'+ico('star',14).repeat(r)+'</span>':''
const entry=(id,desc,operation='film')=>action(operation+':'+id,poster(id)+'<span>'+esc(films[id].title)+'<small>'+desc+'</small></span>','row')
const rules=data.recommend||{}
const candidates=data.wish.filter(id=>!watchedIds.has(id))
// Keep both the current round and a short history in this tab only.
let drawn=[],recent=[]
try{
 const saved=JSON.parse(sessionStorage.getItem('tonight'))
 const ids=value=>(Array.isArray(value)?value:[value]).filter(Number.isInteger)
 drawn=ids(saved?.round??saved)
 recent=ids(saved?.recent??drawn).slice(-5)
}catch{}
function pick(){
 const used=new Set(drawn)
 let pool=candidates.filter(id=>!used.has(id))
 if(!pool.length){
  drawn=[]
  pool=candidates.filter(id=>id!==recent.at(-1))
 }
 const ranks=new Map(candidates.map((id,i)=>[id,i]))
 const weights=pool.map(id=>{
  const age=rules.older?1+2*ranks.get(id)/Math.max(1,candidates.length-1):1
  const i=recent.lastIndexOf(id)
  return rules.reduce&&i>=0?age*(recent.length-i)/6:age
 })
 let ticket=Math.random()*weights.reduce((sum,w)=>sum+w,0)
 const index=weights.findIndex(w=>(ticket-=w)<0)
 const id=pool[index]??candidates[0]
 drawn.push(id)
 recent=[...recent,id].slice(-5)
 try{sessionStorage.setItem('tonight',JSON.stringify({round:drawn,recent}))}catch{}
 return id
}
function home(){
 if(!candidates.length){
  document.body.style.removeProperty('--light')
  if(data.wish.length)return '<div class="empty"><p>想看的电影都看过了。</p><a class="quiet" href="#wish">查看想看清单</a></div>'
  return '<div class="empty"><p>想看清单空了</p>'+(owner?action('search','添加电影','primary'):'')+'</div>'
 }
 const current=pick()
 const title=esc(films[current].title)
 document.body.style.setProperty('--light',colors[current%colors.length])
 return '<div class="tonight"><div aria-live="polite" aria-atomic="true" class="choice">'+
  '<button class="cover" data-a="tonight:'+current+'" aria-label="查看《'+title+'》">'+poster(current)+'</button>'+
  '<h1>'+title+'</h1><p>'+meta(current)+'</p></div>'+
  (candidates.length>1?action('pick',ico('shuffle',18)+'换一部','primary'):'')+'</div>'
}

function journal(){
 const years=new Map()
 const slots=new Map(data.logs.map((l,i)=>[l,i]))
 for(const log of historyByDate){
  const y=log.d.slice(0,4)||'unknown', m=log.d.slice(5,7)
  if(!years.has(y))years.set(y,{months:new Map(),logs:[]})
  const group=years.get(y)
  group.logs.push(log)
  if(!group.months.has(m))group.months.set(m,[])
  group.months.get(m).push(log)
 }
 const heading=pageHead('总结',owner?action('new','记一部'):'')
 if(!years.size)return heading+'<p class="muted">还没有观影记录。</p>'
 const label=y=>y==='unknown'?'日期不详':esc(y)
 const blocks=[...years].map(([y,{logs,months}])=>{
  const count=new Set(logs.map(l=>l.id)).size, repeats=logs.filter(l=>l.k==='重看').length
  const summary='<div class="summary"><h2 class="year">'+label(y)+'</h2><p>'+count+' 部电影　·　'+logs.length+' 次观看　·　'+repeats+' 次重看</p></div>'
  const timeline=[...months].map(([m,entries])=>{
   const month=m?Number(m)+' 月':y==='unknown'?'':'月份不详'
   // Newest first. Only collapse viewings with a known month, never the history.
   const firstWatches=new Set(entries.filter(l=>l.k==='首看').map(l=>l.id))
   const shown=new Set()
   const tiles=entries.map(l=>{
    if(m && shown.has(l.id))return ''
    shown.add(l.id)
    const hasFirst=m?firstWatches.has(l.id):l.k==='首看'
    const info=films[l.id].title+' · '+dateLabel(l.d)+' · '+l.k+
     (hasFirst && l.k!=='首看'?' · 当月含首看':'')
    const mark=hasFirst?'<span class="first-watch" aria-hidden="true">首看</span>':''
    return '<button class="frame" data-a="viewing:'+slots.get(l)+'" title="'+esc(info)+'" aria-label="'+esc(info)+'">'+
     poster(l.id)+mark+'</button>'
   }).join('')
   return '<section class="month"><h3>'+month+'</h3><div class="frames">'+tiles+'</div></section>'
  }).join('')
  return '<section class="annual" data-period="'+esc(y)+'">'+summary+'<div class="timeline">'+timeline+'</div></section>'
 }).join('')
 return heading+blocks
}

function goToSection(){
 const [view,year]=location.hash.slice(1).split('/')
 const section=view==='year'&&[...document.querySelectorAll('.annual')].find(el=>el.dataset.period===year)
 if(section)section.scrollIntoView({block:'start'})
 else window.scrollTo(0,0)
}



function matching(ids,query){
 const words=query.trim().toLowerCase().split(/\s+/)
 return ids.filter(id=>{
  const m=films[id]
  const text=[m.title,m.original,m.director,m.genre].join(' ').toLowerCase()
  return words.every(word=>text.includes(word))
 })
}
function wishRows(query){
 return matching(data.wish,query).map(id=>entry(id,meta(id))).join('')||
  '<p class="muted">没有匹配的电影。</p>'
}
function wishPage(){
 const add=owner?action('search','添加电影'):''
 if(!data.wish.length)return pageHead('想看',add)+'<p class="muted">还没有想看的电影。</p>'
 const toggle='<button type="button" class="wish-toggle" aria-label="搜索想看" aria-controls="wish-query" aria-expanded="false">'+ico('search',21)+'</button>'
 return pageHead('想看',toggle+add)+
  searchField('wish-query',true)+
  '<div id="wish-results">'+wishRows('')+'</div>'
}
function bindWishSearch(){
 const input=$('#wish-query'),toggle=$('.wish-toggle')
 if(!input)return
 input.oninput=()=>{$('#wish-results').innerHTML=wishRows(input.value)}
 toggle.onclick=()=>{
  const open=input.hidden
  input.hidden=!open
  toggle.setAttribute('aria-expanded',String(open))
  toggle.setAttribute('aria-label',open?'关闭搜索':'搜索想看')
  toggle.innerHTML=open?'收起':ico('search',21)
  if(open)input.focus()
  else{input.value='';input.oninput();toggle.focus()}
 }
 input.onkeydown=e=>{
  if(e.key==='Escape'&&!e.isComposing){e.preventDefault();toggle.click()}
 }
}

function postEntry(post){
 const image=films[post.id]?.poster
 return '<a class="row post-entry" href="'+esc(post.url)+'"><div>'+
  '<time datetime="'+esc(post.date)+'">'+esc(post.date.replaceAll('-','.'))+'</time>'+
  '<h2>'+esc(post.title)+'</h2>'+(post.summary?'<p>'+esc(post.summary)+'</p>':'')+
  '</div>'+(image?poster(post.id):'')+'</a>'
}

function render(){
 const [view]=location.hash.slice(1).split('/')

 let html=''
 if(view==='wish')html=wishPage()
 if(view==='year')html=journal()
 if(view && !['home','wish','year','articles'].includes(view)){
  const page=[...document.querySelectorAll('#menu [data-page]')].find(a=>a.dataset.page===view)
  if(page){location.replace(page.href);return}
 }
 if(view==='articles')html=pageHead('文章',owner?action('write','写文章'):'')+
  (data.posts.map(postEntry).join('')||(data.morePosts?'':'<p class="muted">还没有文章。</p>'))+
  (data.morePosts?'<a class="row" href="'+esc(data.morePosts)+'">更早的文章</a>':'')
 document.body.classList.toggle('recap',view==='year')
 document.body.classList.toggle('articles',view==='articles')
 document.body.classList.toggle('screening',!html)
 main.innerHTML=html?'<div class="page">'+html+'</div>':home()
 if(view==='wish')bindWishSearch()
 document.querySelectorAll('nav a').forEach(a=>a.hidden=a.hash==='#'+(!html?'home':view))
}
function modal(title,body){
 const close='<button type="button" class="icon" data-a="close" aria-label="关闭">'+ico('close')+'</button>'
 dialog.classList.toggle('movie',title===null)
 $('.inside').innerHTML=title===null?close+body:'<div class="dialog-head"><h2 id="modalName">'+title+'</h2>'+close+'</div>'+body
 if(!dialog.open)dialog.showModal()
 dialog.scrollTop=0
}

function search(){
 modal('记一部',searchField('query')+'<div id="results"></div>')
 const input=$('#query')
 input.oninput=()=>{
  const ids=matching(Object.keys(films).reverse().map(Number),input.value)
  $('#results').innerHTML=ids.map(id=>entry(id,meta(id),'log')).join('')||action('search','去后台添加电影')
 }
 input.oninput();input.focus()
}
function rating(name,value,url){
 const available=Number.isFinite(value)&&value>0&&value<=10
 const text=available?value.toFixed(1):'--'
 const tag=available&&Number(text)>8?'strong':'span'
 const result=name+' <'+tag+'>'+text+'</'+tag+'>'
 return available&&url?'<a target="_blank" rel="noopener noreferrer" href="'+url+'">'+result+'</a>':'<span>'+result+'</span>'
}

function profile(id){

 const {title,original,year,genre,director,tmdb,score,douban,cast,story}=films[id]
 const tmdbUrl=tmdb?'https://www.themoviedb.org/movie/'+tmdb:''
 const doubanUrl=/^[1-9][0-9]{3,11}$/.test(films[id].subject)?'https://movie.douban.com/subject/'+films[id].subject+'/':'https://search.douban.com/movie/subject_search?search_text='+encodeURIComponent(title+' '+year)
 return '<div class="intro">'+poster(id)+'<div class="credits">'+
  '<h2 id="modalName">'+esc(title)+'</h2><p class="original">'+esc(original||'')+'</p>'+
  '<p class="spec">'+meta(id)+' · '+esc(genre||'--')+'</p>'+
  '<div class="ratings">'+rating('TMDB',score,tmdbUrl)+rating('豆瓣',douban,doubanUrl)+'</div></div></div>'+
  '<p class="synopsis">'+esc(story||'暂无简介')+'</p>'+
  '<dl><dt>导演</dt><dd>'+esc(director||'--')+'</dd><dt>主演</dt><dd>'+esc(cast||'--')+'</dd></dl>'
}
const submissionId=()=>Array.from(crypto.getRandomValues(new Uint8Array(16)),b=>b.toString(16).padStart(2,'0')).join('')
function recommendation(id){
 modal(null,profile(id)+(owner?'<form id="finish"><div id="warn" role="alert"></div><button class="primary">看完了</button></form>':''))
 if(!owner)return
 const submission=submissionId()
 $('#finish').onsubmit=e=>{
  e.preventDefault()
  submit('finish',{id,submission},$('#finish .primary'))
 }
}
function film(id,fromTimeline=false){
 const editable=owner&&!fromTimeline
 const logs=historyByDate.filter(l=>l.id===id)

 const posts=data.posts.map(p=>p.id===id?'<a href="'+esc(p.url)+'" class="row">'+esc(p.title)+'</a>':'').join('')
 modal(null,profile(id)+
 (editable?'<div class="actions">'+action('log:'+id,'记录观影','primary')+action('wish:'+id,data.wish.includes(id)?'移出想看':'加入想看')+'</div>':'')+
 logs.map(l=>'<div class="review"><small>'+esc(dateLabel(l.d))+' · '+esc(l.k)+' '+stars(l.r)+'</small>'+(l.t?'<p>'+esc(l.t)+'</p>':'')+'</div>').join('')+posts+(editable&&logs.length?action('write:'+id,'写影评'):''))
}
function log(id){
 modal(null,profile(id)+'<form id="log"><details><summary><span id="status"></span>'+ico('edit',15)+'</summary>'+
 '<label for="when">观看日期</label><select id="when"><option>具体日期</option><option>只记得年份</option><option>日期不详</option></select><div id="dateBox"></div>'+
 '<label for="kind">观看性质</label><select id="kind"><option>首看</option><option>重看</option><option>不确定</option></select>'+
 '<label>评分（可选）</label><div id="rate"></div><label for="note">短评（可选）</label><textarea id="note"></textarea></details>'+
 '<div id="warn" role="alert"></div><button class="primary">看完了</button></form>')
 const when=$('#when'),kind=$('#kind')
 kind.value=watchedIds.has(id)?'重看':'首看'
 function status(){
  const d=$('#dateBox input')?.value
  $('#status').textContent=(d===day()?'今天':dateLabel(d))+' · '+kind.value
 }
 $('#log').oninput=status
 when.onchange=()=>{$('#dateBox').innerHTML=['<input aria-label="日期" required type="date" value="'+day()+'" max="'+day()+'">','<input aria-label="年份" required type="number" min="1888" max="'+year+'" placeholder="例如 2019">',''][when.selectedIndex];status()}
 when.onchange()
 let rating=0
 function paint(){ $('#rate').innerHTML=[1,2,3,4,5].map(v=>'<button type="button" aria-label="'+v+' 星" class="rate" value="'+v+'"><span class="'+(v>rating?'off':'')+'">'+ico('star',28)+'</span></button>').join('') }
 paint();$('#rate').onclick=e=>{const b=e.target.closest('button');if(b){rating=rating===+b.value?0:+b.value;paint()}}

 const submission=submissionId()
 $('#log').onsubmit=e=>{
  e.preventDefault()
  const d=$('#dateBox input')?.value||''
  if(kind.value==='首看'&&data.logs.some(l=>l.id===id&&l.k==='首看')){ $('#log details').open=true; $('#warn').textContent='已有首看记录，请选择重看或不确定。';return }

  submit('log',{id,watched:d,stars:rating,kind:kind.value,note:$('#note').value,submission},$('#log .primary'))
 }
}
document.addEventListener('click',e=>{
 const b=e.target.closest('[data-a]')
 if(!b)return
 const [k,v]=b.dataset.a.split(':'),id=Number(v)
 if(k==='tonight')return recommendation(id)
 if(!owner&&['search','new','log','wish','write'].includes(k))return
 if(k==='close')dialog.close()

 if(k==='search')location.assign(controls.manage)
 if(k==='new')search()
 if(k==='film')film(id)
 if(k==='viewing')film(data.logs[id].id,true)
 if(k==='log')log(id)

 if(k==='write')location.assign(controls.write+(id?'?diaryFilm='+id:''))
 if(k==='wish')submit('wish',{id,wanted:data.wish.includes(id)?0:1},b)
 if(k==='pick'){render();$('[data-a="pick"]')?.focus({preventScroll:true})}
})
dialog.onclick=e=>{if(e.target===dialog)dialog.close()}
window.onhashchange=event=>{
 dialog.close()
 if(!(document.body.classList.contains('recap')&&/^#year(\/|$)/.test(location.hash)))render()
 goToSection()
}
render()
goToSection()
