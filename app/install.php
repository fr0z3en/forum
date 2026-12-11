<?php
declare(strict_types=1);
if (!defined('ONYX')) exit;

function schema(): array
{
    return array(
        'of_settings' => 'k VARCHAR(40) PRIMARY KEY, v TEXT NOT NULL',
        'of_users' => "id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(30) NOT NULL UNIQUE, email VARCHAR(100) NOT NULL UNIQUE, password VARCHAR(255) NOT NULL,
            role VARCHAR(12) NOT NULL DEFAULT 'player', extra_roles VARCHAR(100) NOT NULL DEFAULT '', first_role VARCHAR(12) NOT NULL DEFAULT '',
            game_name VARCHAR(40) NOT NULL DEFAULT '', about VARCHAR(500) NOT NULL DEFAULT '', signature VARCHAR(300) NOT NULL DEFAULT '',
            avatar INT UNSIGNED NOT NULL DEFAULT 0, cover INT UNSIGNED NOT NULL DEFAULT 0, hue SMALLINT NOT NULL DEFAULT 265,
            posts INT NOT NULL DEFAULT 0, likes INT NOT NULL DEFAULT 0, created_at INT UNSIGNED NOT NULL, last_seen INT UNSIGNED NOT NULL DEFAULT 0,
            read_all_at INT UNSIGNED NOT NULL DEFAULT 0, banned_until INT UNSIGNED NOT NULL DEFAULT 0, ban_reason VARCHAR(200) NOT NULL DEFAULT '',
            renamed_at INT UNSIGNED NOT NULL DEFAULT 0, ip VARCHAR(45) NOT NULL DEFAULT '', confirmed TINYINT NOT NULL DEFAULT 1, mail_replies TINYINT NOT NULL DEFAULT 1,
            mail_status TINYINT NOT NULL DEFAULT 1, KEY seen (last_seen)",
        'of_codes' => 'user_id INT UNSIGNED PRIMARY KEY, email VARCHAR(100) NOT NULL, hash CHAR(64) NOT NULL, expires INT UNSIGNED NOT NULL, tries TINYINT NOT NULL DEFAULT 0, sent_at INT UNSIGNED NOT NULL',
        'of_sessions' => 'hash CHAR(64) PRIMARY KEY, user_id INT UNSIGNED NOT NULL, expires INT UNSIGNED NOT NULL, KEY who (user_id)',
        'of_tokens' => 'hash CHAR(64) PRIMARY KEY, user_id INT UNSIGNED NOT NULL, expires INT UNSIGNED NOT NULL',
        'of_throttle' => 'k CHAR(40) PRIMARY KEY, n INT NOT NULL, reset_at INT UNSIGNED NOT NULL',
        'of_categories' => 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, title VARCHAR(80) NOT NULL, position INT NOT NULL DEFAULT 0',
        'of_forums' => "id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, category_id INT UNSIGNED NOT NULL, slug VARCHAR(30) NOT NULL DEFAULT '', icon VARCHAR(12) NOT NULL DEFAULT 'folder',
            title VARCHAR(80) NOT NULL, description VARCHAR(200) NOT NULL DEFAULT '', access VARCHAR(20) NOT NULL, own_only TINYINT NOT NULL DEFAULT 0,
            queue TINYINT NOT NULL DEFAULT 0, form TEXT NOT NULL, rules TEXT NOT NULL, position INT NOT NULL DEFAULT 0",
        'of_threads' => "id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, forum_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL, title VARCHAR(120) NOT NULL,
            status VARCHAR(8) NOT NULL DEFAULT '', pinned TINYINT NOT NULL DEFAULT 0, locked TINYINT NOT NULL DEFAULT 0, deleted TINYINT NOT NULL DEFAULT 0,
            views INT UNSIGNED NOT NULL DEFAULT 0, replies INT UNSIGNED NOT NULL DEFAULT 0, created_at INT UNSIGNED NOT NULL, last_post_at INT UNSIGNED NOT NULL DEFAULT 0,
            last_post_id INT UNSIGNED NOT NULL DEFAULT 0, last_user_id INT UNSIGNED NOT NULL DEFAULT 0, announce TINYINT NOT NULL DEFAULT 0, KEY list (forum_id, pinned, last_post_at), KEY who (user_id), KEY fresh (last_post_at)",
        'of_posts' => "id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, thread_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL, body MEDIUMTEXT NOT NULL,
            created_at INT UNSIGNED NOT NULL, edited_at INT UNSIGNED NOT NULL DEFAULT 0, edited_by INT UNSIGNED NOT NULL DEFAULT 0, deleted TINYINT NOT NULL DEFAULT 0,
            ip VARCHAR(45) NOT NULL DEFAULT '', KEY topic (thread_id, id), KEY who (user_id)",
        'of_revisions' => 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, post_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL, body MEDIUMTEXT NOT NULL, created_at INT UNSIGNED NOT NULL, KEY post (post_id)',
        'of_likes' => 'post_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL, created_at INT UNSIGNED NOT NULL, PRIMARY KEY (post_id, user_id)',
        'of_reads' => 'user_id INT UNSIGNED NOT NULL, thread_id INT UNSIGNED NOT NULL, post_id INT UNSIGNED NOT NULL, PRIMARY KEY (user_id, thread_id)',
        'of_alerts' => "id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, kind VARCHAR(10) NOT NULL, from_id INT UNSIGNED NOT NULL,
            thread_id INT UNSIGNED NOT NULL, post_id INT UNSIGNED NOT NULL DEFAULT 0, text VARCHAR(60) NOT NULL DEFAULT '', seen TINYINT NOT NULL DEFAULT 0,
            created_at INT UNSIGNED NOT NULL, KEY who (user_id, seen)",
        'of_files' => 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, path VARCHAR(60) NOT NULL, name VARCHAR(100) NOT NULL, kind VARCHAR(6) NOT NULL, size INT UNSIGNED NOT NULL, created_at INT UNSIGNED NOT NULL, KEY who (user_id, created_at)',
        'of_log' => 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, text VARCHAR(300) NOT NULL, created_at INT UNSIGNED NOT NULL',
    );
}

function install_shell(string $title, string $body): void
{
    echo '<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $title . ' — FORUM</title>'
        . '<link rel="stylesheet" href="' . asset('style.css') . '"></head><body class="setup"><section class="card narrow"><img src="assets/logo.svg" alt="FORUM" width="140">'
        . '<h1>' . $title . '</h1>' . $body . '</section></body></html>';
}

function page_noconfig(): void
{
    require_once ROOT . '/app/ui.php';
    http_response_code(503);
    install_shell('Нет настроек базы', '<p>Скопируйте файл <b>config.example.php</b> в <b>config.php</b> и впишите в него имя базы, пользователя и пароль. Затем обновите страницу.</p>');
}

function page_install(): void
{
    if (installed()) go('./');
    $error = '';
    $name = in('name', 30);
    $email = in('email', 100);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $c = config_load();
        $proof = is_string($_POST['db_pass'] ?? null) ? $_POST['db_pass'] : '';
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        if (!hash_equals((string)$c['db_pass'], $proof)) { sleep(2); $error = 'Пароль базы данных не подходит.'; }
        elseif (!preg_match('/^[\p{L}\p{N}][\p{L}\p{N}_ .\-]{1,22}[\p{L}\p{N}_.]$/u', $name)) $error = 'Ник: от 3 до 24 букв и цифр, можно пробел, точку, дефис и подчёркивание.';
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Проверьте адрес почты.';
        elseif (strlen($password) < 8 || strlen($password) > 72) $error = 'Пароль: от 8 до 72 символов.';
        else { install_run($name, $email, $password); flash('Форум готов. Вы вошли как Руководство.'); go('./'); }
    }
    $field = fn($label, $input) => '<label class="field"><span>' . $label . '</span>' . $input . '</label>';
    install_shell('Запуск форума', ($error !== '' ? '<div class="alert bad">' . e($error) . '</div>' : '')
        . '<p>Один раз создаём таблицы, разделы и аккаунт руководства. Данные старого форума не изменяются.</p><form method="post" action="?p=install">'
        . $field('Пароль базы данных (подтверждает, что вы владелец)', '<input type="password" name="db_pass" autocomplete="off">')
        . $field('Ваш ник на форуме', '<input name="name" maxlength="24" required value="' . e($name) . '">')
        . $field('Почта', '<input type="email" name="email" maxlength="100" required value="' . e($email) . '">')
        . $field('Пароль для входа на форум', '<input type="password" name="password" minlength="8" maxlength="72" required autocomplete="new-password">')
        . '<button class="btn wide">Запустить форум</button></form>');
}

function install_run(string $name, string $email, string $password): void
{
    foreach (schema() as $table => $columns) q("CREATE TABLE IF NOT EXISTS $table ($columns) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    if (!val('SELECT COUNT(*) FROM of_categories')) {
        $n = 0;
        foreach (default_sections() as $title => $list) {
            $category = insert('of_categories', array('title' => $title, 'position' => ++$n));
            $inside = 0;
            foreach ($list as $slug => $s) {
                insert('of_forums', array('category_id' => $category, 'slug' => $slug, 'icon' => $s[0], 'title' => $s[1], 'description' => $s[2], 'access' => $s[3],
                    'own_only' => $s['own'] ?? 0, 'queue' => $s['queue'] ?? 0, 'form' => $s['form'] ?? '', 'rules' => $s['rules'] ?? '', 'position' => ++$inside));
            }
        }
    }

    if (!val('SELECT COUNT(*) FROM of_users')) {
        insert('of_users', array('name' => $name, 'email' => $email, 'password' => password_hash($password, PASSWORD_DEFAULT), 'role' => 'founder',
            'created_at' => time(), 'last_seen' => time(), 'read_all_at' => time(), 'ip' => client_ip()));
    }

    $dir = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
    $host = preg_replace('/[^A-Za-z0-9.\-:]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $start = array('app_key' => bin2hex(random_bytes(32)), 'base_url' => (is_https() ? 'https' : 'http') . "://$host$dir/", 'site_url' => '',
        'registration' => '1', 'schema' => '3', 'confirm_mail' => '1', 'announcement' => '', 'discord' => '', 'telegram' => '', 'vk' => '') + install_old_mail();
    foreach ($start as $k => $v) q('INSERT IGNORE INTO of_settings (k, v) VALUES (?, ?)', array($k, $v));
    q("INSERT INTO of_settings (k, v) VALUES ('installed', '1') ON DUPLICATE KEY UPDATE v = '1'");
    settings_all(true);
    $id = (int)val('SELECT id FROM of_users ORDER BY id LIMIT 1');
    login_start($id, true);
}

function install_old_mail(): array
{
    $prefix = preg_replace('/[^A-Za-z0-9_]/', '', config_load()['old_prefix'] ?? '');
    if ($prefix === '') return array();
    try {
        $old = array_column(rows("SELECT name, value FROM {$prefix}settings WHERE name IN ('mail_handler','smtp_host','smtp_port','smtp_user','smtp_pass','secure_smtp','returnemail','adminemail')"), 'value', 'name');
    } catch (Throwable) {
        return array();
    }
    $from = ($old['returnemail'] ?? '') ?: ($old['smtp_user'] ?? '') ?: ($old['adminemail'] ?? '');
    if (($old['mail_handler'] ?? '') !== 'smtp' || empty($old['smtp_host'])) return array('mail_from' => $from);
    $secure = array('1' => 'ssl', '2' => 'tls')[$old['secure_smtp'] ?? ''] ?? (($old['smtp_port'] ?? '') === '587' ? 'tls' : '');
    return array('smtp_host' => $old['smtp_host'], 'smtp_port' => ($old['smtp_port'] ?? '') ?: ($secure === 'ssl' ? '465' : '587'), 'smtp_secure' => $secure,
        'smtp_user' => $old['smtp_user'] ?? '', 'smtp_pass' => $old['smtp_pass'] ?? '', 'mail_from' => $from);
}
