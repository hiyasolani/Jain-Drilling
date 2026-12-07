<?php
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = __DIR__ . '/..' . $uri;

if ($uri !== '/' && is_file($file) && pathinfo($file, PATHINFO_EXTENSION) === 'php') {
    chdir(dirname($file));
    require $file;
    exit;
}

if (is_dir($file) && is_file(rtrim($file, '/') . '/index.php')) {
    $indexFile = rtrim($file, '/') . '/index.php';
    chdir(dirname($indexFile));
    require $indexFile;
    exit;
}

chdir(__DIR__ . '/..');
require __DIR__ . '/../index.php';
