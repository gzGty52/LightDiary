<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;
require_once __DIR__ . '/functions.php';
$options = \Widget\Options::alloc();
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php if ($this->is('single')): ?><script defer src="<?php $options->themeUrl('reader.js?v=3'); ?>"></script><?php endif ?>
<title><?php if ($this->is('single')) { $this->title(); echo ' · '; } echo diaryHtml($options->title); ?></title>
<link rel="stylesheet" href="<?php $options->themeUrl('style.css?v=10'); ?>">
<?php $this->header(); ?>
</head>
<body>
<?php $this->need('header.php'); ?>
<main><div class="page reading">
<?php if ($this->is('single')): ?>
<article>
<div class="page-head"><h1><?php $this->title(); ?></h1></div>
<?php if ($this->is('post')): ?><time class="post-date" datetime="<?php $this->date('Y-m-d'); ?>"><?php $this->date('Y 年 n 月 j 日'); ?></time><?php endif ?>
<div class="prose"><?= diaryArticleHtml($this) ?></div>
</article>
<?php if ($this->is('post')): ?>
<div class="post-neighbors">
    <?php $this->thePrev('<div><small>← 上一篇</small>%s</div>'); ?>
    <?php $this->theNext('<div class="newer"><small>下一篇 →</small>%s</div>'); ?>
</div>
<?php endif ?>
<?php $this->need('comments.php'); ?>
<?php else: ?>
<div class="page-head"><h1><?= $this->is('404') ? '404' : '文章' ?></h1></div>
<?php if (!$this->have()): ?><p class="muted">没有找到内容。</p><?php endif ?>
<?php while ($this->next()): ?>
<a class="row post-entry" href="<?php $this->permalink(); ?>">
    <div><time datetime="<?php $this->date('Y-m-d'); ?>"><?php $this->date('Y.m.d'); ?></time>
    <h2><?php $this->title(); ?></h2>
    <?php if (!$this->hidden && !$this->password && $this->plainExcerpt): ?><p><?= diaryHtml($this->plainExcerpt) ?></p><?php endif ?></div>
</a>
<?php endwhile; $this->pageNav('上一页', '下一页'); ?>
<?php endif ?>
</div></main>
<?php diaryFooter(); $this->footer(); ?>
</body></html>
