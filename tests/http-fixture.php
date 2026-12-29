<?php
namespace TypechoPlugin\FilmDiary;
// Offline test container only. No outbound traffic and no third-party secrets.
if (PHP_SAPI !== 'cli-server') exit;
define('__TYPECHO_GRAVATAR_PREFIX__', 'https://avatar.example.test/avatar/');
// Commit a competing change on a second connection during the mocked HTTP request.
function concurrentWrite(string $sql, array $params): void {
    if (getenv('TYPECHO_DB_ADAPTER') === 'Pdo_SQLite') {
        $db=new \PDO('sqlite:/app/usr/diary.db');
        $table='typecho_diary_movies';
    } else {
        $db=new \PDO('mysql:host=127.0.0.1;dbname=diary_test;charset=utf8mb4','diary_test',getenv('TYPECHO_DB_PASSWORD'));
        $table='qa_diary_movies';
    }
    $db->prepare(str_replace('{movies}', $table, $sql))->execute($params);
}
function dns_get_record($host,$type) {
    return [['ip'=>$host === 'mirror.example.org' ? '1.1.1.1' : '127.0.0.1']];
}
function curl_init($url) { return (object)['url'=>$url,'status'=>200]; }
function curl_setopt($ch,$option,$value) { $ch->extra[$option]=$value; }
function curl_setopt_array($ch,$options) { $ch->options=$options; }
function curl_getinfo($ch,$code) { return $ch->status; }
function curl_exec($ch) {
    $host=parse_url($ch->url, PHP_URL_HOST);
    $path=parse_url($ch->url, PHP_URL_PATH);
    $headers=$ch->options[CURLOPT_HTTPHEADER];
    file_put_contents('/tmp/test-calls',"$host $path\n",FILE_APPEND);
    if (in_array($host,['api.themoviedb.org','api.tmdb.org','mirror.example.org'],true)) {
        if ($host === 'mirror.example.org' && ($ch->extra[CURLOPT_RESOLVE] ?? null) !== ['mirror.example.org:443:1.1.1.1']) {
            throw new \Exception('Missing pinned address');
        }
        if (!in_array('Authorization: Bearer test-token-only', $headers) && !str_contains($ch->url,'api_key='.str_repeat('c',32))) {
            $ch->status=401;
            return false;
        }
        $row = ['id'=>31,'title'=>'归途','original_title'=>'Home','vote_count'=>12,'vote_average'=>8.14,
            'release_date'=>'2019-02-01','imdb_id'=>'tt0111161','external_ids'=>['wikidata_id'=>'Q172241'],
            'credits'=>['crew'=>[['job'=>'Director','name'=>'Jane']], 'cast'=>[['name'=>'Kim']]]];
        if ($path === '/3/movie/31' && count(array_keys(file('/tmp/test-calls', FILE_IGNORE_NEW_LINES), "$host $path")) > 1) {
            $row = ['id'=>31, 'title'=>'归途', 'vote_average'=>9.8];
        }
        if ($path === '/3/movie/32') {
            concurrentWrite('UPDATE {movies} SET payload=?, wanted=1 WHERE tmdb=32', [json_encode([
                'title'=>'旧资料','wishSince'=>12345,'subject'=>'12345','manualSubject'=>true,
                'poster'=>str_repeat('a',64).'.jpg'
            ])]);
            $row=['id'=>32,'title'=>'新资料','poster_path'=>'/failed.jpg','vote_count'=>25,'vote_average'=>8.4];
        } elseif ($path === '/3/movie/33') {
            concurrentWrite('INSERT INTO {movies} (tmdb,payload,wanted,updated) VALUES (33,?,0,1)',
                [json_encode(['title'=>'先提交的影片','subject'=>'23456'])]);
            $row=['id'=>33,'title'=>'另一个请求'];
        }
        $s=json_encode(str_contains($path,'search/movie') ? ['results'=>[$row]] : $row);
    } elseif ($host === 'image.tmdb.org' && $path === '/t/p/w500/failed.jpg') {
        $ch->status=403;
        return false;
    } elseif ($host === 'movie.douban.com' && $path === '/subject/12345/') {
        concurrentWrite('UPDATE {movies} SET payload=?, douban=7.1 WHERE tmdb=32',
            [json_encode(['title'=>'新资料','subject'=>'34567','manualSubject'=>true])]);
        $s='<script type="application/ld+json">{"@type":"Movie","aggregateRating":{"ratingValue":"9.1"}}</script>';
    } elseif ($host === 'www.wikidata.org' && $path==='/wiki/Special:EntityData/Q172241.json') {
        $s='{"entities":{"Q172241":{"claims":{"P4529":[{"mainsnak":{"datavalue":{"value":"1292052"}}}]}}}}';
    } elseif ($host === 'movie.douban.com' && $path==='/subject/1292052/') {
        $s='<script type="application/ld+json">{"@type":"Movie","aggregateRating":{"ratingValue":"8.6","bestRating":"10"}}</script>';
    } elseif ($host === 'api.douban.com' && str_contains($ch->url,'apikey=test-douban-key')) {
        $s='{"id":"1292052","rating":{"average":8.7,"max":10}}';
    } else throw new \Exception('Unexpected fixture request');
    return $ch->options[CURLOPT_WRITEFUNCTION]($ch,$s) === strlen($s);
}
