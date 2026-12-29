<?php
// Offline test fixture. Run via php CLI inside the disposable container.
namespace TypechoPlugin\FilmDiary;
if (PHP_SAPI !== 'cli') exit;
define('__TYPECHO_ROOT_DIR__', '/app');
define('TMDB_READ_TOKEN', bin2hex(random_bytes(12)));
class Settings {
    public static function tmdbEndpoint() { return ['https://api.themoviedb.org/3', []]; }
    public static function credential($provider) { return TMDB_READ_TOKEN; }
    public static function flow() { return ['limit'=>12, 'pause'=>5]; }
    public static function stateDirectory() { return sys_get_temp_dir() . '/film-diary-unit'; }
    public static function doubanMode() { return $GLOBALS['mode'] ?? 'public'; }
}
define('TEST_LOCK', Settings::stateDirectory() . '/state');
require '/opt/diary/plugins/FilmDiary/Remote.php';
require '/opt/diary/plugins/FilmDiary/Tmdb.php';
$requests = [];
$status = 200;
function curl_init($url) { return (object)['url'=>$url]; }
function curl_setopt_array($ch,$options) { $ch->options=$options; }
function curl_getinfo($ch,$code) { return $ch->status ?? $GLOBALS['status']; }
function curl_exec($ch) {
    global $requests, $status;
    $requests[] = $ch->url;
    $options = $ch->options;
    assert(!$options[CURLOPT_FOLLOWLOCATION]);
    if ($status === 429) {
        $options[CURLOPT_HEADERFUNCTION]($ch, "Retry-After: 500\r\n");
        return true;
    }
    if (str_starts_with($ch->url,'https://api.douban.com/')) {
        $ch->status=$GLOBALS['apiStatus'];
        $response='{}';
    } elseif (str_starts_with($ch->url,'https://movie.douban.com/')) {
        assert(!in_array('Authorization: Bearer ' . TMDB_READ_TOKEN, $options[CURLOPT_HTTPHEADER]));
        $response='<script type="application/ld+json">{"@type":"Movie","aggregateRating":{"ratingValue":"8.6","bestRating":"10"}}</script>';
    } elseif (str_starts_with($ch->url,'https://image.tmdb.org/t/p/w500/')) {
        assert(!$options[CURLOPT_HTTPHEADER]);
        $ch->status=$GLOBALS['imageStatus'] ?? 200;
        ob_start();
        imagejpeg(imagecreatetruecolor(200,300));
        $response = !empty($GLOBALS['badImage']) ? 'invalid' : ob_get_contents();
        ob_end_clean();
    } else {
        assert(str_starts_with($ch->url,'https://api.themoviedb.org/3/'));
        assert(in_array('Authorization: Bearer ' . TMDB_READ_TOKEN, $options[CURLOPT_HTTPHEADER]));
        $row = ['id'=>31, 'title'=>'旅行', 'original_title'=>'Voyage', 'vote_count'=>500, 'vote_average'=>8.14,
            'release_date'=>'2019-02-01', 'poster_path'=>'/testPoster.jpg',
            'credits'=>['crew'=>[['job'=>'Director','name'=>'Jane']], 'cast'=>[['name'=>'Kim']]]];
        $row = $GLOBALS['mockRow'] ?? $row;
        $response=json_encode(str_contains($ch->url,'search/movie') ? ['results'=>[$row]] : $row);
    }
    return $options[CURLOPT_WRITEFUNCTION]($ch, $response) === strlen($response);
}
$results=Tmdb::search('旅行');
assert($results[0]['year']==='2019');
$movie=Tmdb::details($results[0]['id']);
$film=json_decode($movie['payload'], true);
assert($film['cast']==='Kim' && $film['director']==='Jane' && $film['score']===8.1);
assert(is_file('/app/usr/uploads/film-diary/' . $film['poster']));
$count=count($requests);
$refreshed=Tmdb::details(31,$film+['wishSince'=>12345]);
assert(json_decode($refreshed['payload'],true)['wishSince']===12345);
assert(count($requests)===$count+1);
$mockRow=['id'=>31, 'title'=>'旅行', 'vote_average'=>8.3];
$old=$film+['wishSince'=>12345];
$old['story']='旧简介';
$old['genre']='剧情';
$old['minutes']=102;
$partial=json_decode(Tmdb::details(31, $old)['payload'],true);
assert($partial==$old);
$mockRow['vote_count']=0;
assert(json_decode(Tmdb::details(31, $old)['payload'],true)['score']===null);
$mockRow['vote_count']=10;
assert(json_decode(Tmdb::details(31, $old)['payload'],true)['score']===8.3);
unset($mockRow['vote_average']);
assert(json_decode(Tmdb::details(31, $old)['payload'],true)['score']===8.1);
$mockRow['id']=32;
try {
    Tmdb::details(31, $old);
    throw new \Exception('wrong movie accepted');
} catch (\DomainException $e) { assert(str_contains($e->getMessage(),'未获取到影片')); }
unset($mockRow);
$beforeThrottle=count($requests);
echo "Partial refresh, explicit zero votes, score changes and ID checks passed\n";
$status=429;
foreach (['暂停', '限流'] as $term) {
    try {
        Tmdb::search('旅行');
        throw new \Exception('expected throttling');
    } catch (\DomainException $e) {
        assert(str_contains($e->getMessage(), $term));
    }
}
assert(count($requests)===$beforeThrottle+1);
$state=json_decode(file_get_contents(TEST_LOCK),true);
assert($state['until']['tmdb']>=time()+498);
$status=200;
assert(Remote::douban(['subject'=>'1292052'])['score'] === 8.6);
try {
    Remote::douban(['subject'=>'1292052']);
    throw new \Exception('expected minimum interval');
} catch (Throttle $e) { assert(!$e->upstream && $e->wait > 0); }
unlink(TEST_LOCK);
echo "Offline TMDB search, details, poster reuse, 429 and cooldown passed\n";

assert((fileperms(Settings::stateDirectory()) & 0777) === 0700);
$mockRow=['id'=>31, 'title'=>'新资料', 'poster_path'=>'/new.jpg'];
foreach ([403,429,200] as $imageStatus) {
    $badImage=$imageStatus===200;
    $notice=[];
    $fresh=json_decode(Tmdb::details(31,$film,$notice)['payload'],true);
    assert($fresh['title']==='新资料' && $fresh['poster']===$film['poster']);
    assert(str_contains($notice['warning'],'海报') && $notice['stopSource']===($imageStatus===429));
    assert((fileperms(TEST_LOCK) & 0777) === 0600);
    unlink(TEST_LOCK);
}
$mode='api';
$linked=['imdb'=>'tt0111161','subject'=>'1292052'];
$apiStatus=404;
assert(Remote::douban($linked+['manualSubject'=>true])['score']===8.6);
assert(str_starts_with(end($requests),'https://movie.douban.com/'));
unlink(TEST_LOCK);
$auto=$linked+['manualSubject'=>false];
assert(Remote::douban($auto)['score']===8.6);
assert(str_starts_with($requests[count($requests)-2],'https://api.douban.com/'));
unlink(TEST_LOCK);
$apiStatus=403;
try {
    Remote::douban($auto);
    throw new \Exception('unexpected fallback after refusal');
} catch (\DomainException $e) { assert($e->getCode()===403); }
assert(str_starts_with(end($requests),'https://api.douban.com/'));
unlink(TEST_LOCK);
echo "Private state, optional poster, manual subject and API fallback passed\n";
