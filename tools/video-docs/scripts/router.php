<?php

use Illuminate\Http\Request;

// Only public build assets and branding may bypass Laravel; no public storage or Vite dev server.
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$public = realpath(__DIR__.'/../../../public');
$file = realpath($public.$path);
if ($file && str_starts_with($file, $public.'/') && is_file($file)
    && preg_match('#^/(build/|images/|favicon\.(ico|svg)$)#', $path)) {
    return false;
}

$app = require __DIR__.'/bootstrap.php';
$app->handleRequest(Request::capture());
