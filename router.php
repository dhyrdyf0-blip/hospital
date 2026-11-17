<?php
// Router for PHP's development server: php -S 0.0.0.0:8080 -t <document-root> router.php
require_once __DIR__.'/config/config.php';
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
if ($path !== BASE_URL && !str_starts_with($path, BASE_URL.'/')) show_error_page(404);
$relative = substr($path, strlen(BASE_URL));
if (preg_match('~^/(config|includes|database|tests)(/|$)~', $relative)) show_error_page(403);
$file = realpath(__DIR__.$relative);
if (!$file || ($file !== __DIR__ && !str_starts_with($file, __DIR__.DIRECTORY_SEPARATOR))) show_error_page(404);
if (is_dir($file)) $file .= '/index.php';
if (!is_file($file)) show_error_page(404);
if (preg_match('/\.(sql|log|jsonl)$/i', $file) || str_contains($relative, '/.')) show_error_page(403);
return false;
