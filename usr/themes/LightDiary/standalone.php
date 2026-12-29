<?php
/**
 * 通用独立页
 *
 * @package custom
 */
if (!defined('__TYPECHO_ROOT_DIR__')) exit;
require_once __DIR__ . '/functions.php';
$options = \Widget\Options::alloc();
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php $this->title(); ?> · <?= diaryHtml($options->title) ?></title>
<link rel="stylesheet" href="<?php $options->themeUrl('style.css?v=10'); ?>">
<script defer src="<?php $options->themeUrl('reader.js?v=3'); ?>"></script>
<?php $this->header(); ?>
</head>
<body>
<?php $this->need('header.php'); ?>
<main><div class="page">
    <article class="standalone">
        <div class="page-head"><h1><?php $this->title(); ?></h1></div>
        <div class="prose"><?= diaryArticleHtml($this) ?></div>
    </article>
    <?php $this->need('comments.php'); ?>
</div></main>
<?php diaryFooter(); $this->footer(); ?>
</body></html>
