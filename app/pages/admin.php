<?php
declare(strict_types=1);
if (!defined('ONYX')) exit;

require_once ROOT . '/app/pages/account.php';
require_once ROOT . '/app/pages/thread.php';

const BANS = array('1' => '1 день', '3' => '3 дня', '7' => '7 дней', '30' => '30 дней', 'forever' => 'навсегда');

function may_manage(array $u): bool
{
    if (!can_admin('users')) return false;
    return has_role(array('founder')) || rank($u) > rank(me());
}

function assignable_roles(): array
{
    if (!can_admin('roles')) return array();
    $order = array_keys(roles());
    if (has_role(array('founder'))) return $order;
    return array_values(array_filter($order, fn($key) => array_search($key, $order, true) > rank(me())));
}

function page_admin(): void
{
    require_login();
    if (!can_admin('users')) fail(403);
    $tab = get('tab', 10) ?: 'users';
    if (in_array($tab, array('forums', 'forum', 'settings', 'content'), true) && !can_admin('all')) fail(403);
    if (($tab === 'files' || $tab === 'trophies') && !can_admin('roles')) fail(403);
    $error = $_SERVER['REQUEST_METHOD'] === 'POST' ? admin_save() : '';

    $tabs = array('users' => 'Участники') + (can_admin('roles') ? array('trophies' => 'Достижения', 'files' => 'Файлы') : array()) + (can_admin('all') ? array('forums' => 'Разделы', 'settings' => 'Настройки', 'content' => 'Заполнение') : array()) + array('log' => 'Журнал');
    $nav = '<nav class="tabs">';
    foreach ($tabs as $key => $label) $nav .= '<a href="' . e(url('admin', array('tab' => $key))) . '"' . (str_starts_with($key, $tab) ? ' class="on"' : '') . '>' . $label . '</a>';
    $nav .= '</nav>';
    $body = match ($tab) {
        'users' => admin_users(), 'user' => admin_user(), 'forums' => admin_forums(), 'forum' => admin_forum(),
        'settings' => admin_settings(), 'log' => admin_log(), 'files' => admin_files(), 'trophies' => admin_trophies(), 'content' => admin_content(), default => fail(404),
    };
    layout('Панель управления', crumbs(array(array('Панель управления', null))) . '<div class="pagehead"><div><h1>Панель управления</h1></div></div>' . $nav . ($error !== '' ? '<div class="alert bad">' . e($error) . '</div>' : '') . $body);
}

function admin_save(): string
{
    $do = in('do', 20);
    if ($do === 'user' || $do === 'ban' || $do === 'unban' || $do === 'password' || $do === 'pictures' || $do === 'confirm' || $do === 'warn' || $do === 'unwarn') {
        $u = row('SELECT * FROM of_users WHERE id = ?', array(pnum('id')));
        if (!$u || !may_manage($u)) fail(403, 'Этим аккаунтом вы управлять не можете.');
        $self = (int)$u['id'] === uid();
        $back = url('admin', array('tab' => 'user', 'id' => $u['id']));
        if ($do === 'user') {
            $allowed = assignable_roles();
            if (!$allowed || ($self && !can_admin('all'))) fail(403, 'Свою роль изменить нельзя.');
            $role = $self ? $u['role'] : in('role', 12);
            if (!in_array($role, $allowed, true)) fail(403);
            $extra = array();
            foreach (is_array($_POST['extra'] ?? null) ? $_POST['extra'] : array() as $key) if (is_string($key) && in_array($key, $allowed, true) && $key !== $role && $key !== 'player') $extra[] = $key;
            if ($self && $role !== 'founder' && !in_array('founder', $extra, true)) array_unshift($extra, 'founder');
            if (strlen(implode(',', $extra)) > 100) return 'Слишком много дополнительных ролей: уберите несколько.';
            $team = is_team_user(array('role' => $role, 'extra_roles' => implode(',', $extra), 'first_role' => ''));
            update('of_users', array('role' => $role, 'extra_roles' => implode(',', $extra), 'first_role' => '', 'team_since' => $team ? ((int)$u['team_since'] ?: time()) : 0), 'id = ?', array($u['id']));
            log_action('Роли участника ' . $u['name'] . ': ' . implode(', ', array_map(fn($k) => roles()[$k]['name'], array_merge(array($role), $extra))));
            trophy_check((int)$u['id']);
        } elseif ($do === 'ban') {
            if ($self) fail(403);
            $term = in('term', 10); $reason = in('reason', 200);
            if (!isset(BANS[$term])) return 'Выберите срок.';
            if (mb_strlen($reason) < 3) return 'Напишите причину.';
            update('of_users', array('banned_until' => $term === 'forever' ? 4000000000 : time() + (int)$term * 86400, 'ban_reason' => $reason), 'id = ?', array($u['id']));
            log_action('Заблокировал ' . $u['name'] . ' (' . BANS[$term] . '): ' . $reason);
            insert('of_bans', array('user_id' => $u['id'], 'by_id' => uid(), 'reason' => $reason, 'until_at' => $term === 'forever' ? 4000000000 : time() + (int)$term * 86400, 'created_at' => time()));
        } elseif ($do === 'unban') {
            update('of_users', array('banned_until' => 0, 'ban_reason' => ''), 'id = ?', array($u['id']));
            log_action('Снял блокировку с ' . $u['name']);
            update('of_bans', array('lifted_at' => time(), 'lifted_by' => uid()), 'user_id = ? AND lifted_at = 0 AND until_at > ?', array($u['id'], time()));
        } elseif ($do === 'warn') {
            if ($self) fail(403);
            $reason = in('reason', 200);
            if (mb_strlen($reason) < 3) return 'Напишите причину.';
            insert('of_warns', array('user_id' => $u['id'], 'by_id' => uid(), 'reason' => $reason, 'created_at' => time()));
            alert_social((int)$u['id'], 'warn', (int)$u['id'], mb_substr($reason, 0, 60));
            log_action('Предупреждение участнику ' . $u['name'] . ': ' . $reason);
        } elseif ($do === 'unwarn') {
            update('of_warns', array('revoked' => 1), 'id = ? AND user_id = ?', array(pnum('warn'), $u['id']));
            log_action('Снял предупреждение с ' . $u['name']);
        } elseif ($do === 'confirm') {
            update('of_users', array('confirmed' => 1), 'id = ?', array($u['id']));
            q('DELETE FROM of_codes WHERE user_id = ?', array($u['id']));
            log_action('Подтвердил вручную почту участника ' . $u['name']);
        } elseif ($do === 'pictures') {
            foreach (array('a', 'c', 'b') as $dir) @unlink(ROOT . "/media/$dir/" . (int)$u['id'] . '.jpg');
            update('of_users', array('avatar' => 0, 'cover' => 0, 'bg' => 0, 'about' => '', 'signature' => ''), 'id = ?', array($u['id']));
            log_action('Очистил оформление профиля ' . $u['name']);
        } else {
            if (!can_admin('all') || $self) fail(403);
            $password = bin2hex(random_bytes(6));
            update('of_users', array('password' => password_hash($password, PASSWORD_DEFAULT)), 'id = ?', array($u['id']));
            q('DELETE FROM of_sessions WHERE user_id = ?', array($u['id']));
            log_action('Выдал новый пароль участнику ' . $u['name']);
            flash('Новый пароль для ' . $u['name'] . ': ' . $password . ' — передайте его владельцу, он покажется только сейчас.');
            go($back);
        }
        flash('Сохранено.');
        go($back);
    }

    if ($do === 'file') {
        if (!can_admin('roles')) fail(403);
        $f = row('SELECT * FROM of_files WHERE id = ?', array(pnum('id')));
        if (!$f) fail(404);
        $owner = user((int)$f['user_id']);
        if ($owner && (int)$owner['id'] !== uid() && !may_manage($owner)) fail(403, 'Файлы этого участника вы удалить не можете.');
        if (preg_match(MEDIA_LOCAL, $f['path'])) @unlink(ROOT . '/' . $f['path']);
        q('DELETE FROM of_files WHERE id = ?', array($f['id']));
        log_action('Удалил файл «' . $f['name'] . '» участника ' . ($owner['name'] ?? '?'));
        flash('Файл удалён.'); go(url('admin', array('tab' => 'files')));
    }

    if ($do === 'give' || $do === 'revoke') {
        if (!can_admin('roles')) fail(403);
        $key = in('trophy', 30);
        $u = $do === 'give' ? row('SELECT * FROM of_users WHERE name = ?', array(in('name', 30))) : user(pnum('id'));
        if (!$u) return 'Участник с таким ником не найден.';
        if (!isset(trophy_list()[$key])) return 'Выберите достижение.';
        $title = trophy_list()[$key]['title'];
        if ($do === 'give') {
            if (!trophy_give((int)$u['id'], $key, uid(), in('note', 200))) return 'У участника уже есть это достижение.';
            log_action('Выдал достижение «' . $title . '» участнику ' . $u['name']);
            flash('Достижение «' . $title . '» выдано участнику ' . $u['name'] . '.');
        } else {
            update('of_trophies', array('revoked' => 1), 'user_id = ? AND trophy = ?', array($u['id'], $key));
            log_action('Забрал достижение «' . $title . '» у участника ' . $u['name']);
            flash('Достижение забрано.');
        }
        go(url('admin', array('tab' => 'trophies') + (pnum('back') ? array('user' => pnum('back')) : array())));
    }

    if (!can_admin('all')) fail(403);
    if ($do === 'content') content_publish();
    if ($do === 'category') {
        $id = pnum('id'); $title = in('title', 80);
        if (!empty($_POST['delete'])) {
            if (val('SELECT 1 FROM of_forums WHERE category_id = ?', array($id))) return 'Сначала перенесите или удалите разделы этой категории.';
            q('DELETE FROM of_categories WHERE id = ?', array($id));
        } else {
            if (mb_strlen($title) < 2) return 'Введите название категории.';
            $data = array('title' => $title, 'position' => pnum('position'));
            $id ? update('of_categories', $data, 'id = ?', array($id)) : insert('of_categories', $data);
        }
        log_action('Изменил категории форума');
        flash('Сохранено.'); go(url('admin', array('tab' => 'forums')));
    }
    if ($do === 'forum') {
        $id = pnum('id');
        if (!empty($_POST['delete'])) {
            if (val('SELECT 1 FROM of_threads WHERE forum_id = ?', array($id))) return 'В разделе есть темы (в том числе удалённые): перенесите их, тогда раздел можно убрать.';
            q('DELETE FROM of_forums WHERE id = ?', array($id));
        } else {
            $access = array();
            foreach (COLUMNS as $i => $label) $access[] = max(0, min($i === 0 ? 1 : 3, pnum("a$i")));
            $access[6] = 3;
            $data = array('title' => in('title', 80), 'description' => in('description', 200), 'category_id' => pnum('category'), 'position' => pnum('position'),
                'icon' => preg_match('/^[a-z]{2,12}$/', in('icon', 12)) ? in('icon', 12) : 'folder', 'access' => implode(',', $access),
                'own_only' => empty($_POST['own_only']) ? 0 : 1, 'queue' => empty($_POST['queue']) ? 0 : 1, 'form' => in('form', 2000), 'rules' => in('rules', 4000));
            if (mb_strlen($data['title']) < 2 || !val('SELECT 1 FROM of_categories WHERE id = ?', array($data['category_id']))) return 'Заполните название и выберите категорию.';
            $id ? update('of_forums', $data, 'id = ?', array($id)) : insert('of_forums', $data);
        }
        log_action('Изменил разделы форума');
        flash('Сохранено.'); go(url('admin', array('tab' => 'forums')));
    }
    if ($do === 'settings' || $do === 'testmail') {
        if ($do === 'testmail') {
            [$text, $html] = letter('Проверка почты', array('Письма с форума доходят.'), '', array('Открыть форум', forum_address()));
            flash(send_mail(me()['email'], 'Проверка почты FORUM', $text, $html) ?'Письмо отправлено на ' . me()['email'] . '. Проверьте ящик.' : 'Письмо не отправилось: проверьте настройки почты.', 'info');
            go(url('admin', array('tab' => 'settings')));
        }
        foreach (array('announcement' => 2000, 'site_url' => 200, 'base_url' => 200, 'discord' => 200, 'telegram' => 200, 'vk' => 200, 'smtp_host' => 100, 'smtp_port' => 5, 'smtp_user' => 100, 'mail_from' => 100) as $key => $max) {
            $value = in($key, $max);
            if (in_array($key, array('site_url', 'base_url', 'discord', 'telegram', 'vk'), true) && $value !== '' && !preg_match('~^https?://~i', $value)) return 'Ссылки должны начинаться с https://';
            if ($key === 'base_url') { if ($value === '') continue; $value = rtrim($value, '/') . '/'; }
            setting_set($key, $value);
        }
        setting_set('smtp_secure', in_array(in('smtp_secure', 3), array('ssl', 'tls'), true) ? in('smtp_secure', 3) : '');
        if (raw('smtp_pass') !== '') setting_set('smtp_pass', mb_substr(raw('smtp_pass'), 0, 200));
        setting_set('registration', empty($_POST['registration']) ? '0' : '1');
        setting_set('confirm_mail', empty($_POST['confirm_mail']) ? '0' : '1');
        log_action('Изменил настройки форума');
        flash('Сохранено.'); go(url('admin', array('tab' => 'settings')));
    }
    fail(404);
}

function admin_users(): string
{
    $name = get('name', 100);
    $where = '1'; $params = array();
    if ($name !== '') { $where = '(name LIKE ? OR email LIKE ? OR game_name LIKE ?)'; $like = '%' . addcslashes($name, '%_\\') . '%'; $params = array($like, $like, $like); }
    $list = rows("SELECT * FROM of_users WHERE $where ORDER BY id DESC LIMIT 60", $params);
    $out = '<form class="searchbig" action="./"><input type="hidden" name="p" value="admin"><input name="name" value="' . e($name) . '" placeholder="Ник, почта или персонаж"><button class="btn">Найти</button></form><section class="block table"><table><thead><tr><th>Участник</th><th>Роли</th><th>Персонаж</th><th>Регистрация</th><th></th></tr></thead><tbody>';
    foreach ($list as $u) $out .= '<tr><td>' . username($u) . '</td><td>' . banners($u) . '</td><td>' . e($u['game_name']) . '</td><td>' . date('d.m.Y', (int)$u['created_at']) . '</td><td>' . (may_manage($u) ? '<a class="btn ghost sm" href="' . e(url('admin', array('tab' => 'user', 'id' => $u['id']))) . '">Открыть</a>' : '') . '</td></tr>';
    return $out . '</tbody></table></section>';
}

function admin_user(): string
{
    $u = user(num('id'));
    if (!$u || !may_manage($u)) fail(403, 'Этим аккаунтом вы управлять не можете.');
    $self = (int)$u['id'] === uid();
    $form = fn(string $do) => '<form method="post" action="' . e(url('admin', array('tab' => 'user', 'id' => $u['id']))) . '" class="card form">' . csrf_field() . '<input type="hidden" name="do" value="' . $do . '"><input type="hidden" name="id" value="' . $u['id'] . '">';
    $out = '<div class="column"><section class="card member">' . avatar($u, 'l') . '<div>' . username($u) . banners($u) . '<div class="sub">' . e($u['email']) . ($u['game_name'] !== '' ? ' · ' . e($u['game_name']) : '') . (can_admin('all') ? ' · IP ' . e($u['ip']) : '') . '</div></div></section>';
    $allowed = assignable_roles();
    if ($allowed && (!$self || can_admin('all'))) {
        $options = ''; $checks = '';
        $extra = explode(',', $u['extra_roles']);
        foreach ($allowed as $key) {
            $options .= '<option value="' . $key . '"' . ($u['role'] === $key ? ' selected' : '') . '>' . e(roles()[$key]['name']) . '</option>';
            if ($key !== 'player' && !($self && $key === $u['role'])) $checks .='<label class="check"><input type="checkbox" name="extra[]" value="' . $key . '"' . (in_array($key, $extra, true) ? ' checked' : '') . '> ' . e(roles()[$key]['name']) . '</label>';
        }
        $main = $self ? '<p class="sub">Это ваш аккаунт: основная роль «' . e(roles()[$u['role']]['name'] ?? '') . '» остаётся, здесь добавляются дополнительные.</p>' : field('Основная роль', '<select name="role">' . $options . '</select>');
        $out .= $form('user') . '<h2>Роли</h2>' . $main .'<div class="field"><span>Дополнительные роли</span><div class="checks">' . $checks . '</div></div><div class="send"><button class="btn">Сохранить роли</button></div></form>';
    }
    if (!$self && !(int)$u['confirmed']) $out .= $form('confirm') . '<h2>Почта не подтверждена</h2><p class="sub">Если письмо с кодом не доходит, подтвердите вручную.</p><div class="send"><button class="btn">Подтвердить почту</button></div></form>';
    if (!$self) {
        if (is_banned($u)) {
            $out .= $form('unban') . '<h2>Блокировка</h2><p>Заблокирован до ' . date('d.m.Y H:i', (int)$u['banned_until']) . '. Причина: ' . e($u['ban_reason']) . '</p><div class="send"><button class="btn">Снять блокировку</button></div></form>';
        } else {
            $terms = '';
            foreach (BANS as $key => $label) $terms .= '<option value="' . $key . '">' . $label . '</option>';
            $out .= $form('ban') . '<h2>Блокировка на форуме</h2>' . field('Срок', '<select name="term">' . $terms . '</select>') . field('Причина', '<input name="reason" maxlength="200" required>') . '<div class="send"><button class="btn danger">Заблокировать</button></div></form>';
        }
        $warns = '';
        foreach (rows('SELECT * FROM of_warns WHERE user_id = ? AND revoked = 0 ORDER BY id DESC', array($u['id'])) as $w) $warns .= '<div class="warnrow"><span>' . e($w['reason']) . ' <small class="sub">' . date('d.m.Y', (int)$w['created_at']) . '</small></span><button class="btn ghost sm" name="warn" value="' . $w['id'] . '" form="unwarn">Снять</button></div>';
        $out .= $form('warn') . '<h2>Предупреждения</h2>' . $warns . field('Причина нового предупреждения', '<input name="reason" maxlength="200" required>') . '<div class="send"><button class="btn">Выдать предупреждение</button></div></form>'
            . '<form method="post" id="unwarn" action="' . e(url('admin', array('tab' => 'user', 'id' => $u['id']))) . '">' . csrf_field() . '<input type="hidden" name="do" value="unwarn"><input type="hidden" name="id" value="' . $u['id'] . '"></form>';
        $out .= $form('pictures') . '<h2>Оформление</h2><p class="sub">Убирает аватар, обложку, фон, подпись и «О себе».</p><div class="send"><button class="btn ghost">Очистить</button></div></form>';
        if (can_admin('all')) $out .= $form('password') . '<h2>Пароль</h2><p class="sub">Если участник не может получить письмо: выдать новый временный пароль.</p><div class="send"><button class="btn ghost">Выдать новый пароль</button></div></form>';
    }
    if (can_admin('roles')) $out .= '<section class="card"><h2>Достижения</h2><p class="sub">Выдать новое или забрать имеющиеся.</p><div class="send"><a class="btn ghost" href="' . e(url('admin', array('tab' => 'trophies', 'user' => $u['id']))) . '">Открыть достижения участника</a></div></section>';
    return $out . '</div>';
}

function admin_forums(): string
{
    $categories = rows('SELECT * FROM of_categories ORDER BY position, id');
    $forums = rows('SELECT * FROM of_forums ORDER BY position, id');
    $action = e(url('admin', array('tab' => 'forums')));
    $row = fn(array $c, bool $new) => '<form method="post" action="' . $action . '" class="catrow">' . csrf_field() . '<input type="hidden" name="do" value="category"><input type="hidden" name="id" value="' . $c['id'] . '">'
        . '<input name="title" maxlength="80" value="' . e($c['title']) . '" placeholder="Новая категория" required><input name="position" type="number" min="0" max="999" value="' . (int)$c['position'] . '" aria-label="Порядок"><button class="btn sm">' . ($new ? 'Добавить' : 'Сохранить') . '</button>'
        . ($new ? '' : '<button class="btn ghost sm danger" name="delete" value="1" data-confirm="Удалить эту категорию?">Удалить</button>') . '</form>';
    $out = '<div class="pagehead"><div><p>Разделы и права доступа</p></div><a class="btn" href="' . e(url('admin', array('tab' => 'forum'))) . '">' . icon('plus') . ' Новый раздел</a></div>';
    foreach ($categories as $c) {
        $out .= '<section class="block admin">' . $row($c, false);
        foreach ($forums as $f) if ($f['category_id'] == $c['id']) $out .= '<a class="found" href="' . e(url('admin', array('tab' => 'forum', 'id' => $f['id']))) . '"><b>' . e($f['title']) . '</b><span>' . e($f['description']) . '</span></a>';
        $out .= '</section>';
    }
    return $out . '<section class="block admin">' . $row(array('id' => 0, 'title' => '', 'position' => count($categories) + 1), true) . '</section>';
}

function admin_forum(): string
{
    $id = num('id');
    $f = $id ? row('SELECT * FROM of_forums WHERE id = ?', array($id)) : array('id' => 0, 'title' => '', 'description' => '', 'category_id' => 0, 'position' => 10, 'icon' => 'folder', 'access' => '1,2,2,2,3,3,3', 'own_only' => 0, 'queue' => 0, 'form' => '', 'rules' => '');
    if (!$f) fail(404);
    $categories = '';
    foreach (rows('SELECT * FROM of_categories ORDER BY position, id') as $c) $categories .= '<option value="' . $c['id'] . '"' . ($c['id'] == $f['category_id'] ? ' selected' : '') . '>' . e($c['title']) . '</option>';
    $icons = '';
    foreach (array('folder' => 'Папка', 'news' => 'Новости', 'book' => 'Книга', 'scale' => 'Весы', 'shield' => 'Щит', 'unlock' => 'Замок открыт', 'lock' => 'Замок', 'bank' => 'Здание', 'skull' => 'Череп', 'crown' => 'Корона', 'pen' => 'Карандаш', 'wrench' => 'Ключ', 'chat' => 'Чат') as $key => $label)
        $icons .= '<option value="' . $key . '"' . ($key === $f['icon'] ? ' selected' : '') . '>' . $label . '</option>';
    $access = explode(',', $f['access']);
    $matrix = '';
    foreach (COLUMNS as $i => $label) {
        $options = '';
        foreach (LEVELS as $level => $name) {
            if ($i === 0 && $level > 1) continue;
            $options .= '<option value="' . $level . '"' . ((int)($access[$i] ?? 0) === $level ? ' selected' : '') . '>' . $name . '</option>';
        }
        $matrix .= field($label, '<select name="a' . $i . '"' . ($i === 6 ? ' disabled' : '') . '>' . $options . '</select>');
    }
    $action = e(url('admin', array('tab' => 'forum') + ($id ? array('id' => $id) : array())));
    return '<form method="post" action="' . $action . '" class="card form column">' . csrf_field() . '<input type="hidden" name="do" value="forum"><input type="hidden" name="id" value="' . $f['id'] . '"><h2>' . ($id ? 'Раздел «' . e($f['title']) . '»' : 'Новый раздел') . '</h2>'
        . field('Название', '<input name="title" maxlength="80" required value="' . e($f['title']) . '">') . field('Описание', '<input name="description" maxlength="200" value="' . e($f['description']) . '">')
        . field('Категория', '<select name="category">' . $categories . '</select>') . field('Значок', '<select name="icon">' . $icons . '</select>') . field('Порядок', '<input type="number" name="position" min="0" max="999" value="' . (int)$f['position'] . '">')
        . '<div class="field"><span>Кто что может</span><div class="matrix">' . $matrix . '</div></div>'
        . '<label class="check"><input type="checkbox" name="own_only" value="1"' . ($f['own_only'] ? ' checked' : '') . '> Участники видят только свои темы (все темы видят те, кто «Управляет»)</label>'
        . '<label class="check"><input type="checkbox" name="queue" value="1"' . ($f['queue'] ? ' checked' : '') . '> Темы со статусами «На рассмотрении», «Одобрено», «Отказано»</label>'
        . field('Форма новой темы: по полю в строке, * — большое поле, ? — необязательное', '<textarea name="form" rows="7" maxlength="2000">' . e($f['form']) . '</textarea>')
        . field('Подсказка «Как оформить тему»', '<textarea name="rules" rows="3" maxlength="4000">' . e($f['rules']) . '</textarea>')
        . '<div class="send reverse"><button class="btn">Сохранить</button>' . ($id ? '<button class="btn ghost danger" name="delete" value="1" data-confirm="Удалить этот раздел?">Удалить раздел</button>' : '') . '</div></form>';
}

function admin_settings(): string
{
    $text = fn(string $key, string $label, string $type = 'text') => field($label, '<input type="' . $type . '" name="' . $key . '" value="' . e(setting($key)) . '">');
    $action = e(url('admin', array('tab' => 'settings')));
    $secure = '';
    foreach (array('ssl' => 'SSL (порт 465)', 'tls' => 'STARTTLS (порт 587)', '' => 'без шифрования') as $key => $label) $secure .= '<option value="' . $key . '"' . (setting('smtp_secure') === $key ? ' selected' : '') . '>' . $label . '</option>';
    return '<div class="column"><form method="post" action="' . $action . '" class="card form">' . csrf_field() . '<input type="hidden" name="do" value="settings"><h2>Форум</h2>'
        . field('Объявление на главной <i>пусто — не показывать</i>', '<textarea name="announcement" rows="3" maxlength="2000">' . e(setting('announcement')) . '</textarea>')
        . '<label class="check"><input type="checkbox" name="registration" value="1"' . (setting('registration', '1') === '1' ? ' checked' : '') . '> Регистрация открыта</label>'
        . '<label class="check"><input type="checkbox" name="confirm_mail" value="1"' . (setting('confirm_mail', '1') === '1' ? ' checked' : '') . '> Подтверждать почту кодом при регистрации</label>'
        . $text('site_url', 'Адрес сайта') . $text('base_url', 'Адрес форума (для писем)') . $text('discord', 'Discord') . $text('telegram', 'Telegram') . $text('vk', 'VK')
        . '<h2>Почта</h2><p class="sub">Нужна для кодов регистрации, восстановления пароля и уведомлений. Пустой сервер — отправка средствами хостинга.</p>' . $text('smtp_host', 'SMTP-сервер') . $text('smtp_port', 'Порт') . field('Шифрование', '<select name="smtp_secure">' . $secure . '</select>')
        . $text('smtp_user', 'Логин ящика') . field('Пароль ящика <i>' . (setting('smtp_pass') !== '' ? 'сохранён; пусто — не менять' : 'не задан') . '</i>', '<input type="password" name="smtp_pass" autocomplete="new-password">') . $text('mail_from', 'Адрес отправителя')
        . '<div class="send"><button class="btn">Сохранить</button></div></form>'
        . '<form method="post" action="' . $action . '" class="card form">' . csrf_field() . '<input type="hidden" name="do" value="testmail"><h2>Проверка почты</h2><p class="sub">Письмо придёт на вашу почту.</p><div class="send"><button class="btn ghost">Отправить проверочное письмо</button></div></form></div>';
}

function admin_files(): string
{
    $total = row('SELECT COUNT(*) AS n, COALESCE(SUM(size), 0) AS s FROM of_files');
    $list = rows('SELECT * FROM of_files ORDER BY id DESC LIMIT 100');
    users(array_column($list, 'user_id'));
    $out = '<p class="sub">Всего файлов: ' . (int)$total['n'] . ', занимают ' . size_text((int)$total['s']) . '. Показаны последние 100.</p><section class="block table"><table><thead><tr><th>Файл</th><th>Кто загрузил</th><th>Размер</th><th>Когда</th><th></th></tr></thead><tbody>';
    foreach ($list as $f) {
        $thumb = $f['kind'] === 'image' ? '<img class="thumb" src="' . e($f['path']) . '" alt="" loading="lazy">' : icon($f['kind'] === 'video' ? 'video' : 'folder');
        $out .= '<tr><td><a class="filecell" href="' . e($f['path']) . '" target="_blank" rel="noopener">' . $thumb . '<span>' . e($f['name']) . '</span></a></td><td>' . username(user((int)$f['user_id'])) . '</td><td>' . size_text((int)$f['size']) . '</td><td>' . date('d.m.Y H:i', (int)$f['created_at']) . '</td><td>'
            . action_button('admin', array('do' => 'file', 'id' => $f['id']), 'Удалить', 'btn ghost sm danger', 'Удалить файл без возможности восстановления?') . '</td></tr>';
    }
    return $out . '</tbody></table>' . ($list ? '' : '<div class="blank"><p>Файлов пока нет.</p></div>') . '</section>';
}

function admin_content(): string
{
    $pack = require ROOT . '/app/content/pack.php';
    $list = '';
    foreach ($pack['threads'] as $slug => $threads) foreach (array_keys($threads) as $title) $list .= '<li>' . e($title) . '</li>';
    $sections = '';
    foreach ($pack['sections'] as $s) $sections .= '<li>' . e($s[3]) . '</li>';
    return '<div class="column"><form method="post" action="' . e(url('admin', array('tab' => 'content'))) . '" class="card form" data-confirm="Опубликовать темы от вашего имени и добавить разделы и формы?">' . csrf_field() . '<input type="hidden" name="do" value="content">'
        . '<h2>Правила, законы и формы</h2><p>Темы появятся от вашего имени, закреплённые и закрытые для ответов. Их можно изменить кнопкой «Изменить» в самой теме.</p><div class="body"><p><b>Темы</b></p><ul>' . $list . '</ul><p><b>Новые разделы</b></p><ul>' . $sections . '</ul><p><b>«Правила раздела»</b> — закреплённая тема с правилами и формой подачи в каждом разделе, где пишут игроки.</p>'
        . '<p>Формы жалоб и заявлений обновятся в разделах, где вы их ещё не меняли. Темы, которые вы не редактировали, обновятся до новой редакции. Ваши правки не переписываются, дубли не создаются.</p></div><div class="send"><button class="btn">Опубликовать от моего имени</button></div></form></div>';
}

function content_text(string $source, bool $punishments): string
{
    $out = array();
    foreach (explode("\n", str_replace("\r\n", "\n", trim($source))) as $line) {
        $line = trim($line);
        if ($line === '') continue;
        if (str_starts_with($line, '## ')) { $out[] = "\n[size=large][color=#c3a6ff][b]" . substr($line, 3) . '[/b][/color][/size]'; continue; }
        if (str_starts_with($line, '# ')) { $out[] = '[center][size=large][b]' . substr($line, 2) . '[/b][/size][/center]'; continue; }
        [$line, $penalty] = array_pad(explode(' | ', $line, 2), 2, '');
        $line = preg_replace('/^((?:Статья )?\d+(?:\.\d+)*\.)\s+/u', '[b]$1[/b] ', $line);
        if ($penalty !== '') $line .= "\n[color=#ff7a8a][i]" . ($punishments ? 'Наказание: ' : '') . $penalty . '[/i][/color]';
        $out[] = $line . "\n";
    }
    return trim(implode("\n", $out));
}

function section_text(array $entry, string $form): string
{
    $red = '#f0655c';
    $head = fn(string $text) => "[center][size=large][color=$red][b]${text}[/b][/color][/size][/center]";
    $out = array($head('Правила раздела'), '');
    $sub = false;
    foreach (explode("\n", str_replace("\r\n", "\n", trim($entry['text']))) as $line) {
        $line = trim($line);
        if ($line === '') continue;
        $line = preg_replace('/\{([^{}]+)\}/u', "[color=$red]$1[/color]", $line);
        if (str_starts_with($line, '## ')) { $out[] = "\n" . $head(substr($line, 3)); $sub = false; continue; }
        $note = preg_match('/^(Исключение|Пояснение|Примечание|Внимание):\s*(.*)$/u', $line, $m);
        if ($note) $line = "[color=$red]{$m[1]}:[/color] {$m[2]}";
        else $sub = (bool)preg_match('/^\d+\.\d+\.\s/', $line);
        $out[] = $sub ? "[indent][b]${line}[/b][/indent]" : "[b]${line}[/b]";
    }
    $fields = form_fields($form);
    if ($fields) {
        $list = "[b]Название темы:[/b] [color=$red]{$entry['title']}[/color]\n";
        foreach ($fields as $i => $field) $list .= "\n[b]" . ($i + 1) . '. ' . $field['label'] . ':[/b]' . ($field['optional'] ? ' (необязательно)' : '');
        $out[] = "\n" . $head('Форма подачи');
        $out[] = "[quote]${list}[/quote]";
        $out[] = "[color=$red][b]Эти поля появятся сами, когда вы нажмёте «Создать тему».[/b][/color]";
    }
    return implode("\n", $out);
}

function content_publish(): never
{
    $pack = require ROOT . '/app/content/pack.php';
    $unix = fn(string $s) => trim(str_replace("\r\n", "\n", $s));
    $made = array('sections' => 0, 'forms' => 0, 'threads' => 0, 'updated' => 0);

    foreach ($pack['sections'] as $slug => [$category, $position, $icon, $title, $description, $access, $queue, $own]) {
        if (val('SELECT 1 FROM of_forums WHERE slug = ? OR title = ?', array($slug, $title))) continue;
        $cid = (int)val('SELECT id FROM of_categories WHERE title = ?', array($category));
        if (!$cid) $cid = insert('of_categories', array('title' => $category, 'position' => (int)val('SELECT COALESCE(MAX(position), 0) + 1 FROM of_categories')));
        q('UPDATE of_forums SET position = position + 1 WHERE category_id = ? AND position >= ?', array($cid, $position));
        insert('of_forums', array('category_id' => $cid, 'slug' => $slug, 'icon' => $icon, 'title' => $title, 'description' => $description, 'access' => $access,
            'own_only' => $own, 'queue' => $queue, 'form' => '', 'rules' => '', 'position' => $position));
        $made['sections']++;
    }

    $before = array();
    foreach (default_sections() as $list) foreach ($list as $slug => $s) $before[$slug] = $s;
    foreach ($pack['forms'] as $slug => [$form, $hint]) {
        $f = row('SELECT * FROM of_forums WHERE slug = ?', array($slug));
        if (!$f) continue;
        $old = $before[$slug] ?? array();
        $data = array();
        if ($f['form'] === '' || $unix($f['form']) === $unix($old['form'] ?? '')) $data['form'] = $form;
        if ($f['rules'] === '' || $unix($f['rules']) === $unix($old['rules'] ?? '')) $data['rules'] = $hint;
        if (!$data || (($data['form'] ?? $unix($f['form'])) === $unix($f['form']) && ($data['rules'] ?? $unix($f['rules'])) === $unix($f['rules']))) continue;
        update('of_forums', $data, 'id = ?', array($f['id']));
        $made['forms']++;
    }
    foreach ($pack['rename'] as $slug => [$title, $description]) {
        $old = $before[$slug] ?? null;
        if ($old) q('UPDATE of_forums SET title = ?, description = ? WHERE slug = ? AND title = ?', array($title, $description, $slug, $old[1]));
    }

    $now = time();
    $n = 0;
    foreach ($pack['threads'] as $slug => $threads) {
        $fid = (int)val('SELECT id FROM of_forums WHERE slug = ?', array($slug));
        if (!$fid) continue;
        foreach ($threads as $title => $entry) {
            $time = $now - $n++;
            $body = content_text($entry['text'], $slug === 'rules');
            $t = row('SELECT * FROM of_threads WHERE forum_id = ? AND title = ?', array($fid, $title));
            if (!$t && !empty($entry['old'])) $t = row('SELECT * FROM of_threads WHERE forum_id = ? AND title = ?', array($fid, $entry['old']));
            if (!$t) {
                $tid = insert('of_threads', array('forum_id' => $fid, 'user_id' => uid(), 'title' => $title, 'pinned' => 1, 'locked' => 1, 'created_at' => $time, 'last_post_at' => $time, 'last_user_id' => uid()));
                $pid = insert('of_posts', array('thread_id' => $tid, 'user_id' => uid(), 'body' => $body, 'created_at' => $time, 'ip' => client_ip()));
                thread_recount($tid);
                mark_read($tid, $pid);
                $made['threads']++;
                continue;
            }
            $p = row('SELECT * FROM of_posts WHERE thread_id = ? ORDER BY id LIMIT 1', array($t['id']));
            if ($t['deleted'] || !$p || $p['edited_at'] || !$t['pinned']) continue;
            if ($p['body'] !== $body || $t['title'] !== $title) {
                insert('of_revisions', array('post_id' => $p['id'], 'user_id' => uid(), 'body' => $p['body'], 'created_at' => $now));
                update('of_posts', array('body' => $body), 'id = ?', array($p['id']));
                update('of_threads', array('title' => $title), 'id = ?', array($t['id']));
                $made['updated']++;
            }
            if (!$t['replies']) {
                update('of_posts', array('created_at' => $time), 'id = ?', array($p['id']));
                update('of_threads', array('created_at' => $time), 'id = ?', array($t['id']));
                thread_recount((int)$t['id']);
            }
        }
    }
    $sections = require ROOT . '/app/content/sections.php';
    foreach ($sections as $slug => $entry) {
        $f = row('SELECT * FROM of_forums WHERE slug = ?', array($slug));
        if (!$f) continue;
        $title = 'Правила раздела «' . $f['title'] . '»';
        $body = section_text($entry, $f['form']);
        $time = $now - $n++;
        $t = row('SELECT * FROM of_threads WHERE forum_id = ? AND announce = 1 ORDER BY id LIMIT 1', array($f['id']));
        if (!$t) {
            $tid = insert('of_threads', array('forum_id' => $f['id'], 'user_id' => uid(), 'title' => $title, 'pinned' => 1, 'locked' => 1, 'announce' => 1, 'created_at' => $time, 'last_post_at' => $time, 'last_user_id' => uid()));
            $pid = insert('of_posts', array('thread_id' => $tid, 'user_id' => uid(), 'body' => $body, 'created_at' => $time, 'ip' => client_ip()));
            thread_recount($tid);
            mark_read($tid, $pid);
            $made['threads']++;
            continue;
        }
        $p = row('SELECT * FROM of_posts WHERE thread_id = ? ORDER BY id LIMIT 1', array($t['id']));
        if ($t['deleted'] || !$p || $p['edited_at'] || ($p['body'] === $body && $t['title'] === $title)) continue;
        insert('of_revisions', array('post_id' => $p['id'], 'user_id' => uid(), 'body' => $p['body'], 'created_at' => $now));
        update('of_posts', array('body' => $body), 'id = ?', array($p['id']));
        update('of_threads', array('title' => $title), 'id = ?', array($t['id']));
        $made['updated']++;
    }

    users_recount(array(uid()));
    log_action("Заполнил форум: новых тем {$made['threads']}, обновлено {$made['updated']}, разделов {$made['sections']}, форм {$made['forms']}");
    flash("Готово. Новых тем: {$made['threads']}, обновлено тем: {$made['updated']}, новых разделов: {$made['sections']}, обновлено форм: {$made['forms']}.");
    go(url('home'));
}

function admin_trophies(): string
{
    $target = num('user') ? user(num('user')) : null;
    $names = '';
    foreach (rows('SELECT name FROM of_users WHERE confirmed = 1 ORDER BY name LIMIT 1000') as $u) $names .= '<option value="' . e($u['name']) . '">';
    $picks = '';
    foreach (trophy_list() as $key => $t) $picks .= '<label class="pick" data-title="' . e(mb_strtolower($t['title'] . ' ' . $t['group'])) . '" title="' . e($t['how']) . '"><input type="radio" name="trophy" value="' . e($key) . '" required>' . trophy_img($key, 70) . '<span>' . e($t['title']) . '</span></label>';
    $action = e(url('admin', array('tab' => 'trophies')));
    $out = '<form method="post" action="' . $action . '" class="card form">' . csrf_field() . '<input type="hidden" name="do" value="give">' . ($target ? '<input type="hidden" name="back" value="' . $target['id'] . '">' : '') . '<h2>Выдать достижение</h2>'
        . field('Участник', '<input name="name" maxlength="30" list="members" required autocomplete="off" value="' . e($target['name'] ?? '') . '" placeholder="Начните вводить ник"><datalist id="members">' . $names . '</datalist>')
        . field('Поиск значка', '<input data-find placeholder="Например: победитель" autocomplete="off">') . '<div class="field"><div class="picks">' . $picks . '</div></div>'
        . field('За что <i>необязательно, увидит участник</i>', '<input name="note" maxlength="200">') . '<div class="send"><button class="btn">Выдать</button></div></form>';
    $list = $target ? rows('SELECT * FROM of_trophies WHERE user_id = ? AND revoked = 0 ORDER BY awarded_at DESC', array($target['id']))
        : rows('SELECT * FROM of_trophies WHERE awarded_by > 0 AND revoked = 0 ORDER BY awarded_at DESC LIMIT 60');
    users(array_merge(array_column($list, 'user_id'), array_column($list, 'awarded_by')));
    $out .= '<h2 class="group">' . ($target ? 'Достижения участника ' . e($target['name']) : 'Выданные вручную') . '</h2><section class="block table"><table><thead><tr><th>Достижение</th><th>Участник</th><th>Кто выдал</th><th>Когда</th><th></th></tr></thead><tbody>';
    foreach ($list as $r) {
        if (!isset(trophy_list()[$r['trophy']])) continue;
        $out .= '<tr><td><span class="filecell">' . trophy_img($r['trophy'], 46) . '<span>' . e(trophy_list()[$r['trophy']]['title']) . '</span></span></td><td>' . username(user((int)$r['user_id'])) . '</td><td>' . ((int)$r['awarded_by'] ? username(user((int)$r['awarded_by'])) : '<span class="sub">автоматически</span>') . '</td><td>' . date('d.m.Y', (int)$r['awarded_at']) . '</td><td>'
            . action_button('admin', array('do' => 'revoke', 'id' => $r['user_id'], 'trophy' => $r['trophy'], 'back' => $target['id'] ?? 0), 'Забрать', 'btn ghost sm danger', 'Забрать достижение? Само оно не вернётся.') . '</td></tr>';
    }
    return $out . '</tbody></table>' . ($list ? '' : '<div class="blank"><p>Пока ничего.</p></div>') . '</section>';
}

function admin_log(): string
{
    $list = rows('SELECT * FROM of_log ORDER BY id DESC LIMIT 150');
    users(array_column($list, 'user_id'));
    $out = '<section class="block table"><table><thead><tr><th>Когда</th><th>Кто</th><th>Что сделано</th></tr></thead><tbody>';
    foreach ($list as $l) $out .= '<tr><td>' . date('d.m.Y H:i', (int)$l['created_at']) . '</td><td>' . username(user((int)$l['user_id'])) . '</td><td>' . e($l['text']) . '</td></tr>';
    return $out . '</tbody></table>' . ($list ? '' : '<div class="blank"><p>Записей нет.</p></div>') . '</section>';
}
