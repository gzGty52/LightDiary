<?php
namespace TypechoPlugin\FilmDiary;

use DomainException;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class Remote
{
    // One lock per installation. All workers share the request budget, each provider has its own cooldown.
    public static function fetch(string $service, string $path): string
    {
        $image = $service === 'image';
        $provider = match ($service) {
            'image', 'tmdb'=>'tmdb',
            'subject', 'wikidata', 'douban'=>'douban'
        };
        $label = $provider === 'tmdb' ? 'TMDB' : '豆瓣';
        $token = in_array($service, ['tmdb','douban'], true) ? Settings::credential($provider) : '';
        if (!function_exists('curl_init')) throw new DomainException('服务器未启用 PHP cURL，请联系管理员。');
        $config = Settings::flow();
        $dir = Settings::stateDirectory();
        if ((!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir)) || is_link($dir) || !@chmod($dir, 0700)) {
            throw new DomainException('无法创建限流目录。');
        }
        $file = $dir . '/state';
        if (is_link($file) || !($lock = @fopen($file, 'c+')) || !@chmod($file, 0600)) {
            throw new DomainException('无法打开限流状态文件。');
        }
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            throw new Throttle('正在处理其他请求，请稍后重试。', 2, false);
        }
        try {
            $state = json_decode(stream_get_contents($lock), true) ?: [];
            $times = array_values(array_filter($state['times'] ?? [], fn($t) => $t > time()-60));
            $until = $state['until'] ?? [];
            $remaining = ($until[$provider] ?? 0) - time();
            if ($remaining > 0) throw new Throttle("{$label}限流中，剩余 {$remaining} 秒。", $remaining, true);
            // A details request can require one extra poster download.
            $cost = ($service === 'wikidata' || $service === 'tmdb' && str_starts_with($path, '/movie/')) ? 2 : 1;
            $excess = count($times) + $cost - $config['limit'];
            if ($excess > 0) {
                $wait = max(1, $times[$excess-1]+60-time());
                throw new Throttle("已达请求上限，请在 {$wait} 秒后重试。", $wait, false);
            }
            if (in_array($service, ['subject','douban'], true)) {
                $delay = ($until['doubanNext'] ?? 0) - time();
                if ($delay > 0) throw new Throttle("豆瓣请求间隔保护，请等待 {$delay} 秒。", $delay, false);
                $until['doubanNext'] = time()+5;
            }
            $times[] = time();
            $persist = static function () use ($times, &$until, $lock) {
                rewind($lock);
                if (!ftruncate($lock, 0) || !fwrite($lock, json_encode(compact('times','until'))) || !fflush($lock)) {
                    throw new DomainException('无法保存限流状态。');
                }
            };
            $persist();
            [$tmdbBase, $resolve] = $service === 'tmdb' ? Settings::tmdbEndpoint() : [null, []];
            $base = match ($service) {
                'tmdb'=>$tmdbBase,
                'image'=>'https://image.tmdb.org/t/p/w500',
                'douban'=>'https://api.douban.com/v2/movie',
                'wikidata'=>'https://www.wikidata.org/wiki/Special:EntityData',
                'subject'=>'https://movie.douban.com/subject'
            };
            $headers = match ($service) {
                'subject'=>['Accept: text/html'],
                'image'=>[],
                default=>['Accept: application/json'],
            };
            if ($service === 'douban') {
                $path .= '?apikey=' . rawurlencode($token);
            } elseif ($service === 'tmdb' && preg_match('/^[a-f0-9]{32}$/iD', $token)) {
                $path .= (str_contains($path,'?') ? '&' : '?') . 'api_key=' . rawurlencode($token);
            } elseif ($service === 'tmdb') {
                $headers[] = 'Authorization: Bearer ' . $token;
            }
            $ch = curl_init($base . $path);
            if ($resolve) curl_setopt($ch, CURLOPT_RESOLVE, $resolve);
            $body = '';
            $retry = 0;
            curl_setopt_array($ch, [
                CURLOPT_USERAGENT=>'FilmDiary/0.4.1 (personal film library)', CURLOPT_ENCODING=>'',
                CURLOPT_FOLLOWLOCATION=>false, CURLOPT_CONNECTTIMEOUT=>3, CURLOPT_TIMEOUT=>9,
                CURLOPT_HTTPHEADER=>$headers,
                CURLOPT_HEADERFUNCTION=>static function ($ch, $header) use (&$retry) {
                    if (stripos($header, 'Retry-After:') === 0) {
                        $s = trim(substr($header, 12));
                        $retry = ctype_digit($s) ? (int)$s : strtotime($s)-time();
                    }
                    return strlen($header);
                },
                CURLOPT_WRITEFUNCTION=>static function ($ch, $bytes) use (&$body) {
                    if (strlen($body)+strlen($bytes) > 4000000) return 0;
                    $body .= $bytes;
                    return strlen($bytes);
                }
            ]);
            $ok = curl_exec($ch);
            $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            if ($service === 'subject' && ($status >= 300 && $status < 400 || $status === 403
                || str_contains($body, 'sec.douban.com/c?') || str_contains($body, '<title>豆瓣安全验证'))) {
                $pause = $config['pause']*60;
                $until[$provider] = time()+$pause;
                $persist();
                throw new Throttle("豆瓣要求验证或拒绝读取，暂停 {$pause} 秒。", $pause, true);
            }
            if ($status === 429) {
                $pause = max($config['pause']*60, $retry);
                $until[$provider] = time() + $pause;
                $persist();
                throw new Throttle("{$label}限流，已暂停 {$pause} 秒。", $pause, true);
            }
            if ($status === 401 || $status === 403) throw new DomainException("{$label}拒绝访问，请检查凭据和接口权限。", 403);
            if ($status === 404 && $provider === 'douban') throw new DomainException('未匹配到豆瓣条目，请检查关联编号。', 404);
            if ($service === 'tmdb' && !$status) throw new DomainException('无法连接 TMDB，可在「设置外观」中切换 TMDB 接口地址。');
            if (!$ok || $status !== 200) throw new DomainException("{$label}请求失败，已保留原数据。");
            return $body;
        } finally {
            fclose($lock);
        }
    }

    public static function manualSubject(array $movie): bool
    {
        // Older versions did not track provenance. Keep existing associations.
        return !empty($movie['subject']) && ($movie['manualSubject'] ?? true);
    }

    public static function douban(array $movie): array
    {
        $mode = Settings::doubanMode();
        if ($mode === 'off') throw new DomainException('豆瓣评分已关闭。', 403);
        $subject = $movie['subject'] ?? '';
        if ($mode === 'api' && !empty($movie['imdb']) && !self::manualSubject($movie)) {
            $start = time();
            try {
                $rating = self::apiRating($movie['imdb']);
                if ($rating['score'] !== null || (!$subject && empty($movie['wikidata']))) return $rating;
            } catch (DomainException $e) {
                if ($e instanceof Throttle || $e->getCode() === 403 || (!$subject && empty($movie['wikidata']))) throw $e;
            }
            // Respect the shared API/page interval without holding the request lock.
            $wait = $start + 5 - time();
            if ($wait > 0) sleep($wait);
        }
        if (!$subject && preg_match('/^Q[1-9][0-9]{0,11}$/D', $movie['wikidata'] ?? '')) {
            $qid = $movie['wikidata'];
            $wiki = json_decode(self::fetch('wikidata', '/' . $qid . '.json'), true);
            if (!isset($wiki['entities'][$qid])) throw new DomainException('Wikidata 返回异常，已保留原数据。');
            $claims = $wiki['entities'][$qid]['claims'] ?? [];
            $ids = [];
            foreach ($claims['P4529'] ?? [] as $claim) {
                if (($claim['rank'] ?? '') !== 'deprecated') {
                    $ids[] = $claim['mainsnak']['datavalue']['value'] ?? '';
                }
            }
            if (count(array_unique($ids)) === 1) $subject = $ids[0];
        }
        if (!preg_match('/^[1-9][0-9]{3,11}$/D', $subject)) {
            throw new DomainException('未找到唯一豆瓣条目，请在刷新时关联豆瓣链接。', 404);
        }
        $html = self::fetch('subject', '/' . $subject . '/');
        if (preg_match('/IMDb.{0,80}?\b(tt[0-9]{7,10})\b/is', $html, $imdb) && !empty($movie['imdb']) && $movie['imdb'] !== $imdb[1]) {
            throw new DomainException('条目的 IMDb 编号与影片不一致，已保留原分数。');
        }
        preg_match_all('~<script\b[^>]*type=["\']application/ld\+json["\'][^>]*>(.*?)</script>~is', $html, $blocks);
        foreach ($blocks[1] as $block) {
            $json = json_decode($block, true);
            if (($json['@type'] ?? '') !== 'Movie') continue;
            $value = $json['aggregateRating']['ratingValue'] ?? null;
            if ($value === null || (is_numeric($value) && (float)$value === 0.0)) {
                return ['score'=>null, 'subject'=>(string)$subject, 'warning'=>'已匹配豆瓣条目，暂无评分。'];
            }
            if (is_numeric($value) && $value > 0 && $value <= 10 && (int)($json['aggregateRating']['bestRating'] ?? 10) === 10) {
                return ['score'=>round((float)$value,1), 'subject'=>(string)$subject];
            }
        }
        throw new DomainException('无法解析豆瓣条目，已保留原数据。');
    }

    private static function apiRating(string $imdb): array
    {
        if (!preg_match('/^tt[0-9]{7,10}$/D', $imdb)) throw new DomainException('缺少 IMDb 编号，请先刷新 TMDB 资料。', 404);
        $data = json_decode(self::fetch('douban', '/imdb/' . $imdb), true);
        if ($data === [] || ($data['code'] ?? null) === 404) {
            throw new DomainException('未匹配到豆瓣条目，请手动关联。', 404);
        }
        $rating = $data['rating'] ?? null;
        if (!is_array($rating) || !array_key_exists('average', $rating)
            || isset($data['imdb_id']) && $data['imdb_id'] !== $imdb
            || (int)($rating['max'] ?? 10) !== 10 || !is_numeric($rating['average'])
            || $rating['average'] < 0 || $rating['average'] > 10) {
            throw new DomainException('豆瓣未返回可用的影片评分，已保留原数据。');
        }
        $id = (string)($data['id'] ?? '');
        $subject = preg_match('/^[1-9][0-9]{3,11}$/D', $id) ? $id : '';
        if ($rating['average'] == 0) return ['score'=>null, 'subject'=>$subject, 'warning'=>'豆瓣暂无评分。'];
        return ['score'=>round((float)$rating['average'], 1), 'subject'=>$subject];
    }
}

final class Throttle extends DomainException
{
    public function __construct(string $text, public int $wait, public bool $upstream)
    {
        parent::__construct($text);
    }
}
