<?php
declare(strict_types=1);
require __DIR__ . '/lib.php';
$f = (string)($_GET['f'] ?? '');
$path = data_dir() . '/photos/' . $f;
if (!preg_match('/^[a-f0-9]{20}\.jpg$/', $f) || !is_file($path)) { http_response_code(404); exit; }
header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($path));
header('Cache-Control: public, max-age=31536000, immutable');
header('X-Content-Type-Options: nosniff');
readfile($path);
