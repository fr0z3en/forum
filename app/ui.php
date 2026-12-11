<?php
declare(strict_types=1);
if (!defined('ONYX')) exit;

function icon(string $name, string $class = ''): string
{
    static $paths = array(
        'news' => '<path d="M3 11v3a1 1 0 0 0 1 1h2l4 5V5L6 10H4a1 1 0 0 0-1 1Z"/><path d="M14 8a5 5 0 0 1 0 9M17.5 5a9.5 9.5 0 0 1 0 15"/>',
        'book' => '<path d="M12 6C10 4.500 7 4 3 4.500V19c4-.5 7 0 9 1.500 2-1.500 5-2 9-1.500V4.500c-4-.5-7 0-9 1.500Z"/><path d="M12 6v14.500"/>',
        'scale' => '<path d="M12 3v18M7 21h10M4 7h16M12 5l-8 2M12 5l8 2"/><path d="m4 7-2.500 6a3 3 0 0 0 5 0L4 7Zm16 0-2.500 6a3 3 0 0 0 5 0L20 7Z"/>',
        'shield' => '<path d="M12 3 4.500 6v5.500C4.500 16.500 7.600 19.800 12 21.500c4.400-1.700 7.500-5 7.500-10V6L12 3Z"/><path d="M12 8v5M12 16.200v.3"/>',
        'unlock' => '<rect x="4.500" y="10.500" width="15" height="10" rx="2"/><path d="M8 10.500V7.500a4 4 0 0 1 7.800-1.300M12 14.500v2.500"/>',
        'bank' => '<path d="M3 9.500 12 4l9 5.500H3ZM5.500 10v8M10 10v8M14 10v8M18.500 10v8M3 20.500h18"/>',
        'skull' => '<path d="M12 3a8 8 0 0 0-8 8c0 2.800 1.300 4.800 3 6v3.500h10V17c1.700-1.200 3-3.200 3-6a8 8 0 0 0-8-8Z"/><circle cx="9" cy="11.500" r="1.500"/><circle cx="15" cy="11.500" r="1.500"/><path d="M10.500 20.500v-2M13.500 20.500v-2"/>',
        'crown' => '<path d="m4 18-1-11 5 4 4-6 4 6 5-4-1 11H4ZM4.500 21h15"/>',
        'pen' => '<path d="M4 20h4L19.500 8.500a2.800 2.800 0 0 0-4-4L4 16v4ZM13.500 6.500l4 4"/>',
        'wrench' => '<path d="M14.500 6a4.500 4.500 0 0 0-5.700 5.700L3.500 17a2.100 2.100 0 0 0 3 3l5.300-5.300A4.500 4.500 0 0 0 17.500 9l-3 3-2.500-2.500 3-3Z"/>',
        'chat' => '<path d="M4 5h16v11H10l-5 4v-4H4V5Z"/><path d="M8 9.500h8M8 12.500h5"/>',
        'lock' => '<rect x="4.500" y="10.500" width="15" height="10" rx="2"/><path d="M8 10.500v-3a4 4 0 0 1 8 0v3"/>',
        'folder' => '<path d="M3 6h6l2 2.500h10V19H3V6Z"/>',
        'pin' => '<path d="M9 3h6l-1 6 4 3.500V15H6v-2.500L10 9 9 3ZM12 15v6"/>',
        'search' => '<circle cx="10.500" cy="10.500" r="6.500"/><path d="m15.500 15.500 5 5"/>',
        'bell' => '<path d="M6 17V10a6 6 0 0 1 12 0v7l1.500 1.500h-15L6 17ZM10 21h4"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'heart' => '<path d="M12 20S3.500 15 3.500 9a4.500 4.500 0 0 1 8.500-2 4.500 4.500 0 0 1 8.500 2c0 6-8.500 11-8.500 11Z"/>',
        'quote' => '<path d="M5 17c3-1 4-3 4-5H5V7h5v6c0 3-2 5-5 6v-2Zm9 0c3-1 4-3 4-5h-4V7h5v6c0 3-2 5-5 6v-2Z"/>',
        'edit' => '<path d="M4 20h4L19 9l-4-4L4 16v4Z"/>',
        'trash' => '<path d="M5 7h14M10 7V4.500h4V7M7 7l1 13h8l1-13"/>',
        'eye' => '<path d="M2.500 12S6 5.500 12 5.500 21.500 12 21.500 12 18 18.500 12 18.500 2.500 12 2.500 12Z"/><circle cx="12" cy="12" r="2.800"/>',
        'image' => '<rect x="3.500" y="5" width="17" height="14" rx="2"/><path d="m6 17 4.500-5 3 3 2-2L19 17"/><circle cx="15.500" cy="9" r="1.200"/>',
        'link' => '<path d="M10 14a4 4 0 0 0 5.700 0l3-3a4 4 0 0 0-5.700-5.700l-1 1M14 10a4 4 0 0 0-5.700 0l-3 3a4 4 0 0 0 5.700 5.700l1-1"/>',
        'video' => '<rect x="3" y="6" width="13" height="12" rx="2"/><path d="m16 11 5-3v8l-5-3"/>',
        'list' => '<path d="M9 7h11M9 12h11M9 17h11M4.500 7h.2M4.500 12h.2M4.500 17h.2"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'people' => '<circle cx="9" cy="8" r="3.500"/><path d="M2.500 20c.5-4 3-6 6.500-6s6 2 6.500 6M16 4.800a3.500 3.500 0 0 1 0 6.400M18 14.500c2.200.8 3.300 2.600 3.500 5.500"/>',
        'play' => '<path d="M7 4.500v15l12-7.500-12-7.500Z"/>',
        'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
    );
    return '<svg class="ic ' . $class . '" viewBox="0 0 24 24" aria-hidden="true">' . ($paths[$name] ?? $paths['folder']) . '</svg>';
}

function when(int $time): string
{
    $ago = time() - $time;
    if ($ago < 60) $text = 'только что';
    elseif ($ago < 3600) $text = plural(intdiv($ago, 60), 'минуту', 'минуты', 'минут') . ' назад';
    elseif (date('Ymd', $time) === date('Ymd')) $text = 'сегодня в ' . date('H:i', $time);
    elseif (date('Ymd', $time) === date('Ymd', time() - 86400)) $text = 'вчера в ' . date('H:i', $time);
    else $text = date('d.m.Y', $time);
    return '<time datetime="' . date('c', $time) . '" title="' . date('d.m.Y H:i', $time) . '">' . $text . '</time>';
}

function plural(int $n, string $one, string $few, string $many): string
{
    $a = $n % 100; $b = $n % 10;
    $word = $a > 10 && $a < 20 ? $many : ($b === 1 ? $one : ($b >= 2 && $b <= 4 ? $few : $many));
    return "$n $word";
}

function short(int $n): string
{
    return $n >= 10000 ? round($n / 1000, 1) . 'k' : number_format($n, 0, '', ' ');
}

function users(array $ids): array
{
    static $cache = array();
    $need = array_diff(array_unique(array_map('intval', $ids)), array_keys($cache), array(0));
    if ($need) foreach (rows('SELECT * FROM of_users WHERE id IN (' . implode(',', $need) . ')') as $u) $cache[(int)$u['id']] = $u;
    return $cache;
}

function user(int $id): ?array
{
    return users(array($id))[$id] ?? null;
}

function avatar(?array $u, string $size = 'm', bool $link = true): string
{
    $name = $u['name'] ?? '?';
    if ($u && (int)$u['avatar']) $inner = '<img src="media/a/' . (int)$u['id'] . '.jpg?v=' . (int)$u['avatar'] . '" alt="" loading="lazy">';
    else $inner = '<span>' . e(mb_strtoupper(mb_substr($name, 0, 1))) . '</span>';
    $hue = $u ? (int)$u['hue'] : 265;
    $tag = $link && $u ? 'a href="' . e(url('profile', array('id' => $u['id']))) . '"' : 'span';
    return "<$tag class=\"ava ava-$size\" style=\"--h:$hue\" aria-label=\"" . e($name) . '">' . $inner . '</' . ($link && $u ? 'a' : 'span') . '>';
}

function username(?array $u): string
{
    if (!$u) return '<span class="nick">Удалён</span>';
    $key = user_roles($u)[0];
    $style = $key === 'player' ? '' : ' style="color:' . roles()[$key]['c'] . '"';
    $class = is_banned($u) ? 'nick banned' : 'nick';
    return '<a class="' . $class . '" href="' . e(url('profile', array('id' => $u['id']))) . '"' . $style . '>' . e($u['name']) . '</a>';
}

function banners(array $u): string
{
    if (is_banned($u)) return '<div class="banners"><span class="banner banned">Заблокирован на форуме</span></div>';
    $out = '';
    foreach (user_roles($u) as $key) {
        $r = roles()[$key];
        $out .= '<span class="banner' . ($key !== 'player' ? ' glow' : '') . '" style="--c:' . $r['c'] . ';--c2:' . $r['c2'] . '">' . e($r['name']) . '</span>';
    }
    return '<div class="banners">' . $out . '</div>';
}

function status_badge(string $status): string
{
    $all = statuses();
    return isset($all[$status]) ? '<span class="badge s-' . $status . '">' . $all[$status] . '</span>' : '';
}

function pager(int $page, int $pages, string $route, array $args): string
{
    if ($pages < 2) return '';
    $show = array_unique(array_filter(array(1, 2, $page - 1, $page, $page + 1, $pages - 1, $pages), fn($n) => $n >= 1 && $n <= $pages));
    sort($show);
    $out = '';
    $prev = 0;
    foreach ($show as $n) {
        if ($n - $prev > 1) $out .= '<span>…</span>';
        $out .= '<a href="' . e(url($route, $args + ($n > 1 ? array('page' => $n) : array()))) . '"' . ($n === $page ? ' class="on" aria-current="page"' : '') . '>' . $n . '</a>';
        $prev = $n;
    }
    return '<nav class="pager" aria-label="Страницы">' . $out . '</nav>';
}

function crumbs(array $list): string
{
    $out = '<a href="./">Форум</a>';
    foreach ($list as [$title, $link]) $out .= '<i>›</i>' . ($link ? '<a href="' . e($link) . '">' . e($title) . '</a>' : '<span>' . e($title) . '</span>');
    return '<nav class="crumbs" aria-label="Вы здесь">' . $out . '</nav>';
}

function action_button(string $page, array $fields, string $label, string $class = 'btn ghost sm', string $confirm = ''): string
{
    $out = '<form method="post" action="' . e(url($page)) . '" class="inline"' . ($confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . csrf_field();
    foreach ($fields as $k => $v) $out .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    return $out . '<button class="' . $class . '">' . $label . '</button></form>';
}

function editor(string $name, string $value, string $placeholder = 'Напишите сообщение…', bool $required = true, int $rows = 8): string
{
    $buttons = array(
        array('b', '<b>Ж</b>', 'Жирный'), array('i', '<i>К</i>', 'Курсив'), array('u', '<u>Ч</u>', 'Подчёркнутый'), array('s', '<s>З</s>', 'Зачёркнутый'),
        array('url', icon('link'), 'Ссылка'), array('img', icon('image'), 'Картинка по ссылке'), array('video', icon('video'), 'Видео по ссылке (YouTube, Rutube, VK, Twitch)'),
        array('quote', icon('quote'), 'Цитата'), array('list', icon('list'), 'Список'), array('spoiler', 'Спойлер', 'Скрытый текст'),
    );
    $bar = '';
    foreach ($buttons as [$tag, $label, $title]) $bar .= '<button type="button" data-tag="' . $tag . '" title="' . $title . '" aria-label="' . $title . '">' . $label . '</button>';
    $limits = array();
    foreach (array_keys(MEDIA_LIMITS) as $kind) $limits[] = media_max($kind);
    return '<div class="editor"><div class="tools">' . $bar . '<label class="shot" title="Картинки, GIF, видео, звук, PDF и TXT">' . icon('plus') . ' Прикрепить<input type="file" multiple accept="image/png,image/jpeg,image/webp,image/gif,video/mp4,video/webm,video/quicktime,.mp3,.ogg,.wav,.m4a,.pdf,.txt,.log" data-upload data-max="' . max($limits) . '"></label>'
        . '<button type="button" class="see" data-preview>' . icon('eye') . ' Предпросмотр</button></div>'
        . '<textarea name="' . $name . '" rows="' . $rows . '" maxlength="60000" placeholder="' . e($placeholder) . '"' . ($required ? ' required' : '') . '>' . e($value) . '</textarea>'
        . '<div class="uploading" role="status" hidden></div><div class="preview body" hidden></div>'
        . '<div class="mediahint">Файлы можно перетащить в поле или вставить из буфера (Ctrl+V). Картинки до ' . size_text(media_max('image')) . ', видео до ' . size_text(media_max('video')) . '; длинное видео — ссылкой.</div></div>';
}

function asset(string $file): string
{
    return 'assets/' . $file . '?v=' . (is_file(ROOT . '/assets/' . $file) ? substr(md5_file(ROOT . '/assets/' . $file), 0, 8) : '1');
}

function layout(string $title, string $content, array $opt = array()): void
{
    $me = me();
    $current = $opt['nav'] ?? '';
    $nav = array('home' => array('Форум', './'), 'new' => array('Новое', url('new')));
    $rules = forum_by_slug('rules');
    if ($rules) $nav['rules'] = array('Правила', url('forum', array('id' => $rules['id'])));
    $complaints = forum_by_slug('players');
    if ($complaints) $nav['players'] = array('Жалобы', url('forum', array('id' => $complaints['id'])));
    $nav['achievements'] = array('Достижения', url('achievements'));
    $nav['team'] = array('Команда', url('team'));
    $nav['members'] = array('Участники', url('members'));
    $links = '';
    foreach ($nav as $key => [$label, $href]) $links .= '<a href="' . e($href) . '"' . ($key === $current ? ' class="on" aria-current="page"' : '') . '>' . $label . '</a>';
    $site = setting('site_url', '');
    if ($site !== '') $links .= '<a href="' . e($site) . '">Сайт</a>';

    if ($me) {
        $alerts = (int)val('SELECT COUNT(*) FROM of_alerts WHERE user_id = ? AND seen = 0', array($me['id']));
        $right = '<a class="bell" href="' . e(url('alerts')) . '" aria-label="Уведомления">' . icon('bell') . ($alerts ? '<b>' . min(99, $alerts) . '</b>' : '') . '</a>'
            . '<details class="usermenu"><summary>' . avatar($me, 's', false) . '<span>' . e($me['name']) . '</span></summary><div>'
            . '<a href="' . e(url('profile', array('id' => $me['id']))) . '">Мой профиль</a><a href="' . e(url('settings')) . '">Настройки</a>'
            . (can_admin('users') ? '<a href="' . e(url('admin')) . '">Панель управления</a>' : '')
            . action_button('logout', array(), 'Выйти', 'out') . '</div></details>';
    } else {
        $right = '<a class="btn ghost sm" href="' . e(url('login')) . '">Войти</a><a class="btn sm" href="' . e(url('register')) . '">Регистрация</a>';
    }

    $notice = '';
    if ($flash = flash_take()) $notice .= '<div class="alert ' . e($flash[0]) . '" role="status">' . e($flash[1]) . '</div>';
    if ($me && !(int)($me['confirmed'] ?? 1) && ($opt['nav'] ?? '') !== 'confirm') $notice .= '<div class="alert warn">Подтвердите почту, чтобы писать на форуме. <a href="' . e(url('confirm')) . '">Ввести код из письма</a></div>';
    if (is_banned()) $notice .= '<div class="alert bad">Ваш аккаунт заблокирован на форуме до ' . date('d.m.Y H:i', (int)$me['banned_until']) . '. Причина: ' . e($me['ban_reason'] ?: 'не указана') . '</div>';
    $announce = setting('announcement');
    if ($announce !== '' && $current === 'home') $notice .= '<div class="alert info body">' . bb($announce) . '</div>';

    $social = '';
    foreach (array('discord' => 'Discord', 'telegram' => 'Telegram', 'vk' => 'VK') as $key => $label) {
        if (setting($key) !== '') $social .= '<a href="' . e(setting($key)) . '" target="_blank" rel="noopener">' . $label . '</a>';
    }

    echo '<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . e($title) . ($title !== '' ? ' — ' : '') . 'FORUM</title><meta name="description" content="Форум проекта FORUM: новости, правила, жалобы и заявления">'
        . '<meta name="theme-color" content="#0b0a10"><link rel="icon" href="favicon.ico"><link rel="stylesheet" href="' . asset('style.css') . '">'
        . '<script src="' . asset('address.js') . '"></script><script src="' . asset('intro.js') . '"></script><script src="' . asset('app.js') . '" defer></script></head>'
        . (empty($opt['bg']) ? '<body>' : '<body class="has-bg"><div class="pagebg" style="background-image:url(\'' . e($opt['bg']) . '\')"></div>')
        . '<header class="top"><div class="wrap"><a class="logo" href="./" aria-label="FORUM"><img src="assets/logo.svg" alt="FORUM" width="104" height="24"><span>Форум</span></a>'
        . '<button class="burger" type="button" aria-label="Меню" aria-expanded="false">' . icon('menu') . '</button>'
        . '<nav class="menu">' . $links . '</nav>'
        . '<form class="find" action="./" role="search"><input type="hidden" name="p" value="search">' . icon('search') . '<input name="q" placeholder="Поиск по форуму" maxlength="60" aria-label="Поиск"></form>'
        . '<div class="right">' . $right . '</div></div></header>'
        . ($opt['hero'] ?? '')
        . '<main class="wrap">' . $notice . $content . '</main>'
        . '<footer><div class="wrap"><img src="assets/logo.svg" alt="" width="78" height="18"><p>FORUM — игровой проект на платформе RAGE Multiplayer. Не связан с Rockstar Games и Take-Two Interactive.</p>'
        . '<div class="soc"><a href="' . e($site) . '">Сайт проекта</a>' . $social . '</div></div></footer>' . trophy_toast() . '</body></html>';
}

function error_page(int $code, string $message): void
{
    $titles = array(403 => 'Нет доступа', 404 => 'Страница не найдена', 429 => 'Слишком часто');
    $title = $titles[$code] ?? 'Ошибка';
    if ($message === '') $message = $code === 404 ? 'Такой страницы нет или у вас нет к ней доступа.' : 'Это действие вам недоступно.';
    layout($title, '<section class="card narrow center"><div class="code">' . $code . '</div><h1>' . $title . '</h1><p>' . e($message) . '</p><a class="btn" href="./">На главную форума</a></section>');
}
