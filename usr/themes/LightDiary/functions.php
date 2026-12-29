<?php
use Typecho\Widget\Helper\Form\Element\Radio;
use Typecho\Widget\Helper\Form\Element\Password;
use Typecho\Widget\Helper\Form\Element\Select;
use Typecho\Widget\Helper\Layout;
use TypechoPlugin\FilmDiary\Settings as FilmSettings;
use Typecho\Widget\Helper\Form\Element\Text;
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

function themeConfig($form)
{
    if (class_exists(FilmSettings::class)) {
        $heading = static function ($title, $id) use ($form) {
            $form->addItem((new Layout('h3', ['id'=>$id, 'style'=>'margin:24px 0 0;padding:0 0 10px;border-bottom:1px solid #dcdeda']))->html($title));
        };
        $heading('电影数据源', 'film-sources');
        foreach (['tmdb'=>'TMDB API', 'douban'=>'豆瓣电影 API'] as $provider=>$label) {
            if ($provider === 'douban') {
                $form->addInput(new Radio('diaryDoubanMode', ['auto'=>'开启', 'off'=>'关闭'], 'auto',
                    '豆瓣评分', '免登录读取公开条目。没有条目编号时，通过 Wikidata 匹配。遇到验证会暂停，缺分显示 --。'));
            }
            $status = FilmSettings::status($provider);
            $help = $provider === 'tmdb'
                ? '<a href="https://www.themoviedb.org/settings/api" target="_blank" rel="noopener noreferrer">获取 TMDB 凭据</a>，可填 API Read Access Token 或 v3 API Key。'
                : '选填。已有授权时可填 API Key，优先使用 IMDb 编号查询。无需豆瓣账号、密码或 Cookie。';
            if ($status === '已保存') {
                $help .= ' <label><input type="checkbox" name="diaryRemove_' . $provider . '" value="1"> 清除已保存的凭据</label>';
            }
            $field = new Password('diaryKey_' . $provider, null, null, $label . ' · ' . $status, $help);
            $field->input->setAttribute('autocomplete','new-password')
                ->setAttribute('maxlength','2048')->setAttribute('placeholder', $status === '未配置' ? '粘贴凭据' : '留空保留现有凭据');
            if ($status === '服务器已配置') $field->input->setAttribute('disabled','disabled');
            // Keep credentials out of Typecho's form history and theme option JSON.
            $form->addItem($field);
            if ($provider === 'tmdb') {
                $form->addInput(new Radio('diaryTmdbMode', [
                    'default'=>'默认接口（api.themoviedb.org）',
                    'backup'=>'备用接口（api.tmdb.org）',
                    'custom'=>'自定义镜像',
                ], 'default', 'TMDB 接口地址', '影响电影搜索、导入和刷新。海报仍从 image.tmdb.org 下载。'));
                $mirror = new Text('diaryTmdbMirror', null, '', '自定义镜像地址',
                    '仅填写你信任的 HTTPS 地址，镜像会收到 TMDB 凭据。可带路径前缀，末尾的 /3 可省略。');
                $mirror->input->setAttribute('placeholder', 'https://mirror.example.com')->setAttribute('maxlength', '512');
                $form->addInput($mirror);
                $form->addItem((new Layout('script'))->html(<<<'JS'
(() => {
    const input = document.querySelector('input[name="diaryTmdbMirror"]');
    const modes = input.form.elements.diaryTmdbMode;
    function sync() {
        input.required = modes.value === 'custom';
        input.disabled = !input.required;
        input.closest('.typecho-option').hidden = !input.required;
    }
    for (const mode of modes) mode.addEventListener('change', sync);
    sync();
})();
JS));
            }
        }
        $heading('抓取流控', 'film-limits');
        $select = static function ($name, $label, $items, $default, $unit, $hint) use ($form) {
            $choices = [];
            foreach ($items as $number) $choices[$number] = $number . ' ' . $unit;
            $form->addInput(new Select($name, $choices, $default, $label, $hint));
        };
        $select('diaryLimit','每分钟请求上限', FilmSettings::LIMITS, 12, '次', '搜索、资料、海报、条目匹配和评分共用额度。');
        $select('diaryGap','批量请求间隔', FilmSettings::GAPS, 2, '秒', '逐项更新，额度用完后自动等待。');
        $select('diaryPause','遇到 429 时暂停', FilmSettings::PAUSES, 5, '分钟', '仅暂停被限流的数据源。对方要求等待更久时，按更长时间执行。');
        $heading('首页推荐', 'film-recommendations');
        $form->addInput(new Radio('diaryOldFirst', ['off'=>'关闭', 'on'=>'开启'], 'off',
            '优先推荐早加入的电影', '首页只推荐没有观看记录的想看电影。开启后，加入想看越早，越容易在每轮前面抽到。'));
        $form->addInput(new Radio('diaryReduceRecent', ['off'=>'关闭', 'on'=>'开启'], 'off',
            '减少近期推荐', '每轮仍不重复。开启后，上一轮末尾推荐过的电影更晚出现，仅在当前标签页生效。'));
        $heading('站点信息', 'site-info');
    }
    $form->addInput(new Radio('diaryComments', ['on'=>'开启', 'off'=>'关闭'], 'on',
        '文章与独立页评论', '关闭后隐藏评论区并停止接收新评论，已有评论保留。开启时遵循每篇文章和页面的评论设置。'));
    $form->addInput(new Radio('diaryIcpDisplay', ['on'=>'显示', 'off'=>'隐藏'], 'on',
        '页脚备案信息', '关闭显示后，已填写的备案号仍会保留。'));
    $form->addInput(new Text('diaryIcp', null, '', 'ICP备案号',
        '填写完整备案号，例如「浙ICP备12345678号-1」。留空时不显示链接。'));
}

function themeConfigHandle(array $settings, bool $isInit): void
{
    if (!$isInit && class_exists(FilmSettings::class)) {
        try {
            $settings['diaryTmdbMirror'] = ($settings['diaryTmdbMode'] ?? '') === 'custom'
                ? FilmSettings::mirrorUrl((string)($settings['diaryTmdbMirror'] ?? ''))
                : (string)\Widget\Options::alloc()->diaryTmdbMirror;
            FilmSettings::saveKeys($_POST);
        } catch (DomainException $error) {
            \Widget\Notice::alloc()->set($error->getMessage(), 'error');
            \Widget\Options::alloc()->response->redirect(\Widget\Options::alloc()->adminUrl('options-theme.php', true));
            return;
        }
    }
    $json = json_encode($settings, JSON_THROW_ON_ERROR);
    $name = 'theme:' . basename(__DIR__);
    if (class_exists(FilmSettings::class)) {
        FilmSettings::persist($name, $json);
    } elseif ($isInit) {
        $db = \Typecho\Db::get();
        $db->query($db->insert('table.options')->rows(['name'=>$name,'value'=>$json,'user'=>0]));
    } else {
        \Utils\Helper::setOption($name, $json);
    }
}

function themePostFields($layout)
{
    $fid = filter_input(INPUT_GET, 'diaryFilm', FILTER_VALIDATE_INT);
    $layout->addItem(new Text('filmId', null, $fid ?: '', '关联电影', '选填。填写片库里的本地电影编号，即可将文章显示为该片的影评。'));
}

function diaryHtml($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Only format the opening paragraph, even when the post contains a long code listing.
function diaryPostSummary(string $opening): string
{
    $markdown = str_starts_with($opening, '<!--markdown-->');
    if ($markdown) $opening = substr($opening, 15);
    $opening = explode('<!--more-->', $opening, 2)[0];
    $first = preg_split('/\R\s*\R/u', trim($opening), 2)[0];
    if ($markdown) $first = \Utils\Markdown::convert($first);
    $plain = trim(html_entity_decode(strip_tags($first), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $plain = preg_replace('~\[/?(?:photos|notice)\]~', '', $plain);
    return \Typecho\Common::subStr(trim($plain), 0, 86, '…');
}

function diaryFooter(): void
{
    $options = \Widget\Options::alloc();
    if ($options->diaryIcpDisplay === 'off') return;
    $icp = trim((string)$options->diaryIcp);
    if ($icp !== '') echo '<footer><a href="https://beian.miit.gov.cn/" target="_blank" rel="noopener noreferrer">' . diaryHtml($icp) . '</a></footer>';
}

// Typecho resolves the target article again before accepting a comment.
function themeInit($archive): void
{
    if (!$archive->is('single')) return;
    if (\Widget\Options::alloc()->diaryComments === 'off' || $archive->template === 'archives.php'
        || (defined('LIGHTDIARY_READ_ONLY') && LIGHTDIARY_READ_ONLY)) {
        $archive->allowComment = 0;
    }
}

function threadedComments($comment, $options): void
{
    $site = trim((string)$comment->url);
    $linked = \Widget\Options::alloc()->commentsShowUrl && preg_match('~^https?://~i', $site)
        && filter_var($site, FILTER_VALIDATE_URL);
    $avatar = 'comment-avatar' . ($comment->authorId && $comment->authorId == $comment->ownerId ? ' is-owner' : '');
    ?>
    <li id="<?php $comment->theId(); ?>" class="comment-body">
        <div class="comment-entry">
            <?php if ($linked): ?>
                <a class="<?= $avatar ?>" href="<?= diaryHtml($site) ?>" target="_blank" rel="ugc nofollow noopener noreferrer" aria-label="访问 <?= diaryHtml($comment->author) ?> 的网站（新标签页）"><?php $comment->gravatar(64, 'mp'); ?></a>
            <?php else: ?>
                <span class="<?= $avatar ?>"><?php $comment->gravatar(64, 'mp'); ?></span>
            <?php endif ?>
            <div class="comment-main">
                <div class="comment-byline">
                    <strong><?php $comment->author(false); ?></strong>
                    <time><?php $comment->date('Y.m.d H:i'); ?></time>
                    <?php $comment->reply('回复'); ?>
                </div>
                <?php if ($comment->status !== 'approved'): ?><small>等待审核</small><?php endif ?>
                <div class="comment-content"><?= diaryEmojiHtml((string)$comment->content) ?></div>
            </div>
        </div>
        <?php if ($comment->children) $comment->threadedComments(); ?>
    </li>
    <?php
}

// Reuse the owner's original VOID images if present. No external image service.
function diaryArticleHtml($article): string
{
    $html = (string)$article->content;
    return $article->hidden ? $html : diaryEmojiHtml($html);
}

function diaryEmojiHtml(string $html): string
{
    if (!str_contains($html, ':')) return $html;
    $groups = [':'=>'paopao', '@'=>'aru', '&'=>'quyin', '$'=>'2233', '!'=>'mihoyo'];
    $emoji = ['扶额'=>'🤦', '睡觉'=>'😴', '交给我吧'=>'🫡', '卖萌'=>'🥺', '第一'=>'🥇',
        '吃惊'=>'😮', '耶'=>'✌️', '吃瓜'=>'🍉', '无奈'=>'😑', '赞一个'=>'👍', '吐血'=>'😵',
        '不愧是我'=>'😎', '吐血倒地'=>'😵', '疑问'=>'🤔', '生气'=>'😠', '喝水'=>'🥤', '扇耳光'=>'🖐️'];
    $parts = preg_split('~(<(?:pre|code|script|style|textarea)\b[^>]*>.*?</(?:pre|code|script|style|textarea)>|<[^>]+>)~is',
        $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (!$parts) return $html;
    foreach ($parts as $i => $text) {
        if ($i % 2 || !str_contains($text, ':')) continue;
        $parts[$i] = preg_replace_callback('~:([:@&$!]|&amp;)\(\s*([\p{Han}a-zA-Z0-9_]{1,36})\s*\)~u',
            static function ($match) use ($groups, $emoji) {
                $group = $groups[html_entity_decode($match[1])];
                $name = $match[2];
                $file = $group . '/' . str_replace('%', '', rawurlencode($name))
                    . (in_array($group, ['aru', 'paopao'], true) ? '_2x.png' : '.png');
                foreach (['usr/uploads/void-emoji/', 'usr/themes/VOID/assets/libs/owo/biaoqing/'] as $dir) {
                    if (is_file(__TYPECHO_ROOT_DIR__ . '/' . $dir . $file)) {
                        $src = \Typecho\Common::url($dir . $file, \Widget\Options::alloc()->siteUrl);
                        return '<img class="diary-emoji" src="' . diaryHtml($src) . '" alt="' . diaryHtml($name) . '">';
                    }
                }
                $label = str_contains($name, '_') ? substr($name, strrpos($name, '_') + 1) : $name;
                return $emoji[$label] ?? $match[0];
            }, $text) ?? $text;
    }
    return implode('', $parts);
}
