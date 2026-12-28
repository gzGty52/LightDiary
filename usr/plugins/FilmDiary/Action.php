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
                'skipped'=>$e->getCode() === 404], $e->getCode() === 409 ? 409 : 400);
        } catch (\Throwable $e) {
            if ($e instanceof Db\Exception && preg_match('/database (?:table )?is locked|deadlock|lock wait timeout/i', $e->getMessage())) {
                header('Retry-After: 2');
                $this->reply(['error'=>'数据库繁忙，请稍后重试。','retry'=>2], 503);
            }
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
            if ($movie['subject'] !== '') $movie['manualSubject'] = true;
            $movie['director'] = $this->field('director', 400);
            $movie['story'] = $this->field('story', 8000);
            return $this->insertFilm(['payload'=>json_encode($movie, JSON_UNESCAPED_UNICODE), 'updated'=>time()]);
        }
        $id = filter_var($this->field('id'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>2147483647]]);
        if (!$id) throw new DomainException('影片编号无效。');
        if ($op === 'import') {
            $existing = $this->writerRow($db->select('id')->from('table.diary_movies')->where('tmdb = ?', $id));
            if ($existing) return $this->wish((int)$existing['id'], 1);
            $notice = [];
            $values = Tmdb::details($id, [], $notice);
            return $this->insertFilm($values, $notice['warning'] ?? null);
        }
        return match ($op) {
            'delete' => $this->removeFilm($id),
            'finish', 'log' => $this->record($id, $op === 'finish'),
            'wish' => $this->wish($id, (int)($this->field('wanted') === '1')),
            'refresh' => $this->refresh($id),
            default => throw new DomainException('未知操作。')
        };
    }

    // Typecho routes Query objects to the read connection even when passed Db::WRITE.
    private function writerRow(Db\Query $query, bool $lock = false): ?array
    {
        $sql = $query->prepare((string)$query) . ($lock ? ' FOR UPDATE' : '');
        return $this->db->fetchRow($this->db->query($sql, Db::WRITE));
    }

    // All network I/O must finish before locking the latest movie row.
    private function mutateFilm(int $id, callable $write): array
    {
        $db = $this->db;
        $sqlite = str_contains(strtolower($db->getAdapterName()), 'sqlite');
        $db->query($sqlite ? 'BEGIN IMMEDIATE' : 'BEGIN', Db::WRITE);
        try {
            $row = $this->writerRow($db->select()->from('table.diary_movies')->where('id = ?', $id), !$sqlite);
            if (!$row) throw new DomainException('电影不存在，请刷新页面。');
            $result = $write($row);
            $db->query('COMMIT', Db::WRITE);
            return ['id'=>$id] + $result;
        } catch (\Throwable $e) {
            try {
                $db->query('ROLLBACK', Db::WRITE);
            } catch (Db\Exception $ignored) {
                // InnoDB may already have rolled back a deadlock victim.
            }
            throw $e;
        }
    }

    private function wish(int $id, int $wanted): array
    {
        return $this->mutateFilm($id, function ($row) use ($id, $wanted) {
            if ((int)$row['wanted'] === $wanted) return [];
            $values = ['wanted'=>$wanted];
            if ($wanted) {
                $movie = json_decode($row['payload'], true, 512, JSON_THROW_ON_ERROR);
                $movie['wishSince'] = microtime(true);
                $values['payload'] = json_encode($movie, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            }
            $this->db->query($this->db->update('table.diary_movies')->rows($values)->where('id = ?', $id));
            return [];
        });
    }

    private function refresh(int $id): array
    {
        $db = $this->db;
        $row = $this->writerRow($db->select()->from('table.diary_movies')->where('id = ?', $id));
        if (!$row) throw new DomainException('电影不存在。');
        $source = $this->field('source') ?: 'tmdb';
        $before = json_decode($row['payload'], true, 512, JSON_THROW_ON_ERROR);
        $result = [];
        if ($source === 'tmdb') {
            if (!$row['tmdb']) throw new DomainException('此片未绑定 TMDB。', 404);
            $details = Tmdb::details((int)$row['tmdb'], [], $result);
            $patch = json_decode($details['payload'], true, 512, JSON_THROW_ON_ERROR);
        } elseif ($source === 'douban') {
            $subject = $this->subject();
            $candidate = $before;
            if ($subject !== '') {
                $candidate['subject'] = $subject;
                $candidate['manualSubject'] = true;
            }
            $result = $subject !== '' && Settings::doubanMode() === 'off'
                ? ['subject'=>$subject, 'score'=>null, 'warning'=>'条目已关联，豆瓣评分已关闭。']
                : Remote::douban($candidate);
            $patch = [];
            if ($result['subject'] !== '') {
                $patch['subject'] = $result['subject'];
                $patch['manualSubject'] = Remote::manualSubject($candidate);
            }
        } else {
            throw new DomainException('未知数据源。');
        }

        return $this->mutateFilm($id, function ($latest) use ($db, $id, $source, $before, $patch, $result) {
            $movie = json_decode($latest['payload'], true, 512, JSON_THROW_ON_ERROR);
            if ($source === 'douban' && (($movie['subject'] ?? '') !== ($before['subject'] ?? '')
                || Remote::manualSubject($movie) !== Remote::manualSubject($before))) {
                throw new DomainException('豆瓣关联已更改，已忽略旧结果，请刷新页面。', 409);
            }
            $movie = array_replace($movie, $patch);
            $values = ['payload'=>json_encode($movie, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)];
            if ($source === 'tmdb') {
                $values['updated'] = time();
                $result += ['score'=>$movie['score'] ?? null, 'linked'=>self::linked($movie), 'film'=>$movie];
            } else {
                if ($result['score'] === null && ($movie['subject'] ?? '') === ($before['subject'] ?? '')) {
                    $result['score'] = $latest['douban'] === null ? null : (float)$latest['douban'];
                }
                $values['douban'] = $result['score'];
            }
            $db->query($db->update('table.diary_movies')->rows($values)->where('id = ?', $id));
            return $result;
        });
    }

    private function insertFilm(array $values, ?string $warning = null): array
    {
        $movie = json_decode($values['payload'], true, 512, JSON_THROW_ON_ERROR);
        $movie['wishSince'] = microtime(true);
        $doubanWarning = null;
        if (self::linked($movie)) {
            try {
                $rating = Remote::douban($movie);
                $values['douban'] = $rating['score'];
                $doubanWarning = $rating['warning'] ?? null;
                if ($rating['subject'] !== '') {
                    $movie['manualSubject'] = Remote::manualSubject($movie);
                    $movie['subject'] = $rating['subject'];
                }
            } catch (DomainException $e) {
                $doubanWarning = $e->getMessage();
            }
        } elseif (!empty($values['tmdb']) && Settings::doubanMode() !== 'off') {
            $doubanWarning = '缺少豆瓣条目编号，可手动关联豆瓣条目。';
        }
        $values['payload'] = json_encode($movie, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        try {
            $id = (int)$this->db->query($this->db->insert('table.diary_movies')->rows($values));
        } catch (Db\Exception $e) {
            // Another import may have committed the unique TMDB ID during our fetch.
            if (empty($values['tmdb'])) throw $e;
            $existing = $this->writerRow($this->db->select('id')->from('table.diary_movies')->where('tmdb = ?', $values['tmdb']));
            if (!$existing) throw $e;
            return $this->wish((int)$existing['id'], 1);
        }
        return ['id'=>$id, 'warning'=>trim($warning . ' ' . $doubanWarning) ?: null];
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
        return $this->mutateFilm($id, function () use ($db, $expected, $id) {
            $removed = $db->query($db->delete('table.diary_movies')->where('id = ?', $id));
            $logs = $db->query($db->delete('table.diary_logs')->where('movie = ?', $id));
            if ((int)$removed !== 1 || (int)$logs !== (int)$expected) {
                throw new DomainException('影片或观看次数已变化，请刷新后重新确认。');
            }
            // Only detach the custom field. The article and its permalink remain unchanged.
            $db->query($db->delete('table.fields')->where('name = ?', 'filmId')
                ->where('(str_value = ? OR int_value = ?)', (string)$id, $id));
            return ['deleted'=>true];
        });
    }

    private function replay(array $entry): bool
    {
        $saved = $this->writerRow($this->db->select()->from('table.diary_logs')->where('submission = ?', $entry['submission']));
        if (!$saved) return false;
        foreach ($entry as $key=>$value) {
            if ((string)$saved[$key] !== (string)$value) {
                throw new DomainException('提交编号已用于其他观影内容，请刷新页面。', 409);
            }
        }
        return true;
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
        $entry = compact('movie','watched','kind','stars','note','submission');
        $first = $kind === '首看' ? $movie : null;
        try {
            return $this->mutateFilm($movie, function ($row) use ($db, $entry, $first, $movie, $quick, $today) {
                if ($this->replay($entry)) return [];
                $logs = $db->select('id')->from('table.diary_logs');
                if ($quick && (!$row['wanted'] || $this->writerRow($logs->where('movie = ?', $movie)->limit(1)))) {
                    throw new DomainException('这部电影已记录或已移出想看，请刷新首页。');
                }
                if (!$quick && $first && $this->writerRow($logs->where('first_movie = ?', $movie))) {
                    throw new DomainException('已有首看记录，请选择重看或不确定。');
                }
                $db->query($db->insert('table.diary_logs')->rows($entry + ['first_movie'=>$first, 'created'=>time()]));
                if ($entry['watched'] === $today) {
                    $db->query($db->update('table.diary_movies')->rows(['wanted'=>0])->where('id = ?', $movie));
                }
                return [];
            });
        } catch (Db\Exception $e) {
            if ($this->replay($entry)) return ['id'=>$movie];
            if ($first && $this->writerRow($db->select('id')->from('table.diary_logs')->where('first_movie = ?', $movie))) {
                throw new DomainException('已有首看记录，请选择重看或不确定。');
            }
            throw $e;
        }
    }
}
