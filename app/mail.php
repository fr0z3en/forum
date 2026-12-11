<?php
declare(strict_types=1);
if (!defined('ONYX')) exit;

const CODE_MINUTES = 30;
const CODE_TRIES = 5;

function forum_address(array $args = array()): string
{
    return setting('base_url', 'http://localhost/') . ($args ? '?' . http_build_query($args) : '');
}

function letter(string $title, array $lines, string $code = '', array $button = array(), string $foot = ''): array
{
    $text = $title . "\n\n" . implode("\n", $lines) . ($code !== '' ? "\n\nКод: $code" : '') . ($button ? "\n\n{$button[0]}: {$button[1]}" : '') . ($foot !== '' ? "\n\n$foot" : '') . "\n\nFORUM";
    $p = '';
    foreach ($lines as $line) $p .= '<p style="margin:0 0 12px;color:#c9c5d6;font-size:15px;line-height:1.6">' . e($line) . '</p>';
    $html = '<!doctype html><html lang="ru"><body style="margin:0;padding:24px 12px;background:#0b0a10;font-family:Segoe UI,Arial,sans-serif">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:520px;margin:0 auto;background:#15131c;border:1px solid #2a2636;border-radius:14px"><tr><td style="padding:22px 28px;border-bottom:3px solid #8b52f6;color:#ffffff;font-size:22px;font-weight:800;letter-spacing:4px">FORUM <span style="color:#c3a6ff;font-size:12px;letter-spacing:3px">ФОРУМ</span></td></tr>'
        . '<tr><td style="padding:26px 28px"><h1 style="margin:0 0 14px;color:#ffffff;font-size:20px">' . e($title) . '</h1>' . $p
        . ($code !== '' ? '<div style="margin:18px 0;padding:18px;text-align:center;background:#221b36;border:1px solid #8b52f6;border-radius:10px;color:#ffffff;font-size:34px;font-weight:800;letter-spacing:12px">' . e($code) . '</div>' : '')
        . ($button ? '<p style="margin:18px 0 6px"><a href="' . e($button[1]) . '" style="display:inline-block;padding:13px 26px;background:#8b52f6;color:#ffffff;text-decoration:none;border-radius:9px;font-weight:700">' . e($button[0]) . '</a></p>' : '')
        . ($foot !== '' ? '<p style="margin:18px 0 0;color:#8f8a9f;font-size:12px;line-height:1.6">' . e($foot) . '</p>' : '') . '</td></tr></table></body></html>';
    return array($text, $html);
}

function send_mail(string $to, string $subject, string $text, string $html = ''): bool
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
    $from = setting('mail_from') ?: setting('smtp_user') ?: 'noreply@localhost';
    $subject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $host = setting('smtp_host');
    $headers = 'From: =?UTF-8?B?' . base64_encode('FORUM') . "?= <$from>\r\nMIME-Version: 1.0";
    $part = fn(string $type, string $content) => "Content-Type: $type; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($content));
    if ($html === '') {
        $headers .= "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64";
        $body = chunk_split(base64_encode($text));
    } else {
        $edge = 'forum-' . bin2hex(random_bytes(12));
        $headers .= "\r\nContent-Type: multipart/alternative; boundary=\"$edge\"";
        $body = "--$edge\r\n" . $part('text/plain', $text) . "--$edge\r\n" . $part('text/html', $html) . "--$edge--\r\n";
    }
    if ($host === '') return @mail($to, $subject, $body, $headers);

    $port = (int)setting('smtp_port', '465');
    $secure = setting('smtp_secure', 'ssl');
    $socket = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $error, 12);
    if (!$socket) { error_log("FORUM mail: $error"); return false; }
    stream_set_timeout($socket, 12);
    $offered = '';
    $say = function (?string $line, string $expect) use ($socket, &$offered): bool {
        if ($line !== null) fwrite($socket, $line . "\r\n");
        $offered = '';
        do { $answer = fgets($socket, 600); $offered .= (string)$answer; } while (is_string($answer) && strlen($answer) > 3 && $answer[3] === '-');
        if (is_string($answer) && str_starts_with($answer, $expect)) return true;
        error_log('FORUM mail: ' . trim((string)$answer));
        return false;
    };
    $name = parse_url(forum_address(), PHP_URL_HOST) ?: 'localhost';
    $ok = $say(null, '220') && $say("EHLO $name", '250');
    if ($ok && ($secure === 'tls' || ($secure === '' && str_contains($offered, 'STARTTLS'))))
        $ok = $say('STARTTLS', '220') && stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) && $say("EHLO $name", '250');
    if ($ok && setting('smtp_user') !== '') $ok = $say('AUTH LOGIN', '334') && $say(base64_encode(setting('smtp_user')), '334') && $say(base64_encode(setting('smtp_pass')), '235');
    $ok = $ok && $say("MAIL FROM:<$from>", '250') && $say("RCPT TO:<$to>", '25') && $say('DATA', '354')
        && $say("To: <$to>\r\nSubject: $subject\r\nDate: " . date('r') . "\r\nMessage-ID: <" . bin2hex(random_bytes(12)) . "@$name>\r\n$headers\r\n\r\n$body\r\n.", '250');
    @fwrite($socket, "QUIT\r\n");
    fclose($socket);
    return $ok;
}

function mail_later(string $to, string $subject, array $letter): void
{
    static $queue = null;
    if ($queue === null) {
        $queue = new ArrayObject();
        register_shutdown_function(function () use ($queue) {
            if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
            foreach ($queue as [$to, $subject, $letter]) {
                try { send_mail($to, $subject, $letter[0], $letter[1]); } catch (Throwable $e) { error_log('FORUM mail: ' . $e->getMessage()); }
            }
        });
    }
    $queue->append(array($to, $subject, $letter));
}

function confirm_required(): bool
{
    return setting('confirm_mail', '1') === '1';
}

function confirmed(?array $u = null): bool
{
    $u ??= me();
    return $u && (int)($u['confirmed'] ?? 1) === 1;
}

function pending_code(int $user_id): ?array
{
    return row('SELECT * FROM of_codes WHERE user_id = ?', array($user_id));
}

function code_send(array $u, string $email): string
{
    $last = pending_code((int)$u['id']);
    if ($last && (int)$last['sent_at'] > time() - 60) return 'Письмо уже отправлено. Новое можно запросить через минуту.';
    if (!throttle('code-user:' . $u['id'], 6, 3600) || !throttle('code-mail:' . mb_strtolower($email), 8, 86400) || !throttle('code-ip:' . client_ip(), 15, 3600))
        return 'Слишком много писем. Попробуйте позже.';
    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $hash = hash_hmac('sha256', $code, setting('app_key'));
    q('REPLACE INTO of_codes (user_id, email, hash, expires, tries, sent_at) VALUES (?, ?, ?, ?, 0, ?)', array($u['id'], $email, $hash, time() + CODE_MINUTES * 60, time()));
    [$text, $html] = letter('Подтверждение почты', array("Здравствуйте, {$u['name']}!", 'Введите этот код на FORUM. Он действует ' . CODE_MINUTES . ' минут.'), $code, array(),
        'Если вы не регистрировались на форуме, просто не отвечайте на письмо. Никому не сообщайте код.');
    if (send_mail($email, "Код подтверждения: $code — FORUM", $text, $html)) return '';
    return 'Письмо не отправилось. Попробуйте ещё раз через минуту или напишите администрации.';
}

function code_accept(array $u, string $code): string
{
    $c = pending_code((int)$u['id']);
    if (!$c || (int)$c['expires'] < time()) return 'Код устарел. Запросите новый.';
    if ((int)$c['tries'] >= CODE_TRIES) return 'Слишком много неверных попыток. Запросите новый код.';
    q('UPDATE of_codes SET tries = tries + 1 WHERE user_id = ?', array($u['id']));
    if (!hash_equals($c['hash'], hash_hmac('sha256', $code, setting('app_key')))) return 'Код не подходит.';
    if (val('SELECT 1 FROM of_users WHERE email = ? AND id <> ?', array($c['email'], $u['id']))) return 'Эта почта уже занята другим аккаунтом.';
    $first = !confirmed($u);
    update('of_users', array('email' => $c['email'], 'confirmed' => 1), 'id = ?', array($u['id']));
    q('DELETE FROM of_codes WHERE user_id = ?', array($u['id']));
    if ($first) welcome(array('email' => $c['email']) + $u);
    return '';
}

function welcome(array $u): void
{
    mail_later($u['email'], 'Добро пожаловать на FORUM', letter('Добро пожаловать!', array(
        "Здравствуйте, {$u['name']}! Ваша почта подтверждена, аккаунт готов.",
        'Прочитайте правила сервера, расскажите о своём персонаже и заходите в игру.',
    ), '', array('Открыть форум', forum_address())));
}

function drop_unconfirmed(): void
{
    $old = rows('SELECT id FROM of_users u WHERE confirmed = 0 AND created_at < ? AND NOT EXISTS (SELECT 1 FROM of_posts p WHERE p.user_id = u.id)', array(time() - 172800));
    foreach ($old as $u) {
        foreach (array('of_sessions', 'of_codes', 'of_tokens') as $table) q("DELETE FROM $table WHERE user_id = ?", array($u['id']));
        q('DELETE FROM of_users WHERE id = ?', array($u['id']));
    }
}

function notice_mail(array $to, string $kind, array $t, int $post_id, string $detail): void
{
    $wanted = $kind === 'status' ? 'mail_status' : 'mail_replies';
    if (!confirmed($to) || !(int)($to[$wanted] ?? 0) || is_banned($to)) return;
    if (!throttle('notice-user:' . $to['id'], 20, 86400) || !throttle('notice-all', 150, 3600)) return;
    $who = me()['name'] ?? 'Участник';
    $title = $t['title'];
    [$subject, $head, $line] = match ($kind) {
        'status' => array("«{$title}»: {$detail}", 'Решение по вашей теме', "Тема «{$title}» получила статус «{$detail}»."),
        'quote' => array("Вас процитировали в теме «{$title}»", 'Вас процитировали', "$who процитировал(а) ваше сообщение в теме «{$title}»."),
        default => array("Новый ответ в теме «{$title}»", 'Вам ответили', "$who ответил(а) в вашей теме «{$title}»."),
    };
    $link = forum_address($post_id ? array('p' => 'post', 'id' => $post_id) : array('p' => 'thread', 'id' => $t['id']));
    mail_later($to['email'], $subject, letter($head, array($line), '', array('Открыть тему', $link),
        'Отключить такие письма можно в настройках профиля: ' . forum_address(array('p' => 'settings'))));
}
