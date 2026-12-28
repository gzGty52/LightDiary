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
<title><?php if ($this->is('single')) { $this->title(); echo ' · '; } echo diaryHtml($options->title); ?></title>
<link rel="stylesheet" href="<?php $options->themeUrl('style.css'); ?>">
<?php $this->header(); ?>
</head>
<body>
<?php $this->need('header.php'); ?>
<main><div class="page">
<?php if ($this->is('single')): ?>
<article>
<div class="page-head"><h1><?php $this->title(); ?></h1></div>
<?php if ($this->is('post')): ?><small class="post-date"><?php $this->date('Y-m-d'); ?></small><?php endif ?>
<div class="prose"><?php $this->content(); ?></div>
</article>
<?php else: ?>
<div class="page-head"><h1><?= $this->is('404') ? '404' : '文章' ?></h1></div>
<?php if (!$this->have()): ?><p class="muted">没有找到内容。</p><?php endif ?>
<?php while ($this->next()): ?>
<a class="row" href="<?php $this->permalink(); ?>"><span><?php $this->title(); ?><small><?php $this->date('Y-m-d'); ?></small></span></a>
<?php endwhile; $this->pageNav('上一页', '下一页'); ?>
<?php endif ?>
</div></main>
<?php diaryFooter(); $this->footer(); ?>
</body></html>
