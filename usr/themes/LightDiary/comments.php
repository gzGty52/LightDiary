<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;
if ($this->hidden || $this->options->diaryComments === 'off') return;
$comments = $this->comments();
$open = $this->allow('comment');
if (!$open && !$comments->have()) return;
?>
<section id="comments" aria-label="评论">
    <h2>评论<?php if ($comments->have()): ?> <small><?= (int)$this->commentsNum ?></small><?php endif ?></h2>
    <?php if ($comments->have()): ?>
        <?php $comments->listComments(); $comments->pageNav(); ?>
    <?php endif ?>
    <?php if ($open): ?>
    <div id="<?php $this->respondId(); ?>" class="respond">
        <?php $comments->cancelReply(); ?>
        <form method="post" action="<?php $this->commentUrl(); ?>" id="comment-form">
            <textarea name="text" rows="3" placeholder="写下你的想法…" aria-label="评论内容" required></textarea>
            <?php if (!$this->user->hasLogin()): ?>
            <div class="comment-fields">
                <label>称呼<input name="author" autocomplete="name" value="<?php $this->remember('author'); ?>" required></label>
                <label>邮箱<?= $this->options->commentsRequireMail ? '' : '（选填）' ?><input type="email" name="mail" autocomplete="email" value="<?php $this->remember('mail'); ?>" <?= $this->options->commentsRequireMail ? 'required' : '' ?>></label>
                <?php if ($this->options->commentsRequireUrl): ?>
                    <label>网站<input type="url" name="url" autocomplete="url" value="<?php $this->remember('url'); ?>" required></label>
                <?php endif ?>
            </div>
            <?php endif ?>
            <button type="submit" class="primary">发表评论</button>
        </form>
    </div>
    <?php endif ?>
</section>
