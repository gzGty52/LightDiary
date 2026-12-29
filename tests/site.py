"""Integration checks against a disposable, offline Typecho 1.3 installation."""
import os, html, json, re, subprocess, secrets, time
base = 'http://127.0.0.1:20109'
def request(path, data=None, referer='/', guest=False, expected=200):
    args = ['docker','exec',os.environ['DIARY_TEST_CONTAINER'],'curl','-sS','-w','%{http_code}', '-e',base+referer]
    if not guest:
        args += ['-b','/tmp/owner','-c','/tmp/owner']
    if data:
        for key,value in data.items():
            args += ['--data-urlencode',f'{key}={value}']
    result=subprocess.check_output(args + [path if path.startswith(base) else base+path]).decode()
    assert int(result[-3:]) in ([expected] if isinstance(expected,int) else expected), (path, result[:300],result[-300:])
    return result[:-3]
def login():
    if request('/admin/plugins.php',expected=[200,302]): return
    url='/admin/login.php'
    action=html.unescape(re.search('<form action="([^"]+)',request(url)).group(1))
    request(action,dict(name='testsite',password=os.environ['TYPECHO_USER_PASSWORD']),url,expected=[302,303])
    request('/admin/welcome.php',expected=[200,302])
def setup():
    for url,query in [('/admin/plugins.php','activate=FilmDiary'),('/admin/themes.php','change=LightDiary')]:
        body=request(url)
        link=re.search(r'href="([^"]+[?&]'+query+r'[^"]*)"', body)
        if link:
            request(html.unescape(link.group(1)),referer=url,expected=[302,303])
if __name__ == '__main__':
    login()
    setup()
    def read(guest=False):
        page=request('/',guest=guest)
        assert 'TMDB_READ_TOKEN' not in page
        return json.loads(re.search('id="diary-data">(.*?)</script>',page).group(1))
    owner=read()
    controls=owner['controls']
    assert read(True)['controls'] is None
    assert 'diary-admin' in request(controls['manage'])
    assert 'name="fields[filmId]"' in request(controls['write']+'?diaryFilm=12')
    assert '<article>' in request(owner['posts'][0]['url'],guest=True)
    settings='/admin/options-theme.php'
    assert 'name="diaryAbout"' not in request(settings)
    assert 'data-page="story"' not in request('/',guest=True)
    editor='/admin/write-page.php?cid=2'
    for mode in ('publish','hidden','publish'):
        form=request(editor)
        assert re.search(r'value="standalone.php"[^>]*>通用独立页</option>',form)
        url=html.unescape(re.search(r'<form[^>]+action="([^"]+contents-page-edit[^"]+)"',form).group(1))
        request(url,dict(cid=2,do='publish',title='关于本站',slug='story',template='standalone.php',
                         visibility=mode,text='独立页面正文',order=1,date='2024-01-01 10:00',allowComment=1,allowPing=1,allowFeed=1),editor,expected=[302,303])
        assert ('/index.php/story.html" data-page="story"' in request('/',guest=True)) == (mode=='publish')
    about=request('/index.php/story.html',guest=True)
    assert '独立页面正文' in about and '<h1>关于本站</h1>' in about and 'class="standalone"' in about
    assert 'dusk.webp' not in about and 'class="still"' not in about and 'TMDB' not in about
    editor='/admin/write-page.php'
    form=request(editor)
    assert 'value="about.php"' not in form
    url=html.unescape(re.search(r'<form[^>]+action="([^"]+contents-page-edit[^"]+)"',form).group(1))
    request(url,dict(do='publish',title='友情链接 & 推荐',slug='links',template='standalone.php',
                     visibility='publish',markdown=1,text='## 友邻\n\n- 第一项\n- 第二项',order=2,
                     date='2024-01-02 10:00',allowComment=1,allowPing=1,allowFeed=1),editor,expected=[302,303])
    home=request('/',guest=True)
    assert home.index('data-page="story">关于本站') < home.index('data-page="links">友情链接 &amp; 推荐')
    links=request('/index.php/links.html',guest=True)
    assert '<h1>友情链接 &amp; 推荐</h1>' in links and '<li>第一项</li>' in links and '独立页面正文' not in links
    assert 'class="standalone"' in links and 'TMDB' not in links
    form=request(editor)
    url=html.unescape(re.search(r'<form[^>]+action="([^"]+contents-page-edit[^"]+)"',form).group(1))
    request(url,dict(do='publish',title='归档',slug='archives',template='archives.php',
                     visibility='publish',text='',order=3,date='2024-01-03 10:00'),editor,expected=[302,303])
    assert 'data-page="archives">归档' in request('/',guest=True)
    print('Native custom template, navigation, visibility and body passed')
    icp='浙ICP备00000000号-1'
    for mode,value,visible in [('on',icp,True),('off',icp,False),('on',icp,True),('on','',False)]:
        url=html.unescape(re.search(r'<form[^>]+action="([^"]+themes-edit[^"]+)"',request(settings)).group(1))
        request(url,dict(diaryIcpDisplay=mode,diaryIcp=value),settings,expected=[302,303])
        if value:
            assert icp in request(settings)
        for target in ['/','/index.php/story.html',owner['posts'][0]['url']]:
            page=request(target,guest=True)
            assert ('https://beian.miit.gov.cn/' in page)==visible and (icp in page)==visible
    print('ICP show, hide, retain and clear passed on index and article')
    # Comment settings must be enforced on the feedback route, not only in the template.
    post=owner['posts'][0]['url']
    page=request(post,guest=True)
    assert 'id="comment-form"' in page
    feedback=re.search(r'<form method="post" action="([^"]+)" id="comment-form"',page).group(1)
    def comments(mode):
        url=html.unescape(re.search(r'<form[^>]+action="([^"]+themes-edit[^"]+)"',request(settings)).group(1))
        request(url,dict(diaryComments=mode),settings,expected=[302,303])
    comments('off')
    assert 'id="comments"' not in request(post,guest=True)
    request(feedback,dict(text='closed',author='reader',mail='reader@example.org'),post[len(base):],guest=True,expected=403)
    comments('on')
    assert 'id="comment-form"' in request(post,guest=True)
    print('Global comment switch and closed feedback route passed')
    endpoint=controls['endpoint']
    request(endpoint,expected=405)
    def action(op,expected=200,guest=False,**fields):
        data={'csrf':controls['csrf'],'op':op,**fields}
        return json.loads(request(endpoint,data,guest=guest,expected=expected))
    for op in ('search','manual','import','refresh','wish','log','finish','douban','configure','delete'):
        action(op,403,True,id=1,title='test')
        action(op,403,id=1,title='test',csrf='wrong')
    assert re.search(r'<form method="post" data-op="configure">.*?name="credential" disabled',request(controls['manage']),re.S)
    assert '设置外观' in action('search',400,title='test')['error']
    fid=action('manual',title='旅行 <夏天>',year='2023',story='雨后。',director='小明')['id']
    assert fid in read(True)['wish']
    action('wish',id=fid,wanted='0')
    assert str(fid) not in read(True)['films'] and str(fid) in read()['films']
    action('wish',id=fid,wanted='1')
    action('douban',400,id=fid,score=8.1)
    assert read(True)['films'][str(fid)]['douban'] is None
    action('delete',400,id=fid)
    def config(**extra):
        url=html.unescape(re.search(r'<form[^>]+action="([^"]+themes-edit[^"]+)"',request(settings)).group(1))
        request(url,dict(diaryGap='1',diaryLimit='30',diaryPause='10',diaryDoubanMode='auto',**extra),settings,expected=[302,303])
    assert '首页推荐' in request(settings)
    assert 'diarySkipWatched' not in request(settings)
    config(diaryOldFirst='on',diaryReduceRecent='on')
    assert read(True)['recommend']==dict(older=True,reduce=True)
    config(diaryOldFirst='off',diaryReduceRecent='off')
    assert read(True)['recommend']==dict(older=False,reduce=False)
    config(diaryKey_tmdb='test-token-only',diaryKey_douban='test-douban-key')
    config()
    assert action('search',title='test')['results'][0]['title']=='归途'
    def search_host(expected):
        assert action('search',title='test')['results'][0]['title']=='归途'
        log=subprocess.check_output(['docker','exec',os.environ['DIARY_TEST_CONTAINER'],'tail','-1','/tmp/test-calls'])
        assert log.decode().strip()==expected
    config(diaryTmdbMode='backup')
    search_host('api.tmdb.org /3/search/movie')
    for bad in ['', 'http://mirror.example.org','https://mirror.example.org?api_key=bad','https://127.0.0.1']:
        config(diaryTmdbMode='custom',diaryTmdbMirror=bad,diaryRemove_tmdb='1')
    search_host('api.tmdb.org /3/search/movie')
    config(diaryTmdbMode='custom',diaryTmdbMirror='https://private.example.org')
    assert '公网地址' in action('search',400,title='test')['error']
    config(diaryTmdbMode='custom',diaryTmdbMirror='https://mirror.example.org/tmdb/')
    search_host('mirror.example.org /tmdb/3/search/movie')
    config(diaryTmdbMode='default')
    assert 'https://mirror.example.org/tmdb/3' in request(settings)
    search_host('api.themoviedb.org /3/search/movie')
    print('TMDB default, backup, custom mirror and invalid settings passed')
    for page in [request(settings),request(controls['manage']),request('/',guest=True)]:
        assert 'test-token-only' not in page and 'test-douban-key' not in page
    assert '已保存' in request(settings)
    config(diaryRemove_tmdb='1',diaryRemove_douban='1')
    assert '设置外观' in action('search',400,title='test')['error']
    action('configure',credential='c'*32)
    assert action('search',title='test')['results'][0]['title']=='归途'
    imported=action('import',id=32)
    assert '海报' in imported['warning']
    mid=imported['id']
    action('wish',id=mid,wanted='0')
    updated=action('refresh',id=mid,source='tmdb')
    assert '海报' in updated['warning'] and updated['film']['wishSince']==12345
    saved=read(True)['films'][str(mid)]
    assert saved['title']=='新资料' and saved['score']==8.4 and saved['subject']=='12345'
    assert saved['poster'].endswith('a'*64+'.jpg')
    assert '已忽略' in action('refresh',409,id=mid,source='douban')['error']
    saved=read(True)['films'][str(mid)]
    assert saved['subject']=='34567' and saved['douban']==7.1
    action('delete',id=mid,count='0',confirm='delete')
    winner=action('import',id=33)['id']
    assert read(True)['films'][str(winner)]['title']=='先提交的影片'
    action('wish',id=winner,wanted='0')
    assert action('import',id=33)['id']==winner
    assert read(True)['films'][str(winner)]['subject']=='23456'
    action('delete',id=winner,count='0',confirm='delete')
    print('Interleaved writes, optional posters, stale ratings and duplicate imports passed')
    config(diaryRemove_tmdb='1')
    print('Secret save/retain/clear, v3 and Bearer checks passed')
    def watch(when,kind='重看',expected=200,key=None):
        action('log',expected,id=fid,watched=when,kind=kind,stars=4,note='短评 <b>音符</b>',submission=key or secrets.token_hex(16))
    watch('2023-02-29',expected=400)
    watch('2999',expected=400)
    watch('',kind='不确定')
    watch('2016','首看')
    watch('2017','首看',400)
    watch('2020-02-29')
    assert fid in read()['wish']
    key=secrets.token_hex(16)
    watch(owner['today'],key=key)
    watch(owner['today'],key=key)
    watch('2019',expected=409,key=key)
    watch(owner['today'])
    guest=read(True)
    assert fid not in guest['wish']
    assert len([l for l in guest['logs'] if l['id']==fid])==5
    action('wish',id=fid,wanted='1')
    action('delete',400,id=fid,count='4',confirm='delete')
    assert len(read()['logs'])==5
    other=action('manual',title='清晨',year='2021')['id']
    action('log',409,id=other,watched=owner['today'],kind='重看',stars=4,note='短评 <b>音符</b>',submission=key)
    assert read(True)['wish']==[other,fid]
    action('wish',id=fid,wanted='0')
    action('wish',id=fid,wanted='1')
    assert read(True)['wish']==[fid,other]
    assert 'wishSince' not in read(True)['films'][str(fid)]
    action('refresh',400,id=fid,source='douban',subject='http://invalid.local/')
    link=dict(id=fid,source='douban',subject='https://movie.douban.com/subject/1292052/')
    result=action('refresh',[200,503],**link)
    if 'retry' in result:
        assert 0 < result['retry'] <= 5 and not result['stopSource']
        time.sleep(result['retry'])
        result=action('refresh',**link)
    assert result['score']==8.6
    action('finish',400,id=fid,submission=secrets.token_hex(16))
    assert fid in read(True)['wish']
    quick=action('manual',title='快速记录')['id']
    key=secrets.token_hex(16)
    action('finish',id=quick,submission=key,watched='1999',note='ignored',stars='4',kind='重看')
    action('finish',id=quick,submission=key)
    action('finish',400,id=quick,submission=secrets.token_hex(16))
    logs=[l for l in read(True)['logs'] if l['id']==quick]
    assert logs==[dict(id=quick,d=owner['today'],r=0,k='首看',t='')]
    assert quick not in read()['wish']
    action('delete',id=quick,count='1',confirm='delete')
    action('manual',title='夕阳',year='2023')
    print('Server-dated first watch, idempotency, stale cards and Typecho integration passed')
    with open('tests/orphan.php', 'rb') as fixture:
        subprocess.run(['docker','exec','-u','www-data','-i',os.environ['DIARY_TEST_CONTAINER'],'php'],stdin=fixture,check=True)
    assert '1 条观影记录缺少对应电影' in request(controls['manage'])
    assert 'orphan-fixture' not in request('/',guest=True)
    assert len(read(True)['logs']) == 5
    print('Orphan records are reported to administrators and omitted from the timeline')

    page=read(True)
    assert len(page['posts'])==100 and 'morePosts' in page
    assert 'older-1<' in request(page['morePosts'],guest=True)
    archive=request('/index.php/archives.html',guest=True)
    assert 'older-1<' in archive and archive.index('older-101<') < archive.index('older-1<')
    assert 'protected-post' not in archive
    assert '>2001<small>101 篇' in archive and 'id="comment-form"' not in archive
    print('Bounded posts and native archive continuation passed')
