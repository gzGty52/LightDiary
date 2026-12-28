(() => {
    const root = document.querySelector('#diary-admin')
    const find = selector => root.querySelector(selector)
    const controls = JSON.parse(find('#fd-controls').textContent)
    const {endpoint, csrf, ready, flow} = controls
    const add = find('#fd-add')
    const message = find('#diary-message'), results = find('#diary-results')
    const films = [...root.querySelectorAll('.fd-film')]
    const query = find('#fd-query'), empty = find('#fd-empty')
    const notice = find('#fd-notice')
    let timer
    try {
        const warning = sessionStorage.getItem('diary-import-warning')
        if (warning) {
            sessionStorage.removeItem('diary-import-warning')
            notify(warning)
        }
    } catch {}
    function notify(text) {
        clearTimeout(timer)
        notice.textContent = text
        notice.hidden = false
        timer = setTimeout(() => { notice.hidden = true }, 3400)
    }
    function select(button) {
        for (const item of button.parentElement.children) item.setAttribute('aria-pressed', item === button)
    }
    function filter() {
        const mode = find('[data-filter][aria-pressed=true]').dataset.filter
        const keyword = query.value.trim().toLowerCase()
        let visible = 0
        for (const row of films) {
            const matches = mode === 'all' || (mode === 'seen' ? row.dataset.seen === '1' :
                row.querySelector('.fd-wish').getAttribute('aria-checked') === 'true')
            const text = row.querySelector('.fd-info').textContent + ' ' + row.dataset.original
            row.hidden = !matches || !text.toLowerCase().includes(keyword)
            if (!row.hidden) visible++
        }
        empty.hidden = visible > 0
        empty.textContent = keyword ? '没有找到匹配的电影' : '这里还没有电影'
    }
    query.addEventListener('input', filter)
    async function request(op,fields) {
        const body = new URLSearchParams({op, csrf, ...fields})
        const response = await fetch(endpoint,{method:'POST',body,mode:'same-origin'})
        if (!response.headers.get('Content-Type')?.includes('application/json')) throw new Error('请求失败，请刷新页面。')
        const out = await response.json()
        if (response.status===403) throw new Error(out.error || '请重新登录')
        if (!response.ok && !out.error) throw new Error('请求失败，请稍后重试。')
        return out
    }
    async function send(button,op,fields) {
        const dialog = button.closest('dialog')
        const error = dialog?.querySelector('.fd-error')
        if (error) error.textContent = ''
        button.disabled = true
        try {
            const result = await request(op,fields)
            if (result.error) throw new Error(result.error)
            return result
        } catch (e) {
            if (dialog?.open && error) error.textContent = e.message
            else notify(e.message)
        } finally {
            button.disabled = false
        }
    }
    const panel = find('#fd-progress'), status = find('#fd-status')
    const stop = find('#fd-stop'), all = find('#fd-refresh-all')
    const labels = {tmdb:'TMDB',douban:'豆瓣'}
    const delay = ms => new Promise(resolve => setTimeout(resolve, ms))
    let refreshing = false, cancelled = false
    function missing(text) {
        find('#fd-missing p').textContent = text
        find('#fd-missing').showModal()
    }
    function link(row) {
        find('[data-op=link]').dataset.id = row.dataset.id
        find('#fd-link label span').textContent = row.querySelector('strong').textContent
        find('#fd-link input').value = row.dataset.subject
        find('#fd-link .fd-error').textContent = ''
        find('#fd-link').showModal()
    }
    function update(row, source, out) {
        row.querySelector('.fd-'+source+' b').textContent = out.score > 0 ? out.score.toFixed(1) : '--'
        if (out.subject || out.linked !== undefined) row.dataset.linked = out.subject || out.linked ? '1' : '0'
        if (out.subject || out.film?.subject) {
            row.dataset.subject = out.subject || out.film.subject
            row.querySelector('.fd-link').textContent = '修改'
        }
        if (!out.film) return
        const film = out.film
        row.dataset.original = film.original || ''
        const name = row.querySelector('strong'), meta = row.querySelector('small')
        name.textContent = name.title = film.title
        meta.textContent = meta.title = [film.year,film.director,'#'+row.dataset.id].filter(Boolean).join(' · ')
        if (/^[a-f0-9]{64}\.jpg$/.test(film.poster)) {
            const img = new Image()
            img.alt = ''
            img.loading = 'lazy'
            img.src = controls.posterBase+film.poster
            row.querySelector('.fd-info img,.fd-blank').replaceWith(img)
        }
        row.setAttribute('aria-label', film.title)
        row.querySelector('.fd-delete').setAttribute('aria-label', '删除《'+film.title+'》')
        filter()
    }
    function report(text) {
        const item = document.createElement('li')
        item.textContent = text
        panel.querySelector('ul').append(item)
        panel.querySelector('details').hidden = false
    }
    async function wait(seconds, reason) {
        const end = Date.now()+1000*seconds
        while (!cancelled && Date.now()<end) {
            status.textContent = reason+' · '+Math.ceil((end-Date.now())/1000)+' 秒后继续'
            await delay(Math.min(500, end-Date.now()))
        }
    }
    stop.onclick = () => {
        if (!refreshing) { panel.hidden = true; return }
        cancelled = true
        stop.disabled = true
        status.textContent = '正在结束当前请求…'
    }
    async function refresh(single, only) {
        if (refreshing) return
        if (only && !ready[only]) return missing(only==='tmdb'?'请先填写 TMDB 凭据。':'请先在设置中开启豆瓣评分。')
        if (only==='douban' && single.dataset.linked!=='1') return link(single)
        const jobs = []
        for (const row of single ? [single] : films) {
            for (const button of row.querySelectorAll('[data-refresh]')) {
                const source = button.dataset.refresh
                if (!only || only===source) jobs.push({button,row,source})
            }
        }
        if (!jobs.some(({row,source})=>ready[source] && (source==='tmdb'||row.dataset.linked==='1'))) {
            if (!ready.tmdb && films.some(row=>row.querySelector('button.fd-tmdb'))) return missing('请先填写 TMDB 凭据。')
            return notify('没有可刷新的来源，请先关联电影条目。')
        }
        refreshing = true
        cancelled = false
        const controlsToLock = [...root.querySelectorAll('[data-refresh], .fd-link, .fd-delete, .fd-wish, [data-open], #fd-refresh-all')]
        controlsToLock.forEach(el=>el.disabled = true)
        panel.hidden = false
        panel.querySelector('ul').replaceChildren()
        const details = panel.querySelector('details')
        details.open = false
        details.hidden = true
        const progress = panel.querySelector('progress')
        progress.max = jobs.length
        progress.value = 0
        stop.textContent = '停止'
        const blocked = new Set()
        let success = 0, skipped = 0, failed = 0, last = 0
        try {
            for (const {button,row,source} of jobs) {
                if (cancelled) break
                const title = row.querySelector('strong').textContent
                const label = '《'+title+'》 '+labels[source]
                if (blocked.has(source) || !ready[source] || (source==='douban' && row.dataset.linked!=='1')) {
                    skipped++
                    progress.value++
                    report(label+' · '+(blocked.has(source)?'已暂停':!ready[source]?'未配置或已关闭':'缺少条目编号'))
                    continue
                }
                const remaining = Math.ceil((last + flow.gap*1000 - Date.now())/1000)
                if (remaining > 0) await wait(remaining, '刷新进度 '+progress.value+'/'+jobs.length)
                if (cancelled) break
                button.setAttribute('aria-busy','true')
                try {
                    let result, retries = 0, waited = 0
                    do {
                        status.textContent = '正在刷新 '+(progress.value+1)+'/'+jobs.length+' · '+label
                        result = await request('refresh',{id:row.dataset.id,source})
                        last = Date.now()
                        if (!result.retry || result.stopSource || single) break
                        if (retries >= 3 || waited + result.retry > 90) {
                            result.error = '重试或等待已达上限。' + result.error
                            break
                        }
                        retries++
                        waited += result.retry
                        await wait(result.retry, '等待重试（'+retries+'/3）')
                    } while (!cancelled)
                    if (cancelled && result.retry) break
                    if (result.stopSource) blocked.add(source)
                    if (result.error) {
                        if (result.skipped) {
                            skipped++
                            if (source==='douban') row.dataset.linked='0'
                        } else failed++
                        report(label+' · '+result.error)
                        if (single) {
                            notify(result.error)
                            if (result.skipped && source==='douban') link(row)
                        }
                    } else {
                        update(row,source,result)
                        success++
                        if (result.warning) report(label+' · '+result.warning)
                        if (single) notify(result.warning || label+' 已刷新')
                    }
                    progress.value++
                } finally {
                    button.removeAttribute('aria-busy')
                }
            }
        } catch (e) {
            cancelled = true
            report(e.message)
            notify(e.message)
        } finally {
            refreshing = false
            controlsToLock.forEach(el=>el.disabled = false)
            stop.disabled = false
            stop.textContent = '关闭'
            status.textContent = (cancelled?'已停止':'刷新完成')+' · 成功 '+success+' 项，跳过 '+skipped+' 项，失败 '+failed+' 项'
            if (single && details.hidden) panel.hidden = true
        }
    }
    all.onclick = () => refresh()
    root.addEventListener('click', async event => {
        const button = event.target.closest('button')
        if (!button || button.type === 'submit' && button.form) return
        const row = button.closest('.fd-film')
        if (button.hasAttribute('data-close')) button.closest('dialog').close()
        if (button.dataset.open) {
            message.textContent = ''
            add.showModal()
        }
        if (button.dataset.filter) {
            select(button)
            filter()
        }
        if (button.dataset.mode) {
            select(button)
            message.textContent = ''
            const search = button.dataset.mode === 'search'
            find('#fd-search').hidden = !search
            find('[data-op=manual]').hidden = search
            find(search ? '#fd-search form:not([hidden]) input' : '[data-op=manual] input').focus()
        }
        if (!row) return
        const id = row.dataset.id
        const title = row.querySelector('strong').textContent
        if (button.classList.contains('fd-link')) return link(row)
        if (button.classList.contains('fd-wish')) {
            const wanted = button.getAttribute('aria-checked') !== 'true'
            if (!await send(button, 'wish', {id, wanted: Number(wanted)})) return
            button.setAttribute('aria-checked', wanted)
            button.title = wanted ? '移出想看' : '加入想看'
            find('[data-filter=wish] span').textContent = root.querySelectorAll('.fd-wish[aria-checked=true]').length
            filter()
            notify(wanted ? '已加入想看' : '已移出想看')
        } else if (button.classList.contains('fd-delete')) {
            const form = find('[data-op=delete]')
            form.dataset.id = id
            form.dataset.count = row.dataset.count
            const history = Number(row.dataset.count) ? '同时删除 '+row.dataset.count+' 次观看记录和短评。' : ''
            form.querySelector('.fd-confirm').textContent = '确定从片库删除《'+title+'》？'+history+'关联文章将保留。此操作无法撤销。'
            form.querySelector('.fd-error').textContent = ''
            find('#fd-delete').showModal()
        } else if (button.dataset.refresh) {
            refresh(row,button.dataset.refresh)
        }
    })
    function showResults(list) {
        results.replaceChildren()
        if (!list.length) message.textContent = '没有找到电影，试试其他片名或手动录入。'
        for (const film of list) {
            const form = document.createElement('form')
            form.dataset.op = 'import'
            form.dataset.id = film.id
            const detail = document.createElement('div')
            detail.textContent = film.title
            const meta = document.createElement('small')
            meta.textContent = [film.year, film.original !== film.title && film.original].filter(Boolean).join(' · ')
            detail.append(meta)
            const button = document.createElement('button')
            button.textContent = '加入想看'
            form.append(detail, button)
            results.append(form)
        }
    }
    root.addEventListener('submit', async event => {
        event.preventDefault()
        const form = event.target
        const {op, id} = form.dataset
        const button = form.querySelector('button:not([data-close])')
        if (button.disabled) return
        if (op === 'search') results.replaceChildren()
        const fields = Object.fromEntries(new FormData(form))
        if (id) fields.id = id
        if (op==='delete') Object.assign(fields,{confirm:'delete',count:form.dataset.count})
        if (op==='link') fields.source='douban'
        const out = await send(button, op==='link'?'refresh':op, fields)
        if (!out) return
        if (op === 'search') {
            showResults(out.results)
        } else if (op === 'configure') {
            ready.tmdb = true
            form.reset()
            form.hidden = true
            find('[data-op=search]').hidden = false
            find('[data-op=search] input').focus()
        } else if (op === 'link') {
            find('#fd-link').close()
            update(find('.fd-film[data-id="'+id+'"]'),'douban',out)
            notify(out.warning || '豆瓣条目已关联')
        } else {
            if (out.warning) {
                try { sessionStorage.setItem('diary-import-warning','电影已添加。'+out.warning) } catch {}
            }
            location.reload()
        }
    })
    const credential = find('[data-op="configure"] input[name="credential"]')
    if (credential) credential.disabled = false
})()
