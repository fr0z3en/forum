<?php
declare(strict_types=1);
if (!defined('ONYX')) exit;

require_once ROOT . '/app/pages/home.php';
require_once ROOT . '/app/pages/account.php';
require_once ROOT . '/app/pages/thread.php';

function person_row(array $u): string
{
    return '<div class="person">' . avatar($u) . '<div>' . username($u) . '<div class="sub">' . e(roles()[user_roles($u)[0]]['name']) . '</div></div></div>';
}

function blank(string $text, string $ic = 'chat'): string
{
    return '<div class="blank card">' . icon($ic) . '<p>' . $text . '</p></div>';
}

function wall_tab(array $u): string
{
    $id = (int)$u['id'];
    $total = (int)val('SELECT COUNT(*) FROM of_wall WHERE user_id = ? AND deleted = 0', array($id));
    $pages = max(1, (int)ceil($total / 10));
    $page = max(1, min($pages, num('page') ?: 1));
    $list = rows('SELECT * FROM of_wall WHERE user_id = ? AND deleted = 0 ORDER BY id DESC LIMIT 10 OFFSET ' . (($page - 1) * 10), array($id));
    $ids = implode(',', array_map('intval', array_column($list, 'id'))) ?: '0';
    $comments = array();
    foreach (rows("SELECT * FROM of_comments WHERE wall_id IN ($ids) AND deleted = 0 ORDER BY id") as $c) $comments[$c['wall_id']][] = $c;
    $authors = array_column($list, 'author_id');
    foreach ($comments as $group) $authors = array_merge($authors, array_column($group, 'author_id'));
    users($authors);
    $reactions = reactions_for('of_wall_likes', 'wall_id', array_column($list, 'id'));
    $open = wall_open($u);

    $out = '';
    if ($open) $out .= '<form method="post" action="' . e(url('social')) . '" class="card composer" data-draft="wall-' . $id . '">' . csrf_field() . '<input type="hidden" name="do" value="wall"><input type="hidden" name="user" value="' . $id . '">'
        . avatar(me()) . '<div>' . editor('message', '', 'Напишите что-нибудь…', true, 3) . '<div class="send"><button class="btn">Опубликовать</button></div></div></form>';
    elseif (me() && (int)$u['wall_closed']) $out .= '<div class="alert info">На этой стене пишет только владелец.</div>';
    foreach ($list as $w) {
        $author = user((int)$w['author_id']);
        $mine = (int)$w['author_id'] === uid() || $id === uid() || can_admin('users');
        $remove = me() && $mine ? action_button('social', array('do' => 'wall_delete', 'id' => $w['id']), icon('trash'), 'link', 'Удалить эту запись?') : '';
        $replies = '';
        foreach ($comments[$w['id']] ?? array() as $c) {
            $who = user((int)$c['author_id']);
            $drop = me() && ((int)$c['author_id'] === uid() || $id === uid() || can_admin('users')) ? action_button('social', array('do' => 'comment_delete', 'id' => $c['id']), icon('trash'), 'link', 'Удалить комментарий?') : '';
            $replies .= '<div class="comment">' . avatar($who, 's') . '<div class="body">' . username($who) . ' ' . bb($c['body']) . '<div class="sub">' . when((int)$c['created_at']) . '</div></div>' . $drop . '</div>';
        }
        $write = $open ? '<form method="post" action="' . e(url('social')) . '" class="comment-new">' . csrf_field() . '<input type="hidden" name="do" value="comment"><input type="hidden" name="id" value="' . $w['id'] . '"><input name="message" maxlength="1000" placeholder="Комментировать…" required aria-label="Комментарий"><button class="btn sm">Отправить</button></form>' : '';
        $can = me() && confirmed() && !is_banned() && (int)$w['author_id'] !== uid();
        $out .= '<article class="wpost" id="wall-' . $w['id'] . '"><div class="whead">' . avatar($author) . '<div>' . username($author) . '<div class="sub">' . when((int)$w['created_at']) . '</div></div>' . $remove . '</div>'
            . '<div class="body">' . bb($w['body']) . '</div>' . reaction_bar($reactions[$w['id']] ?? array(), $can, 'social', array('do' => 'wall_react', 'id' => $w['id'])) . $replies . $write . '</article>';
    }
    if (!$list) $out .= blank('На стене пока пусто.');
    return $out . pager($page, $pages, 'profile', array('id' => $id));
}

function trophies_tab(array $u, array $have): string
{
    if (!$have) return blank('Достижений пока нет.', 'crown');
    $out = '';
    $by = array_filter(array_unique(array_column($have, 'awarded_by')));
    users($by);
    foreach ($have as $key => $r) {
        $t = trophy_list()[$key];
        $note = $r['note'] !== '' ? '<p class="note">«' . e($r['note']) . '»</p>' : '';
        $giver = (int)$r['awarded_by'] ? ' · выдал(а) ' . username(user((int)$r['awarded_by'])) : '';
        $out .= '<div class="trow-a">' . trophy_img($key, 118) . '<div><h3>' . e($t['title']) . '</h3><p>' . e($t['about']) . '</p>' . $note . '<small>Получено ' . when((int)$r['awarded_at']) . $giver . '</small>' . rarity_pill($t['rarity']) . '<small>' . share_text($key) . '</small></div></div>';
    }
    return '<section class="block">' . $out . '</section>';
}

function feed_tab(array $u): string
{
    $own = (int)$u['id'] === uid();
    $ids = $own ? array_map('intval', array_column(rows('SELECT user_id FROM of_follows WHERE follower_id = ? LIMIT 500', array(uid())), 'user_id')) : array((int)$u['id']);
    if (!$ids) return blank('Подпишитесь на участников, и здесь появятся их новости.', 'bell');
    $in = implode(',', $ids);
    $events = array();
    foreach (rows('SELECT t.id, t.title, t.user_id, t.created_at FROM of_threads t WHERE ' . visible_sql() . " AND t.deleted = 0 AND t.user_id IN ($in) ORDER BY t.created_at DESC LIMIT 20") as $r)
        $events[] = array($r['created_at'], $r['user_id'], 'создал(а) тему «' . e($r['title']) . '»', url('thread', array('id' => $r['id'])));
    foreach (rows("SELECT trophy, user_id, awarded_at FROM of_trophies WHERE revoked = 0 AND user_id IN ($in) ORDER BY awarded_at DESC LIMIT 20") as $r)
        if (isset(trophy_list()[$r['trophy']])) $events[] = array($r['awarded_at'], $r['user_id'], 'получил(а) достижение «' . e(trophy_list()[$r['trophy']]['title']) . '»', url('profile', array('id' => $r['user_id'], 'tab' => 'trophies')));
    foreach (rows("SELECT id, user_id, author_id, created_at FROM of_wall WHERE deleted = 0 AND author_id IN ($in) ORDER BY id DESC LIMIT 20") as $r)
        $events[] = array($r['created_at'], $r['author_id'], 'написал(а) на ' . ($r['user_id'] === $r['author_id'] ? 'своей стене' : 'стене участника'), url('profile', array('id' => $r['user_id']), 'wall-' . $r['id']));
    usort($events, fn($a, $b) => $b[0] <=> $a[0]);
    users(array_column($events, 1));
    $out = '';
    foreach (array_slice($events, 0, 30) as [$at, $who, $text, $link]) $out .= '<div class="alertrow">' . avatar(user((int)$who)) . '<div><div>' . username(user((int)$who)) . ' <a href="' . e($link) . '">' . $text . '</a></div><div class="sub">' . when((int)$at) . '</div></div></div>';
    return $out !== '' ? '<section class="block">' . $out . '</section>' : blank('Пока тихо.', 'bell');
}

function history_tab(array $u, string $kind): string
{
    if ($kind === 'warns') {
        $list = rows('SELECT * FROM of_warns WHERE user_id = ? ORDER BY id DESC', array($u['id']));
        users(array_column($list, 'by_id'));
        $out = '';
        foreach ($list as $w) $out .= '<div class="found"><b>' . e($w['reason']) . ($w['revoked'] ? ' <span class="badge s-closed">Снято</span>' : '') . '</b><small>выдал(а) ' . username(user((int)$w['by_id'])) . ' · ' . when((int)$w['created_at']) . '</small></div>';
    } else {
        $list = rows('SELECT * FROM of_bans WHERE user_id = ? ORDER BY id DESC', array($u['id']));
        users(array_merge(array_column($list, 'by_id'), array_column($list, 'lifted_by')));
        $out = '';
        foreach ($list as $b) {
            $state = $b['lifted_at'] ? ' · снята ' . when((int)$b['lifted_at']) : ((int)$b['until_at'] > time() ? ' · действует' : ' · истекла');
            $term = (int)$b['until_at'] >= 4000000000 ? 'навсегда' : 'до ' . date('d.m.Y H:i', (int)$b['until_at']);
            $out .= '<div class="found"><b>Блокировка ' . $term . ' — ' . e($b['reason']) . '</b><small>выдал(а) ' . username(user((int)$b['by_id'])) . ' · ' . when((int)$b['created_at']) . $state . '</small></div>';
        }
    }
    $note = '<p class="sub gap">Эту вкладку видят только владелец профиля и команда.</p>';
    return $note . ($out !== '' ? '<section class="block">' . $out . '</section>' : blank('Записей нет.', 'shield'));
}

function page_profile(): void
{
    $u = user(num('id'));
    if (!$u) fail(404);
    $id = (int)$u['id'];
    $own = $id === uid();
    $private = $own || can_admin('users');
    if (me() && $own) trophy_check($id);
    $have = trophies_of($id);
    $count = fn(string $sql) => (int)val($sql, array($id));
    $threads = (int)val('SELECT COUNT(*) FROM of_threads t WHERE ' . visible_sql() . ' AND t.deleted = 0 AND t.user_id = ?', array($id));
    $followers = $count('SELECT COUNT(*) FROM of_follows WHERE user_id = ?');
    $following = $count('SELECT COUNT(*) FROM of_follows WHERE follower_id = ?');
    $tabs = array('wall' => array('Стена', $count('SELECT COUNT(*) FROM of_wall WHERE user_id = ? AND deleted = 0')), 'threads' => array('Темы', $threads),
        'posts' => array('Сообщения', (int)$u['posts']), 'trophies' => array('Достижения', count($have)), 'feed' => array('Лента', null));
    if ($private) $tabs += array('warns' => array('Предупреждения', $count('SELECT COUNT(*) FROM of_warns WHERE user_id = ? AND revoked = 0')), 'bans' => array('История блокировок', $count('SELECT COUNT(*) FROM of_bans WHERE user_id = ?')));
    $tab = get('tab', 10);
    if (!isset($tabs[$tab])) $tab = 'wall';
    $link = fn(string $t) => e(url('profile', array('id' => $id) + ($t === 'wall' ? array() : array('tab' => $t))));

    if ($tab === 'threads') {
        $list = rows('SELECT t.* FROM of_threads t WHERE ' . visible_sql() . ' AND t.deleted = 0 AND t.user_id = ? ORDER BY t.created_at DESC LIMIT 30', array($id));
        $content = $list ? '<section class="block list">' . thread_rows($list, true) . '</section>' : blank('Тем пока нет.');
    } elseif ($tab === 'posts') {
        $content = '';
        foreach (rows('SELECT p.id, p.body, p.created_at, t.title FROM of_posts p JOIN of_threads t ON t.id = p.thread_id WHERE ' . visible_sql() . ' AND t.deleted = 0 AND p.deleted = 0 AND p.user_id = ? ORDER BY p.id DESC LIMIT 30', array($id)) as $p)
            $content .= '<a class="found" href="' . e(url('post', array('id' => $p['id']))) . '"><b>' . e($p['title']) . '</b><span>' . e(bb_excerpt($p['body'], 220)) . '</span><small>' . when((int)$p['created_at']) . '</small></a>';
        $content = $content !== '' ? '<section class="block list">' . $content . '</section>' : blank('Сообщений пока нет.');
    } elseif ($tab === 'trophies') $content = trophies_tab($u, $have);
    elseif ($tab === 'feed') $content = feed_tab($u);
    elseif ($tab === 'warns' || $tab === 'bans') $content = history_tab($u, $tab);
    else $content = wall_tab($u);

    $strip = '';
    $shown = showcase_of($u, $have);
    $sort = $own && confirmed() && !is_banned() && count($shown) > 1;
    foreach ($shown as $key) $strip .= '<a class="tro" data-key="' . e($key) . '" data-tip="' . e(trophy_list()[$key]['title']) . '" href="' . $link('trophies') . '"' . ($sort ? ' draggable="false"' : '') . '>' . trophy_img($key, 76) . '</a>';
    if ($strip === '') $strip = '<span class="sub">' . ($own && $have ? 'Витрина пуста: выберите значки.' : 'Достижений на витрине пока нет.') . '</span>';
    $stat = fn(int $n, string $label, string $href) => '<a href="' . $href . '"><b>' . short($n) . '</b><span>' . $label . '</span></a>';
    $counts = $stat((int)$u['likes'], 'реакций', $link('trophies')) . $stat((int)$u['posts'], 'сообщений', $link('posts')) . $stat(count($have), 'достижений', $link('trophies')) . $stat($threads, 'тем', $link('threads'))
        . $stat($following, 'подписок', e(url('follows', array('id' => $id, 't' => 'following')))) . $stat($followers, 'подписчиков', e(url('follows', array('id' => $id))));

    $buttons = '';
    if ($own) $buttons = '<a class="btn" href="' . e(url('showcase')) . '">' . icon('crown') . ' Моя витрина</a><a class="btn ghost" href="' . e(url('settings')) . '">' . icon('edit') . ' Настроить профиль</a>';
    else {
        if (me() && confirmed() && !is_banned()) $buttons .= action_button('social', array('do' => 'follow', 'user' => $id), follows($id) ? '✓ Вы подписаны' : icon('plus') . ' Подписаться', follows($id) ? 'btn ghost' : 'btn');
        if (can_admin('users')) $buttons .= '<a class="btn ghost" href="' . e(url('admin', array('tab' => 'user', 'id' => $id))) . '">Управление</a>';
    }
    $online = (int)$u['last_seen'] > time() - 900 ? '<span class="on">● В сети</span>' : 'Был(а) на форуме ' . when((int)$u['last_seen']);
    $bar = '<nav class="tabs">';
    foreach ($tabs as $key => [$label, $n]) $bar .= '<a href="' . $link($key) . '"' . ($tab === $key ? ' class="on"' : '') . '>' . $label . ($n === null ? '' : ' <i>' . short($n) . '</i>') . '</a>';
    $bar .= '</nav>';

    $birthday = $u['birthday'] !== '' ? '<dt>День рождения</dt><dd>' . substr($u['birthday'], 3) . '.' . substr($u['birthday'], 0, 2) . '</dd>' : '';
    $side = '<div class="side-card stats"><h3>О участнике</h3><dl>' . ($u['game_name'] !== '' ? '<dt>Персонаж</dt><dd>' . e($u['game_name']) . '</dd>' : '') . '<dt>Регистрация</dt><dd>' . date('d.m.Y', (int)$u['created_at']) . '</dd>' . $birthday
        . '<dt>Дней подряд</dt><dd>' . (int)$u['streak'] . '</dd></dl>' . ($u['about'] !== '' ? '<p class="about">' . nl2br(e($u['about']), false) . '</p>' : '') . '</div>';
    foreach (array('following' => array($following, 'подписок', 'Все подписки'), 'followers' => array($followers, 'подписчиков', 'Все подписчики')) as $which => [$n, $label, $all]) {
        if (!$n) continue;
        $side .= '<div class="side-card"><h3><span><i class="tag">' . short($n) . '</i> ' . $label . '</span></h3>' . implode('', array_map('person_row', follow_list($id, $which, 6)))
            . '<a class="all" href="' . e(url('follows', array('id' => $id, 't' => $which))) . '">' . $all . '</a></div>';
    }

    layout($u['name'], crumbs(array(array('Участники', url('members')), array($u['name'], null)))
        . '<section class="profile"><div class="cover" style="' . cover_style($u) . '"></div><div class="phead">' . avatar($u, 'xxl', false) . '<div class="who"><h1>' . username($u) . '</h1>' . banners($u) . '<p class="sub">' . $online . '</p></div><div class="pbtns">' . $buttons . '</div></div>'
        . '<div class="strip"' . ($sort ? ' data-sort' : '') . '>' . $strip . '</div>' . ($sort ? csrf_field() : '') . '<div class="counts-p">' . $counts . '</div></section><div class="grid left"><aside>' . $side . '</aside><div>' . $bar . $content . '</div></div>', array('bg' => bg_url($u)));
}

function page_follows(): void
{
    $u = user(num('id'));
    if (!$u) fail(404);
    $which = get('t', 10) === 'following' ? 'following' : 'followers';
    $list = follow_list((int)$u['id'], $which, 300);
    $title = $which === 'following' ? 'Подписки' : 'Подписчики';
    layout($title . ' ' . $u['name'], crumbs(array(array($u['name'], url('profile', array('id' => $u['id']))), array($title, null))) . '<div class="pagehead"><div><h1>' . $title . '</h1><p>' . username($u) . '</p></div></div>'
        . '<nav class="tabs"><a href="' . e(url('follows', array('id' => $u['id']))) . '"' . ($which === 'followers' ? ' class="on"' : '') . '>Подписчики</a><a href="' . e(url('follows', array('id' => $u['id'], 't' => 'following'))) . '"' . ($which === 'following' ? ' class="on"' : '') . '>Подписки</a></nav>'
        . ($list ? '<div class="members">' . implode('', array_map('member_card', $list)) . '</div>' : blank('Пока никого.', 'people')));
}

function page_showcase(): void
{
    $u = require_login();
    if (!confirmed()) fail(403, 'Сначала подтвердите почту.');
    trophy_check(uid());
    $u = row('SELECT * FROM of_users WHERE id = ?', array(uid()));
    $have = trophies_of(uid());
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (is_banned()) fail(403, 'Аккаунт заблокирован.');
        if (in('do', 10) === 'sort') {
            $keys = explode(',', in('order', 600));
            $now = showcase_of($u, $have);
            $sorted = $keys;
            sort($sorted);
            sort($now);
            if ($sorted !== $now) fail(409, 'Витрина изменилась. Обновите страницу.');
            update('of_users', array('showcase' => implode(',', $keys)), 'id = ?', array(uid()));
            http_response_code(204);
            exit;
        }
        if (in('do', 10) === 'auto') $value = '';
        else {
            $keys = array_values(array_unique(array_filter(explode(',', in('order', 600)), fn($k) => isset($have[$k]))));
            if (count($keys) > SHOWCASE_MAX) fail(403, 'В витрине может быть не больше ' . SHOWCASE_MAX . ' достижений.');
            $value = $keys ? implode(',', $keys) : '-';
        }
        update('of_users', array('showcase' => $value), 'id = ?', array(uid()));
        flash('Витрина сохранена.');
        go(url('profile', array('id' => uid())));
    }
    $chosen = showcase_of($u, $have);
    $pool = '';
    foreach ($have as $key => $r) $pool .= '<button type="button" class="pick' . (in_array($key, $chosen, true) ? ' on' : '') . '" data-pool="' . e($key) . '" data-title="' . e(trophy_list()[$key]['title']) . '" draggable="true">' . trophy_img($key, 76) . '<span>' . e(trophy_list()[$key]['title']) . '</span></button>';
    $content = crumbs(array(array($u['name'], url('profile', array('id' => uid()))), array('Моя витрина', null)))
        . '<div class="pagehead"><div><h1>Моя витрина</h1><p>До ' . SHOWCASE_MAX . ' достижений под аватаркой. Перетаскивайте значки в любом порядке, нажимайте, чтобы добавить или убрать. Первые 5 видны под вашим ником в сообщениях.</p></div></div>';
    if (!$have) $content .= blank('Достижений пока нет. Напишите первое сообщение — и первое появится.', 'crown');
    else $content .= '<form method="post" action="' . e(url('showcase')) . '" id="showcase" data-max="' . SHOWCASE_MAX . '">' . csrf_field() . '<input type="hidden" name="order" value="' . e(implode(',', $chosen)) . '">'
        . '<div class="card"><h2>В профиле: <span data-used>' . count($chosen) . '</span> из ' . SHOWCASE_MAX . '</h2><div class="slots"></div><p class="sub full-note" hidden>Витрина заполнена: уберите значок, чтобы добавить другой.</p>'
        . '<div class="send"><button class="btn ghost" name="do" value="auto">Самые редкие сами</button><button class="btn">Сохранить</button></div></div></form>'
        . '<div class="card"><h2>Все мои достижения</h2><div class="picks tall" id="pool">' . $pool . '</div></div>';
    layout('Моя витрина', $content);
}

function page_achievements(): void
{
    $have = array(); $stats = array();
    if (me() && confirmed()) {
        trophy_check(uid());
        $have = trophies_of(uid());
        $stats = trophy_stats(row('SELECT * FROM of_users WHERE id = ?', array(uid())));
    }
    $filter = in_array(get('f', 4), array('got', 'no'), true) && me() ? get('f', 4) : '';
    $groups = array();
    foreach (trophy_list() as $key => $t) $groups[$t['group']][$key] = $t;
    $content = '';
    foreach ($groups as $group => $list) {
        $cards = ''; $got = 0;
        foreach ($list as $key => $t) {
            $earned = isset($have[$key]);
            if ($earned) $got++;
            if (($filter === 'got' && !$earned) || ($filter === 'no' && $earned)) continue;
            $state = '';
            if ($earned) $state = '<small class="got">✓ Получено</small>';
            elseif (me() && $t['value'] > 1 && !in_array($t['type'], array('', 'date', 'pioneer'), true)) {
                $now = $t['type'] === 'trophies' ? count($have) : (int)($stats[$t['type']] ?? 0);
                $state = '<div class="bar"><i style="width:' . min(100, (int)($now * 100 / $t['value'])) . '%"></i></div><small>' . short(min($now, $t['value'])) . ' из ' . short($t['value']) . '</small>';
            }
            $cards .= '<div class="card-a' . ($earned || !me() ? '' : ' locked') . '" title="' . e($t['about'] . ' ' . share_text($key)) . '">' . trophy_img($key, 108) . '<b>' . e($t['title']) . '</b><span>' . e($t['how']) . '</span>' . rarity_pill($t['rarity']) . $state . '</div>';
        }
        if ($cards !== '') $content .= '<section class="block"><h2>' . e($group) . (me() ? ' <i>' . $got . ' из ' . count($list) . '</i>' : '') . '</h2><div class="cat">' . $cards . '</div></section>';
    }
    $tabs = '';
    if (me()) {
        foreach (array('' => 'Все', 'got' => 'Полученные', 'no' => 'Ещё не полученные') as $key => $label) $tabs .= '<a href="' . e(url('achievements', $key === '' ? array() : array('f' => $key))) . '"' . ($filter === $key ? ' class="on"' : '') . '>' . $label . '</a>';
        $tabs = '<nav class="tabs">' . $tabs . '</nav>';
    }
    layout('Достижения', crumbs(array(array('Достижения', null))) . '<div class="pagehead"><div><h1>Достижения</h1><p>Всего ' . count(trophy_list()) . (me() ? '. У вас ' . count($have) : '') . '. Выдаются сами, как только выполнено условие.</p></div></div>'
        . $tabs . ($content ?: blank('Здесь пусто.', 'crown')), array('nav' => 'achievements'));
}

function page_social(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail(404);
    require_login();
    if (is_banned()) fail(403, 'Ваш аккаунт заблокирован на форуме.');
    if (!confirmed()) fail(403, 'Сначала подтвердите почту.');
    $do = in('do', 20);

    if ($do === 'follow') {
        $u = user(pnum('user'));
        if (!$u || (int)$u['id'] === uid() || !confirmed($u)) fail(404);
        if (!throttle('follow:' . uid(), 30, 600)) fail(429, 'Подождите немного.');
        if (follows((int)$u['id'])) q('DELETE FROM of_follows WHERE follower_id = ? AND user_id = ?', array(uid(), $u['id']));
        else {
            q('INSERT IGNORE INTO of_follows (follower_id, user_id, created_at) VALUES (?, ?, ?)', array(uid(), $u['id'], time()));
            alert_social((int)$u['id'], 'follow', uid());
        }
        trophy_check((int)$u['id']);
        trophy_check(uid());
        go(url('profile', array('id' => $u['id'])));
    }

    if ($do === 'wall') {
        $owner = user(pnum('user'));
        if (!$owner) fail(404);
        if (!wall_open($owner)) fail(403, 'На этой стене вы писать не можете.');
        $body = in('message', 5000);
        if (mb_strlen($body) < 1) { flash('Напишите что-нибудь.', 'bad'); go(url('profile', array('id' => $owner['id']))); }
        if (!is_team() && (!throttle('wall:' . uid(), 5, 60) || !throttle('wall-day:' . uid(), 60, 86400))) fail(429, 'Вы пишете слишком часто.');
        $id = insert('of_wall', array('user_id' => $owner['id'], 'author_id' => uid(), 'body' => $body, 'created_at' => time()));
        alert_social((int)$owner['id'], 'wall', (int)$owner['id']);
        trophy_check(uid());
        cookie_draft_done('wall-' . $owner['id']);
        go(url('profile', array('id' => $owner['id']), 'wall-' . $id));
    }

    if ($do === 'comment' || $do === 'wall_react' || $do === 'wall_delete') {
        $w = row('SELECT * FROM of_wall WHERE id = ? AND deleted = 0', array(pnum('id')));
        $owner = $w ? user((int)$w['user_id']) : null;
        if (!$owner) fail(404);
        $back = url('profile', array('id' => $owner['id']), 'wall-' . $w['id']);
        if ($do === 'comment') {
            if (!wall_open($owner)) fail(403, 'Здесь вы писать не можете.');
            $body = in('message', 1000);
            if ($body === '') go($back);
            if (!is_team() && (!throttle('comment:' . uid(), 10, 60) || !throttle('comment-day:' . uid(), 150, 86400))) fail(429, 'Вы пишете слишком часто.');
            insert('of_comments', array('wall_id' => $w['id'], 'author_id' => uid(), 'body' => $body, 'created_at' => time()));
            alert_social((int)$w['author_id'], 'comment', (int)$owner['id']);
            if ((int)$owner['id'] !== (int)$w['author_id']) alert_social((int)$owner['id'], 'comment', (int)$owner['id']);
        } elseif ($do === 'wall_react') {
            if ((int)$w['author_id'] === uid()) fail(403);
            if (react('of_wall_likes', 'wall_id', (int)$w['id'], in('kind', 6))) alert_social((int)$w['author_id'], 'wallreact', (int)$owner['id']);
            likes_recount((int)$w['author_id']);
            trophy_check((int)$w['author_id']);
            trophy_check(uid());
        } else {
            if ((int)$w['author_id'] !== uid() && (int)$owner['id'] !== uid() && !can_admin('users')) fail(403);
            update('of_wall', array('deleted' => 1), 'id = ?', array($w['id']));
            if ((int)$w['author_id'] !== uid() && (int)$owner['id'] !== uid()) log_action('Удалил запись на стене участника ' . $owner['name']);
            $back = url('profile', array('id' => $owner['id']));
        }
        go($back);
    }

    if ($do === 'comment_delete') {
        $c = row('SELECT c.*, w.user_id AS owner FROM of_comments c JOIN of_wall w ON w.id = c.wall_id WHERE c.id = ? AND c.deleted = 0', array(pnum('id')));
        if (!$c) fail(404);
        if ((int)$c['author_id'] !== uid() && (int)$c['owner'] !== uid() && !can_admin('users')) fail(403);
        update('of_comments', array('deleted' => 1), 'id = ?', array($c['id']));
        if ((int)$c['author_id'] !== uid() && (int)$c['owner'] !== uid()) log_action('Удалил комментарий на стене');
        go(url('profile', array('id' => $c['owner']), 'wall-' . $c['wall_id']));
    }
    fail(404);
}
