<?php
// Meta calls this address when a patient writes to the hospital's WhatsApp number.
declare(strict_types=1);
require __DIR__ . '/lib.php';
require __DIR__ . '/bot.php';
if (!db()) json_out(['error' => 'off'], 503);
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $g = fn(string $k) => is_string($_GET[$k] ?? null) ? $_GET[$k] : '';
    $word = setting('bot_verify');
    if ($word === '' || $g('hub_mode') !== 'subscribe' || !hash_equals($word, $g('hub_verify_token'))) json_out(['error' => 'token'], 403);
    header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
    exit(preg_replace('/[^A-Za-z0-9_-]/', '', substr($g('hub_challenge'), 0, 200)));
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['error' => 'method'], 405);
$raw = (string)file_get_contents('php://input', false, null, 0, 1048576);
// Only Meta knows the app secret, so nobody else can speak in a patient's name
$sign = 'sha256=' . hash_hmac('sha256', $raw, setting('bot_secret'));
if (setting('bot_secret') === '' || !hash_equals($sign, (string)($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? ''))) {
    // Signed, but not with our secret: the App secret in the panel is wrong. Noted once a minute at most.
    if (setting('bot_secret') !== '' && isset($_SERVER['HTTP_X_HUB_SIGNATURE_256']) && (int)setting('bot_badsign', '0') < time() - 60) set_setting('bot_badsign', (string)time());
    json_out(['error' => 'sign'], 403);
}
json_then(['ok' => true]);
if (setting('bot_seen') === '') set_setting('bot_seen', date('Y-m-d H:i:s'));
if (setting('bot_badsign') !== '') set_setting('bot_badsign', '');
if (!bot_ready()) { bot_note('मैसेज आया, पर token या Phone number ID सेव नहीं है।'); exit; }
$in = json_decode($raw, true);
foreach ((array)($in['entry'] ?? []) as $e) foreach ((array)($e['changes'] ?? []) as $c) {
    $v = $c['value'] ?? [];
    if (($c['field'] ?? '') !== 'messages') continue;
    if ((string)($v['metadata']['phone_number_id'] ?? '') !== setting('wa_phone_id')) { bot_note('मैसेज किसी दूसरे Phone number ID के लिए आया। "WhatsApp सूचना" पेज पर लिखा ID Meta से मिलाएँ।'); continue; }
    foreach ((array)($v['messages'] ?? []) as $m) {
        if (!is_array($m)) continue;
        try { bot_handle($m); } catch (Throwable $x) { error_log('nch: bot: ' . $x->getMessage() . ' @ ' . $x->getLine()); }
        try { wa_heard(preg_match('/^91([6-9]\d{9})$/', (string)($m['from'] ?? ''), $x) ? $x[1] : '', (int)($m['timestamp'] ?? 0)); } catch (Throwable $x) { error_log('nch: heard: ' . $x->getMessage()); }
    }
}
