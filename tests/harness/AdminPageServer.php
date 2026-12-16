<?php

/**
 * TEST ONLY: what serves the pages of harness/AdminPages.php to a browser, run by PHP's built-in server on 127.0.0.1
 * only. A page comes from the folder the suite made (ALFA_ADMIN_PAGES), and a style, a script, a picture, a font or a
 * film from the site's own folders (ALFA_ADMIN_PAGES_ROOT). It runs no code of the site: an address that names anything
 * else, a request a page's script makes among them, is answered 404.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli-server' or exit;

$types = [
    'css' => 'text/css', 'js' => 'text/javascript', 'mjs' => 'text/javascript', 'json' => 'application/json', 'svg' => 'image/svg+xml',
    'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp', 'ico' => 'image/x-icon',
    'woff2' => 'font/woff2', 'woff' => 'font/woff', 'ttf' => 'font/ttf', 'mp4' => 'video/mp4', 'html' => 'text/html; charset=utf-8',
];
$path = rawurldecode((string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH));
$type = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$folder = realpath((string) getenv($type === 'html' ? 'ALFA_ADMIN_PAGES' : 'ALFA_ADMIN_PAGES_ROOT'));
$file = $folder === false || !isset($types[$type]) ? false : realpath($folder . '/' . ($type === 'html' ? basename($path) : $path));

if ($file === false || !is_file($file) || str_contains($path, '..')) {
    http_response_code(404);

    return true;
}

header('Content-Type: ' . $types[$type]);
// The pages share their styles and scripts: the browser asks for each once.
$type === 'html' || header('Cache-Control: max-age=3600');
readfile($file);

return true;
