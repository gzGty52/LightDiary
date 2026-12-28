<?php
namespace TypechoPlugin\FilmDiary;

use DomainException;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class Tmdb
{
    public static function search(string $title): array
    {
        $data = json_decode(Remote::fetch('tmdb', '/search/movie?language=zh-CN&query=' . rawurlencode($title)), true);
        if (!is_array($data['results'] ?? null)) throw new DomainException('TMDB 返回的搜索结果无效。');
        $list = [];
        foreach ($data['results'] as $row) {
            $list[] = ['id'=>(int)$row['id'], 'title'=>$row['title'], 'original'=>$row['original_title'],
                'year'=>substr($row['release_date'] ?? '', 0, 4)];
        }
        return $list;
    }

    public static function details(int $id, array $old = [], array &$notice = []): array
    {
        $row = json_decode(Remote::fetch('tmdb', '/movie/' . $id . '?language=zh-CN&append_to_response=credits,external_ids'), true);
        if (($row['id'] ?? null) !== $id || empty($row['title'])) throw new DomainException('未获取到影片。');
        // A partial response must not erase the local rating. An explicit zero vote count is meaningful.
        $notice = [];
        $info = [];
        $votes = $row['vote_count'] ?? null;
        $average = $row['vote_average'] ?? null;
        if ($votes === 0) {
            $info['score'] = null;
        } elseif (is_int($votes) && $votes > 0 && is_numeric($average) && $average >= 0 && $average <= 10) {
            $info['score'] = round((float) $average, 1);
        }
        $directors = array_filter($row['credits']['crew'] ?? [], fn($p)=>$p['job'] === 'Director');
        $path = $row['poster_path'] ?? '';
        if (preg_match('~^/[a-zA-Z0-9_-]+\.jpg$~D', $path)) {
            try {
                $info['poster'] = self::poster($path);
            } catch (DomainException $e) {
                $notice['warning'] = '海报更新失败。' . $e->getMessage();
                $notice['stopSource'] = $e instanceof Throttle && $e->upstream;
            }
        } elseif ($path !== '') {
            $notice['warning'] = '海报路径无效，已跳过。';
        }
        // Only fields actually supplied by TMDB may overwrite the locked movie.
        $info += array_filter([
            'imdb'=>$row['imdb_id'] ?? $row['external_ids']['imdb_id'] ?? '',
            'wikidata'=>$row['external_ids']['wikidata_id'] ?? '',
            'title'=>$row['title'], 'original'=>$row['original_title'] ?? '',
            'year'=>substr($row['release_date'] ?? '', 0, 4), 'minutes'=>(int)($row['runtime'] ?? 0),
            'genre'=>implode(' / ', array_column($row['genres'] ?? [], 'name')),
            'director'=>implode(' / ', array_column($directors, 'name')),
            'cast'=>implode(' / ', array_slice(array_column($row['credits']['cast'] ?? [], 'name'), 0, 5)),
            'story'=>$row['overview'] ?? ''
        ], static fn($value) => $value !== '' && $value !== 0);
        return ['payload'=>json_encode($info + $old, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'tmdb'=>$id, 'updated'=>time()];
    }

    private static function poster(string $path): string
    {
        $dir = __TYPECHO_ROOT_DIR__ . '/usr/uploads/film-diary';
        $name = hash('sha256', $path) . '.jpg';
        if (is_file("$dir/$name")) return $name;
        if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) throw new DomainException('请启用 PHP GD。');
        $bytes = Remote::fetch('image', $path);
        $size = @getimagesizefromstring($bytes);
        if (!$size || $size[2] !== IMAGETYPE_JPEG || $size[0] > 1000 || $size[1] > 2000
            || !($img = @imagecreatefromstring($bytes))) throw new DomainException('海报格式无效。');
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) throw new DomainException('海报目录不可写。');
        $tmp = @tempnam($dir, 'diary');
        try {
            if (!$tmp || !@imagejpeg($img, $tmp, 90) || !filesize($tmp) || !chmod($tmp, 0644)
                || !@rename($tmp, "$dir/$name")) throw new DomainException('海报保存失败。');
        } finally {
            if ($tmp && is_file($tmp)) unlink($tmp);
        }
        return $name;
    }
}
