// Run the actual client against a local fixture with deterministic random draws.
const {chromium}=require('playwright-core')
const assert=require('node:assert/strict')
const script=require('node:fs').readFileSync('usr/themes/LightDiary/app.js','utf8')
;(async()=>{
 const b=await chromium.launch({executablePath:process.env.CHROMIUM || '/usr/bin/chromium',args:['--no-sandbox','--disable-dev-shm-usage']})
 try{
  const p=await b.newPage()
  p.setDefaultTimeout(5000)
  const wish=[3,2,1]
  const films=Object.fromEntries(wish.map(id=>[id,{title:'电影'+id,year:'2025'}]))
  let data
  await p.route('**/*',route=>route.fulfill({contentType:'text/html; charset=utf-8',body:
   '<main></main><dialog><div class="inside"></div></dialog><script id="diary-data" type="application/json">'+JSON.stringify(data)+'</script>'}))
  async function load(recommend,logs=[],memory=null){
   data={wish,films,logs,posts:[],recommend,today:''}
   await p.goto('https://fixture.invalid/')
   await p.evaluate(saved=>{
    sessionStorage.setItem('tonight',JSON.stringify(saved))
    Math.random=()=>.25
   },memory)
   await p.addScriptTag({content:script})
   return p.locator('.tonight h1').allTextContents()
  }
  assert.deepEqual(await load({}),['电影3'])
  assert.deepEqual(await load({older:true}),['电影2'])
  assert.deepEqual(await load({reduce:true},[],{round:[],recent:[3]}),['电影2'])
  const rules={}
  const logs=[{id:3,d:'2018'}]
  assert.deepEqual(await load(rules,logs),['电影2'])
  await p.click('[data-a="pick"]')
  assert.equal(await p.locator('.tonight h1').innerText(),'电影1')
  logs.push({id:1,d:''})
  assert.deepEqual(await load(rules,logs),['电影2'])
  assert.equal(await p.locator('[data-a="pick"]').count(),0)
  logs.push({id:2,d:'2026-03-04'})
  assert.deepEqual(await load(rules,logs),[])
  await p.click('.empty a')
  await p.waitForSelector('#wish-results')
  assert.equal(await p.locator('.row').count(),3)
  logs.push({id:42,d:'2025-03-16',k:'重看'})
  await load(rules,logs)
  await p.goto('https://fixture.invalid/#year')
  await p.waitForSelector('.frame')
  assert.equal(await p.locator('.frame').count(),3)
  await p.locator('.frame').first().click()
  assert.equal(await p.locator('#modalName').innerText(),'电影2')
  await p.keyboard.press('Escape')
  await load(rules,[
   {id:1,d:'2026-03-02',k:'首看'},
   {id:2,d:'2026-03-11',k:'首看'},
   {id:1,d:'2026-04-04',k:'重看'},
   {id:1,d:'2026-03-20',k:'重看'}
  ])
  await p.goto('https://fixture.invalid/#year')
  await p.waitForSelector('.frame')
  assert.deepEqual(await p.locator('.frame').evaluateAll(nodes=>nodes.map(el=>el.title)),[
   '电影1 · 2026 年 04 月 04 日 · 重看',
   '电影1 · 2026 年 03 月 20 日 · 重看 · 当月含首看',
   '电影2 · 2026 年 03 月 11 日 · 首看'
  ])
  assert.match(await p.locator('.summary').innerText(),/2 部电影\s*·\s*4 次观看\s*·\s*2 次重看/)
  assert.deepEqual(await p.locator('.frame').evaluateAll(nodes=>nodes.map(el=>!!el.querySelector('.first-watch'))),
   [false,true,true])
  await p.locator('.frame').nth(1).click()
  assert.equal(await p.locator('.review').count(),3)
  await p.keyboard.press('Escape')
  await load(rules,[
   {id:1,d:'2025',k:'重看'},{id:1,d:'2025',k:'首看'},
   {id:2,d:'',k:'重看'},{id:2,d:'',k:'首看'}
  ])
  await p.goto('https://fixture.invalid/#year')
  await p.waitForSelector('.frame')
  assert.equal(await p.locator('.frame').count(),4)
  assert.equal(await p.locator('.frame[title$="重看"] .first-watch').count(),0)
  assert.equal(await p.locator('.first-watch').count(),2)
  console.log('Monthly posters retain first-watch marks without merging undated history')
  const bad=[{id:1,d:'<b>2025',k:'<i>旧记录</i>',r:-1},{id:1,d:'',k:'重看',r:99}]
  await load(rules,bad)
  await p.goto('https://fixture.invalid/#year')
  await p.locator('.frame').first().click()
  assert.equal(await p.locator('.review b,.review i,.review .stars').count(),0)
  assert.match(await p.locator('.review').first().innerText(),/<b>2025 · <i>旧记录/)
  console.log('Missing movie does not break the timeline or detail cards')
  console.log('Weighted draws, unwatched-only, unknown dates, single and empty pools passed')
 }finally{await b.close()}
})()
