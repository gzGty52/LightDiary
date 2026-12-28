<?php
/**
 * 光影手记，按时间收藏每一次观看。搭配 FilmDiary 使用。
 *
 * @package LightDiary
 * @author LightDiary
 * @version 0.3.3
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
$payload['posts'] = [];
$db = \Typecho\Db::get();
$links = [];
foreach ($db->fetchAll($db->select('cid','str_value','int_value')->from('table.fields')->where('name = ?', 'filmId')) as $row) {
    $links[$row['cid']] = (int)($row['str_value'] ?: $row['int_value']);
}
$recent = \Widget\Contents\Post\Recent::allocWithAlias('diary', ['pageSize'=>100000]);
while ($recent->next()) {
    if ((string)$recent->password !== '') continue;
    $payload['posts'][] = ['title'=>htmlspecialchars_decode((string)$recent->title, ENT_QUOTES), 'date'=>$recent->date->format('Y-m-d'),
        'id'=>$links[$recent->cid] ?? 0, 'url'=>$recent->permalink];
}
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta http-equiv="x-dns-prefetch-control" content="off">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= diaryHtml($options->title) ?></title>
<meta name="theme-color" content="#101114">
<link rel="stylesheet" href="<?php $options->themeUrl('style.css'); ?>">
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
<script src="<?php $options->themeUrl('app.js?v=0.3.3'); ?>"></script>
</body></html>
