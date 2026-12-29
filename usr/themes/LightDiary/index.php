<?php
/**
 * 光影手记，按时间收藏每一次观看。搭配 FilmDiary 使用。
 *
 * @package LightDiary
 * @author LightDiary
 * @version 0.3.6
 */
use TypechoPlugin\FilmDiary\Plugin as Diary;
if (!defined('__TYPECHO_ROOT_DIR__')) exit;
require_once __DIR__ . '/functions.php';
if (!$this->is('index') || $this->getCurrentPage() > 1) {
    $this->need('archive.php');
    return;
}
$options = \Widget\Options::alloc();
$enabled = \Typecho\Plugin::exists('FilmDiary') && class_exists(Diary::class);
$owner = $enabled && $this->user->pass('administrator', true);
header('Vary: Cookie', false);
if ($this->user->hasLogin()) header('Cache-Control: private, no-store');
$payload = $enabled ? Diary::library() : ['films'=>[], 'wish'=>[], 'logs'=>[]];
if (!$owner) {
    $visible = array_merge($payload['wish'], array_column($payload['logs'], 'id'));
    $payload['films'] = array_intersect_key($payload['films'], array_flip($visible));
}
$payload['controls'] = $owner ? Diary::controls() : null;
$payload['today'] = $owner ? Diary::today() : '';
$payload['recommend'] = [
    'older'=>$options->diaryOldFirst === 'on',
    'reduce'=>$options->diaryReduceRecent === 'on',
];
$db = \Typecho\Db::get();
// Keep the initial list bounded and continue on Typecho's native archive pages.
$pageSize = max(1, (int)$options->pageSize);
$pages = max(1, intdiv(100, $pageSize));
$limit = $pages * $pageSize;
$recent = \Widget\Contents\Post\Recent::allocWithAlias('diary', ['pageSize'=>$limit + 1]);
$posts = [];
while ($recent->next()) {
    if (--$limit < 0) {
        $payload['morePosts'] = \Typecho\Router::url('index_page', ['page'=>$pages + 1], $options->index);
        break;
    }
    if ((string)$recent->password !== '') continue;
    $posts[$recent->cid] = ['title'=>htmlspecialchars_decode((string)$recent->title, ENT_QUOTES),
        'date'=>$recent->date->format('Y-m-d'), 'id'=>0, 'url'=>$recent->permalink];
}
if ($posts) {
    // Typecho Recent omits the body. Fetch only short openings for the visible posts.
    $openings = $db->select('cid', ['SUBSTR(text, 1, 375)'=>'opening'])->from('table.contents')
        ->where('cid IN ?', array_keys($posts))->where('status = ?', 'publish')
        ->where("(password IS NULL OR password = '')");
    foreach ($db->fetchAll($openings) as $row) {
        $posts[$row['cid']]['summary'] = diaryPostSummary((string)$row['opening']);
    }
    $fields = $db->select('cid','str_value','int_value')->from('table.fields')
        ->where('name = ?', 'filmId')->where('cid IN ?', array_keys($posts));
    foreach ($db->fetchAll($fields) as $row) {
        $posts[$row['cid']]['id'] = (int)($row['str_value'] ?: $row['int_value']);
    }
}
$payload['posts'] = array_values($posts);
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta http-equiv="x-dns-prefetch-control" content="off">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= diaryHtml($options->title) ?></title>
<meta name="theme-color" content="#101114">
<link rel="stylesheet" href="<?php $options->themeUrl('style.css?v=6'); ?>">
</head>
<body>
<?php $this->need('header.php'); ?>
<main><noscript>请启用 JavaScript 浏览片库。</noscript></main>
<?php if ($enabled): ?>
<aside class="film-credit" aria-label="电影资料来源">
  <a href="https://www.themoviedb.org/" rel="noopener noreferrer" target="_blank"><img src="<?php $options->themeUrl('tmdb.svg'); ?>" alt="TMDB" width="80" height="10" loading="lazy"></a>
  <p lang="en">This product uses the TMDB API but is not endorsed or certified by TMDB.</p>
</aside>
<?php endif; ?>
<?php diaryFooter(); ?>
<dialog aria-labelledby="modalName"><div class="inside"></div></dialog>
<script type="application/json" id="diary-data"><?= json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE) ?></script>
<script src="<?php $options->themeUrl('app.js?v=6'); ?>"></script>
</body></html>
