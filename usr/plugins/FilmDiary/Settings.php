<?php
namespace TypechoPlugin\FilmDiary;

use DomainException;
use Typecho\Db;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class Settings
{
    private const ENV = ['tmdb'=>'TMDB_READ_TOKEN', 'douban'=>'DOUBAN_API_KEY'];
    public const LIMITS = [4, 6, 12, 20, 30, 60];
    public const GAPS = [1, 2, 3, 5, 10, 15, 30];
    public const PAUSES = [5, 10, 15, 30, 60];

    public static function mirrorUrl(string $input): string
    {
        $url = rtrim(trim($input), '/');
        if (strlen($url) > 512 || !preg_match('~^https://([a-z0-9.-]+\.[a-z]{2,})(?:/[a-z0-9_-]+)*$~iD', $url, $parts)
            || !filter_var($parts[1], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            throw new DomainException('请填写有效的 HTTPS 镜像域名，可带路径前缀，不要填写密钥、端口或查询参数。');
        }
        return str_ends_with($url, '/3') ? $url : $url . '/3';
    }

    public static function tmdbEndpoint(): array
    {
        $options = Options::alloc();
        if ($options->diaryTmdbMode === 'backup') return ['https://api.tmdb.org/3', []];
        if ($options->diaryTmdbMode !== 'custom') return ['https://api.themoviedb.org/3', []];

        $base = self::mirrorUrl((string)$options->diaryTmdbMirror);
        $host = parse_url($base, PHP_URL_HOST);
        // Pin cURL to the public address we checked, keeping TLS verification on the hostname.
        $flags = defined('FILTER_FLAG_GLOBAL_RANGE') ? FILTER_FLAG_GLOBAL_RANGE : FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
        foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? '';
            if (!filter_var($ip, FILTER_VALIDATE_IP, $flags)) continue;
            $address = str_contains($ip, ':') ? "[$ip]" : $ip;
            return [$base, ["$host:443:$address"]];
        }
        throw new DomainException('TMDB 镜像域名未解析到公网地址，请检查设置。');
    }

    public static function stateDirectory(): string
    {
        return sys_get_temp_dir() . '/film-diary-' . hash('sha256', __TYPECHO_ROOT_DIR__ . Options::alloc()->secret);
    }

    public static function flow(): array
    {
        $o = Options::alloc();
        return [
            'limit'=>self::choice($o->diaryLimit, self::LIMITS, 12),
            'gap'=>self::choice($o->diaryGap, self::GAPS, 2),
            'pause'=>self::choice($o->diaryPause, self::PAUSES, 5),
        ];
    }

    public static function doubanMode(): string
    {
        $mode = Options::alloc()->diaryDoubanMode;
        if ($mode === 'off') return 'off';
        return self::status('douban') === '未配置' ? 'public' : 'api';
    }

    private static function choice($value, array $choices, int $default): int
    {
        return in_array((int)$value, $choices, true) ? (int)$value : $default;
    }

    private static function environment(string $provider): string
    {
        $name = self::ENV[$provider];
        return trim(defined($name) ? (string)constant($name) : (string)getenv($name));
    }

    private static function stored(string $provider): string
    {
        return (string)Options::alloc()->{'filmDiaryKey_' . $provider};
    }

    public static function status(string $provider): string
    {
        if (self::environment($provider) !== '') return '服务器已配置';
        return self::stored($provider) !== '' ? '已保存' : '未配置';
    }

    private static function key(string $provider): string
    {
        if (!function_exists('sodium_crypto_secretbox')) throw new DomainException('保存凭据需要 PHP Sodium 扩展。');
        $secret = (string)Options::alloc()->secret;
        if ($secret === '') throw new DomainException('缺少站点密钥，请检查 Typecho 配置。');
        return hash_hkdf('sha256', $secret, 32, 'FilmDiary/' . $provider);
    }

    public static function credential(string $provider): string
    {
        $env = self::environment($provider);
        if ($env !== '') return $env;
        $cipher = base64_decode(self::stored($provider), true);
        $label = $provider === 'tmdb' ? 'TMDB' : '豆瓣';
        if (!$cipher) throw new DomainException("请在「设置外观」中填写{$label} API 凭据。");
        $key = self::key($provider);
        $n = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        $value = strlen($cipher) > $n ? sodium_crypto_secretbox_open(substr($cipher,$n), substr($cipher,0,$n), $key) : false;
        if (!$value) throw new DomainException("请重新保存{$label}凭据。");
        return $value;
    }

    // Only the two credential inputs are processed here. Never send saved values back to the form.
    public static function saveKeys(array $fields): void
    {
        $changes = [];
        foreach (self::ENV as $provider=>$unused) {
            $input = $fields['diaryKey_' . $provider] ?? '';
            if (!is_string($input)) throw new DomainException('凭据格式错误。');
            $value = trim($input);
            $remove = !empty($fields['diaryRemove_' . $provider]);
            if ($value === '' && !$remove) continue;
            $name = 'filmDiaryKey_' . $provider;
            if ($remove) {
                $changes[$name] = '';
                continue;
            }
            if (self::environment($provider) !== '') throw new DomainException('服务器凭据优先，请先移除环境配置。');
            if ($provider === 'tmdb') $value = preg_replace('/^Bearer\s+/i', '', $value);
            if (!preg_match('~^[A-Za-z0-9._+/=-]{8,2048}$~D', $value)) {
                throw new DomainException('API 凭据格式错误，请只粘贴密钥或令牌。');
            }
            $key = self::key($provider);
            $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $changes[$name] = base64_encode($nonce . sodium_crypto_secretbox($value, $nonce, $key));
        }
        foreach ($changes as $name=>$value) self::persist($name, $value);
    }

    public static function persist(string $name, string $value): void
    {
        $db = Db::get();
        if ($db->fetchRow($db->select('name')->from('table.options')->where('name = ?', $name)->where('user = ?', 0))) {
            $db->query($db->update('table.options')->rows(['value'=>$value])->where('name = ?', $name)->where('user = ?', 0));
        } else {
            $db->query($db->insert('table.options')->rows(['name'=>$name,'value'=>$value,'user'=>0]));
        }
    }
}
