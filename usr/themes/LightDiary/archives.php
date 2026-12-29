<?php
/**
 * 文章归档
 *
 * @package custom
 */
if (!defined('__TYPECHO_ROOT_DIR__')) exit;
if ($this->hidden) {
    $this->need('page.php');
    return;
}
$options = \Widget\Options::alloc();
$posts = \Widget\Contents\Post\Recent::allocWithAlias('diary-archives', [
    'pageSize' => max(1, \Widget\Stat::alloc()->publishedPostsNum),
]);
$years = [];
while ($posts->next()) {
    if ((string)$posts->password !== '') continue;
    $years[$posts->date->format('Y')][] = [$posts->date->format('m.d'), $posts->permalink, $posts->title];
}
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php $this->title(); ?> · <?= diaryHtml($options->title) ?></title>
<link rel="stylesheet" href="<?php $options->themeUrl('style.css?v=7'); ?>">
<?php $this->header(); ?>
</head>
<body>
<?php $this->need('header.php'); ?>
<main><div class="page reading archive-years">
    <div class="page-head"><h1><?php $this->title(); ?></h1></div>
    <?php if (!$years): ?><p class="muted">还没有文章。</p><?php endif ?>
    <?php foreach ($years as $year => $entries): ?>
    <section>
        <h2 class="year"><?= $year ?><small><?= count($entries) ?> 篇</small></h2>
        <?php foreach ($entries as [$date, $url, $title]): ?>
            <a href="<?= diaryHtml($url) ?>"><time><?= $date ?></time><span><?= htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false) ?></span></a>
        <?php endforeach ?>
    </section>
    <?php endforeach ?>
</div></main>
<?php diaryFooter(); $this->footer(); ?>
</body></html>
