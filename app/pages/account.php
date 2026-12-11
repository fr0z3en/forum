<?php
declare(strict_types=1);
if (!defined('ONYX')) exit;

const RENAME_DAYS = 14;

function name_error(string $name, int $except = 0): string
{
    if (!preg_match('/^[\p{L}\p{N}][\p{L}\p{N}_ .\-]{1,22}[\p{L}\p{N}_.]$/u', $name) || str_contains($name, '  '))
        return 'Ник: от 3 до 24 букв и цифр, можно пробел, точку, дефис и подчёркивание.';
    if (preg_match('/руководств|администр|модератор|^admin|^onyx|^система/iu', $name)) return 'Такой ник занят для команды проекта.';
    if (val('SELECT 1 FROM of_users WHERE name = ? AND id <> ?', array($name, $except))) return 'Этот ник уже занят.';
    return '';
}

function password_error(string $password, string $again): string
{
    if (mb_strlen($password) < 8 || strlen($password) > 72) return 'Пароль: от 8 символов (латиницей до 72).';
    if ($password !== $again) return 'Пароли не совпадают.';
    return '';
}

function raw(string $key): string
{
    return is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
}

function field(string $label, string $input): string
{
    return '<label class="field"><span>' . $label . '</span>' . $input . '</label>';
}

function auth_page(string $title, string $lead, string $error, string $form, string $below = ''): void
{
    layout($title, '<div class="auth"><div class="art"><div><h2>FORUM</h2><p>Жалобы, заявления и всё общение штата — на форуме проекта.</p></div></div><section class="card"><h1>' . $title . '</h1><p class="sub">' . $lead . '</p>'
        . ($error !== '' ? '<div class="alert bad">' . e($error) . '</div>' : '') . $form . ($below !== '' ? '<p class="below">' . $below . '</p>' : '') . '</section></div>');
}

function page_login(): void
{
    if (me()) go('./');
    $login = in('login', 100);
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!throttle('login-ip:' . client_ip(), 20, 600) || !throttle('login:' . mb_strtolower($login), 8, 600)) $error = 'Слишком много попыток. Подождите 10 минут.';
        else {
            $u = row('SELECT * FROM of_users WHERE name = ? OR email = ? LIMIT 1', array($login, $login));
            $ok = password_verify(raw('password'), $u['password'] ?? '$2y$10$8RyxtX.y/LH3Ess3hH3gtuaFJ16Ap/KdwzIWVe62YklcYjy6U/uXK');
            if (!$u || !$ok) $error = 'Неверный ник или пароль.';
            else {
                if (password_needs_rehash($u['password'], PASSWORD_DEFAULT)) update('of_users', array('password' => password_hash(raw('password'), PASSWORD_DEFAULT)), 'id = ?', array($u['id']));
                login_start((int)$u['id'], !empty($_POST['remember']));
                go('./');
            }
        }
    }
    auth_page('Вход', 'Аккаунт форума — отдельный от игрового.', $error, '<form method="post" action="' . e(url('login')) . '">' . csrf_field()
        . field('Ник или почта', '<input name="login" maxlength="100" required autocomplete="username" value="' . e($login) . '">')
        . field('Пароль', '<input type="password" name="password" maxlength="72" required autocomplete="current-password">')
        . '<label class="check"><input type="checkbox" name="remember" value="1" checked> Запомнить меня</label><button class="btn wide">Войти</button></form>',
        '<a href="' . e(url('forgot')) . '">Забыли пароль?</a> · <a href="' . e(url('register')) . '">Регистрация</a>');
}

function page_register(): void
{
    if (me()) go('./');
    if (setting('registration', '1') !== '1') { auth_page('Регистрация', 'Сейчас регистрация закрыта. Загляните позже.', '', ''); return; }
    $name = in('name', 30); $email = in('email', 100); $game = in('game_name', 40);
    $error = '';
    $stamp = time() . '.' . hash_hmac('sha256', 'form' . time(), setting('app_key'));
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        drop_unconfirmed();
        [$at, $sign] = explode('.', in('stamp', 100) . '.');
        if (in('website') !== '' || !hash_equals(hash_hmac('sha256', 'form' . $at, setting('app_key')), $sign) || time() - (int)$at < 3) $error = 'Форма отправлена слишком быстро. Попробуйте ещё раз.';
        elseif ($error = name_error($name)) {}
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Проверьте адрес почты.';
        elseif (val('SELECT 1 FROM of_users WHERE email = ?', array($email))) $error = 'Эта почта уже зарегистрирована. Восстановите пароль.';
        elseif ($error = password_error(raw('password'), raw('password2'))) {}
        elseif (empty($_POST['rules'])) $error = 'Нужно согласиться с правилами.';
        elseif (!throttle('register:' . client_ip(), 4, 3600)) $error = 'С вашего адреса уже создано несколько аккаунтов. Попробуйте позже.';
        else {
            $id = insert('of_users', array('name' => $name, 'email' => $email, 'password' => password_hash(raw('password'), PASSWORD_DEFAULT), 'game_name' => $game,
                'hue' => random_int(0, 359), 'created_at' => time(), 'last_seen' => time(), 'read_all_at' => time(), 'ip' => client_ip(), 'confirmed' => confirm_required() ? 0 : 1));
            login_start($id, true);
            $new = array('id' => $id, 'name' => $name, 'email' => $email);
            if (!confirm_required()) { welcome($new); flash('Добро пожаловать на форум, ' . $name . '!'); go('./'); }
            $failed = code_send($new, $email);
            flash($failed ?: 'Мы отправили код на ' . $email . '.', $failed ? 'bad' : 'ok');
            go(url('confirm'));
        }
    }
    $rules = forum_by_slug('rules');
    auth_page('Регистрация', 'Займёт минуту.', $error, '<form method="post" action="' . e(url('register')) . '">' . csrf_field() . '<input type="hidden" name="stamp" value="' . e($stamp) . '">'
        . '<label class="hp" aria-hidden="true">Не заполняйте<input name="website" tabindex="-1" autocomplete="off"></label>'
        . field('Ник на форуме', '<input name="name" maxlength="24" minlength="3" required autocomplete="username" value="' . e($name) . '">')
        . field('Персонаж в игре <i>необязательно</i>', '<input name="game_name" maxlength="40" placeholder="Ivan_Petrov" value="' . e($game) . '">')
        . field('Почта', '<input type="email" name="email" maxlength="100" required autocomplete="email" value="' . e($email) . '">')
        . field('Пароль', '<input type="password" name="password" minlength="8" maxlength="72" required autocomplete="new-password">')
        . field('Пароль ещё раз', '<input type="password" name="password2" minlength="8" maxlength="72" required autocomplete="new-password">')
        . '<label class="check"><input type="checkbox" name="rules" value="1" required> Я согласен с ' . ($rules ? '<a href="' . e(url('forum', array('id' => $rules['id']))) . '" target="_blank">правилами проекта</a>' : 'правилами проекта') . '</label>'
        . '<button class="btn wide">Создать аккаунт</button></form>', 'Уже есть аккаунт? <a href="' . e(url('login')) . '">Войти</a>');
}

function page_confirm(): void
{
    $u = require_login();
    $code = pending_code((int)$u['id']);
    if (confirmed($u) && !$code) go('./');
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $do = in('do', 10);
        if ($do === 'check') {
            if (!throttle('confirm:' . $u['id'], 20, 600)) $error = 'Слишком много попыток. Подождите 10 минут.';
            elseif (!($error = code_accept($u, preg_replace('/\D/', '', in('code', 20))))) { flash('Почта подтверждена.'); go('./'); }
        } elseif ($do === 'cancel' && confirmed($u)) {
            q('DELETE FROM of_codes WHERE user_id = ?', array($u['id']));
            go(url('settings'));
        } else {
            $email = in('email', 100) ?: ($code['email'] ?? $u['email']);
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Проверьте адрес почты.';
            elseif (val('SELECT 1 FROM of_users WHERE email = ? AND id <> ?', array($email, $u['id']))) $error = 'Эта почта уже занята другим аккаунтом.';
            elseif (!($error = code_send($u, $email))) {
                if (!confirmed($u)) update('of_users', array('email' => $email), 'id = ?', array($u['id']));
                flash('Новый код отправлен на ' . $email . '.');
                go(url('confirm'));
            }
        }
        $code = pending_code((int)$u['id']);
    }
    $to = $code['email'] ?? $u['email'];
    $hidden = fn(string $do) => csrf_field() . '<input type="hidden" name="do" value="' . $do . '">';
    $action = e(url('confirm'));
    layout('Подтверждение почты', '<div class="card narrow confirm"><h1>Подтверждение почты</h1><p class="sub">Код отправлен на <b>' . e($to) . '</b>. Он действует ' . CODE_MINUTES . ' минут. Если письма нет, проверьте папку «Спам».</p>'
        . ($error !== '' ? '<div class="alert bad">' . e($error) . '</div>' : '')
        . '<form method="post" action="' . $action . '">' . $hidden('check') . field('Код из письма', '<input name="code" class="code-input" inputmode="numeric" autocomplete="one-time-code" maxlength="10" placeholder="000000" required autofocus>') . '<button class="btn wide">Подтвердить</button></form>'
        . '<details><summary>Не пришло письмо или ошибка в адресе</summary><form method="post" action="' . $action . '">' . $hidden('resend') . field('Почта', '<input type="email" name="email" maxlength="100" required value="' . e($to) . '">') . '<button class="btn ghost wide">Отправить новый код</button></form></details>'
        . (confirmed($u) ? '<form method="post" action="' . $action . '" class="below">' . $hidden('cancel') . '<button class="link">Не менять почту</button></form>' : '') . '</div>', array('nav' => 'confirm'));
}

function page_logout(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail(404);
    login_end();
    go('./');
}

function page_forgot(): void
{
    $sent = false; $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $email = in('email', 100);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Проверьте адрес почты.';
        elseif (!throttle('forgot-ip:' . client_ip(), 5, 3600)) $error = 'Слишком много запросов. Попробуйте через час.';
        else {
            $u = row('SELECT * FROM of_users WHERE email = ?', array($email));
            if ($u && throttle('forgot:' . $u['id'], 3, 3600)) {
                $token = bin2hex(random_bytes(32));
                q('DELETE FROM of_tokens WHERE user_id = ? OR expires < ?', array($u['id'], time()));
                insert('of_tokens', array('hash' => hash('sha256', $token), 'user_id' => $u['id'], 'expires' => time() + 3600));
                [$text, $html] = letter('Восстановление пароля', array("Здравствуйте, {$u['name']}!", 'Чтобы задать новый пароль, нажмите кнопку. Ссылка действует 1 час.'), '',
                    array('Задать новый пароль', forum_address(array('p' => 'reset', 'token' => $token))), 'Если вы этого не запрашивали, просто не открывайте ссылку.');
                send_mail($u['email'], 'Восстановление пароля на FORUM', $text, $html);
            }
            $sent = true;
        }
    }
    auth_page('Восстановление пароля', $sent ? 'Если такая почта есть на форуме, мы отправили на неё ссылку. Проверьте и папку «Спам».' : 'Укажите почту аккаунта — пришлём ссылку.', $error,
        $sent ? '' : '<form method="post" action="' . e(url('forgot')) . '">' . csrf_field() . field('Почта', '<input type="email" name="email" maxlength="100" required>') . '<button class="btn wide">Отправить ссылку</button></form>',
        '<a href="' . e(url('login')) . '">Вернуться ко входу</a>');
}

function page_reset(): void
{
    $token = $_SERVER['REQUEST_METHOD'] === 'POST' ? in('token', 80) : get('token', 80);
    $t = row('SELECT * FROM of_tokens WHERE hash = ? AND expires > ?', array(hash('sha256', $token), time()));
    if (!$t) { auth_page('Ссылка не действует', 'Она устарела или уже использована.', '', '<a class="btn wide" href="' . e(url('forgot')) . '">Получить новую</a>'); return; }
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !($error = password_error(raw('password'), raw('password2')))) {
        update('of_users', array('password' => password_hash(raw('password'), PASSWORD_DEFAULT), 'confirmed' => 1), 'id = ?', array($t['user_id']));
        q('DELETE FROM of_codes WHERE user_id = ?', array($t['user_id']));
        q('DELETE FROM of_tokens WHERE user_id = ?', array($t['user_id']));
        q('DELETE FROM of_sessions WHERE user_id = ?', array($t['user_id']));
        flash('Пароль изменён. Войдите с новым паролем.');
        go(url('login'));
    }
    auth_page('Новый пароль', 'Придумайте пароль, который больше нигде не используете.', $error, '<form method="post" action="' . e(url('reset')) . '">' . csrf_field() . '<input type="hidden" name="token" value="' . e($token) . '">'
        . field('Новый пароль', '<input type="password" name="password" minlength="8" maxlength="72" required autocomplete="new-password">')
        . field('Ещё раз', '<input type="password" name="password2" minlength="8" maxlength="72" required autocomplete="new-password">') . '<button class="btn wide">Сохранить</button></form>');
}

function bg_url(array $u): string
{
    return (int)($u['bg'] ?? 0) ? 'media/b/' . (int)$u['id'] . '.jpg?v=' . (int)$u['bg'] : '';
}

function cover_style(array $u): string
{
    if ((int)$u['cover']) return "background-image:url('media/c/" . (int)$u['id'] . '.jpg?v=' . (int)$u['cover'] . "')";
    $h = (int)$u['hue'];
    return "background-image:radial-gradient(640px 260px at 18% 10%,hsl($h,70%,42%),transparent),linear-gradient(120deg,hsl(" . (($h + 35) % 360) . ',45%,17%),#13101d)';
}

function page_settings(): void
{
    $u = require_login();
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (is_banned()) fail(403, 'Аккаунт заблокирован: профиль менять нельзя.');
        $do = in('do', 20);
        if ($do !== 'security' && !confirmed($u)) fail(403, 'Сначала подтвердите почту.');
        if ($do === 'mail') {
            update('of_users', array('mail_replies' => empty($_POST['mail_replies']) ? 0 : 1, 'mail_status' => empty($_POST['mail_status']) ? 0 : 1), 'id = ?', array($u['id']));
        } elseif ($do === 'pictures') {
            $data = array('hue' => max(0, min(359, pnum('hue'))));
            foreach (array('avatar' => array('a', 320, 320, true), 'cover' => array('c', 1500, 380, true), 'bg' => array('b', 2560, 1440, false)) as $key => [$dir, $w, $h, $crop]) {
                $target = ROOT . "/media/$dir/" . (int)$u['id'] . '.jpg';
                if (!empty($_FILES[$key]['name'])) {
                    if (!throttle('picture:' . uid(), 20, 3600)) $error = 'Слишком много загрузок, попробуйте через час.';
                    elseif (!($error = upload_image($_FILES[$key], $target, $w, $h, $crop))) $data[$key] = time();
                } elseif (!empty($_POST["remove_$key"])) { @unlink($target); $data[$key] = 0; }
                if ($error) break;
            }
            update('of_users', $data, 'id = ?', array($u['id']));
        } elseif ($do === 'profile') {
            $data = array('game_name' => in('game_name', 40), 'about' => in('about', 500), 'signature' => in('signature', 300), 'wall_closed' => empty($_POST['wall_closed']) ? 0 : 1);
            $birthday = in('birthday', 5);
            if ($u['birthday'] === '' && $birthday !== '') {
                if (preg_match('/^(\d{1,2})\.(\d{1,2})$/', $birthday, $m) && checkdate((int)$m[2], (int)$m[1], 2000)) $data['birthday'] = sprintf('%02d-%02d', $m[2], $m[1]);
                else $error = 'День рождения напишите так: 07.03';
            }
            if (in_array(in('first_role', 12), user_roles($u), true)) $data['first_role'] = in('first_role', 12);
            if (!$error) update('of_users', $data, 'id = ?', array($u['id']));
        } elseif ($do === 'name') {
            $name = in('name', 30);
            $next = (int)$u['renamed_at'] + RENAME_DAYS * 86400;
            if (!is_team() && $u['renamed_at'] && $next > time()) $error = 'Ник можно менять раз в ' . RENAME_DAYS . ' дней. Следующая смена — ' . date('d.m.Y H:i', $next) . '.';
            elseif ($name !== $u['name'] && !($error = is_team() && !val('SELECT 1 FROM of_users WHERE name = ? AND id <> ?', array($name, $u['id'])) && preg_match('/^[\p{L}\p{N}][\p{L}\p{N}_ .\-]{1,22}[\p{L}\p{N}_.]$/u', $name) ? '' : name_error($name, (int)$u['id'])))
                update('of_users', array('name' => $name, 'renamed_at' => time()), 'id = ?', array($u['id']));
        } elseif ($do === 'security') {
            $email = in('email', 100);
            if (!throttle('security:' . uid(), 10, 600)) $error = 'Слишком много попыток. Подождите 10 минут.';
            elseif (!password_verify(raw('current'), $u['password'])) $error = 'Текущий пароль неверный.';
            elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Проверьте адрес почты.';
            elseif (val('SELECT 1 FROM of_users WHERE email = ? AND id <> ?', array($email, $u['id']))) $error = 'Эта почта уже занята.';
            elseif (raw('password') !== '' && ($error = password_error(raw('password'), raw('password2')))) {}
            else {
                $data = array();
                $changed = mb_strtolower($email) !== mb_strtolower($u['email']);
                if ($changed && !confirm_required()) $data['email'] = $email;
                if (raw('password') !== '') $data['password'] = password_hash(raw('password'), PASSWORD_DEFAULT);
                if ($data) update('of_users', $data, 'id = ?', array($u['id']));
                if (raw('password') !== '') { q('DELETE FROM of_sessions WHERE user_id = ?', array($u['id'])); login_start((int)$u['id'], true); }
                if ($changed && confirm_required() && !($error = code_send($u, $email))) {
                    if (!confirmed($u)) update('of_users', array('email' => $email), 'id = ?', array($u['id']));
                    flash('Введите код, отправленный на ' . $email . '. До этого почта не изменится.', 'info');
                    go(url('confirm'));
                }
            }
        } else fail(404);
        if (!$error) { trophy_check(uid()); flash('Изменения сохранены.'); go(url('settings')); }
    }

    $head = fn(string $do, string $title, bool $files = false) => '<form method="post" action="' . e(url('settings')) . '" class="card form"' . ($files ? ' enctype="multipart/form-data"' : '') . '>' . csrf_field() . '<input type="hidden" name="do" value="' . $do . '"><h2>' . $title . '</h2>';
    $save = '<div class="send"><button class="btn">Сохранить</button></div></form>';
    $options = '';
    foreach (user_roles($u) as $key) $options .= '<option value="' . $key . '">' . e(roles()[$key]['name']) . '</option>';

    $content = $head('pictures', 'Аватар, обложка и фон', true) . '<div class="cover mini" style="' . cover_style($u) . '">' . avatar($u, 'xl', false) . '</div>'
        . field('Аватар (квадрат, от 128×128)', '<input type="file" name="avatar" accept="image/png,image/jpeg,image/webp,image/gif">') . ($u['avatar'] ? '<label class="check"><input type="checkbox" name="remove_avatar" value="1"> Убрать аватар</label>' : '')
        . field('Обложка профиля (лучше 1500×380)', '<input type="file" name="cover" accept="image/png,image/jpeg,image/webp,image/gif">') . ($u['cover'] ? '<label class="check"><input type="checkbox" name="remove_cover" value="1"> Убрать обложку</label>' : '')
        . field('Фон страницы профиля <i>виден всем, кто открывает ваш профиль; лучше 1920×1080, до 6 МБ</i>', '<input type="file" name="bg" accept="image/png,image/jpeg,image/webp,image/gif">')
        . (bg_url($u) !== '' ? '<div class="cover mini" style="background-image:url(\'' . bg_url($u) . '\')"></div><label class="check"><input type="checkbox" name="remove_bg" value="1"> Убрать фон</label>' : '')
        . field('Цвет профиля, когда нет картинок', '<input type="range" name="hue" min="0" max="359" value="' . (int)$u['hue'] . '" class="hue">') . $save
        . $head('profile', 'О себе') . field('Персонаж в игре', '<input name="game_name" maxlength="40" placeholder="Ivan_Petrov" value="' . e($u['game_name']) . '">')
        . field('О себе', '<textarea name="about" rows="3" maxlength="500">' . e($u['about']) . '</textarea>')
        . field('Подпись под сообщениями', '<textarea name="signature" rows="2" maxlength="300">' . e($u['signature']) . '</textarea>')
        . field('День рождения <i>' . ($u['birthday'] !== '' ? 'изменить может только администрация' : 'день и месяц, один раз') . '</i>', $u['birthday'] !== '' ? '<input value="' . substr($u['birthday'], 3) . '.' . substr($u['birthday'], 0, 2) . '" disabled>' : '<input name="birthday" maxlength="5" placeholder="07.03">')
        . '<label class="check"><input type="checkbox" name="wall_closed" value="1"' . ($u['wall_closed'] ? ' checked' : '') . '> Писать на моей стене могу только я</label>'
        . (count(user_roles($u)) > 1 ? field('Какую роль показывать первой', '<select name="first_role">' . $options . '</select>') : '') . $save
        . $head('mail', 'Письма на почту') . '<label class="check"><input type="checkbox" name="mail_replies" value="1"' . ($u['mail_replies'] ? ' checked' : '') . '> Ответы в моих темах и цитаты</label>'
        . '<label class="check"><input type="checkbox" name="mail_status" value="1"' . ($u['mail_status'] ? ' checked' : '') . '> Решения по моим жалобам и заявлениям</label>' . $save
        . $head('name', 'Ник') . field('Ник на форуме (менять можно раз в ' . RENAME_DAYS . ' дней)', '<input name="name" maxlength="24" required value="' . e($u['name']) . '">') . $save
        . $head('security', 'Почта и пароль') . field('Почта', '<input type="email" name="email" maxlength="100" required value="' . e($u['email']) . '">')
        . field('Новый пароль <i>если меняете</i>', '<input type="password" name="password" maxlength="72" autocomplete="new-password">') . field('Новый пароль ещё раз', '<input type="password" name="password2" maxlength="72" autocomplete="new-password">')
        . field('Текущий пароль', '<input type="password" name="current" maxlength="72" required autocomplete="current-password">') . $save;

    layout('Настройки', crumbs(array(array('Настройки', null))) . '<div class="pagehead"><div><h1>Настройки профиля</h1></div></div>' . ($error ? '<div class="alert bad">' . e($error) . '</div>' : '') . '<div class="column">' . $content . '</div>');
}

function page_alerts(): void
{
    require_login();
    $list = rows('SELECT a.*, t.title FROM of_alerts a LEFT JOIN of_threads t ON t.id = a.thread_id WHERE a.user_id = ' . uid() . ' AND (a.thread_id = 0 OR (t.deleted = 0 AND ' . visible_sql() . ')) ORDER BY a.id DESC LIMIT 60');
    users(array_merge(array_column($list, 'from_id'), array_column($list, 'post_id')));
    $content = '';
    foreach ($list as $a) {
        $from = user((int)$a['from_id']);
        $title = (string)$a['title'];
        if ((int)$a['thread_id']) {
            $href = $a['post_id'] ? url('post', array('id' => $a['post_id'])) : url('thread', array('id' => $a['thread_id']));
            $text = match ($a['kind']) {
                'reply' => 'ответил(а) в вашей теме', 'quote' => 'процитировал(а) вас в теме', 'like' => 'оценил(а) ваше сообщение в теме',
                'status' => 'изменил(а) статус на «' . $a['text'] . '» в вашей теме', default => 'отметил(а) вас в теме',
            };
            $line = username($from) . ' ' . e($text) . ' <a href="' . e($href) . '">' . e($title) . '</a>';
        } elseif ($a['kind'] === 'trophy') {
            $given = (int)$a['from_id'] !== uid() ? username($from) . ' выдал(а) вам достижение' : 'Новое достижение';
            $line = $given . ' <a href="' . e(url('profile', array('id' => uid(), 'tab' => 'trophies'))) . '">' . e($a['text']) . '</a>';
        } else {
            [$text, $href] = match ($a['kind']) {
                'follow' => array('подписался(ась) на вас', url('profile', array('id' => $a['from_id']))),
                'wall' => array('написал(а) на вашей стене', url('profile', array('id' => $a['post_id']))),
                'comment' => array('прокомментировал(а) запись на стене', url('profile', array('id' => $a['post_id']))),
                'wallreact' => array('оценил(а) вашу запись на стене', url('profile', array('id' => $a['post_id']))),
                'warn' => array('выдал(а) вам предупреждение: ' . $a['text'], url('profile', array('id' => uid(), 'tab' => 'warns'))),
                default => array('отметил(а) вас', url('profile', array('id' => uid()))),
            };
            $line = username($from) . ' <a href="' . e($href) . '">' . e($text) . '</a>';
        }
        $content .= '<div class="alertrow' . ($a['seen'] ? '' : ' new') . '">' . avatar($from) . '<div><div>' . $line . '</div><div class="sub">' . when((int)$a['created_at']) . '</div></div></div>';
    }
    update('of_alerts', array('seen' => 1), 'user_id = ?', array(uid()));
    layout('Уведомления', crumbs(array(array('Уведомления', null))) . '<div class="pagehead"><div><h1>Уведомления</h1></div></div><section class="block list">' . ($content ?: '<div class="blank">' . icon('bell') . '<p>Пока ничего нового.</p></div>') . '</section>');
}
