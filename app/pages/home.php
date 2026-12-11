<?php
declare(strict_types=1);
if (!defined('ONYX')) exit;

function reads_join(): string
{
    return 'LEFT JOIN of_reads r ON r.thread_id = t.id AND r.user_id = ' . uid();
}

function unread(array $t): bool
{
    return me() && $t['last_post_at'] > me()['read_all_at'] && (int)($t['read_post'] ?? 0) < (int)$t['last_post_id'];
}

function thread_rows(array $list, bool $with_forum = false): string
{
    users(array_merge(array_column($list, 'user_id'), array_column($list, 'last_user_id')));
    $forums = forums();
    $out = '';
    foreach ($list as $t) {
        $author = user((int)$t['user_id']);
        $last = user((int)$t['last_user_id']);
        $href = e(url('thread', array('id' => $t['id'])));
        $class = 'thread' . (unread($t) ? ' unread' : '') . ($t['pinned'] ? ' pinned' : '') . ($t['deleted'] ? ' removed' : '');
        $marks = ($t['pinned'] ? '<span title="Закреплена">' . icon('pin') . '</span>' : '') . ($t['locked'] ? '<span title="Закрыта">' . icon('lock') . '</span>' : '');
        $where = $with_forum && isset($forums[$t['forum_id']]) ? ' · <a href="' . e(url('forum', array('id' => $t['forum_id']))) . '">' . e($forums[$t['forum_id']]['title']) . '</a>' : '';
        $out .= '<div class="' . $class . '">' . avatar($author) . '<div class="main"><div class="title">' . ($t['deleted'] ? '<span class="badge s-no">Удалена</span>' : '') . status_badge($t['status'])
            . '<a href="' . $href . '">' . e($t['title']) . '</a>' . $marks . '</div><div class="sub">' . username($author) . ' · ' . when((int)$t['created_at']) . $where . '</div></div>'
            . '<div class="counts"><div><span>Ответы</span><b>' . short((int)$t['replies']) . '</b></div><div><span>Просмотры</span><b>' . short((int)$t['views']) . '</b></div></div>'
            . '<div class="last"><div><a href="' . e(url('post', array('id' => $t['last_post_id']))) . '">' . when((int)$t['last_post_at']) . '</a><div class="sub">' . username($last) . '</div></div>' . avatar($last, 's') . '</div></div>';
    }
    return $out;
}

function sidebar(): string
{
    $online = rows('SELECT * FROM of_users WHERE confirmed = 1 AND last_seen > ? ORDER BY last_seen DESC LIMIT 60', array(time() - 900));
    $team = array_filter($online, 'is_team_user');
    usort($team, fn($a, $b) => rank($a) <=> rank($b));
    $out = '<div class="side-card play"><h3>Играй на FORUM</h3><p>Всё для входа на сервер — на сайте проекта.</p><a class="btn wide" href="' . e(setting('site_url')) . '">' . icon('play') . ' Начать играть</a></div>';

    $out .= '<div class="side-card"><h3>Команда в сети</h3>';
    foreach ($team as $u) $out .= '<div class="person">' . avatar($u, 's') . '<div>' . username($u) . '<div class="sub">' . roles()[user_roles($u)[0]]['name'] . '</div></div></div>';
    $out .= ($team ? '' : '<p class="sub">Сейчас никого из команды нет.</p>') . '</div>';

    $fresh = rows('SELECT t.* FROM of_threads t WHERE ' . visible_sql() . ' AND t.deleted = 0 ORDER BY t.last_post_at DESC LIMIT 6');
    if ($fresh) {
        users(array_column($fresh, 'last_user_id'));
        $out .= '<div class="side-card"><h3>Последние сообщения</h3>';
        foreach ($fresh as $t) {
            $u = user((int)$t['last_user_id']);
            $out .= '<div class="person">' . avatar($u, 's') . '<div><a class="clip" href="' . e(url('post', array('id' => $t['last_post_id']))) . '">' . e($t['title']) . '</a><div class="sub">' . username($u) . ' · ' . when((int)$t['last_post_at']) . '</div></div></div>';
        }
        $out .= '</div>';
    }

    $names = array_map('username', array_slice($online, 0, 30));
    $out .= '<div class="side-card"><h3>Сейчас на форуме <b>' . count($online) . '</b></h3><p class="names">' . ($names ? implode(', ', $names) : '<span class="sub">Никого из участников.</span>') . '</p></div>';

    $newest = row('SELECT * FROM of_users WHERE confirmed = 1 ORDER BY id DESC LIMIT 1');
    $out .= '<div class="side-card stats"><h3>Статистика</h3><dl><dt>Темы</dt><dd>' . short((int)val('SELECT COUNT(*) FROM of_threads WHERE deleted = 0')) . '</dd><dt>Сообщения</dt><dd>'
        . short((int)val('SELECT COUNT(*) FROM of_posts p JOIN of_threads t ON t.id = p.thread_id WHERE p.deleted = 0 AND t.deleted = 0')) . '</dd><dt>Участники</dt><dd>' . short((int)val('SELECT COUNT(*) FROM of_users WHERE confirmed = 1'))
        . '</dd><dt>Новичок</dt><dd>' . username($newest) . '</dd></dl></div>';
    return '<aside>' . $out . '</aside>';
}

function page_home(): void
{
    $counts = array();
    foreach (rows('SELECT t.forum_id, COUNT(*) AS threads, COALESCE(SUM(t.replies + 1), 0) AS posts FROM of_threads t WHERE ' . visible_sql() . ' AND t.deleted = 0 GROUP BY t.forum_id') as $r) $counts[(int)$r['forum_id']] = $r;
    $new = array();
    if (me()) $new = array_column(rows('SELECT DISTINCT t.forum_id FROM of_threads t ' . reads_join() . ' WHERE ' . visible_sql() . ' AND t.deleted = 0 AND t.last_post_at > ? AND COALESCE(r.post_id, 0) < t.last_post_id', array(me()['read_all_at'])), 'forum_id');
    $new = array_map('intval', $new);

    $content = '';
    foreach (tree() as $cid => $category) {
        $content .= '<section class="block" id="c' . $cid . '"><h2>' . e($category['title']) . '</h2>';
        foreach ($category['forums'] as $id => $f) {
            $last = row('SELECT t.* FROM of_threads t WHERE ' . visible_sql() . ' AND t.deleted = 0 AND t.forum_id = ? ORDER BY t.last_post_at DESC LIMIT 1', array($id));
            $c = $counts[$id] ?? array('threads' => 0, 'posts' => 0);
            $cell = '<div class="sub empty">Пока нет тем</div>';
            if ($last) {
                $u = user((int)$last['last_user_id']);
                $cell = avatar($u, 's') . '<div><a class="clip" href="' . e(url('post', array('id' => $last['last_post_id']))) . '">' . status_badge($last['status']) . e($last['title']) . '</a><div class="sub">' . when((int)$last['last_post_at']) . ' · ' . username($u) . '</div></div>';
            }
            $content .= '<div class="node' . (in_array($id, $new, true) ? ' unread' : '') . '"><div class="nicon">' . icon($f['icon']) . '</div><div class="main"><a class="title" href="' . e(url('forum', array('id' => $id))) . '">' . e($f['title']) . '</a><div class="sub">' . e($f['description']) . '</div></div>'
                . '<div class="counts"><div><span>Темы</span><b>' . short((int)$c['threads']) . '</b></div><div><span>Сообщения</span><b>' . short((int)$c['posts']) . '</b></div></div><div class="last">' . $cell . '</div></div>';
        }
        $content .= '</section>';
    }

    $quick = '';
    foreach (array('players' => array('Жалоба на игрока', 'Нарушили правила против вас'), 'appeal' => array('Обжаловать наказание', 'Разбан и снятие наказаний'),
        'apply' => array('Подать заявление', 'Хелпер, лидер, медиа'), 'support' => array('Техподдержка', 'Не получается зайти или играть')) as $slug => [$title, $text]) {
        $f = forum_by_slug($slug);
        if (me() && (!$f || level($f) < 2)) continue;
        $id = $f ? (int)$f['id'] : (int)val('SELECT id FROM of_forums WHERE slug = ?', array($slug));
        if (!$id) continue;
        $icons = array('players' => 'scale', 'appeal' => 'unlock', 'apply' => 'pen', 'support' => 'wrench');
        $quick .= '<a class="quick" href="' . e(me() ? url('compose', array('forum' => $id)) : url('login')) . '">' . icon($icons[$slug]) . '<span><b>' . $title . '</b><small>' . $text . '</small></span>' . icon('arrow', 'go') . '</a>';
    }
    $hero = '<div class="hero"><div class="wrap"><p>Официальный форум проекта</p><h1>FORUM</h1><div class="lead">Новости штата, жалобы, заявления и общение игроков</div></div></div>'
        . ($quick ? '<div class="wrap quicks">' . $quick . '</div>' : '');

    layout('', '<div class="grid"><div>' . $content . '</div>' . sidebar() . '</div>', array('nav' => 'home', 'hero' => $hero));
}

function page_forum(): void
{
    $id = num('id');
    $f = forums()[$id] ?? null;
    if (!$f) fail(404);
    $level = level($f);
    $where = visible_sql() . ' AND t.forum_id = ?';
    $params = array($id);
    $filter = get('status', 8);
    if ($f['queue'] && isset(statuses()[$filter])) { $where .= ' AND t.status = ?'; $params[] = $filter; } else $filter = '';
    $total = (int)val("SELECT COUNT(*) FROM of_threads t WHERE $where", $params);
    $pages = max(1, (int)ceil($total / 20));
    $page = max(1, min($pages, num('page') ?: 1));
    $list = rows("SELECT t.*, r.post_id AS read_post FROM of_threads t " . reads_join() . " WHERE $where ORDER BY t.pinned DESC, t.last_post_at DESC LIMIT 20 OFFSET " . (($page - 1) * 20), $params);

    $button = '';
    if ($level >= 2) $button = '<a class="btn" href="' . e(url('compose', array('forum' => $id))) . '">' . icon('plus') . ' Создать тему</a>';
    elseif (!me()) $button = '<a class="btn ghost" href="' . e(url('login')) . '">Войдите, чтобы писать</a>';
    $head = '<div class="pagehead"><div class="nicon">' . icon($f['icon']) . '</div><div><h1>' . e($f['title']) . '</h1><p>' . e($f['description']) . '</p></div>' . $button . '</div>';
    $rules = $f['rules'] !== '' ? '<div class="alert info body"><strong>Как оформить тему.</strong> ' . bb($f['rules']) . '</div>' : '';
    if ($f['own_only'] && $level < 3 && me()) $rules .= '<div class="alert warn">В этом разделе вы видите только свои темы.</div>';
    $tabs = '';
    if ($f['queue']) {
        $tabs = '<nav class="tabs"><a href="' . e(url('forum', array('id' => $id))) . '"' . ($filter === '' ? ' class="on"' : '') . '>Все</a>';
        foreach (statuses() as $key => $label) $tabs .= '<a href="' . e(url('forum', array('id' => $id, 'status' => $key))) . '"' . ($filter === $key ? ' class="on"' : '') . '>' . $label . '</a>';
        $tabs .= '</nav>';
    }
    $body = $list ? thread_rows($list) : '<div class="blank">' . icon('chat') . '<p>Здесь пока нет тем.</p></div>';
    $pager = pager($page, $pages, 'forum', array('id' => $id) + ($filter !== '' ? array('status' => $filter) : array()));
    layout($f['title'], crumbs(array(array($f['title'], null))) . $head . $rules . $tabs . '<section class="block list">' . $body . '</section>' . $pager,
        array('nav' => in_array($f['slug'], array('rules', 'players'), true) ? $f['slug'] : ''));
}

function page_new(): void
{
    $list = rows('SELECT t.*, r.post_id AS read_post FROM of_threads t ' . reads_join() . ' WHERE ' . visible_sql() . ' AND t.deleted = 0 ORDER BY t.last_post_at DESC LIMIT 40');
    $button = me() ? action_button('act', array('do' => 'readall'), 'Отметить всё прочитанным', 'btn ghost') : '';
    layout('Новое', crumbs(array(array('Новое', null))) . '<div class="pagehead"><div><h1>Новое на форуме</h1><p>Темы, в которых писали последними</p></div>' . $button . '</div><section class="block list">'
        . ($list ? thread_rows($list, true) : '<div class="blank">' . icon('chat') . '<p>Пока тихо.</p></div>') . '</section>', array('nav' => 'new'));
}

function page_search(): void
{
    $query = get('q', 60);
    $result = '';
    if (mb_strlen($query) >= 3) {
        if (!throttle('search:' . client_ip(), 20, 60)) fail(429, 'Подождите минуту перед следующим поиском.');
        $like = '%' . addcslashes($query, '%_\\') . '%';
        $mods = array(0);
        foreach (forums() as $id => $f) if (level($f) >= 3) $mods[] = $id;
        $list = rows('SELECT t.*, r.post_id AS read_post FROM of_threads t ' . reads_join() . ' WHERE ' . visible_sql() . ' AND t.deleted = 0 AND (t.title LIKE ? OR EXISTS (SELECT 1 FROM of_posts p WHERE p.thread_id = t.id AND p.deleted = 0 AND p.body LIKE ?)) ORDER BY t.last_post_at DESC LIMIT 40', array($like, $like));
        $result = '<section class="block list">' . ($list ? thread_rows($list, true) : '<div class="blank">' . icon('search') . '<p>Ничего не нашлось.</p></div>') . '</section>';
    } elseif ($query !== '') $result = '<div class="alert warn">Введите хотя бы 3 символа.</div>';
    layout('Поиск', crumbs(array(array('Поиск', null))) . '<div class="pagehead"><div><h1>Поиск</h1><p>По названиям тем и тексту сообщений</p></div></div>'
        . '<form class="searchbig" action="./"><input type="hidden" name="p" value="search"><input name="q" value="' . e($query) . '" maxlength="60" placeholder="Например, ник нарушителя" autofocus><button class="btn">Найти</button></form>' . $result);
}

function member_card(array $u): string
{
    return '<div class="member">' . avatar($u, 'l') . '<div>' . username($u) . banners($u) . '<div class="sub">' . plural((int)$u['posts'], 'сообщение', 'сообщения', 'сообщений') . ' · с ' . date('d.m.Y', (int)$u['created_at']) . '</div></div></div>';
}

function page_members(): void
{
    $name = get('name', 30);
    $where = 'confirmed = 1'; $params = array();
    if ($name !== '') { $where .= ' AND name LIKE ?'; $params[] = '%' . addcslashes($name, '%_\\') . '%'; }
    $total = (int)val("SELECT COUNT(*) FROM of_users WHERE $where", $params);
    $pages = max(1, (int)ceil($total / 24));
    $page = max(1, min($pages, num('page') ?: 1));
    $list = rows("SELECT * FROM of_users WHERE $where ORDER BY id DESC LIMIT 24 OFFSET " . (($page - 1) * 24), $params);
    $cards = implode('', array_map('member_card', $list));
    layout('Участники', crumbs(array(array('Участники', null))) . '<div class="pagehead"><div><h1>Участники</h1><p>Всего: ' . $total . '</p></div></div>'
        . '<form class="searchbig" action="./"><input type="hidden" name="p" value="members"><input name="name" value="' . e($name) . '" maxlength="30" placeholder="Ник участника"><button class="btn">Найти</button></form>'
        . '<div class="members">' . ($cards ?: '<p class="sub">Никого не нашлось.</p>') . '</div>' . pager($page, $pages, 'members', $name !== '' ? array('name' => $name) : array()), array('nav' => 'members'));
}

function page_team(): void
{
    $all = rows("SELECT * FROM of_users WHERE role <> 'player' OR extra_roles <> '' ORDER BY name");
    $content = '';
    foreach (roles() as $key => $r) {
        if (!$r['team'] && !in_array($key, array('leader', 'subleader'), true)) continue;
        $group = array_filter($all, fn($u) => user_roles(array('first_role' => '') + $u)[0] === $key);
        if (!$group) continue;
        $content .= '<h2 class="group" style="--c:' . $r['c'] . '">' . e($r['name']) . '</h2><div class="members">' . implode('', array_map('member_card', $group)) . '</div>';
    }
    layout('Команда', crumbs(array(array('Команда', null))) . '<div class="pagehead"><div><h1>Команда проекта</h1><p>Те, кто следит за порядком на сервере и форуме</p></div></div>'
        . ($content ?: '<p class="sub">Роли ещё не выданы.</p>'), array('nav' => 'team'));
}
