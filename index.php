<?php
declare(strict_types=1);
define('ONYX', true);
define('ROOT', __DIR__);
ini_set('display_errors', '0');

require ROOT . '/app/core.php';
require ROOT . '/app/defs.php';
require ROOT . '/app/bbcode.php';
require ROOT . '/app/media.php';
require ROOT . '/app/mail.php';
require ROOT . '/app/trophies.php';
require ROOT . '/app/social.php';
require ROOT . '/app/ui.php';

send_headers();
$page = preg_replace('/[^a-z\-]/', '', (string)($_GET['p'] ?? 'home'));
if ($page === '') $page = 'home';

try {
    db_connect();
    if ($page === 'install' || !installed()) {
        require ROOT . '/app/install.php';
        page_install();
        exit;
    }
    migrate();
    auth_load();
    trophies_tick();

    $routes = array(
        'home' => 'home', 'forum' => 'home', 'new' => 'home', 'search' => 'home', 'members' => 'home', 'team' => 'home',
        'thread' => 'thread', 'post' => 'thread', 'compose' => 'thread', 'edit' => 'thread', 'act' => 'thread', 'preview' => 'thread', 'upload' => 'thread',
        'login' => 'account', 'register' => 'account', 'logout' => 'account', 'forgot' => 'account', 'reset' => 'account',
        'settings' => 'account', 'alerts' => 'account', 'confirm' => 'account',
        'admin' => 'admin',
        'profile' => 'profile', 'showcase' => 'profile', 'achievements' => 'profile', 'follows' => 'profile', 'social' => 'profile',
    );
    if (!isset($routes[$page])) fail(404);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$_POST && ini_bytes('post_max_size') > 0 && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > ini_bytes('post_max_size')) {
            if ($page === 'upload') {
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode(array('error' => 'Файл слишком большой: хостинг принимает до ' . size_text(media_max('video')) . '.'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            fail(413, 'Файл слишком большой.');
        }
        csrf_check();
    }
    require ROOT . '/app/pages/' . $routes[$page] . '.php';
    ('page_' . str_replace('-', '_', $page))();
} catch (HttpFail $e) {
    http_response_code($e->getCode());
    error_page($e->getCode(), $e->getMessage());
} catch (Throwable $e) {
    error_log('FORUM: ' . $e);
    http_response_code(500);
    echo '<!doctype html><meta charset="utf-8"><title>Ошибка</title><body style="background:#0b0a10;color:#eee;font:16px sans-serif;padding:40px">'
        . 'Что-то пошло не так. Попробуйте обновить страницу чуть позже.';
}
