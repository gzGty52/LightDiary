<?php
use TypechoPlugin\FilmDiary\Plugin as Diary;
use TypechoPlugin\FilmDiary\Settings;
if (!defined('__TYPECHO_ADMIN__')) exit;
$user->pass('administrator');
header('Cache-Control: private, no-store');
$collection = Diary::library($missing);
$settingsUrl = $options->adminUrl('options-theme.php', true);
$ready = ['tmdb'=>Settings::status('tmdb') !== '未配置', 'douban'=>Settings::doubanMode() !== 'off'];
$controls = Diary::controls() + ['ready'=>$ready, 'flow'=>Settings::flow(), 'posterBase'=>rtrim($options->siteUrl, '/') . '/usr/uploads/film-diary/'];
$counts = array_count_values(array_column($collection['logs'], 'id'));
$wishes = array_flip($collection['wish']);
$escape = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$rating = static fn($score) => $score > 0 ? number_format($score, 1) : '--';
$icons = [
    'add'=>'M5 12h14M12 5v14', 'close'=>'M6 6l12 12M6 18L18 6',
    'search'=>'M20 20l-5-5M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 1 1 13 0',
    'open'=>'M6 18L18 6M7 6h11v11',
    'trash'=>'M4 6h16M9 6V3h6v3m3 0-1 15H7L6 6m4 4v7m4-7v7',
    'refresh'=>'M20 10a8 8 0 0 0-14-3L4 10m0-5v5h5m-5 4a8 8 0 0 0 14 3l2-3m0 5v-5h-5'
];
$icon = static fn($key) => '<svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="' . $icons[$key] . '"/></svg>';
include 'header.php';
include 'menu.php';
?>
<link rel="stylesheet" href="<?php $options->pluginUrl('FilmDiary/manage.css?v=5'); ?>">
<main class="main">
<div class="body container" id="diary-admin">
    <div class="fd-header">
        <h2>我的片库</h2>
        <a href="<?php $options->siteUrl(); ?>#year">记录观影 <?= $icon('open') ?></a>
        <a href="<?= $escape($settingsUrl) ?>#film-sources">数据源设置</a>
        <button id="fd-refresh-all" <?= !$collection['films'] ? 'disabled' : '' ?>><?= $icon('refresh') ?>全部刷新</button>
        <button class="fd-primary" data-open="fd-add"><?= $icon('add') ?>添加电影</button>
    </div>
    <?php if ($missing): ?>
    <p role="status">有 <?= (int)$missing ?> 条观影记录缺少对应电影，已暂时隐藏。原记录仍在数据库中，请检查备份。</p>
    <?php endif ?>
    <div id="fd-progress" hidden>
        <div><span id="fd-status" role="status"></span><button id="fd-stop">停止</button></div>
        <progress value="0" max="1" aria-label="刷新进度"></progress>
        <details hidden><summary>查看详情</summary><ul></ul></details>
    </div>
    <div class="fd-tools">
        <div class="fd-tabs" role="group" aria-label="筛选电影">
            <button data-filter="all" aria-pressed="true">全部 <span><?= count($collection['films']) ?></span></button>
            <button data-filter="wish" aria-pressed="false">想看 <span><?= count($wishes) ?></span></button>
            <button data-filter="seen" aria-pressed="false">看过 <span><?= count($counts) ?></span></button>
        </div>
        <label class="fd-query"><?= $icon('search') ?><input id="fd-query" type="search" aria-label="搜索片库" placeholder="搜索片名、导演或编号"></label>
    </div>
    <div class="fd-list">
        <div class="fd-grid fd-titles" aria-hidden="true">
            <span>影片</span><span>观看次数</span><span>TMDB</span><span>豆瓣</span><span>想看</span><span>删除</span>
        </div>
        <?php foreach ($collection['films'] as $fid=>$item):
            $wanted = isset($wishes[$fid]);
            $total = $counts[$fid] ?? 0;
            $name = $escape($item['title']);
            $meta = implode(' · ', array_filter([$item['year'] ?? '', $item['director'] ?? '']));
            $score = $rating($item['score'] ?? null);
        ?>
        <section class="fd-grid fd-film" data-id="<?= $fid ?>" data-seen="<?= (int)($total > 0) ?>"
                 data-count="<?= $total ?>" data-subject="<?= $escape($item['subject'] ?? '') ?>"
                 data-linked="<?= (int)(!empty($item['subject']) || !empty($item['wikidata']) || Settings::doubanMode() === 'api' && !empty($item['imdb'])) ?>" data-original="<?=  $escape($item['original'] ?? '') ?>" aria-label="<?= $name ?>">
            <div class="fd-info">
                <?php if ($item['poster']): ?>
                <img loading="lazy" src="<?= $escape($item['poster']) ?>" alt="">
                <?php else: ?>
                <span class="fd-blank" aria-hidden="true">映</span>
                <?php endif ?>
                <div>
                    <strong title="<?= $name ?>"><?= $name ?></strong>
                    <small title="<?= $escape($meta) ?>"><?= $escape($meta) ?><?= $meta ? ' · ' : '' ?>#<?= $fid ?></small>
                </div>
            </div>
            <span class="fd-count"><?= $total ? $total . ' 次' : '未看' ?></span>
            <?php foreach (['tmdb'=>'TMDB', 'douban'=>'豆瓣'] as $source=>$label):
                $number = $source === 'tmdb' ? $score : $rating($item['douban']);
                $linked = $item['tmdb'] || $source === 'douban';
            ?>
            <?php if ($source === 'douban'): ?><div class="fd-douban-actions"><?php endif ?>
            <?php if ($linked): ?>
            <button class="fd-number fd-<?= $source ?>" data-refresh="<?= $source ?>" title="刷新<?= $label ?>"
                    aria-label="<?= $name ?>，刷新<?= $label ?>">
                <span><?= $label ?></span><b><?= $number ?></b><?= $icon('refresh') ?>
            </button>
            <?php else: ?>
            <span class="fd-number fd-<?= $source ?>" title="无关联编号"><span><?= $label ?></span><?= $number ?></span>
            <?php endif ?>
            <?php if ($source === 'douban'): ?>
                <button type="button" class="fd-link" title="关联/修改豆瓣条目" aria-label="关联/修改豆瓣条目"><?= empty($item['subject']) ? '关联' : '修改' ?></button>
            </div>
            <?php endif ?>
            <?php endforeach ?>
            <button class="fd-wish" role="switch" aria-label="<?= $name ?> 加入想看" aria-checked="<?= $wanted ? 'true' : 'false' ?>"
                    title="<?= $wanted ? '移出想看' : '加入想看' ?>"><span></span></button>
            <button class="fd-delete" title="删除电影" aria-label="删除《<?= $name ?>》"><?= $icon('trash') ?></button>
        </section>
        <?php endforeach ?>
        <p id="fd-empty" <?= $collection['films'] ? 'hidden' : '' ?>>片库里还没有电影</p>
    </div>
    <dialog id="fd-add" aria-labelledby="fd-add-title">
        <div class="fd-heading"><h3 id="fd-add-title">添加电影</h3><button data-close aria-label="关闭"><?= $icon('close') ?></button></div>
        <div class="fd-tabs" role="group" aria-label="添加方式">
            <button data-mode="search" aria-pressed="true">搜索 TMDB</button>
            <button data-mode="manual" aria-pressed="false">手动录入</button>
        </div>
        <div id="fd-search">
            <?php if (!$ready['tmdb']): ?>
            <form method="post" data-op="configure">
                <label>TMDB API 凭据<input type="password" name="credential" disabled autocomplete="new-password" placeholder="API Read Access Token 或 v3 API Key" maxlength="2048" required></label>
                <div><button class="fd-primary">保存并继续</button><a href="https://www.themoviedb.org/settings/api" target="_blank" rel="noopener noreferrer">获取凭据 <?= $icon('open') ?></a></div>
            </form>
            <?php endif ?>
            <form data-op="search" <?= !$ready['tmdb'] ? 'hidden' : '' ?>>
                <input type="search" name="title" placeholder="输入电影名" aria-label="电影名" required autofocus>
                <button class="fd-primary">搜索</button>
            </form>
            <div id="diary-results"></div>
        </div>
        <form data-op="manual" hidden>
            <div class="fd-pair">
                <label>片名<input name="title" type="text" required></label>
                <label>上映年份<input name="year" type="number" min="1000" max="2999" placeholder="选填"></label>
            </div>
            <label>导演<input name="director" type="text" placeholder="选填"></label>
            <label>豆瓣电影链接<input name="subject" type="text" placeholder="选填，粘贴条目链接或编号"></label>
            <label>简介<textarea name="story" rows="4" placeholder="选填"></textarea></label>
            <button class="fd-primary">加入想看</button>
        </form>
        <p id="diary-message" class="fd-error" role="status"></p>
    </dialog>
    <dialog id="fd-delete" aria-labelledby="fd-delete-title">
        <div class="fd-heading"><h3 id="fd-delete-title">删除电影</h3><button data-close aria-label="关闭"><?= $icon('close') ?></button></div>
        <form data-op="delete">
            <p class="fd-confirm"></p>
            <p class="fd-error" role="status"></p>
            <div class="fd-buttons"><button data-close type="button">取消</button><button type="submit" class="fd-danger">确认删除</button></div>
        </form>
    </dialog>
    <dialog id="fd-link" aria-labelledby="fd-link-title">
        <div class="fd-heading"><h3 id="fd-link-title">关联豆瓣电影</h3><button data-close aria-label="关闭"><?= $icon('close') ?></button></div>
        <form data-op="link">
            <label><span></span><input name="subject" type="text" required placeholder="粘贴豆瓣电影链接或条目编号"></label>
            <p class="fd-error" role="status"></p>
            <button class="fd-primary">保存关联</button>
        </form>
    </dialog>
    <dialog id="fd-missing" aria-labelledby="fd-missing-title">
        <div class="fd-heading"><h3 id="fd-missing-title">配置电影数据源</h3><button data-close aria-label="关闭"><?= $icon('close') ?></button></div>
        <p></p>
        <a href="<?= $escape($settingsUrl) ?>#film-sources">前往设置外观 <?= $icon('open') ?></a>
    </dialog>
    <div role="status" id="fd-notice" hidden></div>
    <script type="application/json" id="fd-controls"><?= json_encode($controls, JSON_HEX_TAG) ?></script>
</div>
</main>
<script src="<?php $options->pluginUrl('FilmDiary/manage.js?v=5'); ?>"></script>
<?php
include 'copyright.php';
include 'common-js.php';
include 'footer.php';
