<?php
declare(strict_types=1);
if (!defined('ONYX')) exit;

const SHOWCASE_MAX = 17;
const RARITIES = array('common' => 'Простой', 'uncommon' => 'Необычный', 'rare' => 'Редкий', 'mythic' => 'Мифический', 'legendary' => 'Легендарный');

function trophy_list(): array
{
    static $list = null;
    return $list ??= require ROOT . '/app/content/trophies.php';
}

function rarity_weight(string $rarity): int
{
    return (int)array_search($rarity, array_keys(RARITIES), true);
}

function is_team_user(array $u): bool
{
    foreach (user_roles($u) as $key) if (roles()[$key]['team']) return true;
    return false;
}

function trophy_stats(array $u): array
{
    $id = (int)$u['id'];
    $one = fn(string $sql, array $more = array()) => (int)val($sql, array_merge(array($id), $more));
    $now = new DateTimeImmutable();
    $since = (new DateTimeImmutable())->setTimestamp((int)$u['created_at']);
    $age = $since->diff($now);
    $s = array(
        'likes' => (int)$u['likes'],
        'posts' => $one('SELECT COUNT(*) FROM of_posts p JOIN of_threads t ON t.id = p.thread_id WHERE p.user_id = ? AND p.deleted = 0 AND t.deleted = 0'),
        'threads' => $one('SELECT COUNT(*) FROM of_threads WHERE user_id = ? AND deleted = 0'),
        'views' => $one('SELECT COALESCE(SUM(views), 0) FROM of_threads WHERE user_id = ? AND deleted = 0'),
        'replies' => $one('SELECT COALESCE(MAX(replies), 0) FROM of_threads WHERE user_id = ? AND deleted = 0'),
        'years' => $age->y, 'months' => $age->y * 12 + $age->m,
        'team' => is_team_user($u) && (int)$u['team_since'] ? (new DateTimeImmutable())->setTimestamp((int)$u['team_since'])->diff($now)->y : 0,
        'followers' => $one('SELECT COUNT(*) FROM of_follows WHERE user_id = ?'),
        'following' => $one('SELECT COUNT(*) FROM of_follows WHERE follower_id = ?'),
        'given' => $one('SELECT COUNT(*) FROM of_likes WHERE user_id = ?') + $one('SELECT COUNT(*) FROM of_wall_likes WHERE user_id = ?'),
        'hit' => max($one('SELECT COALESCE(MAX(n), 0) FROM (SELECT COUNT(*) AS n FROM of_likes l JOIN of_posts p ON p.id = l.post_id WHERE p.user_id = ? AND p.deleted = 0 GROUP BY l.post_id) x'),
            $one('SELECT COALESCE(MAX(n), 0) FROM (SELECT COUNT(*) AS n FROM of_wall_likes l JOIN of_wall w ON w.id = l.wall_id WHERE w.author_id = ? AND w.deleted = 0 GROUP BY l.wall_id) x')),
        'streak' => (int)$u['streak'],
        'shots' => $one("SELECT COUNT(*) FROM of_files WHERE user_id = ? AND kind = 'image'"),
        'videos' => $one("SELECT COUNT(*) FROM of_files WHERE user_id = ? AND kind = 'video'"),
        'avatar' => (int)$u['avatar'] ? 1 : 0,
        'profile' => (int)$u['avatar'] && (int)$u['cover'] && $u['game_name'] !== '' && $u['about'] !== '' ? 1 : 0,
        'wall' => $one('SELECT COUNT(*) FROM of_wall WHERE author_id = ? AND deleted = 0'),
        'pioneer' => (int)setting('started') && (int)$u['created_at'] <= (int)setting('started') + 30 * 86400 ? 30 : 0,
        'birthday' => $u['birthday'] !== '' && $u['birthday'] === $now->format('m-d') ? 1 : 0,
    );
    $approved = array_column(rows("SELECT f.slug, COUNT(*) AS n FROM of_threads t JOIN of_forums f ON f.id = t.forum_id WHERE t.user_id = ? AND t.status = 'ok' AND t.deleted = 0 GROUP BY f.slug", array($id)), 'n', 'slug');
    foreach (array('bugs' => 'bugs', 'ideas' => 'ideas', 'helperok' => 'apply', 'leaderok' => 'apply_leader', 'familyok' => 'family_reg', 'govok' => 'gov_join', 'crimeok' => 'crime_join') as $type => $slug) $s[$type] = (int)($approved[$slug] ?? 0);
    $s['complaints'] = (int)($approved['players'] ?? 0) + (int)($approved['staff'] ?? 0) + (int)($approved['leaders'] ?? 0);
    $times = array('night' => 0, 'early' => 0, 'weekend' => 0);
    $winter = array(); $summer = array();
    foreach (rows('SELECT p.created_at FROM of_posts p JOIN of_threads t ON t.id = p.thread_id WHERE p.user_id = ? AND p.deleted = 0 AND t.deleted = 0', array($id)) as $p) {
        $at = (int)$p['created_at'];
        $hour = (int)date('G', $at); $month = (int)date('n', $at); $day = (int)date('j', $at); $year = (int)date('Y', $at);
        if ($hour >= 2 && $hour < 5) $times['night']++;
        if ($hour >= 5 && $hour < 8) $times['early']++;
        if ((int)date('N', $at) >= 6) $times['weekend']++;
        if (($month === 12 && $day >= 15) || ($month === 1 && $day <= 15)) { $season = $month === 1 ? $year - 1 : $year; $winter[$season] = ($winter[$season] ?? 0) + 1; }
        if ($month >= 6 && $month <= 8) $summer[$year] = ($summer[$year] ?? 0) + 1;
    }
    return $s + $times + array('winter' => $winter ? max($winter) : 0, 'summer' => $summer ? max($summer) : 0);
}

function holiday(int $number): bool
{
    $today = date('m-d');
    return match ($number) {
        1 => $today === '12-31' || $today === '01-01',
        2 => $today === '10-31',
        3 => $today === '02-23',
        4 => $today === '03-08',
        5 => (int)setting('started') && $today === date('m-d', (int)setting('started')) && date('Y') > date('Y', (int)setting('started')),
        default => false,
    };
}

function trophies_of(int $user_id): array
{
    return trophies_for(array($user_id))[$user_id] ?? array();
}

function trophies_for(array $ids): array
{
    $ids = implode(',', array_unique(array_map('intval', $ids))) ?: '0';
    $out = array();
    foreach (rows("SELECT * FROM of_trophies WHERE user_id IN ($ids) AND revoked = 0 ORDER BY awarded_at DESC, trophy") as $r) {
        if (isset(trophy_list()[$r['trophy']])) $out[(int)$r['user_id']][$r['trophy']] = $r;
    }
    return $out;
}

function trophy_give(int $user_id, string $key, int $by = 0, string $note = ''): bool
{
    $have = row('SELECT * FROM of_trophies WHERE user_id = ? AND trophy = ?', array($user_id, $key));
    if ($have && (!$have['revoked'] || !$by)) return false;
    if ($have) update('of_trophies', array('revoked' => 0, 'awarded_at' => time(), 'awarded_by' => $by, 'note' => $note, 'seen' => 0), 'user_id = ? AND trophy = ?', array($user_id, $key));
    else q('INSERT IGNORE INTO of_trophies (user_id, trophy, awarded_at, awarded_by, note) VALUES (?, ?, ?, ?, ?)', array($user_id, $key, time(), $by, $note));
    insert('of_alerts', array('user_id' => $user_id, 'kind' => 'trophy', 'from_id' => $by ?: $user_id, 'thread_id' => 0, 'text' => mb_substr(trophy_list()[$key]['title'], 0, 60), 'created_at' => time()));
    return true;
}

function trophy_check(int $user_id): void
{
    $u = row('SELECT * FROM of_users WHERE id = ?', array($user_id));
    if (!$u || !confirmed($u)) return;
    update('of_users', array('trophies_at' => time()), 'id = ?', array($user_id));
    $have = array_column(rows('SELECT trophy, revoked FROM of_trophies WHERE user_id = ?', array($user_id)), 'revoked', 'trophy');
    $held = user_roles($u);
    foreach (trophy_list() as $key => $t) {
        if (!str_starts_with($key, 'role_')) continue;
        $has = in_array(substr($key, 5), $held, true);
        if ($has && !isset($have[$key])) trophy_give($user_id, $key);
        elseif (!$has && isset($have[$key]) && !$have[$key]) q('DELETE FROM of_trophies WHERE user_id = ? AND trophy = ? AND awarded_by = 0', array($user_id, $key));
    }
    $stats = trophy_stats($u);
    $collectors = array();
    foreach (trophy_list() as $key => $t) {
        if ($t['type'] === '' || isset($have[$key])) continue;
        if ($t['type'] === 'trophies') { $collectors[$key] = $t; continue; }
        $earned = $t['type'] === 'date' ? holiday($t['value']) : ($stats[$t['type']] ?? 0) >= $t['value'];
        if ($earned) trophy_give($user_id, $key);
    }
    if (!$collectors) return;
    $count = count(trophies_of($user_id));
    foreach ($collectors as $key => $t) if ($count >= $t['value']) trophy_give($user_id, $key);
}

function visit_day(array &$u): void
{
    $today = date('Y-m-d');
    if ($u['streak_day'] === $today) return;
    $u['streak'] = $u['streak_day'] === date('Y-m-d', time() - 86400) ? (int)$u['streak'] + 1 : 1;
    $u['streak_day'] = $today;
    $u['trophies_at'] = 0;
    update('of_users', array('streak' => $u['streak'], 'streak_day' => $today, 'trophies_at' => 0), 'id = ?', array($u['id']));
}

function trophies_tick(): void
{
    if (!me() || !confirmed()) return;
    visit_day($GLOBALS['me']);
    if ((int)me()['trophies_at'] < time() - 300) { $GLOBALS['me']['trophies_at'] = time(); trophy_check(uid()); }
}

function showcase_of(array $u, array $have): array
{
    $chosen = (string)($u['showcase'] ?? '');
    if ($chosen === '-') return array();
    if ($chosen !== '') return array_slice(array_values(array_filter(explode(',', $chosen), fn($k) => isset($have[$k]))), 0, SHOWCASE_MAX);
    $keys = array_keys($have);
    $all = trophy_list();
    usort($keys, fn($a, $b) => array(rarity_weight($all[$b]['rarity']), $have[$b]['awarded_at']) <=> array(rarity_weight($all[$a]['rarity']), $have[$a]['awarded_at']));
    return array_slice($keys, 0, SHOWCASE_MAX);
}

function trophy_img(string $key, int $size): string
{
    return '<img src="assets/trophy/' . e($key) . '.webp" width="' . $size . '" height="' . $size . '" alt="' . e(trophy_list()[$key]['title'] ?? '') . '" loading="lazy">';
}

function rarity_pill(string $rarity): string
{
    return '<span class="rar ' . e($rarity) . '">' . (RARITIES[$rarity] ?? '') . '</span>';
}

function trophy_shares(): array
{
    static $shares = null;
    if ($shares !== null) return $shares;
    $total = max(1, (int)val('SELECT COUNT(*) FROM of_users WHERE confirmed = 1'));
    $shares = array();
    foreach (rows('SELECT trophy, COUNT(*) AS n FROM of_trophies WHERE revoked = 0 GROUP BY trophy') as $r) $shares[$r['trophy']] = min(100, $r['n'] * 100 / $total);
    return $shares;
}

function share_text(string $key): string
{
    $v = trophy_shares()[$key] ?? 0;
    return ($v >= 10 || $v == 0 ? (string)round($v) : str_replace('.', ',', (string)round($v, $v < 1 ? 2 : 1))) . '% участников имеют это достижение';
}

function trophy_toast(): string
{
    if (!me() || $_SERVER['REQUEST_METHOD'] !== 'GET') return '';
    $new = rows('SELECT trophy FROM of_trophies WHERE user_id = ? AND seen = 0 AND revoked = 0 ORDER BY awarded_at DESC', array(uid()));
    $new = array_values(array_filter(array_column($new, 'trophy'), fn($k) => isset(trophy_list()[$k])));
    if (!$new) return '';
    update('of_trophies', array('seen' => 1), 'user_id = ?', array(uid()));
    return '<a class="award" href="' . e(url('profile', array('id' => uid(), 'tab' => 'trophies'))) . '">' . trophy_img($new[0], 84) . '<div><small>Новое достижение</small><b>' . e(trophy_list()[$new[0]]['title']) . '</b>'
        . (count($new) > 1 ? '<span>и ещё ' . (count($new) - 1) . '</span>' : '') . '</div></a>';
}
