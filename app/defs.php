<?php
declare(strict_types=1);
if (!defined('ONYX')) exit;

const PANEL_NONE = 0, PANEL_USERS = 1, PANEL_ROLES = 2, PANEL_ALL = 3;

function roles(): array
{
    static $roles = null;
    if ($roles !== null) return $roles;
    $r = fn(string $name, string $c, string $c2, int $col, bool $team, int $panel = PANEL_NONE) => compact('name', 'c', 'c2', 'col', 'team', 'panel');
    return $roles = array(
        'founder' => $r('Руководство', '#ff3d6e', '#7a0f33', 6, true, PANEL_ALL),
        'curator' => $r('Куратор проекта', '#ff2d4d', '#52040f', 5, true, PANEL_ROLES),
        'spec' => $r('Спец. администратор', '#ff4a2b', '#8c1503', 5, true, PANEL_ROLES),
        'chief' => $r('Главный администратор', '#ff6a3d', '#7d2a0c', 5, true, PANEL_ROLES),
        'deputy' => $r('Зам. главного администратора', '#ff8a45', '#80400a', 5, true, PANEL_ROLES),
        'senior' => $r('Старший администратор', '#e8385f', '#5e0a22', 5, true, PANEL_ROLES),
        'admin' => $r('Администратор', '#f0474a', '#6d1111', 5, true, PANEL_ROLES),
        'junior' => $r('Младший администратор', '#f47f7f', '#7a2b2b', 4, true, PANEL_USERS),
        'techchief' => $r('Главный тех. администратор', '#c267dc', '#47185a', 4, true, PANEL_USERS),
        'techadmin' => $r('Тех. администратор', '#9d7bc4', '#3a2352', 4, true, PANEL_USERS),
        'developer' => $r('Разработчик', '#22d3c5', '#0a524c', 4, true),
        'govwatch' => $r('Следящий за гос. структурами', '#4f8bff', '#102f75', 4, true),
        'crimewatch' => $r('Следящий за криминалом', '#c2526a', '#3d0d18', 4, true),
        'famwatch' => $r('Следящий за семьями', '#dd9c55', '#55320c', 4, true),
        'chiefmod' => $r('Главный модератор форума', '#14bd69', '#04472a', 4, true, PANEL_USERS),
        'curforum' => $r('Куратор форума', '#86d933', '#2c5206', 4, true, PANEL_USERS),
        'moder' => $r('Модератор форума', '#2ed27a', '#0b5a30', 4, true, PANEL_USERS),
        'juniormod' => $r('Младший модератор', '#82dcab', '#1f5a3c', 4, true),
        'chiefhelper' => $r('Главный хелпер', '#1fa6e6', '#063f5c', 3, true),
        'helper' => $r('Хелпер', '#33c6e6', '#0b5566', 3, true),
        'support' => $r('Агент поддержки', '#5fd8cf', '#175559', 3, true),
        'staff' => $r('Команда форума', '#ff9a2e', '#8a4700', 1, true),
        'leader' => $r('Лидер фракции', '#f5ae2c', '#7a4d04', 2, false),
        'subleader' => $r('Заместитель лидера', '#dcbc62', '#5a4511', 1, false),
        'family' => $r('Лидер семьи', '#ff7cab', '#6e1d40', 1, false),
        'media' => $r('Медиа', '#e25ad8', '#651660', 1, false),
        'partner' => $r('Партнёр проекта', '#6f7dff', '#1f2878', 1, false),
        'veteran' => $r('Ветеран проекта', '#c9a97a', '#4a371c', 1, false),
        'vip' => $r('VIP', '#9a68ff', '#3b1a80', 1, false),
        'player' => $r('Игрок', '#8a91a6', '#2c303c', 1, false),
    );
}

const COLUMNS = array('Гость', 'Игрок', 'Лидер', 'Хелпер', 'Модератор', 'Админ', 'Руководство');
const LEVELS = array('Не видит', 'Читает', 'Пишет', 'Управляет');

function statuses(): array
{
    return array('wait' => 'На рассмотрении', 'ok' => 'Одобрено', 'no' => 'Отказано', 'closed' => 'Закрыто');
}

function user_roles(?array $u): array
{
    if (!$u) return array();
    $mine = array_filter(array_merge(array($u['role']), explode(',', (string)($u['extra_roles'] ?? ''))));
    $keys = array_values(array_intersect(array_keys(roles()), $mine));
    if (count($keys) > 1) $keys = array_values(array_diff($keys, array('player')));
    if (!$keys) $keys = array('player');
    $first = (string)($u['first_role'] ?? '');
    if (in_array($first, $keys, true)) $keys = array_merge(array($first), array_values(array_diff($keys, array($first))));
    return $keys;
}

function rank(?array $u): int
{
    $order = array_keys(roles());
    $best = count($order);
    foreach (user_roles($u) as $key) $best = min($best, (int)array_search($key, $order, true));
    return $best;
}

function has_role(array $keys, ?array $u = null): bool
{
    return (bool)array_intersect($keys, user_roles($u ?? me()));
}

function is_banned(?array $u = null): bool
{
    $u ??= me();
    return $u && (int)$u['banned_until'] > time();
}

function is_team(): bool
{
    foreach (user_roles(me()) as $key) if (roles()[$key]['team']) return !is_banned();
    return false;
}

function can_admin(string $what): bool
{
    if (!me() || is_banned() || !(int)(me()['confirmed'] ?? 1)) return false;
    $need = array('users' => PANEL_USERS, 'roles' => PANEL_ROLES, 'all' => PANEL_ALL)[$what] ?? null;
    if ($need === null) return false;
    foreach (user_roles(me()) as $key) if (roles()[$key]['panel'] >= $need) return true;
    return false;
}

function level_of(array $forum, ?array $u): int
{
    $access = array_map('intval', explode(',', $forum['access']));
    if (!$u || !(int)($u['confirmed'] ?? 1)) return min(1, $access[0] ?? 0);
    $level = $access[0] ?? 0;
    foreach (user_roles($u) as $key) $level = max($level, $access[roles()[$key]['col']] ?? 0);
    return is_banned($u) ? min(1, $level) : $level;
}

function level(array $forum): int
{
    return level_of($forum, me());
}

function tree(): array
{
    static $tree = null;
    if ($tree !== null) return $tree;
    $tree = array();
    foreach (rows('SELECT * FROM of_categories ORDER BY position, id') as $c) $tree[(int)$c['id']] = $c + array('forums' => array());
    foreach (rows('SELECT * FROM of_forums ORDER BY position, id') as $f) {
        if (isset($tree[(int)$f['category_id']]) && level($f) > 0) $tree[(int)$f['category_id']]['forums'][(int)$f['id']] = $f;
    }
    return $tree = array_filter($tree, fn($c) => $c['forums']);
}

function forums(): array
{
    $all = array();
    foreach (tree() as $c) foreach ($c['forums'] as $id => $f) $all[$id] = $f;
    return $all;
}

function forum_by_slug(string $slug): ?array
{
    foreach (forums() as $f) if ($f['slug'] === $slug) return $f;
    return null;
}

function visible_sql(): string
{
    $full = array(0); $own = array(0); $mod = array(0);
    foreach (forums() as $id => $f) {
        $level = level($f);
        if ($f['own_only'] && $level < 3) $own[] = $id; else $full[] = $id;
        if ($level >= 3) $mod[] = $id;
    }
    $full = implode(',', $full); $own = implode(',', $own); $mod = implode(',', $mod);
    return "(t.forum_id IN ($full) OR (t.forum_id IN ($own) AND (t.user_id = " . uid() . " OR t.announce = 1))) AND (t.deleted = 0 OR t.forum_id IN ($mod))";
}

function default_sections(): array
{
    return array(
        'Информация' => array(
            'news' => array('news', 'Новости проекта', 'Обновления и объявления', '1,1,1,1,3,3,3'),
            'rules' => array('book', 'Правила сервера', 'Общие правила, фракции, семьи', '1,1,1,1,1,3,3'),
        ),
        'Жалобы и обращения' => array(
            'players' => array('scale', 'Жалобы на игроков', 'С доказательствами по форме', '1,2,2,2,2,3,3', 'queue' => 1,
                'form' => "Ваш ник в игре\nНик нарушителя\nДата и время\nЧто произошло *\nПункт правил\nДоказательства (ссылки на видео или скриншоты) *",
                'rules' => 'Одна тема — один нарушитель. Название темы: Ник_нарушителя | что нарушил. Без доказательств жалоба отклоняется.'),
            'staff' => array('shield', 'Жалобы на администрацию', 'Видят только автор и администрация', '0,2,2,0,0,3,3', 'queue' => 1, 'own' => 1,
                'form' => "Ваш ник в игре\nНик администратора\nДата и время\nЧто произошло *\nДоказательства *",
                'rules' => 'Тему видите только вы и администрация проекта.'),
            'appeal' => array('unlock', 'Обжалование наказаний', 'Разбан и снятие наказаний', '0,2,2,0,0,3,3', 'queue' => 1, 'own' => 1,
                'form' => "Ваш ник в игре\nНаказание и срок\nКто выдал\nДата и время\nПочему наказание нужно снять *\nДоказательства *",
                'rules' => 'Тему видите только вы и администрация проекта.'),
        ),
        'Игровые организации' => array(
            'gov' => array('bank', 'Государственные структуры', 'LSPD, EMS, FIB, Sheriff, Army', '1,2,3,2,3,3,3'),
            'crime' => array('skull', 'Криминальные организации', 'Банды и мафии', '1,2,3,2,3,3,3'),
            'family' => array('crown', 'Семьи', 'Наборы и истории семей', '1,2,2,2,3,3,3'),
        ),
        'Заявления' => array(
            'apply' => array('pen', 'Заявления на посты', 'Хелпер, лидер, медиа', '0,2,2,2,2,3,3', 'queue' => 1,
                'form' => "Ваш ник в игре\nНа какой пост\nВозраст\nЧасов на сервере\nОпыт *\nПочему именно вы *"),
        ),
        'Общение' => array(
            'support' => array('wrench', 'Техническая поддержка', 'Проблемы со входом и игрой', '1,2,2,3,3,3,3', 'queue' => 1,
                'form' => "Ваш ник в игре\nЧто не работает *\nЧто вы делали перед этим *\nСкриншот ошибки ?"),
            'talk' => array('chat', 'Свободное общение', 'Всё, что не вошло в другие разделы', '1,2,2,2,3,3,3'),
        ),
        'Служебное' => array(
            'adm' => array('lock', 'Раздел администрации', 'Только для команды проекта', '0,0,0,1,2,3,3'),
        ),
    );
}

function form_fields(string $form): array
{
    $fields = array();
    foreach (explode("\n", $form) as $line) {
        $label = trim(rtrim(trim($line), '*? '));
        if ($label === '') continue;
        $marks = substr(trim($line), -3);
        $fields[] = array('label' => $label, 'long' => str_contains($marks, '*'), 'optional' => str_contains($marks, '?'));
    }
    return $fields;
}
