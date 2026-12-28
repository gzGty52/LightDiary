<?php
namespace TypechoPlugin\FilmDiary;

use DomainException;
use Typecho\Db;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

class Action extends \Widget\Base implements \Widget\ActionInterface
{
    public function action()
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Allow: POST');
            $this->reply(['error'=>'请使用 POST。'], 405);
        }
        if (!$this->user->pass('administrator', true) || !is_string($_POST['csrf'] ?? null)
            || !hash_equals($this->security->getToken('film-diary'), $_POST['csrf'])) {
            $this->reply(['error'=>'请先以管理员身份登录，再刷新页面。'], 403);
        }
        try {
            $this->reply($this->dispatch());
        } catch (Throttle $e) {
            header('Retry-After: ' . $e->wait);
            $this->reply(['error'=>$e->getMessage(),'retry'=>$e->wait,'stopSource'=>$e->upstream], 503);
        } catch (DomainException $e) {
            $this->reply(['error'=>$e->getMessage(),'stopSource'=>$e->getCode() === 403,
                'skipped'=>$e->getCode() === 404], 400);
        } catch (\Throwable $e) {
            error_log('FilmDiary: ' . get_class($e) . ' at ' . basename($e->getFile()) . ':' . $e->getLine());
            $this->reply(['error'=>'操作失败，请检查配置或刷新后重试。'], 500);
        }
    }

    private function reply(array $result, int $status = 200): void
    {
        \Typecho\Response::getInstance()->setStatus($status);
        echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    private function field(string $key, int $limit = 160): string
    {
        $value = $_POST[$key] ?? '';
        if (!is_string($value) || strlen($value) > $limit || !preg_match('//u', $value)) {
            throw new DomainException('输入内容过长或格式不正确。');
        }
        return trim($value);
    }

    private function dispatch(): array
    {
        $db = $this->db;
        $op = $this->field('op');
        if ($op === 'configure') {
            $key = $this->field('credential', 2048);
            if ($key === '') throw new DomainException('请填写 TMDB 凭据。');
            Settings::saveKeys(['diaryKey_tmdb'=>$key]);
            return ['saved'=>true];
        }
        if ($op === 'search' || $op === 'manual') {
            $title = $this->field('title', 400);
            if ($title === '') throw new DomainException('请填写片名。');
            if ($op === 'search') return ['results'=>Tmdb::search($title)];
            $year = $this->field('year');
            if ($year !== '' && !preg_match('/^[12]\d{3}$/D', $year)) throw new DomainException('请填写四位年份。');
            $imdb = $this->field('imdb');
            if ($imdb !== '' && !preg_match('/^tt[0-9]{7,10}$/D', $imdb)) throw new DomainException('请输入以 tt 开头的 IMDb 编号。');
            $movie = compact('title', 'year', 'imdb');
            $movie['subject'] = $this->subject();
            $movie['director'] = $this->field('director', 400);
            $movie['story'] = $this->field('story', 8000);
            return $this->insertFilm(['payload'=>json_encode($movie, JSON_UNESCAPED_UNICODE), 'updated'=>time()]);
        }
        $id = filter_var($this->field('id'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>2147483647]]);
        if (!$id) throw new DomainException('影片编号无效。');
        $row = $db->fetchRow($db->select()->from('table.diary_movies')
            ->where($op === 'import' ? 'tmdb = ?' : 'id = ?', $id));
        if ($op === 'import') {
            if (!$row) {
                return $this->insertFilm(Tmdb::details($id));
            }
            $id = (int)$row['id'];
            $values = ['wanted'=>1];
        } else {
            if (!$row) throw new DomainException('电影不存在。');
            switch ($op) {
                case 'delete':
                    return $this->removeFilm($id);
                case 'finish':
                case 'log':
                    return $this->record($id, $op === 'finish');
                case 'refresh':
                    $movie = json_decode($row['payload'], true);
                    $source = $this->field('source') ?: 'tmdb';
                    if ($source === 'douban') {
                        $subject = $this->subject();
                        if ($subject !== '') $movie['subject'] = $subject;
                        $result = Remote::douban($movie);
                        $values = ['douban'=>$result['score']];
                        if ($result['subject'] !== '') {
                            $movie['subject'] = $result['subject'];
                            $values['payload'] = json_encode($movie, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                        }
                    } elseif ($source === 'tmdb') {
                        if (!$row['tmdb']) throw new DomainException('此片未绑定 TMDB。', 404);
                        $values = Tmdb::details((int)$row['tmdb'], $movie);
                        $updated = json_decode($values['payload'], true);
                        $result = ['score'=>$updated['score'], 'linked'=>self::linked($updated), 'film'=>$updated];
                    } else {
                        throw new DomainException('未知数据源。');
                    }
                    break;
                case 'wish':
                    $values = ['wanted'=>$this->field('wanted') === '1' ? 1 : 0];
                    break;
                default:
                    throw new DomainException('未知操作。');
            }
        }
        if (!empty($values['wanted']) && !$row['wanted']) {
            $movie = json_decode($row['payload'], true, 512, JSON_THROW_ON_ERROR);
            $movie['wishSince'] = microtime(true);
            $values['payload'] = json_encode($movie, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }
        $db->query($db->update('table.diary_movies')->rows($values)->where('id = ?', $id));
        return ['id'=>$id] + ($result ?? []);
    }

    private function insertFilm(array $values): array
    {
        $movie = json_decode($values['payload'], true);
        $movie['wishSince'] = microtime(true);
        $warning = null;
        if (self::linked($movie)) {
            try {
                $rating = Remote::douban($movie);
                $values['douban'] = $rating['score'];
                $movie['subject'] = $rating['subject'] ?: ($movie['subject'] ?? '');
            } catch (DomainException $e) {
                // A missing second source must not discard an otherwise successful import.
                $warning = $e->getMessage();
            }
        } elseif (!empty($values['tmdb']) && Settings::doubanMode() !== 'off') {
            $warning = '缺少豆瓣条目编号，点击豆瓣栏可关联电影链接。';
        }
        $values['payload'] = json_encode($movie, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $id = (int)$this->db->query($this->db->insert('table.diary_movies')->rows($values));
        return compact('id', 'warning');
    }

    private function subject(): string
    {
        $value = $this->field('subject', 300);
        if ($value === '') return '';
        if (!preg_match('~^(?:https?://movie\.douban\.com/subject/)?([1-9][0-9]{3,11})/?(?:\?[^\s]*)?$~D', $value, $m)) {
            throw new DomainException('请输入豆瓣电影条目链接或数字编号。');
        }
        return $m[1];
    }

    private static function linked(array $movie): bool
    {
        $mode = Settings::doubanMode();
        return $mode !== 'off' && (!empty($movie['subject']) || !empty($movie['wikidata'])
            || $mode === 'api' && !empty($movie['imdb']));
    }

    private function removeFilm(int $id): array
    {
        $db = $this->db;
        $expected = $this->field('count');
        if ($this->field('confirm') !== 'delete' || !ctype_digit($expected)) {
            throw new DomainException('请确认删除电影。');
        }
        $db->query('BEGIN', Db::WRITE);
        try {
            $removed = $db->query($db->delete('table.diary_movies')->where('id = ?', $id));
            $logs = $db->query($db->delete('table.diary_logs')->where('movie = ?', $id));
            if ((int)$removed !== 1 || (int)$logs !== (int)$expected) {
                throw new DomainException('影片或观看次数已变化，请刷新后重新确认。');
            }
            // Only detach the custom field. The article and its permalink remain unchanged.
            $db->query($db->delete('table.fields')->where('name = ?', 'filmId')
                ->where('(str_value = ? OR int_value = ?)', (string)$id, $id));
            $db->query('COMMIT', Db::WRITE);
        } catch (\Throwable $e) {
            $db->query('ROLLBACK', Db::WRITE);
            throw $e;
        }
        return ['id'=>$id, 'deleted'=>true];
    }

    private function record(int $movie, bool $quick): array
    {
        $db = $this->db;
        $today = Plugin::today();
        $watched = $quick ? $today : $this->field('watched');
        if ($watched !== '' && (!preg_match('/^([12]\d{3})(?:-(\d{2})-(\d{2}))?$/D', $watched, $m)
            || (int)$m[1] < 1888 || $watched > $today || (isset($m[2]) && !checkdate($m[2], $m[3], $m[1])))) {
            throw new DomainException('请检查观看日期。');
        }
        $kind = $quick ? '首看' : $this->field('kind');
        $stars = $quick ? '0' : $this->field('stars');
        $note = $quick ? '' : $this->field('note', 12000);
        $submission = $this->field('submission');
        if (!in_array($kind, ['首看','重看','不确定'], true) || !preg_match('/^[0-5]$/D', $stars)
            || !preg_match('/^[a-f0-9]{32}$/D', $submission)) throw new DomainException('观影记录格式错误。');
        if ($db->fetchRow($db->select('id')->from('table.diary_logs')->where('submission = ?', $submission))) {
            return ['id'=>$movie];
        }
        $first = $kind === '首看' ? $movie : null;
        if (!$quick && $first && $db->fetchRow($db->select('id')->from('table.diary_logs')->where('first_movie = ?', $movie))) {
            throw new DomainException('已有首看记录，请选择重看或不确定。');
        }
        $sqlite = str_contains(strtolower($db->getAdapterName()), 'sqlite');
        $db->query($sqlite ? 'BEGIN IMMEDIATE' : 'BEGIN', Db::WRITE);
        try {
            if (!$quick) {
                // Serialize manual entries with deletion, using the transaction's write connection.
                $check = $db->select('id')->from('table.diary_movies')->where('id = ?', $movie);
                $sql = $check->prepare((string) $check) . ($sqlite ? '' : ' FOR UPDATE');
                if (!$db->fetchRow($db->query($sql, Db::WRITE))) {
                    throw new DomainException('电影已删除，请刷新页面。');
                }
            }
            if ($quick) {
                // Claim the still-unwatched recommendation within the same transaction.
                $changed = $db->query($db->update('table.diary_movies')->rows(['wanted'=>0])
                    ->where('id = ?', $movie)->where('wanted = ?', 1));
                if (!$changed || $db->fetchRow($db->select('id')->from('table.diary_logs')->where('movie = ?', $movie))) {
                    throw new DomainException('这部电影已记录或已移出想看，请刷新首页。');
                }
            }
            $db->query($db->insert('table.diary_logs')->rows(
                compact('movie','watched','kind','stars','note','submission') + ['first_movie'=>$first, 'created'=>time()]
            ));
            if (!$quick && $watched === $today) {
                $db->query($db->update('table.diary_movies')->rows(['wanted'=>0])->where('id = ?', $movie));
            }
            $db->query('COMMIT', Db::WRITE);
        } catch (\Throwable $e) {
            $db->query('ROLLBACK', Db::WRITE);
            throw $e;
        }
        return ['id'=>$movie];
    }
}
