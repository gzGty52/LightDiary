<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;
if ($this->hidden || $this->options->diaryComments === 'off') return;
$comments = $this->comments();
$open = $this->allow('comment');
if (!$open && !$comments->have()) return;
?>
<section id="comments" aria-label="评论">
    <?php if ($open): ?>
    <div id="<?php $this->respondId(); ?>" class="respond">
        <div class="comment-heading">
            <h2>添加新评论</h2>
            <?php $comments->cancelReply(); ?>
        </div>
        <form method="post" action="<?php $this->commentUrl(); ?>" id="comment-form">
            <?php if ($this->user->hasLogin()): ?>
            <p class="comment-identity">
                登录身份 <a href="<?= diaryHtml($this->options->profileUrl) ?>"><?= diaryHtml($this->user->screenName) ?></a>
                <a href="<?= diaryHtml($this->options->logoutUrl) ?>">退出</a>
            </p>
            <?php else:
                $mailLabel = $this->options->commentsRequireMail ? '电子邮件（必填，将保密）' : '电子邮件（选填）';
                $urlLabel = $this->options->commentsRequireUrl ? '网站（必填）' : '网站（选填）';
            ?>
            <div class="comment-fields">
                <input type="text" name="author" autocomplete="nickname" aria-label="称呼（必填）" placeholder="称呼（必填）"
                       value="<?php $this->remember('author'); ?>" required>
                <input type="email" name="mail" autocomplete="email" aria-label="<?= $mailLabel ?>" placeholder="<?= $mailLabel ?>"
                       value="<?php $this->remember('mail'); ?>" <?= $this->options->commentsRequireMail ? 'required' : '' ?>>
                <input type="url" name="url" autocomplete="url" aria-label="<?= $urlLabel ?>" placeholder="<?= $urlLabel ?>"
                       value="<?php $this->remember('url'); ?>" <?= $this->options->commentsRequireUrl ? 'required' : '' ?>>
            </div>
            <?php endif ?>
            <textarea name="text" rows="5" placeholder="在这里输入你的评论…" aria-label="评论内容" required></textarea>
            <div class="comment-actions">
                <?php $catalog = 'usr/uploads/void-emoji/picker.json'; ?>
                <button type="button" class="emoji-toggle" hidden aria-expanded="false" aria-controls="comment-emoji"
                    <?php if (is_file(__TYPECHO_ROOT_DIR__ . '/' . $catalog)): ?>
                    data-catalog="<?= diaryHtml(\Typecho\Common::url($catalog, $this->options->siteUrl)) ?>"
                    <?php endif ?>>
                    <svg aria-hidden="true" width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round">
                        <circle cx="12" cy="12" r="9.5"/><path d="M9 10v.7m6-.7v.7M8.5 14a4 4 0 0 0 7 0"/>
                    </svg>表情
                </button>
                <button type="submit">提交评论</button>
            </div>
            <div id="comment-emoji" hidden aria-label="选择表情" role="group"></div>
        </form>
        <script defer src="<?php $this->options->themeUrl('comments.js?v=2'); ?>"></script>
    </div>
    <?php endif ?>
    <?php if ($comments->have()): ?>
        <h2 class="comment-count"><?php $this->commentsNum('评论列表', '已有 1 条评论', '已有 %d 条评论'); ?></h2>
        <?php $comments->listComments(); $comments->pageNav(); ?>
    <?php endif ?>
</section>
