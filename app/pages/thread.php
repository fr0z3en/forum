<?php
declare(strict_types=1);
if (!defined('ONYX')) exit;

const PER_PAGE = 15;

function thread_load(int $id): array
{
    $t = row('SELECT t.* FROM of_threads t WHERE t.id = ? AND ' . visible_sql(), array($id));
    if (!$t) fail(404);
    return array($t, forums()[$t['forum_id']]);
}

function post_load(int $id): array
{
    $p = row('SELECT * FROM of_posts WHERE id = ?', array($id));
    if (!$p) fail(404);
    [$t, $f] = thread_load((int)$p['thread_id']);
    if ($p['deleted'] && level($f) < 3) fail(404);
    return array($p, $t, $f);
}

function post_page(array $t, int $post_id, bool $mod): int
{
    $before = (int)val('SELECT COUNT(*) FROM of_posts WHERE thread_id = ? AND id < ?' . ($mod ? '' : ' AND deleted = 0'), array($t['id'], $post_id));
    return intdiv($before, PER_PAGE) + 1;
}

function post_url(array $t, int $post_id, bool $mod): string
{
    $page = post_page($t, $post_id, $mod);
    return url('thread', array('id' => $t['id']) + ($page > 1 ? array('page' => $page) : array()), 'post-' . $post_id);
}

function page_post(): void
{
    [$p, $t, $f] = post_load(num('id'));
    go(post_url($t, (int)$p['id'], level($f) >= 3));
}

function thread_recount(int $id): void
{
    $last = row('SELECT id, user_id, created_at FROM of_posts WHERE thread_id = ? AND deleted = 0 ORDER BY id DESC LIMIT 1', array($id));
    if (!$last) return;
    $replies = max(0, (int)val('SELECT COUNT(*) FROM of_posts WHERE thread_id = ? AND deleted = 0', array($id)) - 1);
    update('of_threads', array('replies' => $replies, 'last_post_id' => $last['id'], 'last_user_id' => $last['user_id'], 'last_post_at' => $last['created_at']), 'id = ?', array($id));
}

function users_recount(array $ids): void
{
    foreach (array_unique(array_map('intval', $ids)) as $id) {
        q('UPDATE of_users SET posts = (SELECT COUNT(*) FROM of_posts p JOIN of_threads t ON t.id = p.thread_id WHERE p.user_id = ? AND p.deleted = 0 AND t.deleted = 0) WHERE id = ?', array($id, $id));
    }
}

function mark_read(int $thread_id, int $post_id): void
{
    if (me()) q('INSERT INTO of_reads (user_id, thread_id, post_id) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE post_id = GREATEST(post_id, CAST(? AS UNSIGNED))', array(uid(), $thread_id, $post_id, $post_id));
}

function alert_user(int $to, string $kind, array $t, array $f, int $post_id = 0, string $text = ''): void
{
    if ($to === uid() || !($u = user($to))) return;
    $level = level_of($f, $u);
    if ($level < 1 || ($f['own_only'] && $level < 3 && (int)$t['user_id'] !== $to)) return;
    $waiting = val('SELECT 1 FROM of_alerts WHERE user_id = ? AND kind = ? AND thread_id = ? AND seen = 0', array($to, $kind, $t['id']));
    if ($kind === 'status' || (!$waiting && in_array($kind, array('reply', 'quote'), true))) notice_mail($u, $kind, $t, $post_id, $text);
    q('DELETE FROM of_alerts WHERE user_id = ? AND kind = ? AND from_id = ? AND thread_id = ? AND seen = 0 AND (kind <> ? OR post_id = ?)', array($to, $kind, uid(), $t['id'], 'like', $post_id));
    insert('of_alerts', array('user_id' => $to, 'kind' => $kind, 'from_id' => uid(), 'thread_id' => $t['id'], 'post_id' => $post_id, 'text' => $text, 'created_at' => time()));
}

function log_action(string $text): void
{
    insert('of_log', array('user_id' => uid(), 'text' => mb_substr($text, 0, 300), 'created_at' => time()));
}

function write_limit(): void
{
    if (is_team()) return;
    if (!throttle('write:' . uid(), 4, 60) || !throttle('write-hour:' . uid(), 40, 3600)) fail(429, 'Вы пишете слишком часто. Подождите минуту: текст сохранён в черновике.');
}

function add_post(array $t, array $f, string $body): int
{
    $id = insert('of_posts', array('thread_id' => $t['id'], 'user_id' => uid(), 'body' => $body, 'created_at' => time(), 'ip' => client_ip()));
    thread_recount((int)$t['id']);
    users_recount(array(uid()));
    mark_read((int)$t['id'], $id);
    $told = array();
    if (preg_match_all('/\[quote[^\]]*?post=["\']?(\d{1,9})/iu', $body, $m)) {
        foreach (array_slice(array_unique($m[1]), 0, 10) as $quoted) {
            $author = (int)val('SELECT user_id FROM of_posts WHERE id = ? AND thread_id = ?', array((int)$quoted, $t['id']));
            if ($author && !isset($told[$author])) { alert_user($author, 'quote', $t, $f, $id); $told[$author] = true; }
        }
    }
    if (!isset($told[(int)$t['user_id']])) alert_user((int)$t['user_id'], 'reply', $t, $f, $id);
    trophy_check(uid());
    return $id;
}

function mini_trophies(array $u, array $have): string
{
    if (!$have) return '';
    $keys = array_slice(showcase_of($u, $have), 0, 5);
    $out = '';
    foreach ($keys as $key) $out .= '<span class="tro" data-tip="' . e(trophy_list()[$key]['title']) . '">' . trophy_img($key, 29) . '</span>';
    if (count($have) > count($keys)) $out .= '<a class="plus" href="' . e(url('profile', array('id' => $u['id'], 'tab' => 'trophies'))) . '">+' . (count($have) - count($keys)) . '</a>';
    return '<div class="mini">' . $out . '</div>';
}

function page_thread(): void
{
    [$t, $f] = thread_load(num('id'));
    $level = level($f);
    $mod = $level >= 3;
    $where = 'thread_id = ?' . ($mod ? '' : ' AND deleted = 0');
    $total = (int)val("SELECT COUNT(*) FROM of_posts WHERE $where", array($t['id']));
    $pages = max(1, (int)ceil($total / PER_PAGE));
    $page = max(1, min($pages, num('page') ?: 1));
    $posts = rows("SELECT * FROM of_posts WHERE $where ORDER BY id LIMIT " . PER_PAGE . ' OFFSET ' . (($page - 1) * PER_PAGE), array($t['id']));
    if ($page === 1 && (int)$t['user_id'] !== uid()) q('UPDATE of_threads SET views = views + 1 WHERE id = ?', array($t['id']));
    if ($posts) mark_read((int)$t['id'], (int)end($posts)['id']);
    if (me()) q('UPDATE of_alerts SET seen = 1 WHERE user_id = ? AND thread_id = ?', array(uid(), $t['id']));
    users(array_column($posts, 'user_id'));

    $ids = implode(',', array_map('intval', array_column($posts, 'id'))) ?: '0';
    $reactions = reactions_for('of_likes', 'post_id', array_column($posts, 'id'));
    $writers = implode(',', array_unique(array_map('intval', array_column($posts, 'user_id')))) ?: '0';
    $owned = trophies_for(array_column($posts, 'user_id'));
    $fans = array_column(rows("SELECT user_id, COUNT(*) AS n FROM of_follows WHERE user_id IN ($writers) GROUP BY user_id"), 'n', 'user_id');
    $first_id = (int)val('SELECT MIN(id) FROM of_posts WHERE thread_id = ?', array($t['id']));
    $can_reply = $level >= 2 && (!$t['locked'] || $mod) && !$t['deleted'];

    $content = '';
    $n = ($page - 1) * PER_PAGE;
    foreach ($posts as $p) {
        $n++;
        $u = user((int)$p['user_id']);
        $side = '<div class="author">' . avatar($u, 'xl') . '<div class="who">' . username($u)
            . ($u && $u['game_name'] !== '' ? '<div class="game">' . e($u['game_name']) . '</div>' : '') . '</div>' . ($u ? banners($u) . mini_trophies($u, $owned[(int)$u['id']] ?? array()) : '')
            . ($u ? '<dl><dt>Регистрация</dt><dd>' . date('d.m.Y', (int)$u['created_at']) . '</dd><dt>Сообщения</dt><dd>' . short((int)$u['posts']) . '</dd><dt>Реакции</dt><dd>' . short((int)$u['likes']) . '</dd><dt>Подписчики</dt><dd>' . short((int)($fans[$u['id']] ?? 0)) . '</dd></dl>' : '') . '</div>';
        $edited = '';
        if ($p['edited_at']) {
            $by = (int)$p['edited_by'] !== (int)$p['user_id'] ? ' (' . e(user((int)$p['edited_by'])['name'] ?? '?') . ')' : '';
            $edited = '<div class="edited">Изменено ' . when((int)$p['edited_at']) . $by . ($mod ? ' · <a href="' . e(url('edit', array('id' => $p['id'], 'history' => 1))) . '">история</a>' : '') . '</div>';
        }
        $actions = '';
        $liked = reaction_bar($reactions[$p['id']] ?? array(), me() && confirmed() && !is_banned() && !$p['deleted'] && (int)$p['user_id'] !== uid(), 'act', array('do' => 'react', 'post' => $p['id']));
        if ($can_reply && !$p['deleted']) {
            $quote = preg_replace('/\[quote[^\]]*\].*?\[\/quote\]\n?/isu', '', $p['body']) ?? $p['body'];
            $actions .= '<button type="button" class="link" data-quote="' . e('[quote="' . str_replace(array('"', '[', ']'), '', $u['name'] ?? '?') . '" post=' . $p['id'] . ']' . trim(mb_substr($quote, 0, 800)) . "[/quote]\n") . '">' . icon('quote') . ' Цитата</button>';
        }
        $own = (int)$p['user_id'] === uid() && $level >= 2 && !$t['locked'] && !$p['deleted'];
        if ($own || $mod) $actions .= '<a class="link" href="' . e(url('edit', array('id' => $p['id']))) . '">' . icon('edit') . ' Изменить</a>';
        if ($mod && (int)$p['id'] !== $first_id) {
            $actions .= $p['deleted'] ? action_button('act', array('do' => 'restore', 'post' => $p['id']), 'Восстановить', 'link')
                : action_button('act', array('do' => 'delete', 'post' => $p['id']), icon('trash') . ' Удалить', 'link', 'Удалить это сообщение?');
        }
        $signature = $u && $u['signature'] !== '' ? '<div class="signature body">' . bb($u['signature']) . '</div>' : '';
        $content .= '<article class="post' . ($p['deleted'] ? ' removed' : '') . '" id="post-' . $p['id'] . '">' . $side . '<div class="content"><div class="meta">' . when((int)$p['created_at'])
            . ($p['deleted'] ? ' <span class="badge s-no">Удалено</span>' : '') . ((int)$p['id'] === $first_id ? '' : '') . '<a href="' . e(url('post', array('id' => $p['id']))) . '" data-copy="' . e(forum_address(array('p' => 'post', 'id' => $p['id']))) . '" title="Скопировать ссылку на сообщение">#' . $n . '</a></div>'
            . '<div class="body">' . bb($p['body']) . '</div>' . $edited . $signature . $liked . '<div class="actions">' . $actions . '</div></div></article>';
    }

    $bar = '';
    if ($mod) {
        if ($f['queue']) {
            $bar .= '<div class="set"><span>Решение:</span>';
            foreach (statuses() as $key => $label) $bar .= action_button('act', array('do' => 'status', 'thread' => $t['id'], 'status' => $key), $label, 'chip s-' . $key . ($t['status'] === $key ? ' on' : ''));
            $bar .= '</div>';
        }
        $targets = '';
        foreach (tree() as $category) {
            $options = '';
            foreach ($category['forums'] as $id => $other) if ($id !== (int)$t['forum_id'] && level($other) >= 3) $options .= '<option value="' . $id . '">' . e($other['title']) . '</option>';
            if ($options !== '') $targets .= '<optgroup label="' . e($category['title']) . '">' . $options . '</optgroup>';
        }
        $bar .= '<div class="set">' . action_button('act', array('do' => 'pin', 'thread' => $t['id']), icon('pin') . ($t['pinned'] ? ' Открепить' : ' Закрепить'))
            . action_button('act', array('do' => 'lock', 'thread' => $t['id']), icon($t['locked'] ? 'unlock' : 'lock') . ($t['locked'] ? ' Открыть' : ' Закрыть'))
            . ($targets !== '' ? '<form method="post" action="' . e(url('act')) . '" class="inline move">' . csrf_field() . '<input type="hidden" name="do" value="move"><input type="hidden" name="thread" value="' . $t['id'] . '"><select name="forum" aria-label="Раздел" required><option value="">Перенести в…</option>' . $targets . '</select><button class="btn ghost sm">ОК</button></form>' : '')
            . ($t['deleted'] ? action_button('act', array('do' => 'restore_thread', 'thread' => $t['id']), 'Восстановить тему')
                : action_button('act', array('do' => 'delete_thread', 'thread' => $t['id']), icon('trash') . ' Удалить тему', 'btn ghost sm danger', 'Удалить всю тему? Её можно будет восстановить.')) . '</div>';
        $bar = '<div class="modbar">' . $bar . '</div>';
    }

    $reply = '';
    if ($can_reply) {
        $reply = '<form method="post" action="' . e(url('compose')) . '" class="reply card" id="reply" data-draft="reply-' . $t['id'] . '">' . csrf_field() . '<input type="hidden" name="thread" value="' . $t['id'] . '">'
            . ($t['locked'] ? '<div class="alert warn">Тема закрыта: писать в неё может только команда.</div>' : '') . '<div class="replyrow">' . avatar(me(), 'l') . '<div>' . editor('message', '') . '<div class="send"><button class="btn">Ответить</button></div></div></div></form>';
    } elseif ($t['locked']) $reply = '<div class="alert warn">' . icon('lock') . ' Тема закрыта.</div>';
    elseif (!me()) $reply = '<div class="alert info">Чтобы ответить, <a href="' . e(url('login')) . '">войдите</a> или <a href="' . e(url('register')) . '">зарегистрируйтесь</a>.</div>';

    $author = user((int)$t['user_id']);
    $head = '<div class="threadhead">' . status_badge($t['status']) . ($t['deleted'] ? '<span class="badge s-no">Тема удалена</span>' : '') . '<h1>' . e($t['title']) . '</h1><p>' . username($author) . ' · ' . when((int)$t['created_at']) . ' · ' . plural((int)$t['views'], 'просмотр', 'просмотра', 'просмотров')
        . ' · <button type="button" class="link copy" data-copy="' . e(forum_address(array('p' => 'thread', 'id' => $t['id']))) . '">' . icon('link') . ' Скопировать ссылку</button></p></div>';
    $pager = pager($page, $pages, 'thread', array('id' => $t['id']));
    layout($t['title'], crumbs(array(array($f['title'], url('forum', array('id' => $f['id']))), array($t['title'], null))) . $head . $bar . $pager . $content . $pager . $reply,
        array('nav' => in_array($f['slug'], array('rules', 'players'), true) ? $f['slug'] : ''));
}

function page_compose(): void
{
    require_login();
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && pnum('thread')) {
        [$t, $f] = thread_load(pnum('thread'));
        $level = level($f);
        if ($level < 2 || $t['deleted'] || ($t['locked'] && $level < 3)) fail(403, 'В эту тему сейчас нельзя писать.');
        $body = in('message', 20000);
        if (mb_strlen($body) < 2) { flash('Напишите сообщение.', 'bad'); go(url('thread', array('id' => $t['id']), 'reply')); }
        write_limit();
        $id = add_post($t, $f, $body);
        cookie_draft_done('reply-' . $t['id']);
        go(post_url($t, $id, $level >= 3));
    }

    $id = $_SERVER['REQUEST_METHOD'] === 'POST' ? pnum('forum') : num('forum');
    $f = forums()[$id] ?? null;
    if (!$f) fail(404);
    if (level($f) < 2) fail(403, 'В этом разделе вы не можете создавать темы.');
    $fields = form_fields($f['form']);
    $error = '';
    $title = in('title', 120);
    $message = in('message', 20000);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $body = '';
        foreach ($fields as $i => $field) {
            $value = in("f$i", $field['long'] ? 4000 : 200);
            if ($value === '') { if (!$field['optional']) $error = 'Заполните поле «' . $field['label'] . '».'; continue; }
            $body .= '[b]' . $field['label'] . ':[/b]' . ($field['long'] ? "\n" : ' ') . $value . ($field['long'] ? "\n" : '') . "\n";
        }
        $body = trim($body . ($message !== '' ? "\n" . $message : ''));
        if (mb_strlen($title) < 3) $error = 'Название темы: хотя бы 3 символа.';
        elseif ($error === '' && mb_strlen($body) < 2) $error = 'Напишите сообщение.';
        if ($error === '') {
            write_limit();
            $thread_id = insert('of_threads', array('forum_id' => $id, 'user_id' => uid(), 'title' => $title, 'status' => $f['queue'] ? 'wait' : '', 'created_at' => time(), 'last_post_at' => time()));
            add_post(array('id' => $thread_id, 'user_id' => uid(), 'title' => $title), $f, mb_substr($body, 0, 30000));
            cookie_draft_done('new-' . $id);
            go(url('thread', array('id' => $thread_id)));
        }
    }

    $inputs = '';
    foreach ($fields as $i => $field) {
        $value = e(in("f$i", 4000));
        $required = $field['optional'] ? '' : ' required';
        $inputs .= '<label class="field"><span>' . e($field['label']) . ($field['optional'] ? ' <i>необязательно</i>' : '') . '</span>'
            . ($field['long'] ? "<textarea name=\"f$i\" rows=\"4\" maxlength=\"4000\"$required>$value</textarea>" : "<input name=\"f$i\" maxlength=\"200\" value=\"$value\"$required>") . '</label>';
    }
    $hint = $f['slug'] === 'players' ? 'Ник_нарушителя | что нарушил' : 'Коротко о чём тема';
    $content = crumbs(array(array($f['title'], url('forum', array('id' => $id))), array('Новая тема', null)))
        . '<div class="pagehead"><div class="nicon">' . icon($f['icon']) . '</div><div><h1>Новая тема</h1><p>' . e($f['title']) . '</p></div></div>'
        . ($error !== '' ? '<div class="alert bad">' . e($error) . '</div>' : '')
        . ($f['rules'] !== '' ? '<div class="alert info body"><strong>Как оформить тему.</strong> ' . bb($f['rules']) . '</div>' : '')
        . (($pinned = (int)val('SELECT id FROM of_threads WHERE forum_id = ? AND announce = 1 AND deleted = 0 ORDER BY id LIMIT 1', array($id))) ? '<div class="alert warn">Перед созданием темы прочитайте <a href="' . e(url('thread', array('id' => $pinned))) . '" target="_blank">правила раздела</a>.</div>' : '')
        . '<form method="post" action="' . e(url('compose', array('forum' => $id))) . '" class="card form" data-draft="new-' . $id . '">' . csrf_field() . '<input type="hidden" name="forum" value="' . $id . '">'
        . '<label class="field"><span>Название темы</span><input name="title" maxlength="120" minlength="3" required value="' . e($title) . '" placeholder="' . $hint . '"></label>' . $inputs
        . '<div class="field"><span>' . ($fields ? 'Дополнительно: подробности и скриншоты <i>необязательно</i>' : 'Сообщение') . '</span>' . editor('message', $message, 'Напишите сообщение…', !$fields, $fields ? 5 : 12) . '</div>'
        . '<div class="send"><button class="btn">Опубликовать</button></div></form>';
    layout('Новая тема', $content);
}

function cookie_draft_done(string $key): void
{
    setcookie('onyxd', $key, array('expires' => time() + 60, 'path' => '/', 'secure' => is_https(), 'httponly' => false, 'samesite' => 'Lax'));
}

function page_edit(): void
{
    require_login();
    [$p, $t, $f] = post_load($_SERVER['REQUEST_METHOD'] === 'POST' ? pnum('post') : num('id'));
    $level = level($f);
    $mod = $level >= 3;
    if (!$mod && ((int)$p['user_id'] !== uid() || $level < 2 || $t['locked'] || $p['deleted'] || $t['deleted'])) fail(403, 'Это сообщение вы изменить не можете.');
    $back = array(array($f['title'], url('forum', array('id' => $f['id']))), array($t['title'], post_url($t, (int)$p['id'], $mod)));

    if (get('history') === '1') {
        if (!$mod) fail(403);
        $list = rows('SELECT * FROM of_revisions WHERE post_id = ? ORDER BY id DESC', array($p['id']));
        users(array_column($list, 'user_id'));
        $content = '';
        foreach ($list as $r) $content .= '<section class="card"><p class="sub">Версия до правки ' . when((int)$r['created_at']) . ', правил(а): ' . username(user((int)$r['user_id'])) . '</p><div class="body">' . bb($r['body']) . '</div></section>';
        layout('История правок', crumbs(array_merge($back, array(array('История правок', null)))) . '<div class="pagehead"><div><h1>История правок</h1></div></div>' . ($content ?: '<p class="sub">Прежних версий нет.</p>'));
        return;
    }

    $first = (int)val('SELECT MIN(id) FROM of_posts WHERE thread_id = ?', array($t['id'])) === (int)$p['id'];
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $body = in('message', 60000);
        $title = $first ? in('title', 120) : $t['title'];
        if (mb_strlen($body) < 2 || mb_strlen($title) < 3) $error = 'Заполните сообщение и название.';
        else {
            if ($body !== $p['body']) {
                insert('of_revisions', array('post_id' => $p['id'], 'user_id' => uid(), 'body' => $p['body'], 'created_at' => time()));
                update('of_posts', array('body' => $body, 'edited_at' => time(), 'edited_by' => uid()), 'id = ?', array($p['id']));
            }
            if ($title !== $t['title']) {
                update('of_threads', array('title' => $title), 'id = ?', array($t['id']));
                log_action('Переименовал тему «' . $t['title'] . '» в «' . $title . '»');
            }
            if ((int)$p['user_id'] !== uid()) log_action('Изменил сообщение #' . $p['id'] . ' в теме «' . $title . '»');
            go(post_url($t, (int)$p['id'], $mod));
        }
    }
    layout('Изменить сообщение', crumbs(array_merge($back, array(array('Изменить', null)))) . '<div class="pagehead"><div><h1>Изменить сообщение</h1></div></div>' . ($error !== '' ? '<div class="alert bad">' . e($error) . '</div>' : '')
        . '<form method="post" action="' . e(url('edit', array('id' => $p['id']))) . '" class="card form">' . csrf_field() . '<input type="hidden" name="post" value="' . $p['id'] . '">'
        . ($first ? '<label class="field"><span>Название темы</span><input name="title" maxlength="120" required value="' . e($t['title']) . '"></label>' : '')
        . editor('message', $_SERVER['REQUEST_METHOD'] === 'POST' ? in('message', 60000) : $p['body'], 'Сообщение', true, 14) . '<div class="send"><a class="btn ghost" href="' . e(post_url($t, (int)$p['id'], $mod)) . '">Отмена</a><button class="btn">Сохранить</button></div></form>');
}

function page_act(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail(404);
    require_login();
    $do = in('do', 20);

    if ($do === 'readall') {
        update('of_users', array('read_all_at' => time()), 'id = ?', array(uid()));
        q('DELETE FROM of_reads WHERE user_id = ?', array(uid()));
        go(url('new'));
    }
    if (is_banned()) fail(403, 'Ваш аккаунт заблокирован на форуме.');
    if (!confirmed()) fail(403, 'Сначала подтвердите почту.');

    if (in_array($do, array('like', 'react', 'delete', 'restore'), true)) {
        [$p, $t, $f] = post_load(pnum('post'));
        $mod = level($f) >= 3;
        if ($do === 'like' || $do === 'react') {
            if ($p['deleted'] || (int)$p['user_id'] === uid()) fail(403);
            if (react('of_likes', 'post_id', (int)$p['id'], $do === 'like' ? 'heart' : in('kind', 6))) alert_user((int)$p['user_id'], 'like', $t, $f, (int)$p['id']);
            likes_recount((int)$p['user_id']);
            trophy_check((int)$p['user_id']);
            trophy_check(uid());
        } else {
            if (!$mod) fail(403);
            if ((int)val('SELECT MIN(id) FROM of_posts WHERE thread_id = ?', array($t['id'])) === (int)$p['id']) fail(403, 'Первое сообщение удаляется только вместе с темой.');
            update('of_posts', array('deleted' => $do === 'delete' ? 1 : 0), 'id = ?', array($p['id']));
            thread_recount((int)$t['id']);
            users_recount(array($p['user_id']));
            log_action(($do === 'delete' ? 'Удалил' : 'Восстановил') . ' сообщение #' . $p['id'] . ' в теме «' . $t['title'] . '»');
        }
        go(post_url($t, (int)$p['id'], $mod));
    }

    [$t, $f] = thread_load(pnum('thread'));
    if (level($f) < 3) fail(403);
    $back = url('thread', array('id' => $t['id']));
    $authors = array_column(rows('SELECT DISTINCT user_id FROM of_posts WHERE thread_id = ?', array($t['id'])), 'user_id');
    switch ($do) {
        case 'status':
            $status = in('status', 8);
            if (!$f['queue'] || !isset(statuses()[$status])) fail(403);
            update('of_threads', array('status' => $status, 'locked' => $status === 'wait' ? 0 : 1), 'id = ?', array($t['id']));
            alert_user((int)$t['user_id'], 'status', $t, $f, 0, statuses()[$status]);
            log_action('Статус «' . statuses()[$status] . '» теме «' . $t['title'] . '»');
            trophy_check((int)$t['user_id']);
            break;
        case 'pin': update('of_threads', array('pinned' => $t['pinned'] ? 0 : 1), 'id = ?', array($t['id'])); log_action(($t['pinned'] ? 'Открепил' : 'Закрепил') . ' тему «' . $t['title'] . '»'); break;
        case 'lock': update('of_threads', array('locked' => $t['locked'] ? 0 : 1), 'id = ?', array($t['id'])); log_action(($t['locked'] ? 'Открыл' : 'Закрыл') . ' тему «' . $t['title'] . '»'); break;
        case 'move':
            $target = forums()[pnum('forum')] ?? null;
            if (!$target || level($target) < 3) fail(403);
            $status = $target['queue'] ? ($t['status'] ?: 'wait') : '';
            update('of_threads', array('forum_id' => $target['id'], 'status' => $status), 'id = ?', array($t['id']));
            log_action('Перенёс тему «' . $t['title'] . '» из «' . $f['title'] . '» в «' . $target['title'] . '»');
            break;
        case 'delete_thread':
        case 'restore_thread':
            update('of_threads', array('deleted' => $do === 'delete_thread' ? 1 : 0), 'id = ?', array($t['id']));
            users_recount($authors);
            log_action(($do === 'delete_thread' ? 'Удалил' : 'Восстановил') . ' тему «' . $t['title'] . '»');
            if ($do === 'delete_thread') { flash('Тема удалена. Вернуть её можно из самой темы.'); $back = url('forum', array('id' => $f['id'])); }
            break;
        default: fail(404);
    }
    go($back);
}

function page_preview(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail(404);
    require_login();
    if (!throttle('preview:' . uid(), 40, 60)) fail(429);
    echo bb(in('message', 60000)) ?: '<span class="sub">Пусто.</span>';
}

function page_upload(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail(404);
    require_login();
    header('Content-Type: application/json; charset=UTF-8');
    $answer = function (array $data): never { echo json_encode($data, JSON_UNESCAPED_UNICODE); exit; };
    if (is_banned()) $answer(array('error' => 'Аккаунт заблокирован.'));
    if (!confirmed()) $answer(array('error' => 'Сначала подтвердите почту.'));
    if (!throttle('upload:' . uid(), is_team() ? 200 : 40, 3600)) $answer(array('error' => 'Слишком много загрузок, попробуйте через час.'));
    $saved = media_save($_FILES['file'] ?? array());
    if (isset($saved['url'])) trophy_check(uid());
    $answer($saved);
}
