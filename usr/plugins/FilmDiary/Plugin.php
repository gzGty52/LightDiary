<?php
namespace TypechoPlugin\FilmDiary;

use Typecho\Plugin\PluginInterface;
use Typecho\Db;
use Typecho\Widget\Helper\Form;
use Utils\Helper;
use Widget\Options;
use Widget\Security;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

/**
 * 本地保存电影资料、想看清单和每一次观看。启用后在后台管理电影。
 *
 * @package FilmDiary
 * @author LightDiary
 * @version 0.3.3
 */
class Plugin implements PluginInterface
{
    public static function activate()
    {
        $db = Db::get();
        $prefix = $db->getPrefix();
        $adapter = strtolower($db->getAdapterName());
        $sqlite = str_contains($adapter, 'sqlite');
        if (!$sqlite && !str_contains($adapter, 'mysql')) {
            throw new \Typecho\Plugin\Exception('请使用 SQLite 或 MySQL。');
        }
        $id = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT AUTO_INCREMENT PRIMARY KEY';
        $tail = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
        $db->query("CREATE TABLE IF NOT EXISTS {$prefix}diary_movies (
            id $id, tmdb INT NULL UNIQUE, payload TEXT NOT NULL, douban FLOAT NULL,
            wanted INT NOT NULL DEFAULT 1, updated INT NOT NULL
        )$tail", Db::WRITE);
        $db->query("CREATE TABLE IF NOT EXISTS {$prefix}diary_logs (
            id $id, movie INT NOT NULL, watched VARCHAR(10) NOT NULL, kind VARCHAR(16) NOT NULL,
            stars INT NOT NULL, note TEXT NOT NULL, first_movie INT NULL UNIQUE,
            submission VARCHAR(32) NOT NULL UNIQUE, created INT NOT NULL
        )$tail", Db::WRITE);
        Helper::addAction('film-diary', Action::class);
        Helper::addPanel(1, 'FilmDiary/manage.php', '电影', '电影管理', 'administrator');
        return '已启用观影记录。';
    }

    public static function deactivate()
    {
        Helper::removeAction('film-diary');
        Helper::removePanel(1, 'FilmDiary/manage.php');
        return '已停用，影片及观影记录已保留。';
    }

    public static function config(Form $form) {}
    public static function personalConfig(Form $form) {}

    public static function today(): string
    {
        return gmdate('Y-m-d', time() + (int) Options::alloc()->timezone);
    }

    public static function controls(): array
    {
        $options = Options::alloc();
        return [
            'csrf' => Security::alloc()->getToken('film-diary'),
            'endpoint' => \Typecho\Common::url('action/film-diary', $options->index),
            'manage' => $options->adminUrl('extending.php?panel=FilmDiary%2Fmanage.php', true),
            'write' => $options->adminUrl('write-post.php', true),
        ];
    }

    // Public rendering is intentionally independent of the import client.
    public static function library(?int &$missing = null): array
    {
        $db = Db::get();
        $films = $wish = $logs = [];
        $missing = 0;
        $root = rtrim(Options::alloc()->siteUrl, '/');
        foreach ($db->fetchAll($db->select()->from('table.diary_movies')->order('id', Db::SORT_DESC)) as $row) {
            $id = (int) $row['id'];
            $film = json_decode($row['payload'], true);
            $film['tmdb'] = (int) $row['tmdb'];
            $film['douban'] = $row['douban'] === null ? null : (float) $row['douban'];
            $file = $film['poster'] ?? '';
            $film['poster'] = preg_match('/^[a-f0-9]{64}\.jpg$/D', $file)
                ? $root . '/usr/uploads/film-diary/' . $file : '';
            if ($row['wanted']) $wish[$id] = $film['wishSince'] ?? 0;
            unset($film['wishSince']);
            $films[$id] = $film;
        }
        // Stable sort preserves descending movie IDs for older entries without timestamps.
        arsort($wish, SORT_NUMERIC);
        $wish = array_keys($wish);
        foreach ($db->fetchAll($db->select()->from('table.diary_logs')->order('id', Db::SORT_DESC)) as $row) {
            if (!isset($films[(int) $row['movie']])) {
                ++$missing;
                continue;
            }
            $logs[] = ['id'=>(int)$row['movie'], 'd'=>$row['watched'], 'k'=>$row['kind'],
                'r'=>(int)$row['stars'], 't'=>$row['note']];
        }
        return compact('films', 'wish', 'logs');
    }
}
