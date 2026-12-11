<?php
declare(strict_types=1);
if (!defined('ONYX')) exit;

const MEDIA_LIMITS = array('image' => 10, 'video' => 64, 'audio' => 20, 'file' => 10);
const MEDIA_DAY = 300;
const MEDIA_LOCAL = '~^media/u/[a-f0-9]{24}\.(jpg|gif|mp4|mov|webm|mp3|m4a|ogg|wav|pdf|txt)$~';

function ini_bytes(string $name): int
{
    $v = trim((string)ini_get($name));
    $n = (int)$v;
    $unit = strtolower(substr($v, -1));
    return $n * ($unit === 'g' ? 1073741824 : ($unit === 'm' ? 1048576 : ($unit === 'k' ? 1024 : 1)));
}

function media_max(string $kind): int
{
    $limits = array(MEDIA_LIMITS[$kind] * 1048576);
    if (ini_bytes('upload_max_filesize') > 0) $limits[] = ini_bytes('upload_max_filesize');
    if (ini_bytes('post_max_size') > 65536) $limits[] = ini_bytes('post_max_size') - 65536;
    return min($limits);
}

function size_text(int $bytes): string
{
    return $bytes >= 1048576 ? round($bytes / 1048576, 1) . ' МБ' : max(1, (int)round($bytes / 1024)) . ' КБ';
}

function media_type(string $path, string $original): ?array
{
    $head = (string)file_get_contents($path, false, null, 0, 64);
    $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    if (str_starts_with($head, "\xFF\xD8\xFF") || str_starts_with($head, "\x89PNG\r\n\x1A\n")) return array('image', 'jpg');
    if (str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP') return array('image', 'jpg');
    if (str_starts_with($head, 'GIF87a') || str_starts_with($head, 'GIF89a')) return array('image', 'gif');
    if (substr($head, 4, 4) === 'ftyp') {
        $brand = substr($head, 8, 4);
        if (in_array($brand, array('M4A ', 'M4B '), true) || $ext === 'm4a') return array('audio', 'm4a');
        if (in_array($brand, array('heic', 'heix', 'mif1', 'avif'), true)) return null;
        return array('video', $brand === 'qt  ' ? 'mov' : 'mp4');
    }
    if (str_starts_with($head, "\x1A\x45\xDF\xA3") && str_contains($head, 'webm')) return array('video', 'webm');
    if (str_starts_with($head, 'OggS')) return array('audio', 'ogg');
    if (str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WAVE') return array('audio', 'wav');
    if ($ext === 'mp3' && (str_starts_with($head, 'ID3') || (strlen($head) > 1 && $head[0] === "\xFF" && (ord($head[1]) & 0xE0) === 0xE0))) return array('audio', 'mp3');
    if (str_starts_with($head, '%PDF-')) return array('file', 'pdf');
    if (($ext === 'txt' || $ext === 'log') && filesize($path) <= 2 * 1048576 && !str_contains((string)file_get_contents($path), "\0")) return array('file', 'txt');
    return null;
}

function media_save(array $file): array
{
    if (!isset($file['error']) || is_array($file['error'])) return array('error' => 'Файл не загрузился.');
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) return array('error' => 'Файл слишком большой для хостинга (до ' . size_text(media_max('video')) . ').');
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) return array('error' => 'Файл не загрузился. Попробуйте ещё раз.');
    $type = media_type($file['tmp_name'], (string)$file['name']);
    if (!$type) return array('error' => 'Такой файл прикрепить нельзя. Можно: картинки и GIF, видео MP4 / WEBM / MOV, звук MP3 / OGG / WAV / M4A, PDF и TXT.');
    [$kind, $ext] = $type;
    if ($file['size'] > media_max($kind)) return array('error' => 'Файл больше ' . size_text(media_max($kind)) . '. Длинное видео залейте на YouTube или Rutube и вставьте ссылку.');
    if (!is_team() && (int)val('SELECT COALESCE(SUM(size), 0) FROM of_files WHERE user_id = ? AND created_at > ?', array(uid(), time() - 86400)) + $file['size'] > MEDIA_DAY * 1048576)
        return array('error' => 'За сутки можно загрузить не больше ' . MEDIA_DAY . ' МБ. Попробуйте завтра или вставьте ссылку.');

    $path = 'media/u/' . bin2hex(random_bytes(12)) . '.' . $ext;
    if ($kind === 'image' && $ext === 'jpg') {
        $error = upload_image($file, ROOT . '/' . $path, 2560, 2560, false, media_max('image'));
        if ($error !== '') return array('error' => $error);
    } else {
        if ($kind === 'image') {
            $info = @getimagesize($file['tmp_name']);
            if (!$info || $info[2] !== IMAGETYPE_GIF || $info[0] * $info[1] > 17000000) return array('error' => 'Картинку не удалось прочитать.');
        }
        if (!is_dir(ROOT . '/media/u') && !@mkdir(ROOT . '/media/u', 0755, true)) return array('error' => 'Не удалось создать папку: проверьте права на папку media.');
        if (!@move_uploaded_file($file['tmp_name'], ROOT . '/' . $path)) return array('error' => 'Не удалось сохранить файл: проверьте права на папку media.');
        @chmod(ROOT . '/' . $path, 0644);
    }
    clearstatcache();
    $name = trim(mb_substr(preg_replace('/[^\p{L}\p{N} _.\-()]/u', '', basename((string)$file['name'])) ?? '', -80)) ?: "файл.$ext";
    insert('of_files', array('user_id' => uid(), 'path' => $path, 'name' => $name, 'kind' => $kind, 'size' => (int)filesize(ROOT . '/' . $path), 'created_at' => time()));
    return array('url' => $path, 'kind' => $kind, 'name' => $name);
}

function video_embed(string $url): string
{
    $src = '';
    if (preg_match('~^https?://(?:www\.|m\.)?(?:youtu\.be/|youtube\.com/(?:watch\?(?:[^ #]*&)?v=|shorts/|embed/|live/))([A-Za-z0-9_-]{11})~', $url, $m)) $src = 'https://www.youtube-nocookie.com/embed/' . $m[1];
    elseif (preg_match('~^https?://(?:www\.)?rutube\.ru/(?:video|shorts|play/embed)/([a-f0-9]{32})~', $url, $m)) $src = 'https://rutube.ru/play/embed/' . $m[1];
    elseif (preg_match('~^https?://(?:www\.|m\.)?(?:vk\.com|vkvideo\.ru|vk\.ru)/(?:[^ ]*[?&]z=)?(?:video|clip)(-?\d{1,15})_(\d{1,15})~', $url, $m)) $src = "https://vk.com/video_ext.php?oid={$m[1]}&id={$m[2]}";
    elseif (preg_match('~^https?://(?:clips\.twitch\.tv/|(?:www\.)?twitch\.tv/[A-Za-z0-9_]+/clip/)([A-Za-z0-9_-]{5,100})~', $url, $m))
        $src = 'https://clips.twitch.tv/embed?clip=' . $m[1] . '&parent=' . rawurlencode((string)(parse_url(setting('base_url'), PHP_URL_HOST) ?: 'forum.onyx-rp.ru')) . '&autoplay=false';
    elseif (preg_match('~^https?://(?:www\.)?twitch\.tv/videos/(\d{5,15})~', $url, $m))
        $src = 'https://player.twitch.tv/?video=' . $m[1] . '&parent=' . rawurlencode((string)(parse_url(setting('base_url'), PHP_URL_HOST) ?: 'forum.onyx-rp.ru')) . '&autoplay=false';
    elseif (preg_match('~^https?://(?:www\.)?streamable\.com/(?:e/)?([a-z0-9]{4,12})(?:[?#]|$)~', $url, $m)) $src = 'https://streamable.com/e/' . $m[1];
    if ($src === '') return '';
    return '<div class="bb-video"><iframe src="' . e($src) . '" title="Видео" allow="fullscreen; encrypted-media; picture-in-picture" allowfullscreen loading="lazy"></iframe></div>';
}
