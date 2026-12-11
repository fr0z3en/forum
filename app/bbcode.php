<?php
declare(strict_types=1);
if (!defined('ONYX')) exit;

const BB_TAGS = array('b', 'i', 'u', 's', 'url', 'img', 'quote', 'spoiler', 'list', 'color', 'size', 'center', 'video', 'audio', 'file', 'indent', 'code');

function bb(string $text): string
{
    $parts = preg_split('/(\[\/?(?:' . implode('|', BB_TAGS) . ')(?:=[^\]\n]{0,300}|\s[^\]\n]{0,200})?\]|\[\*\])/iu', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
    if ($parts === false) return nl2br(e($text));
    $stack = array(array('tag' => '', 'arg' => '', 'open' => '', 'kids' => array()));
    $raw = '';
    foreach ($parts as $i => $part) {
        if ($part === '') continue;
        $top = count($stack) - 1;
        $is_tag = $i % 2 === 1;
        if ($raw !== '' && !($is_tag && strtolower($part) === "[/$raw]")) { $stack[$top]['kids'][] = $part; continue; }
        if (!$is_tag || $part === '[*]') { $stack[$top]['kids'][] = $part; continue; }
        preg_match('/^\[(\/?)([a-z]+)(.*)\]$/isu', $part, $m);
        $tag = strtolower($m[2]);
        if ($m[1] === '') {
            if (count($stack) > 12) { $stack[$top]['kids'][] = $part; continue; }
            $arg = $m[3] !== '' && $m[3][0] === '=' ? substr($m[3], 1) : trim($m[3]);
            $stack[] = array('tag' => $tag, 'arg' => $arg, 'open' => $part, 'kids' => array());
            if ($tag === 'code') $raw = 'code';
            continue;
        }
        $at = 0;
        for ($k = $top; $k > 0; $k--) if ($stack[$k]['tag'] === $tag) { $at = $k; break; }
        if (!$at) { $stack[$top]['kids'][] = $part; continue; }
        while (count($stack) - 1 > $at) bb_unclosed($stack);
        $node = array_pop($stack);
        $stack[count($stack) - 1]['kids'][] = $node;
        if ($tag === 'code') $raw = '';
    }
    while (count($stack) > 1) bb_unclosed($stack);
    return bb_render($stack[0]['kids'], false);
}

function bb_unclosed(array &$stack): void
{
    $node = array_pop($stack);
    $top = count($stack) - 1;
    $stack[$top]['kids'] = array_merge($stack[$top]['kids'], array($node['open']), $node['kids']);
}

function bb_plain(array $kids): string
{
    $out = '';
    foreach ($kids as $k) $out .= is_string($k) ? $k : bb_plain($k['kids']);
    return trim($out);
}

function bb_url(string $url): ?string
{
    $url = trim($url, " \t\n\"'");
    return preg_match('~^https?://[^\s<>"\']{3,500}$~iu', $url) ? $url : null;
}

function bb_link(string $url, string $inside): string
{
    return '<a href="' . e($url) . '" target="_blank" rel="nofollow noopener ugc">' . $inside . '</a>';
}

function bb_text(string $text, bool $in_link): string
{
    if ($in_link) return nl2br(e($text), false);
    $parts = preg_split('~(https?://[^\s<>"\'\[\]]+[^\s<>"\'\[\].,;:!?)])~iu', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: array($text);
    $out = '';
    foreach ($parts as $i => $p) {
        if ($i % 2 === 1 && bb_url($p)) {
            $alone = preg_match('/(^|\n)[ \t]*$/', $parts[$i - 1]) && preg_match('/^[ \t]*(\n|$)/', $parts[$i + 1] ?? '');
            if ($alone) $out .= video_embed($p);
            $out .= bb_link($p, e(mb_strlen($p) > 70 ? mb_substr($p, 0, 55) . '…' : $p));
        } else $out .= nl2br(e($p), false);
    }
    return $out;
}

function bb_render(array $kids, bool $in_link): string
{
    $out = '';
    $count = count($kids);
    for ($i = 0; $i < $count; $i++) {
        $k = $kids[$i];
        if (is_string($k)) {
            $out .= bb_text($k, $in_link);
            continue;
        }
        $tag = $k['tag'];
        $arg = trim($k['arg'], " \"'");
        switch ($tag) {
            case 'b': $out .= '<strong>' . bb_render($k['kids'], $in_link) . '</strong>'; break;
            case 'i': $out .= '<em>' . bb_render($k['kids'], $in_link) . '</em>'; break;
            case 'u': $out .= '<span class="bb-u">' . bb_render($k['kids'], $in_link) . '</span>'; break;
            case 's': $out .= '<s>' . bb_render($k['kids'], $in_link) . '</s>'; break;
            case 'indent': $out .= '<div class="bb-indent">' . bb_render($k['kids'], $in_link) . '</div>'; break;
            case 'center': $out .= '<div class="bb-center">' . bb_render($k['kids'], $in_link) . '</div>'; break;
            case 'color':
                $inner = bb_render($k['kids'], $in_link);
                $out .= preg_match('/^(#[0-9a-f]{3,6}|[a-z]{3,12})$/i', $arg) ? '<span style="color:' . e($arg) . '">' . $inner . '</span>' : $inner;
                break;
            case 'size':
                $inner = bb_render($k['kids'], $in_link);
                $class = in_array($arg, array('small', 'x-small', 'xx-small'), true) ? 'bb-small' : 'bb-large';
                $out .= '<span class="' . $class . '">' . $inner . '</span>';
                break;
            case 'url':
                $url = bb_url($arg !== '' ? $arg : bb_plain($k['kids']));
                $out .= $url && !$in_link ? bb_link($url, bb_render($k['kids'], true)) : bb_render($k['kids'], $in_link);
                break;
            case 'img':
                $url = bb_url(bb_plain($k['kids']));
                if (!$url && preg_match(MEDIA_LOCAL, bb_plain($k['kids']), $m) && in_array($m[1], array('jpg', 'gif'), true)) $url = bb_plain($k['kids']);
                $out .= $url ? '<a class="bb-img" href="' . e($url) . '" target="_blank" rel="noopener"><img src="' . e($url) . '" alt="Изображение" loading="lazy"></a>' : e(bb_plain($k['kids']));
                break;
            case 'video':
            case 'audio':
                $url = bb_plain($k['kids']);
                $ext = preg_match(MEDIA_LOCAL, $url, $m) ? $m[1] : (bb_url($url) && preg_match('~\.(mp4|webm|mov|mp3|m4a|ogg|wav)(\?[^ ]*)?$~i', $url, $m) ? strtolower($m[1]) : '');
                if (in_array($ext, array('mp4', 'webm', 'mov'), true) && !($tag === 'audio' && $ext !== 'webm'))
                    $out .= '<video class="bb-player" src="' . e($url) . '" controls preload="metadata" playsinline></video>';
                elseif (in_array($ext, array('mp3', 'm4a', 'ogg', 'wav'), true)) $out .= '<audio class="bb-player" src="' . e($url) . '" controls preload="metadata"></audio>';
                elseif ($player = video_embed($url)) $out .= $player;
                else $out .= bb_url($url) ? bb_link($url, e($url)) : e($url);
                break;
            case 'file':
                $url = bb_plain($k['kids']);
                if (preg_match(MEDIA_LOCAL, $url, $m)) {
                    $label = $arg !== '' ? $arg : 'файл.' . $m[1];
                    $size = is_file(ROOT . '/' . $url) ? size_text((int)filesize(ROOT . '/' . $url)) : 'файл удалён';
                    $out .= '<a class="bb-file" href="' . e($url) . '" download="' . e($label) . '">' . icon('folder') . '<b>' . e($label) . '</b><small>' . $size . '</small></a>';
                } else $out .= bb_url($url) ? bb_link($url, e($arg !== '' ? $arg : $url)) : e($url);
                break;
            case 'quote':
                $who = '';
                if (preg_match('/^["\']?([^"\']{1,40}?)["\']?(?:\s+(?:post|pid)=["\']?(\d+)["\']?.*)?$/u', trim($k['arg']), $m) && $m[1] !== '') {
                    $who = e($m[1]) . ' писал(а):';
                    if (!empty($m[2])) $who = '<a href="' . e(url('post', array('id' => $m[2]))) . '">' . $who . '</a>';
                }
                $out .= '<blockquote>' . ($who !== '' ? '<cite>' . $who . '</cite>' : '') . '<div>' . bb_render($k['kids'], $in_link) . '</div></blockquote>';
                break;
            case 'spoiler':
                $out .= '<details class="bb-spoiler"><summary>' . e($arg !== '' ? $arg : 'Спойлер') . '</summary><div>' . bb_render($k['kids'], $in_link) . '</div></details>';
                break;
            case 'code': $out .= '<pre><code>' . e(bb_plain($k['kids'])) . '</code></pre>'; break;
            case 'list':
                $items = array(array());
                foreach ($k['kids'] as $kid) {
                    if ($kid === '[*]') $items[] = array(); else $items[count($items) - 1][] = $kid;
                }
                $html = '';
                foreach ($items as $n => $item) {
                    if ($n === 0 && bb_plain($item) === '') continue;
                    $html .= '<li>' . preg_replace('~(<br>\s*)+$~', '', bb_render($item, $in_link)) . '</li>';
                }
                $name = $arg === '1' ? 'ol' : 'ul';
                $out .= "<$name>$html</$name>";
                break;
        }
        if (in_array($tag, array('quote', 'spoiler', 'list', 'code', 'center', 'video', 'audio', 'file', 'indent'), true) && isset($kids[$i + 1]) && is_string($kids[$i + 1]))
            $kids[$i + 1] = preg_replace('/^\n/', '', $kids[$i + 1]);
    }
    return $out;
}

function bb_excerpt(string $text, int $length = 140): string
{
    $text = preg_replace('/\[quote[^\]]*\].*?\[\/quote\]/isu', ' ', $text) ?? $text;
    $text = preg_replace('/\[(img|video|audio|file)[^\]]*\].*?\[\/\1\]/isu', ' [вложение] ', $text) ?? $text;
    $text = preg_replace('/\[\/?(?:' . implode('|', BB_TAGS) . '|\*)[^\]]*\]/iu', ' ', $text) ?? $text;
    $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    return mb_strlen($text) > $length ? mb_substr($text, 0, $length - 1) . '…' : $text;
}
