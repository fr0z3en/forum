<?php
declare(strict_types=1);
if (!defined('ONYX')) exit;

mb_internal_encoding('UTF-8');
date_default_timezone_set('Europe/Moscow');

class HttpFail extends Exception {}

function fail(int $code = 404, string $message = ''): never
{
    throw new HttpFail($message, $code);
}

function send_headers(): void
{
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header("Content-Security-Policy: default-src 'self'; img-src * data:; style-src 'self' 'unsafe-inline'; script-src 'self'; "
        . "media-src 'self' https:; frame-src https://www.youtube-nocookie.com https://rutube.ru https://vk.com https://clips.twitch.tv https://player.twitch.tv https://streamable.com; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
}

function config_load(): ?array
{
    static $found = false;
    if ($found !== false) return $found;
    if (is_file(ROOT . '/config.php')) {
        $c = require ROOT . '/config.php';
        if (is_array($c) && !empty($c['db_name'])) return $found = $c;
    }
    if (is_file(ROOT . '/inc/config.php')) {
        $config = array();
        require ROOT . '/inc/config.php';
        if (!empty($config['database']['database'])) {
            $d = $config['database'];
            $host = explode(':', (string)$d['hostname']);
            return $found = array('db_host' => $host[0], 'db_port' => (int)($host[1] ?? 3306), 'db_name' => $d['database'],
                'db_user' => $d['username'], 'db_pass' => $d['password'], 'old_prefix' => (string)($d['table_prefix'] ?? 'mybb_'));
        }
    }
    return $found = null;
}

function db_connect(): void
{
    $c = config_load();
    if (!$c) {
        require ROOT . '/app/install.php';
        page_noconfig();
        exit;
    }
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = new mysqli($c['db_host'] ?? 'localhost', $c['db_user'], $c['db_pass'], $c['db_name'], (int)($c['db_port'] ?? 3306));
    $db->set_charset('utf8mb4');
    $GLOBALS['db'] = $db;
}

function q(string $sql, array $params = array()): mysqli_result|bool
{
    return $GLOBALS['db']->execute_query($sql, $params ?: null);
}

function rows(string $sql, array $params = array()): array
{
    return q($sql, $params)->fetch_all(MYSQLI_ASSOC);
}

function row(string $sql, array $params = array()): ?array
{
    return q($sql, $params)->fetch_assoc() ?: null;
}

function val(string $sql, array $params = array()): mixed
{
    $r = q($sql, $params)->fetch_row();
    return $r ? $r[0] : null;
}

function insert(string $table, array $data): int
{
    $cols = implode(',', array_keys($data));
    $marks = implode(',', array_fill(0, count($data), '?'));
    q("INSERT INTO $table ($cols) VALUES ($marks)", array_values($data));
    return (int)$GLOBALS['db']->insert_id;
}

function update(string $table, array $data, string $where, array $params = array()): void
{
    $set = implode(',', array_map(fn($c) => "$c=?", array_keys($data)));
    q("UPDATE $table SET $set WHERE $where", array_merge(array_values($data), $params));
}

function installed(): bool
{
    if (!val("SHOW TABLES LIKE 'of\\_settings'")) return false;
    return setting('installed') === '1';
}

function settings_all(bool $reload = false): array
{
    static $all = null;
    if ($all === null || $reload) $all = array_column(rows('SELECT k, v FROM of_settings'), 'v', 'k');
    return $all;
}

function setting(string $key, string $default = ''): string
{
    return settings_all()[$key] ?? $default;
}

function setting_set(string $key, string $value): void
{
    q('INSERT INTO of_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = ?', array($key, $value, $value));
    settings_all(true);
}

function e(mixed $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function in(string $name, int $max = 200, ?array $from = null): string
{
    $v = ($from ?? $_POST)[$name] ?? '';
    if (!is_string($v)) return '';
    $v = str_replace("\r\n", "\n", $v);
    $v = preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/u', '', $v) ?? '';
    return trim(mb_substr($v, 0, $max));
}

function get(string $name, int $max = 200): string
{
    return in($name, $max, $_GET);
}

function num(string $name, ?array $from = null): int
{
    $v = ($from ?? $_GET)[$name] ?? 0;
    return is_string($v) && ctype_digit($v) && strlen($v) < 10 ? (int)$v : 0;
}

function pnum(string $name): int
{
    return num($name, $_POST);
}

function url(string $page = 'home', array $args = array(), string $anchor = ''): string
{
    if ($page !== 'home') $args = array('p' => $page) + $args;
    return ($args ? '?' . http_build_query($args) : './') . ($anchor !== '' ? '#' . $anchor : '');
}

function go(string $to): never
{
    header('Location: ' . $to, true, 303);
    exit;
}

function flash(string $message, string $type = 'ok'): void
{
    cookie('onyxm', json_encode(array($type, $message), JSON_UNESCAPED_UNICODE), time() + 60);
}

function flash_take(): ?array
{
    if (empty($_COOKIE['onyxm']) || !is_string($_COOKIE['onyxm'])) return null;
    $m = json_decode($_COOKIE['onyxm'], true);
    cookie('onyxm', '', 1);
    return is_array($m) && count($m) === 2 && is_string($m[0]) && is_string($m[1]) ? $m : null;
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

function cookie(string $name, string $value, int $expires = 0): void
{
    setcookie($name, $value, array('expires' => $expires, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax'));
}

function client_ip(): string
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    if ($ip === ($_SERVER['SERVER_ADDR'] ?? null) || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        $forwarded = explode(',', (string)($_SERVER['HTTP_X_REAL_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
        $real = trim((string)end($forwarded));
        if (filter_var($real, FILTER_VALIDATE_IP)) $ip = $real;
    }
    return substr($ip, 0, 45);
}

function throttle(string $key, int $max, int $seconds): bool
{
    $key = substr(hash('sha256', $key), 0, 40);
    $now = time();
    q('INSERT INTO of_throttle (k, n, reset_at) VALUES (?, 1, ?) ON DUPLICATE KEY UPDATE n = IF(reset_at < ?, 1, n + 1), reset_at = IF(reset_at < ?, ?, reset_at)',
        array($key, $now + $seconds, $now, $now, $now + $seconds));
    return (int)val('SELECT n FROM of_throttle WHERE k = ?', array($key)) <= $max;
}

function me(): ?array
{
    return $GLOBALS['me'] ?? null;
}

function uid(): int
{
    return (int)(me()['id'] ?? 0);
}

function auth_load(): void
{
    $GLOBALS['me'] = null;
    $token = $_COOKIE['onyxf'] ?? '';
    if (is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token)) {
        $u = row('SELECT u.* FROM of_sessions s JOIN of_users u ON u.id = s.user_id WHERE s.hash = ? AND s.expires > ?', array(hash('sha256', $token), time()));
        if ($u) {
            if ((int)$u['last_seen'] < time() - 60) {
                update('of_users', array('last_seen' => time()), 'id = ?', array($u['id']));
                $u['last_seen'] = time();
            }
            $GLOBALS['me'] = $u;
            return;
        }
        cookie('onyxf', '', 1);
    }
    if (empty($_COOKIE['onyxg']) || !is_string($_COOKIE['onyxg']) || !preg_match('/^[a-f0-9]{32}$/', $_COOKIE['onyxg'])) {
        $_COOKIE['onyxg'] = bin2hex(random_bytes(16));
        cookie('onyxg', $_COOKIE['onyxg']);
    }
}

function login_start(int $user_id, bool $remember): void
{
    $token = bin2hex(random_bytes(32));
    $expires = time() + ($remember ? 30 * 86400 : 86400);
    q('DELETE FROM of_sessions WHERE expires < ?', array(time()));
    insert('of_sessions', array('hash' => hash('sha256', $token), 'user_id' => $user_id, 'expires' => $expires));
    cookie('onyxf', $token, $remember ? $expires : 0);
    $_COOKIE['onyxf'] = $token;
}

function login_end(): void
{
    $token = $_COOKIE['onyxf'] ?? '';
    if (is_string($token) && $token !== '') q('DELETE FROM of_sessions WHERE hash = ?', array(hash('sha256', $token)));
    cookie('onyxf', '', 1);
}

function csrf(): string
{
    $seed = me() ? 'u:' . $_COOKIE['onyxf'] : 'g:' . ($_COOKIE['onyxg'] ?? '');
    return hash_hmac('sha256', $seed, setting('app_key'));
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf() . '">';
}

function csrf_check(): void
{
    $sent = $_POST['csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf(), $sent)) fail(403, 'Страница устарела. Вернитесь назад, обновите её и повторите действие.');
}

function require_login(): array
{
    if (!me()) {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') fail(403, 'Сначала войдите в аккаунт.');
        flash('Сначала войдите или зарегистрируйтесь.', 'warn');
        go(url('login'));
    }
    return me();
}

function upload_image(array $file, string $target, int $width, int $height, bool $crop, int $max = 6291456): string
{
    if (!function_exists('imagecreatetruecolor')) return 'На хостинге выключена обработка картинок (расширение GD).';
    if (!isset($file['error']) || is_array($file['error']) || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']))
        return 'Файл не загрузился (возможно, он слишком большой).';
    if ($file['size'] > $max) return 'Файл больше ' . round($max / 1048576, 1) . ' МБ.';
    $info = @getimagesize($file['tmp_name']);
    $loaders = array(IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_WEBP => 'imagecreatefromwebp', IMAGETYPE_GIF => 'imagecreatefromgif');
    if (!$info || !isset($loaders[$info[2]]) || !function_exists($loaders[$info[2]])) return 'Нужна картинка PNG, JPG, WEBP или GIF.';
    [$w, $h] = $info;
    if ($w < 32 || $h < 32 || $w * $h > 17000000) return 'Картинка слишком маленькая или слишком большая (до 17 мегапикселей).';
    $source = @$loaders[$info[2]]($file['tmp_name']);
    if (!$source) return 'Картинку не удалось прочитать.';
    $sx = 0; $sy = 0; $sw = $w; $sh = $h;
    if ($crop) {
        $ratio = $width / $height;
        if ($w / $h > $ratio) { $sw = (int)round($h * $ratio); $sx = intdiv($w - $sw, 2); }
        else { $sh = (int)round($w / $ratio); $sy = intdiv($h - $sh, 2); }
    } else {
        $k = min(1, $width / $w, $height / $h);
        $width = max(1, (int)round($w * $k));
        $height = max(1, (int)round($h * $k));
    }
    $result = imagecreatetruecolor($width, $height);
    imagefill($result, 0, 0, imagecolorallocate($result, 16, 14, 22));
    imagecopyresampled($result, $source, 0, 0, $sx, $sy, $width, $height, $sw, $sh);
    $dir = dirname($target);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return 'Не удалось создать папку: проверьте права на папку media.';
    if (is_file(ROOT . '/media/.htaccess') === false) @file_put_contents(ROOT . '/media/.htaccess', "Options -Indexes\n<FilesMatch \"\\.(?!jpg$)[^.]*$\">\nRequire all denied\n</FilesMatch>\n");
    if (!@imagejpeg($result, $target, 86)) return 'Не удалось сохранить картинку: проверьте права на папку media.';
    return '';
}

function add_column(string $table, string $name, string $definition): void
{
    if (!in_array($name, array_column(rows("SHOW COLUMNS FROM $table"), 'Field'), true)) q("ALTER TABLE $table ADD COLUMN $name $definition");
}

function migrate(): void
{
    if ((int)setting('schema', '1') >= 5) return;
    val("SELECT GET_LOCK('onyx_migrate', 30)");
    try {
        settings_all(true);
        $version = (int)setting('schema', '1');
        if ($version >= 5) return;
        add_column('of_users', 'bg', 'INT UNSIGNED NOT NULL DEFAULT 0');
        if ($version >= 4) { setting_set('schema', '5'); return; }
        $table =fn(string $name, string $columns) => q("CREATE TABLE IF NOT EXISTS $name ($columns) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        add_column('of_threads', 'announce', 'TINYINT NOT NULL DEFAULT 0');
        foreach (array('confirmed', 'mail_replies', 'mail_status') as $column) add_column('of_users', $column, 'TINYINT NOT NULL DEFAULT 1');
        $table('of_codes', 'user_id INT UNSIGNED PRIMARY KEY, email VARCHAR(100) NOT NULL, hash CHAR(64) NOT NULL, expires INT UNSIGNED NOT NULL, tries TINYINT NOT NULL DEFAULT 0, sent_at INT UNSIGNED NOT NULL');
        if ($version < 2 && setting('smtp_port') === '587' && setting('smtp_secure') === '') setting_set('smtp_secure', 'tls');

        foreach (array('showcase' => "VARCHAR(500) NOT NULL DEFAULT ''", 'birthday' => "VARCHAR(5) NOT NULL DEFAULT ''", 'streak' => 'INT UNSIGNED NOT NULL DEFAULT 0',
            'streak_day' => "VARCHAR(10) NOT NULL DEFAULT ''", 'team_since' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'trophies_at' => 'INT UNSIGNED NOT NULL DEFAULT 0',
            'wall_closed' => 'TINYINT NOT NULL DEFAULT 0') as $column => $definition) add_column('of_users', $column, $definition);
        add_column('of_likes', 'kind', "VARCHAR(6) NOT NULL DEFAULT 'heart'");
        $table('of_trophies', "user_id INT UNSIGNED NOT NULL, trophy VARCHAR(30) NOT NULL, awarded_at INT UNSIGNED NOT NULL, awarded_by INT UNSIGNED NOT NULL DEFAULT 0, note VARCHAR(200) NOT NULL DEFAULT '',
            seen TINYINT NOT NULL DEFAULT 0, revoked TINYINT NOT NULL DEFAULT 0, PRIMARY KEY (user_id, trophy), KEY kind (trophy)");
        $table('of_follows', 'follower_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL, created_at INT UNSIGNED NOT NULL, PRIMARY KEY (follower_id, user_id), KEY who (user_id)');
        $table('of_wall', 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, author_id INT UNSIGNED NOT NULL, body TEXT NOT NULL, created_at INT UNSIGNED NOT NULL, deleted TINYINT NOT NULL DEFAULT 0, KEY wall (user_id, id), KEY who (author_id)');
        $table('of_comments', 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, wall_id INT UNSIGNED NOT NULL, author_id INT UNSIGNED NOT NULL, body TEXT NOT NULL, created_at INT UNSIGNED NOT NULL, deleted TINYINT NOT NULL DEFAULT 0, KEY entry (wall_id, id)');
        $table('of_wall_likes', "wall_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL, kind VARCHAR(6) NOT NULL DEFAULT 'heart', created_at INT UNSIGNED NOT NULL, PRIMARY KEY (wall_id, user_id), KEY who (user_id)");
        $table('of_warns', 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, by_id INT UNSIGNED NOT NULL, reason VARCHAR(200) NOT NULL, created_at INT UNSIGNED NOT NULL, revoked TINYINT NOT NULL DEFAULT 0, KEY who (user_id)');
        $table('of_bans', 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, by_id INT UNSIGNED NOT NULL, reason VARCHAR(200) NOT NULL, until_at INT UNSIGNED NOT NULL, created_at INT UNSIGNED NOT NULL, lifted_at INT UNSIGNED NOT NULL DEFAULT 0, lifted_by INT UNSIGNED NOT NULL DEFAULT 0, KEY who (user_id)');
        if (!val('SELECT COUNT(*) FROM of_bans')) q('INSERT INTO of_bans (user_id, by_id, reason, until_at, created_at) SELECT id, 0, ban_reason, banned_until, ? FROM of_users WHERE banned_until > ?', array(time(), time()));
        q("UPDATE of_users SET team_since = created_at WHERE team_since = 0 AND (role IN ('founder','chief','admin','moder','helper') OR extra_roles REGEXP 'founder|chief|admin|moder|helper')");
        q("INSERT IGNORE INTO of_settings (k, v) SELECT 'started', COALESCE(MIN(created_at), UNIX_TIMESTAMP()) FROM of_users");
        setting_set('schema', '5');
    } finally {
        val("SELECT RELEASE_LOCK('onyx_migrate')");
    }
}
