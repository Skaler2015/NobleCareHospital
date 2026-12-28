<?php
// Every page of the website comes through here (see .htaccess). Without changes in the panel,
// or if anything goes wrong, the ready-made file is sent as it is.
declare(strict_types=1);

$path = ltrim(rawurldecode((string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH)), '/');
if ($path === '' || str_ends_with($path, '/')) $path .= 'index.html';
if (!preg_match('#^(?:(?:en/)?(?:[a-z0-9-]+/)?[a-z0-9-]+\.html|sitemap\.xml)$#', $path)) $path = 'none.html';
$file = __DIR__ . '/' . $path;
$xml = $path === 'sitemap.xml';
$out = is_file($file) ? (string)file_get_contents($file) : null;
$look = $check = false; $to = '';
try {
    require __DIR__ . '/api/lib.php';
    require __DIR__ . '/api/web.php';
    $look = previewing();
    if (preg_match('#^(en/)?tools(/|\.html)#', $path)) {
        // The link for the doctor who checks the tools: the key goes into a cookie and out of the address
        if (is_string($k = $_GET['check'] ?? null)) {
            $ok = $k !== '' && db() && hash_equals(setting('tools_key'), $k);
            setcookie('nch_check', $ok ? $k : '', ['expires' => $ok ? time() + 14 * 86400 : 1, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => PHP_SAPI !== 'cli-server']);
            header('Cache-Control: no-store'); header('Referrer-Policy: no-referrer'); header('Location: /' . $path, true, 302); exit;
        }
        $check = checking();
    }
    // Pages of the accepted schemes exist only here: which ones are accepted is set in the panel
    if ($look || $check || site_changes('live') || (db() && setting('tools') !== '') || (($xml || preg_match('#^(en/)?schemes/#', $path)) && active_schemes(content()))) {
        $c = $look ? draft_content() : content();
        if ($check) { $c['check'] = true; $c['hide'] = array_values(array_diff($c['hide'], ['tools'])); }
        $new = $xml ? web_sitemap((string)$out, $c) : web_page($path, $c);
        // A doctor who left or a hidden page: the old address leads to the list or the home page
        if ($new === null && ($to = web_moved($path, $c)) !== '') $out = null;
        elseif ($new !== null) $out = $new;
    }
} catch (Throwable $e) {
    error_log('nch: page ' . $path . ': ' . $e->getMessage());
    if ($look) $out = '<!DOCTYPE html><meta charset="UTF-8"><title>गड़बड़ी</title><body><p>यह पेज बदलाव के साथ नहीं बन पाया। वेबसाइट पर पुराना पेज चल रहा है।</p>';
}
header('X-Content-Type-Options: nosniff');
if ($to !== '' && !is_file(__DIR__ . $to . (str_ends_with($to, '/') ? 'index.html' : ''))) $to = '';
if ($to !== '') { header('Cache-Control: no-store'); header("Location: $to", true, 302); exit; }
if ($out === null) {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
    echo '<!DOCTYPE html><html lang="hi"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>पेज नहीं मिला | Noble Care Hospital</title><link rel="stylesheet" href="/css/style.css"></head><body><main class="wrap sec"><h1>यह पेज नहीं मिला</h1><p>This page was not found.</p><p><a class="btn main" href="/">होम पेज / Home</a></p></main></body></html>';
    exit;
}
header('Content-Type: ' . ($xml ? 'application/xml' : 'text/html') . '; charset=utf-8');
if ($check && !$look) {
    header('Cache-Control: no-store, private'); header('X-Robots-Tag: noindex');
    $slug = preg_match('#tools/([a-z0-9-]+)\.html$#', $path, $m) ? $m[1] : ''; $on = $slug === '' || in_array($slug, tools_on(), true);
    $say = $slug === '' ? 'डॉक्टर की जाँच के लिए: "जाँच बाकी" वाले टूल मरीज़ों को नहीं दिखते।' : ($on ? 'डॉक्टर की जाँच के लिए: यह टूल वेबसाइट पर चालू है।' : 'डॉक्टर की जाँच के लिए: यह टूल अभी मरीज़ों को नहीं दिखता।');
    echo preg_replace('/<body[^>]*>/', '$0<div class="noprint" lang="hi" style="position:relative;z-index:99;display:flex;flex-wrap:wrap;gap:6px 18px;align-items:center;justify-content:center;padding:10px 16px;background:#7A4B00;color:#fff;font:700 17px/1.5 Mukta,sans-serif;text-align:center"><span>' . $say . '</span><a href="/tools.html" style="color:#fff;text-decoration:underline">सारे टूल</a><a href="/tools.html?check=" style="color:#fff;text-decoration:underline">जाँच बंद करें</a></div>', $out, 1);
    exit;
}
if ($look && !$xml) {
    header('Cache-Control: no-store, private'); header('X-Robots-Tag: noindex');
    $bar = '<div style="position:relative;z-index:99;display:flex;flex-wrap:wrap;gap:6px 18px;align-items:center;justify-content:center;padding:10px 16px;background:#7A4B00;color:#fff;font:700 17px/1.5 Mukta,sans-serif;text-align:center"><span>यह सिर्फ़ आपको दिख रहा है, वेबसाइट पर अभी नहीं डला है।</span><a href="/admin/?p=site&amp;look=off" style="color:#fff;text-decoration:underline">पैनल पर लौटें</a></div>'
        . '<script>document.addEventListener("submit",function(e){if(e.target.matches(".form")){e.preventDefault();e.stopImmediatePropagation();alert("यहाँ से फ़ॉर्म नहीं जाता, यह सिर्फ़ देखने के लिए है।")}},true)</script>';
    echo preg_replace('/<body[^>]*>/', '$0' . $bar, $out, 1);
    exit;
}
$tag = 'W/"' . md5($out) . '"';
header('Cache-Control: no-cache'); header('ETag: ' . $tag); header('Vary: Accept-Encoding');
if (str_contains((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''), md5($out))) { http_response_code(304); exit; }
echo $out;
