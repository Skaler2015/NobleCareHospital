<?php
// Daily totals only: which page, and whether call / WhatsApp was tapped. Nothing about the visitor.
declare(strict_types=1);
require __DIR__ . '/lib.php';
need_post();
$e = str('e', 10); $page = str('p', 80);
if (db() && in_array($e, ['view', 'call', 'wa', 'map'], true) && preg_match('#^[a-z0-9/-]+\.html$#', $page) && (is_file(dirname(__DIR__) . '/' . $page) || is_file(__DIR__ . '/tpl/' . $page)))
    q('INSERT INTO hits(day,event,page,n) VALUES(?,?,?,1) ON CONFLICT(day,event,page) DO UPDATE SET n=n+1', [date('Y-m-d'), $e, $page]);
if (db()) q('DELETE FROM wa_chat WHERE at<?', [time() - 3600]); // unfinished WhatsApp bookings
http_response_code(204);
