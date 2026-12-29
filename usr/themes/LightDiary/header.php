<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;
$options = \Widget\Options::alloc();
$root = $this->is('index') && $this->getCurrentPage() === 1 ? '' : diaryHtml(rtrim($options->siteUrl, '/') . '/');
$currentPage = $this->is('page') ? (int)$this->cid : null;
?>
<header>
  <a class="brand" href="<?= $root ?>#home"><?= diaryHtml($options->title) ?></a>
  <button class="toggle" aria-expanded="false" aria-label="菜单" aria-controls="menu" type="button">
    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M1 8h22M1 16h22"/></svg>
  </button>
  <nav id="menu" hidden>
    <a href="<?= $root ?>#home">今天看什么</a>
    <a href="<?= $root ?>#wish">想看</a>
    <a href="<?= $root ?>#year">总结</a>
    <a href="<?= $root ?>#articles">文章</a>
    <?php $pages = \Widget\Contents\Page\Rows::allocWithAlias('diary-pages'); ?>
    <?php while ($pages->next()): ?>
      <?php if ((int)$pages->cid === $currentPage || !in_array($pages->template, ['standalone.php', 'archives.php'], true) || (string)$pages->password !== '') continue; ?>
      <a href="<?= diaryHtml($pages->permalink) ?>" data-page="<?= diaryHtml($pages->slug) ?>"><?php $pages->title(); ?></a>
    <?php endwhile; ?>
  </nav>
</header>
<script src="<?php $options->themeUrl('menu.js'); ?>" defer></script>
