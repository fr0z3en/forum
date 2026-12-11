<?php
declare(strict_types=1);
if (!defined('ONYX')) exit;

const REACTIONS = array('heart' => 'Нравится', 'like' => 'Согласен', 'laugh' => 'Смешно', 'fire' => 'Огонь', 'wow' => 'Удивляет', 'sad' => 'Грустно');

function reaction_img(string $kind, int $size = 20): string
{
    return '<img src="assets/react/' . $kind . '.svg" width="' . $size . '" height="' . $size . '" alt="' . REACTIONS[$kind] . '">';
}

function reactions_for(string $table, string $column, array $ids): array
{
    $ids = implode(',', array_unique(array_map('intval', $ids))) ?: '0';
    $out = array();
    foreach (rows("SELECT l.$column AS target, l.user_id, l.kind, u.name FROM $table l JOIN of_users u ON u.id = l.user_id WHERE l.$column IN ($ids) ORDER BY l.created_at DESC") as $r) {
        $kind = isset(REACTIONS[$r['kind']]) ? $r['kind'] : 'heart';
        $out[$r['target']]['kinds'][$kind][] = $r['name'];
        if ((int)$r['user_id'] === uid()) $out[$r['target']]['mine'] = $kind;
    }
    return $out;
}

function reaction_bar(array $data, bool $can, string $page, array $fields): string
{
    $out = '';
    $mine = $data['mine'] ?? '';
    $kinds = $data['kinds'] ?? array();
    uasort($kinds, fn($a, $b) => count($b) <=> count($a));
    foreach ($kinds as $kind => $names) {
        $who = implode(', ', array_slice($names, 0, 8)) . (count($names) > 8 ? ' и ещё ' . (count($names) - 8) : '');
        $inside = reaction_img($kind) . '<b>' . count($names) . '</b>';
        $title = REACTIONS[$kind] . ': ' . $who;
        $out .= $can ? '<button class="chip-r' . ($mine === $kind ? ' on' : '') . '" name="kind" value="' . $kind . '" title="' . e($title) . '">' . $inside . '</button>'
            : '<span class="chip-r" title="' . e($title) . '">' . $inside . '</span>';
    }
    if ($can) {
        $menu = '';
        foreach (REACTIONS as $kind => $label) $menu .= '<button name="kind" value="' . $kind . '" title="' . $label . '">' . reaction_img($kind, 36) . '<small>' . $label . '</small></button>';
        $out .= '<div class="picker"><button type="button" class="add-r">' . reaction_img('heart') . ' Реакция</button><div class="menu-r">' . $menu . '</div></div>';
    }
    if ($out === '') return '';
    if (!$can) return '<div class="reacts">' . $out . '</div>';
    $hidden = csrf_field();
    foreach ($fields as $k => $v) $hidden .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    return '<form method="post" action="' . e(url($page)) . '" class="reacts">' . $hidden . $out . '</form>';
}

function react(string $table, string $column, int $id, string $kind): bool
{
    if (!isset(REACTIONS[$kind])) fail(404);
    if (!throttle('react:' . uid(), 40, 60)) fail(429, 'Подождите немного.');
    $old = val("SELECT kind FROM $table WHERE $column = ? AND user_id = ?", array($id, uid()));
    if ($old === $kind) { q("DELETE FROM $table WHERE $column = ? AND user_id = ?", array($id, uid())); return false; }
    q("INSERT INTO $table ($column, user_id, kind, created_at) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE kind = ?", array($id, uid(), $kind, time(), $kind));
    return $old === null;
}

function likes_recount(int $user_id): void
{
    q('UPDATE of_users SET likes = (SELECT COUNT(*) FROM of_likes l JOIN of_posts p ON p.id = l.post_id WHERE p.user_id = ?)
        + (SELECT COUNT(*) FROM of_wall_likes l JOIN of_wall w ON w.id = l.wall_id WHERE w.author_id = ?) WHERE id = ?', array($user_id, $user_id, $user_id));
}

function alert_social(int $to, string $kind, int $profile, string $text = ''): void
{
    if ($to === uid() || !user($to)) return;
    q('DELETE FROM of_alerts WHERE user_id = ? AND kind = ? AND from_id = ? AND thread_id = 0 AND post_id = ? AND seen = 0', array($to, $kind, uid(), $profile));
    insert('of_alerts', array('user_id' => $to, 'kind' => $kind, 'from_id' => uid(), 'thread_id' => 0, 'post_id' => $profile, 'text' => mb_substr($text, 0, 60), 'created_at' => time()));
}

function follows(int $user_id): bool
{
    return me() && (bool)val('SELECT 1 FROM of_follows WHERE follower_id = ? AND user_id = ?', array(uid(), $user_id));
}

function follow_list(int $user_id, string $which, int $limit): array
{
    [$mine, $other] = $which === 'followers' ? array('user_id', 'follower_id') : array('follower_id', 'user_id');
    return rows("SELECT u.* FROM of_follows f JOIN of_users u ON u.id = f.$other WHERE f.$mine = ? AND u.confirmed = 1 ORDER BY f.created_at DESC LIMIT $limit", array($user_id));
}

function wall_open(array $owner): bool
{
    if (!me() || !confirmed() || is_banned()) return false;
    return (int)$owner['id'] === uid() || !(int)$owner['wall_closed'] || can_admin('users');
}
