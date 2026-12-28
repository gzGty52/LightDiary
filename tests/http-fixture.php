<?php
namespace TypechoPlugin\FilmDiary;
// Offline test container only. No outbound traffic and no third-party secrets.
if (PHP_SAPI !== 'cli-server') exit;
function curl_init($url) { return (object)['url'=>$url,'status'=>200]; }
function curl_setopt_array($ch,$options) { $ch->options=$options; }
function curl_getinfo($ch,$code) { return $ch->status; }
function curl_exec($ch) {
    $host=parse_url($ch->url, PHP_URL_HOST);
    $path=parse_url($ch->url, PHP_URL_PATH);
    $headers=$ch->options[CURLOPT_HTTPHEADER];
    file_put_contents('/tmp/test-calls',"$host $path\n",FILE_APPEND);
    if ($host === 'api.themoviedb.org') {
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
        $s=json_encode(str_contains($path,'search/movie') ? ['results'=>[$row]] : $row);
    } elseif ($host === 'www.wikidata.org' && $path==='/wiki/Special:EntityData/Q172241.json') {
        $s='{"entities":{"Q172241":{"claims":{"P4529":[{"mainsnak":{"datavalue":{"value":"1292052"}}}]}}}}';
    } elseif ($host === 'movie.douban.com' && $path==='/subject/1292052/') {
        $s='<script type="application/ld+json">{"@type":"Movie","aggregateRating":{"ratingValue":"8.6","bestRating":"10"}}</script>';
    } elseif ($host === 'api.douban.com' && str_contains($ch->url,'apikey=test-douban-key')) {
        $s='{"id":"1292052","rating":{"average":8.7,"max":10}}';
    } else throw new \Exception('Unexpected fixture request');
    return $ch->options[CURLOPT_WRITEFUNCTION]($ch,$s) === strlen($s);
}
