<?php

// For PHP's built-in server only: serve real files, send everything else to Symfony.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#^/[\w-]+\.(css|js)$#', $path) && is_file(__DIR__.'/public'.$path)) {
    return false;
}
$_SERVER['SCRIPT_FILENAME'] = __DIR__.'/public/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';
require $_SERVER['SCRIPT_FILENAME'];
