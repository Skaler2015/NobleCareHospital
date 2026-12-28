<?php
// Noble Care Hospital: staff panel
declare(strict_types=1);
require __DIR__ . '/../api/lib.php';
require __DIR__ . '/../api/bot.php';
header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'self'; font-src 'self'; script-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store, private');

function e(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function go(string $to, string $msg = '', bool $bad = false): never { if ($msg !== '') $_SESSION['flash'] = [$msg, $bad]; header('Location: ./?' . $to, true, 303); exit; }
function csrf(): string { return '<input type="hidden" name="t" value="' . e($_SESSION['t']) . '">'; }
function act(string $do): string { return csrf() . '<input type="hidden" name="do" value="' . e($do) . '">'; }
function dmy(string $d): string { return $d === '' ? '' : date('d-m-Y', strtotime($d)); }
function field(string $name, string $label, string $value = '', string $hint = '', string $type = 'text', string $attr = ''): string {
    return '<div class="f"><label for="' . $name . '">' . e($label) . '</label><input id="' . $name . '" name="' . $name . '" type="' . $type . '" value="' . e($value) . '" ' . $attr . '>' . ($hint ? '<small>' . e($hint) . '</small>' : '') . '</div>';
}
function area(string $name, string $label, string $value = '', string $hint = '', string $attr = ''): string {
    return '<div class="f"><label for="' . $name . '">' . e($label) . '</label><textarea id="' . $name . '" name="' . $name . '" ' . $attr . (str_contains($attr, 'rows=') ? '' : ' rows="4"') . '>' . e($value) . '</textarea>' . ($hint ? '<small>' . e($hint) . '</small>' : '') . '</div>';
}
function options(array $o, string $sel): string { $h = ''; foreach ($o as $k => $v) $h .= '<option value="' . e($k) . '"' . ((string)$k === $sel ? ' selected' : '') . '>' . e($v) . '</option>'; return $h; }
function doctor_options(string $sel, string $first): string { $o = ['' => $first]; foreach (content()['doctors'] as $d) $o[$d['slug']] = $d['name'][0]; return options($o, $sel); }
/** For filling in OPD hours, photos and numbers: also doctors who are not published yet. */
function panel_doctors(): array { return array_values(array_column(draft_content()['doctors'], null, 'slug') + array_column(content()['doctors'], null, 'slug')); }
function panel_doctor(string $slug): ?array { return find_doctor(['doctors' => panel_doctors()], $slug); }
/** Bookings for Excel. */
function write_csv($o, iterable $rows): void {
    fwrite($o, "\xEF\xBB\xBF");
    $safe = fn($x) => preg_match('/^[=+\-@\t\r]/', (string)$x) ? "'" . $x : $x; // stops Excel running a cell as a formula
    fputcsv($o, ['बुकिंग नंबर', 'नाम', 'मोबाइल', 'विभाग', 'डॉक्टर', 'तारीख़', 'समय', 'स्थिति', 'तकलीफ़', 'कब भेजा'], ',', '"', '');
    foreach ($rows as $a) fputcsv($o, array_map($safe, [$a['ref'], $a['name'], $a['phone'], dept_name($a['dept']), any_doctor($a['doctor'])['name'][0] ?? '', dmy($a['date']), $a['slot'], STATUSES[$a['status']], $a['note'], $a['created']]), ',', '"', '');
}
function audit(string $what): void { global $me; q('INSERT INTO log(at,who,what) VALUES(?,?,?)', [date('Y-m-d H:i:s'), $me['name'] ?? '', $what]); }

require __DIR__ . '/shell.php';

$me = null;
session_name('nch');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => PHP_SAPI !== 'cli-server', 'path' => dirname($_SERVER['SCRIPT_NAME']) . '/']);
ini_set('session.use_strict_mode', '1');
ini_set('session.gc_maxlifetime', '43200');
session_start();
$_SESSION['t'] ??= bin2hex(random_bytes(20));

$missing = array_filter(['pdo_sqlite', 'mbstring'], fn($x) => !extension_loaded($x));
if ($missing) page('पैनल चालू नहीं हो सका', '<p>Hostinger के PHP Configuration में ये extension चालू करें: ' . e(implode(', ', $missing)) . '</p>');
if (!db(true)) page('पैनल चालू नहीं हो सका', '<p>वेबसाइट के फ़ोल्डर के बाहर <b>nch-data</b> फ़ोल्डर नहीं बन पाया। Hostinger के File Manager में <b>public_html के बराबर में</b> (उसके अंदर नहीं) nch-data नाम का फ़ोल्डर बनाएँ और यह पेज दोबारा खोलें।</p>');

$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$do = $post ? str('do', 20) : '';
if ($post && !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) go('p=photos', 'फ़ोटो बहुत बड़ी है। छोटी फ़ोटो चुनें।', true);
if ($post && !hash_equals($_SESSION['t'], str('t', 60))) go('', 'पेज पुराना हो गया था। दोबारा कोशिश करें।', true);

// ---- first set-up, or a forgotten password: proof is a code file only the hosting owner can read ----
$codeFile = data_dir() . '/setup-code.txt';
$users = (int)q('SELECT COUNT(*) FROM users')->fetchColumn();
if (!$users && !is_file($codeFile)) { file_put_contents($codeFile, bin2hex(random_bytes(6)) . "\n", LOCK_EX); @chmod($codeFile, 0600); }
$code = is_file($codeFile) ? trim((string)file_get_contents($codeFile)) : '';
if (strlen($code) >= 8) {
    if ($do === 'setup') {
        $name = str('name', 40); $pw = (string)($_POST['pw'] ?? '');
        if (!allow('setup|' . client(), 10, 3600) || !allow('setup-all', 40, 3600)) go('', 'बहुत बार कोशिश हो चुकी है। एक घंटे बाद करें।', true);
        if (!hash_equals($code, str('code', 60))) go('', 'कोड सही नहीं है। फ़ाइल setup-code.txt से देखकर लिखें।', true);
        if (mb_strlen($name) < 2 || strlen($pw) < 10) go('', 'नाम लिखें और पासवर्ड कम से कम 10 अक्षर का रखें।', true);
        q("INSERT INTO users(name,hash,role) VALUES(?,?,'owner') ON CONFLICT(name) DO UPDATE SET hash=excluded.hash, role='owner'", [$name, password_hash($pw, PASSWORD_DEFAULT)]);
        unlink($codeFile);
        go('', 'पासवर्ड बन गया। अब इसी से लॉगिन करें।');
    }
    page($users ? 'नया पासवर्ड बनाएँ' : 'पैनल पहली बार चालू करें', '<ol class="steps"><li>Hostinger में File Manager खोलें।</li><li>public_html के बराबर वाले फ़ोल्डर <b>nch-data</b> में <b>setup-code.txt</b> खोलें।</li><li>उसमें लिखा कोड यहाँ भरें और अपना पासवर्ड बनाएँ।</li></ol><form method="post" class="box">' . act('setup') . field('code', 'कोड', '', '', 'text', 'required autocomplete="off"') . field('name', 'आपका नाम (लॉगिन के लिए)', '', '', 'text', 'required autocomplete="username"') . field('pw', 'नया पासवर्ड', '', 'कम से कम 10 अक्षर', 'password', 'required minlength="10" autocomplete="new-password"') . '<button class="btn main">चालू करें</button></form>');
}

// ---- login ----
if ($do === 'login') {
    $name = str('name', 40);
    if (!allow('login|' . client(), 12, 900) || !allow('login-user|' . $name, 30, 900)) go('', 'बहुत बार गलत कोशिश हुई। 15 मिनट बाद करें।', true);
    $u = q('SELECT * FROM users WHERE name=?', [$name])->fetch();
    if (!password_verify((string)($_POST['pw'] ?? ''), $u['hash'] ?? '$2y$12$usesomesillystringforePHeE7Qm2uTnR4r9tQm0n8K1xVbYcZ3a') || !$u) go('', 'नाम या पासवर्ड सही नहीं है।', true);
    session_regenerate_id(true);
    $_SESSION = ['t' => bin2hex(random_bytes(20)), 'uid' => $u['id'], 'h' => hash('sha256', $u['hash']), 'at' => time()];
    purge();
    go('p=home');
}
if (isset($_SESSION['uid'])) {
    $u = q('SELECT * FROM users WHERE id=?', [$_SESSION['uid']])->fetch();
    if ($u && hash_equals($_SESSION['h'], hash('sha256', $u['hash'])) && time() - $_SESSION['at'] < 36000) $me = $u;
}
$in = fn(string $i, string $f) => '<div class="with-ic">' . ic($i) . $f . '</div>';
if (!$me) page('स्टाफ़ लॉगिन', '<form method="post" class="box">' . act('login') . $in('me', field('name', 'नाम', '', '', 'text', 'required autocomplete="username"')) . $in('lock', field('pw', 'पासवर्ड', '', '', 'password', 'required autocomplete="current-password"')) . '<button class="btn main">लॉगिन करें</button></form>', '', 'नमस्ते। आज ' . day_name(date('Y-m-d')) . ' है।');

$owner = $me['role'] === 'owner';
$slug = str('slug', 60) ?: (is_string($_GET['slug'] ?? null) ? $_GET['slug'] : '');

/** Re-encodes an uploaded photo: fixes rotation, shrinks it and drops location data. Returns the stored name. */
function take_photo(string $key, string $back): string {
    $f = $_FILES[$key] ?? null;
    if (!$f || !is_string($f['tmp_name'] ?? null) || $f['error'] === UPLOAD_ERR_NO_FILE) go($back, 'पहले फ़ोटो चुनें।', true);
    if ($f['error'] !== UPLOAD_ERR_OK) go($back, 'फ़ोटो अपलोड नहीं हुई। शायद फ़ाइल बहुत बड़ी है।', true);
    if (!extension_loaded('gd')) go($back, 'Hostinger के PHP Configuration में gd extension चालू करें।', true);
    $i = @getimagesize($f['tmp_name']);
    $open = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_WEBP => 'imagecreatefromwebp'][$i[2] ?? 0] ?? null;
    if (!$i || !$open || !function_exists($open)) go($back, 'सिर्फ़ JPG, PNG या WebP फ़ोटो चलेगी। iPhone की HEIC फ़ोटो को पहले JPG में बदलें।', true);
    if ($i[0] * $i[1] > 50_000_000) go($back, 'फ़ोटो 50 मेगापिक्सेल से छोटी रखें।', true);
    ini_set('memory_limit', '512M');
    $im = @$open($f['tmp_name']);
    if (!$im) go($back, 'यह फ़ोटो खुल नहीं रही। दूसरी चुनें।', true);
    $turn = $i[2] === IMAGETYPE_JPEG && function_exists('exif_read_data') ? ([3 => 180, 6 => 270, 8 => 90][@exif_read_data($f['tmp_name'])['Orientation'] ?? 1] ?? 0) : 0;
    $r = min(1, 1600 / max($i[0], $i[1]));
    $w = max(1, (int)round($i[0] * $r)); $h = max(1, (int)round($i[1] * $r));
    $o = imagecreatetruecolor($w, $h);
    imagefill($o, 0, 0, imagecolorallocate($o, 255, 255, 255));
    imagecopyresampled($o, $im, 0, 0, 0, 0, $w, $h, $i[0], $i[1]);
    if ($turn) $o = imagerotate($o, $turn, 0);
    $dir = data_dir() . '/photos';
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    $name = bin2hex(random_bytes(10)) . '.jpg';
    if (!imagejpeg($o, "$dir/$name", 82)) go($back, 'फ़ोटो सेव नहीं हुई।', true);
    return $name;
}
function drop_photo(string $f): void { if (preg_match('/^[a-f0-9]{20}\.jpg$/', $f)) @unlink(data_dir() . '/photos/' . $f); }
function web_url(string $k): string { $v = str($k, 500); return $v === '' || (filter_var($v, FILTER_VALIDATE_URL) && str_starts_with($v, 'https://')) ? $v : go('p=settings', 'लिंक https:// से शुरू होना चाहिए।', true); }

const ITEM_TYPES = ['notice' => 'सूचना', 'camp' => 'हेल्थ कैंप', 'job' => 'नौकरी', 'package' => 'हेल्थ पैकेज', 'review' => 'Google रिव्यू'];

// ---- actions ----
if ($do !== '') {
    $id = (int)str('id', 12);
    if ($do === 'logout') { $_SESSION = []; session_destroy(); header('Location: ./', true, 303); exit; }
    if ($do === 'password') {
        if (!password_verify((string)($_POST['old'] ?? ''), $me['hash'])) go('p=me', 'पुराना पासवर्ड सही नहीं है।', true);
        if (strlen((string)($_POST['pw'] ?? '')) < 10) go('p=me', 'नया पासवर्ड कम से कम 10 अक्षर का रखें।', true);
        $h = password_hash($_POST['pw'], PASSWORD_DEFAULT);
        q('UPDATE users SET hash=? WHERE id=?', [$h, $me['id']]); $_SESSION['h'] = hash('sha256', $h);
        audit('अपना पासवर्ड बदला'); go('p=me', 'पासवर्ड बदल गया।');
    }
    if ($do === 'status') {
        $s = str('status', 12); $a = q('SELECT * FROM appts WHERE id=?', [$id])->fetch();
        $back = 'p=appts&' . http_build_query(['v' => str('v', 10), 'd' => str('d', 10), 'doc' => str('doc', 60), 'q' => str('q', 60)]);
        if (str('back') === 'home') $back = 'p=home';
        if (!$a || !isset(STATUSES[$s])) go($back);
        q('UPDATE appts SET status=? WHERE id=?', [$s, $id]);
        audit($a['ref'] . ': ' . STATUSES[$s]); go($back, $a['name'] . ': ' . STATUSES[$s] . ($s === 'confirmed' ? '। अब "मरीज़ को WhatsApp" बटन से मरीज़ को बता दें।' : ''));
    }
    if ($do === 'wa') {
        $a = q('SELECT * FROM appts WHERE id=?', [$id])->fetch();
        $back = 'p=appts&' . http_build_query(['v' => str('v', 10), 'd' => str('d', 10), 'doc' => str('doc', 60), 'q' => str('q', 60)]);
        if (!$a || $a['status'] === 'cancelled') go($back);
        $err = wa_doctor($a); audit($a['ref'] . ': डॉक्टर को WhatsApp ' . ($err === '' ? 'भेजा' : 'नहीं गया'));
        go($back, $err === '' ? 'डॉक्टर को WhatsApp भेज दिया।' : 'मैसेज नहीं गया। ' . $err, $err !== '');
    }
    if ($do === 'move') {
        $a = q('SELECT * FROM appts WHERE id=?', [$id])->fetch(); $d = str('date', 10); $t = str('slot', 5); $doc = str('doctor', 60);
        if (!$a || !is_date($d) || ($t !== '' && !is_time($t)) || ($doc !== '' && !doctor($doc))) go('p=edit&id=' . $id, 'तारीख़ और समय ठीक से भरें।', true);
        // A changed booking has not been told to the doctor yet
        q("UPDATE appts SET date=?, slot=?, doctor=?, dept=?, wa_state='', wa_at='', wa_err='' WHERE id=?", [$d, $t, $doc, $doc ? booked_dept(doctor($doc), $a['dept']) : $a['dept'], $id]);
        audit($a['ref'] . ' बदला: ' . dmy($d) . ' ' . $t); go('p=edit&id=' . $id, 'बदल दिया गया।');
    }
    if ($do === 'add') {
        $a = ['name' => str('name', 80), 'phone' => mobile(str('phone', 30)), 'doctor' => str('doctor', 60), 'date' => str('date', 10), 'slot' => str('slot', 5), 'note' => str('note', 400), 'lang' => 'hi', 'status' => 'confirmed'];
        $d = doctor($a['doctor']);
        if (mb_strlen($a['name']) < 2 || $a['phone'] === '' || !$d || !is_date($a['date'])) go('p=new', 'नाम, 10 अंकों का मोबाइल, डॉक्टर और तारीख़ ज़रूरी है।', true);
        $r = book($a + ['dept' => $d['dept']]);
        if (isset($r['error'])) go('p=new', $r['error'] === 'slot' ? 'यह समय ख़ाली नहीं है। ख़ाली समय: ' . (implode(', ', slots($a['doctor'], $a['date'])['slots']) ?: 'कोई नहीं') : 'उस दिन इस डॉक्टर की OPD नहीं है।', true);
        audit($r['ref'] . ' फ़ोन/काउंटर से जोड़ा'); go('p=appts&v=day&d=' . $a['date'], 'जुड़ गया। बुकिंग नंबर ' . $r['ref']);
    }
    if ($do === 'leave') {
        $a = str('d1', 10); $b = str('d2', 10) ?: $a;
        if (!doctor($slug) || !is_date($a) || !is_date($b) || $b < $a) go('p=leaves', 'डॉक्टर और सही तारीख़ें चुनें।', true);
        q('INSERT INTO leaves(slug,d1,d2) VALUES(?,?,?)', [$slug, $a, $b]);
        $n = (int)q("SELECT COUNT(*) FROM appts WHERE doctor=? AND date BETWEEN ? AND ? AND status IN ('new','confirmed')", [$slug, $a, $b])->fetchColumn();
        audit('छुट्टी: ' . $slug . ' ' . dmy($a) . ' से ' . dmy($b)); go('p=leaves', 'छुट्टी जुड़ गई।' . ($n ? " ध्यान दें: इन दिनों में $n अपॉइंटमेंट पहले से हैं, उन मरीज़ों को बता दें।" : ''));
    }
    if ($do === 'unleave') { q('DELETE FROM leaves WHERE id=?', [$id]); audit('छुट्टी हटाई'); go('p=leaves', 'छुट्टी हट गई।'); }

    if (!$owner) go('p=home', 'यह काम सिर्फ़ मालिक वाले लॉगिन से होगा।', true);

    if (str_starts_with($do, 'site') || $do === 'backup') { require __DIR__ . '/site.php'; site_action($do, $slug); go('p=site'); }
    if ($do === 'delappt') { $r = q('SELECT ref FROM appts WHERE id=?', [$id])->fetchColumn(); q('DELETE FROM appts WHERE id=?', [$id]); audit("$r हमेशा के लिए हटाया"); go('p=appts', 'हटा दिया गया।'); }
    if ($do === 'doctor') {
        if (!panel_doctor($slug)) go('p=doctors');
        $rows = [];
        for ($d = 0; $d < 7; $d++) for ($n = 0; $n < 2; $n++) {
            $s = str("s{$d}_$n", 5); $e = str("e{$d}_$n", 5);
            if ($s === '' && $e === '') continue;
            if (!is_time($s) || !is_time($e) || $e <= $s) go('p=doctor&slug=' . $slug, DAYS[$d] . ': शुरू और ख़त्म का समय ठीक से भरें।', true);
            $rows[] = [$slug, $d, $s, $e];
        }
        db()->beginTransaction();
        q('INSERT INTO doctors(slug,degree,reg,exp_hi,exp_en,slot_min,per_slot) VALUES(?,?,?,?,?,?,?) ON CONFLICT(slug) DO UPDATE SET degree=excluded.degree, reg=excluded.reg, exp_hi=excluded.exp_hi, exp_en=excluded.exp_en, slot_min=excluded.slot_min, per_slot=excluded.per_slot',
            [$slug, str('degree', 150), str('reg', 60), str('exp_hi', 60), str('exp_en', 60), max(5, min(120, (int)str('slot_min', 3))), max(1, min(50, (int)str('per_slot', 2)))]);
        q('DELETE FROM shifts WHERE slug=?', [$slug]);
        foreach ($rows as $r) q('INSERT INTO shifts(slug,dow,s,e) VALUES(?,?,?,?)', $r);
        db()->commit();
        audit('डॉक्टर बदला: ' . $slug); go('p=doctor&slug=' . $slug, 'सेव हो गया। वेबसाइट पर एक-दो मिनट में दिखेगा।');
    }
    if ($do === 'docphoto') {
        if (!panel_doctor($slug)) go('p=doctors');
        $old = (string)q('SELECT photo FROM doctors WHERE slug=?', [$slug])->fetchColumn();
        $new = str('remove') === '1' ? '' : take_photo('photo', 'p=doctor&slug=' . $slug);
        q('INSERT INTO doctors(slug,photo) VALUES(?,?) ON CONFLICT(slug) DO UPDATE SET photo=excluded.photo', [$slug, $new]);
        drop_photo($old); audit('डॉक्टर की फ़ोटो: ' . $slug); go('p=doctor&slug=' . $slug, 'फ़ोटो सेव हो गई।');
    }
    if ($do === 'wadocs') {
        $new = []; $own = str('wa_self', 30); $self = mobile($own);
        if ($own !== '' && $self === '') go('p=wa', 'अस्पताल का नंबर 10 अंकों का मोबाइल नंबर होना चाहिए।', true);
        foreach (panel_doctors() as $d) {
            $v = str('wa_' . $d['slug'], 30); $new[$d['slug']] = mobile($v);
            if ($v !== '' && $new[$d['slug']] === '') go('p=wa', $d['name'][0] . ' का नंबर 10 अंकों का मोबाइल नंबर होना चाहिए।', true);
        }
        db()->beginTransaction();
        foreach ($new as $k => $v) q('INSERT INTO doctors(slug,wa) VALUES(?,?) ON CONFLICT(slug) DO UPDATE SET wa=excluded.wa', [$k, $v]);
        set_setting('wa_self', $self); set_setting('wa_self_err', '');
        db()->commit(); audit('WhatsApp नंबर बदले'); go('p=wa', 'नंबर सेव हो गए।');
    }
    if ($do === 'waset') {
        $mode = str('wa_mode', 10); $key = preg_replace('/\s+/', '', str('wa_key', 2000)); $pid = str('wa_phone_id', 30); $tpl = str('wa_template', 120);
        if (!isset(WA_MODES[$mode]) || ($pid !== '' && !ctype_digit($pid))) go('p=wa', 'Phone number ID में सिर्फ़ अंक होते हैं।', true);
        // A key belongs to one service: never send it to the other
        $keep = $mode === setting('wa_mode') ? setting('wa_key') : '';
        db()->beginTransaction();
        foreach (['wa_mode' => $mode, 'wa_key' => $mode === '' ? '' : ($key ?: $keep), 'wa_phone_id' => $pid, 'wa_template' => $tpl] as $k => $v) set_setting($k, $v);
        if ($tpl !== '' && $mode === 'meta') { set_setting('wa_tpl', ''); set_setting('wa_lang', ''); }
        db()->commit(); audit('WhatsApp सेवा: ' . WA_MODES[$mode]);
        go('p=wa', $mode === '' ? 'अपने आप मैसेज बंद है।' : (wa_on() ? ($mode === 'meta' ? 'सेव हो गया। नंबर नया है तो नीचे पहले उसे चालू करें, फिर जाँच मैसेज भेजें।' : 'सेव हो गया। अब नीचे से एक जाँच मैसेज भेजें।') : 'सेव हो गया, पर अभी अधूरा है। सारे ख़ाने भरें।'), $mode !== '' && !wa_on());
    }
    if ($do === 'wafund') {
        $sum = str_replace(',', '', str('fund', 12)); $day = str('fund_day', 10);
        if ($sum === '') { set_setting('wa_fund', ''); set_setting('wa_fund_day', ''); go('p=wa', 'जमा रक़म हटा दी।'); }
        if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $sum) || !is_date($day) || $day > date('Y-m-d')) go('p=wa', 'रक़म सिर्फ़ अंकों में लिखें और तारीख़ आज या उससे पहले की चुनें।', true);
        set_setting('wa_fund', $sum); set_setting('wa_fund_day', $day); audit("Meta में जमा रक़म: ₹$sum"); go('p=wa', 'जमा रक़म सेव हो गई।');
    }
    if ($do === 'wacost') {
        if (setting('wa_mode') !== 'meta' || setting('wa_key') === '') go('p=wa', 'पहले Meta का token सेव करें।', true);
        if (!allow('wa-cost', 12, 3600)) go('p=wa', 'अभी-अभी देखा है। थोड़ी देर बाद करें।', true);
        $u = wa_usage(setting('bot_account', BOT_ACCOUNT), true);
        go('p=wa', $u['err'] === '' ? 'Meta से नया हिसाब आ गया।' : 'हिसाब नहीं आया। ' . $u['err'], $u['err'] !== '');
    }
    if ($do === 'botset') {
        $mode = str('bot_mode', 5); $secret = str('bot_secret', 100); $own = str('bot_test', 30); $test = mobile($own);
        if (!isset(BOT_MODES[$mode])) go('p=bot', 'बॉट की हालत चुनें।', true);
        if ($secret !== '' && !preg_match('/^[0-9a-f]{32}$/', $secret)) go('p=bot', 'App secret 32 अक्षरों का होता है। Meta से दोबारा कॉपी करें।', true);
        if ($test === '') go('p=bot', 'जाँच वाला नंबर 10 अंकों का मोबाइल नंबर होना चाहिए।', true);
        if ($secret !== '') set_setting('bot_secret', $secret);
        set_setting('bot_test', $test); set_setting('bot_err', ''); set_setting('bot_badsign', '');
        if ($mode !== '' && !bot_ready()) { set_setting('bot_mode', ''); go('p=bot', 'सेव हो गया, पर बॉट अभी बंद है। पहले "WhatsApp सूचना" पेज पर Meta की जानकारी और यहाँ App secret भरें।', true); }
        set_setting('bot_mode', $mode); audit('WhatsApp बॉट: ' . BOT_MODES[$mode]);
        go('p=bot', $mode === '' ? 'बॉट बंद है।' : ($mode === 'test' ? "बॉट अब सिर्फ़ $test को जवाब देगा।" : 'बॉट सभी मरीज़ों के लिए चालू है।'));
    }
    if ($do === 'botlink') {
        $app = str('bot_app', 30); $acc = str('bot_account', 30);
        if (!bot_ready()) go('p=bot', 'पहले "WhatsApp सूचना" पेज पर Meta का token और यहाँ App secret सेव करें।', true);
        if (!preg_match('/^\d{8,20}$/', $app) || !preg_match('/^\d{8,20}$/', $acc)) go('p=bot', 'App ID और WhatsApp account ID में सिर्फ़ अंक होते हैं।', true);
        if (!allow('bot-link', 20, 3600)) go('p=bot', 'बहुत बार कोशिश हो गई। एक घंटे बाद करें।', true);
        set_setting('bot_app', $app); set_setting('bot_account', $acc);
        $err = bot_link($app, $acc);
        audit('Meta से जोड़ना ' . ($err === '' ? 'हो गया' : 'नहीं हुआ')); go('p=bot', $err === '' ? 'Meta से जुड़ गया। अब जाँच वाले फ़ोन से "Hi" भेजें।' : $err, $err !== '');
    }
    if ($do === 'watpl' || $do === 'watplnew') {
        if (setting('wa_mode') !== 'meta' || !wa_on()) go('p=wa', 'पहले Meta का token, नमूने का नाम और Phone number ID सेव करें।', true);
        if (!allow('wa-tpl', 20, 3600)) go('p=wa', 'अभी-अभी देखा है। थोड़ी देर बाद करें।', true);
        if ($do === 'watplnew') {
            if (!allow('wa-tplnew', 3, 86400)) go('p=wa', 'एक दिन में 3 ही नमूने भेज सकते हैं।', true);
            $err = wa_template_new(); audit('Meta को नया नमूना ' . ($err === '' ? 'भेजा' : 'नहीं गया'));
            go('p=wa', $err === '' ? 'नया नमूना Meta को जाँच के लिए चला गया। मंज़ूर होते ही सूचना अपने आप इसी से जाएगी।' : 'नया नमूना नहीं गया। ' . $err, $err !== '');
        }
        $t = wa_template_state(0); $n = wa_resend(); if ($t['state'] === 'ok') set_setting('wa_self_err', '');
        go('p=wa', wa_template_say($t) . ($n ? " रुकी हुई $n सूचनाएँ डॉक्टर को भेज दीं।" : ''), $t['state'] !== 'ok' && !$n);
    }
    if ($do === 'wareg') {
        $pin = str('pin', 10);
        if (setting('wa_mode') !== 'meta' || setting('wa_key') === '' || setting('wa_phone_id') === '') go('p=wa', 'पहले Meta का token और Phone number ID सेव करें।', true);
        if (!preg_match('/^[0-9]{6}$/', $pin)) go('p=wa', 'PIN 6 अंकों का होना चाहिए।', true);
        // Meta locks a number for days after too many tries
        if (!allow('wa-reg', 8, 259200)) go('p=wa', 'बहुत बार कोशिश हो गई। तीन दिन बाद दोबारा करें।', true);
        $err = wa_register($pin);
        audit('WhatsApp नंबर ' . ($err === '' ? 'चालू किया' : 'चालू नहीं हुआ')); go('p=wa', $err === '' ? 'नंबर चालू हो गया। अब जाँच मैसेज भेजें।' : 'नंबर चालू नहीं हुआ। ' . $err, $err !== '');
    }
    if ($do === 'watest') {
        $to = mobile(str('to', 30));
        if (!wa_on() || $to === '') go('p=wa', 'पहले सेवा की जानकारी सेव करें और 10 अंकों का मोबाइल नंबर लिखें।', true);
        if (!allow('wa-test', 10, 3600)) go('p=wa', 'एक घंटे में 10 जाँच मैसेज ही जा सकते हैं।', true);
        $err = wa_send($to, ['डॉक्टर साहब', 'जाँच मैसेज', date('d-m-Y'), date('g:i A'), '0000000000', 'NCH-000']);
        audit('WhatsApp जाँच मैसेज ' . ($err === '' ? 'भेजा' : 'नहीं गया')); go('p=wa', $err === '' ? "WhatsApp सेवा ने मैसेज ले लिया। देखें कि $to पर पहुँचा या नहीं।" : 'मैसेज नहीं गया। ' . $err, $err !== '');
    }
    if ($do === 'item') {
        $type = str('type', 10); $until = str('until', 10); $extra = str('extra', 60); $back = 'p=items' . ($id ? '&id=' . $id : '');
        if (!isset(ITEM_TYPES[$type]) || str('title_hi', 150) === '') go($back, 'प्रकार चुनें और शीर्षक लिखें।', true);
        if ($until !== '' && !is_date($until)) go($back, 'तारीख़ ठीक से भरें।', true);
        if ($type === 'review' && !in_array($extra, ['1', '2', '3', '4', '5'], true)) go($back, 'रिव्यू में 1 से 5 तक रेटिंग लिखें।', true);
        if ($id) {
            if (!q('SELECT 1 FROM items WHERE id=?', [$id])->fetchColumn()) go('p=items', 'यह चीज़ पहले ही हट चुकी है।', true);
            q('UPDATE items SET type=?, title_hi=?, title_en=?, body_hi=?, body_en=?, extra=?, until=? WHERE id=?', [$type, str('title_hi', 150), str('title_en', 150), str('body_hi', 3000), str('body_en', 3000), $extra, $until, $id]);
            audit(ITEM_TYPES[$type] . ' बदला: ' . str('title_hi', 60)); go('p=items', 'बदल गया। वेबसाइट पर एक-दो मिनट में दिखेगा।');
        }
        q('INSERT INTO items(type,title_hi,title_en,body_hi,body_en,extra,until,created) VALUES(?,?,?,?,?,?,?,?)', [$type, str('title_hi', 150), str('title_en', 150), str('body_hi', 3000), str('body_en', 3000), $extra, $until, date('Y-m-d')]);
        audit(ITEM_TYPES[$type] . ' जोड़ा: ' . str('title_hi', 60)); go('p=items', 'जुड़ गया।');
    }
    if ($do === 'delitem') { q('DELETE FROM items WHERE id=?', [$id]); audit('सूचना/पैकेज/रिव्यू हटाया'); go('p=items', 'हटा दिया गया।'); }
    if ($do === 'photo') {
        $hero = str('kind') === 'hero';
        if (!$hero && str('cap_hi', 80) === '') go('p=photos', 'गैलरी की फ़ोटो का नाम लिखें, जैसे रिसेप्शन।', true);
        $new = take_photo('photo', 'p=photos');
        if ($hero) foreach (q("SELECT file FROM photos WHERE kind='hero'")->fetchAll(PDO::FETCH_COLUMN) as $f) drop_photo($f);
        if ($hero) q("DELETE FROM photos WHERE kind='hero'");
        q('INSERT INTO photos(kind,cap_hi,cap_en,file) VALUES(?,?,?,?)', [$hero ? 'hero' : 'gallery', str('cap_hi', 80), str('cap_en', 80), $new]);
        audit('फ़ोटो जोड़ी'); go('p=photos', 'फ़ोटो जुड़ गई।');
    }
    if ($do === 'delphoto') { drop_photo((string)q('SELECT file FROM photos WHERE id=?', [$id])->fetchColumn()); q('DELETE FROM photos WHERE id=?', [$id]); audit('फ़ोटो हटाई'); go('p=photos', 'फ़ोटो हट गई।'); }
    if ($do === 'settings') {
        $mail = str('notify_email', 120);
        if ($mail !== '' && !filter_var($mail, FILTER_VALIDATE_EMAIL)) go('p=settings', 'ईमेल ठीक से लिखें।', true);
        $rating = str('rating', 3);
        if ($rating !== '' && (!preg_match('/^[1-5](\.\d)?$/', $rating) || (float)$rating > 5)) go('p=settings', 'Google रेटिंग 1 से 5 के बीच लिखें, जैसे 4.6', true);
        $urls = ['review_url' => web_url('review_url'), 'pay_url' => web_url('pay_url')];
        db()->beginTransaction();
        foreach (['opd_hi' => 150, 'opd_en' => 150, 'established' => 4, 'beds' => 6, 'surgeries' => 12, 'rating_count' => 8, 'message_hi' => 3000, 'message_en' => 3000, 'message_by_hi' => 100, 'message_by_en' => 100] as $k => $n) set_setting($k, str($k, $n));
        foreach ($urls + ['rating' => $rating, 'notify_email' => $mail ?: HOSPITAL_EMAIL, 'booking' => str('booking') === '1' ? '1' : '0', 'video' => str('video') === '1' ? '1' : '0', 'auto_ok' => str('auto_ok') === '1' ? '1' : '0'] as $k => $v) set_setting($k, $v);
        $sel = is_array($_POST['schemes'] ?? null) ? $_POST['schemes'] : [];
        set_setting('schemes', implode(',', array_filter(array_column(content()['schemes'], 'slug'), fn($s) => in_array($s, $sel, true))));
        db()->commit();
        audit('अस्पताल की जानकारी बदली'); go('p=settings', 'सेव हो गया। वेबसाइट पर एक-दो मिनट में दिखेगा।');
    }
    if ($do === 'user') {
        $n = str('name', 40); $pw = (string)($_POST['pw'] ?? '');
        if (mb_strlen($n) < 2 || strlen($pw) < 10) go('p=users', 'नाम लिखें और पासवर्ड कम से कम 10 अक्षर का रखें।', true);
        if (q('SELECT 1 FROM users WHERE name=?', [$n])->fetchColumn()) go('p=users', 'यह नाम पहले से है।', true);
        q('INSERT INTO users(name,hash,role) VALUES(?,?,?)', [$n, password_hash($pw, PASSWORD_DEFAULT), str('role') === 'owner' ? 'owner' : 'staff']);
        audit("स्टाफ़ जोड़ा: $n"); go('p=users', 'स्टाफ़ जुड़ गया।');
    }
    if ($do === 'deluser') { if ($id === (int)$me['id']) go('p=users', 'अपना लॉगिन नहीं हटा सकते।', true); q('DELETE FROM users WHERE id=?', [$id]); audit('स्टाफ़ हटाया'); go('p=users', 'स्टाफ़ हट गया।'); }
    go('');
}

// ---- pages ----
$p = is_string($_GET['p'] ?? null) ? $_GET['p'] : 'home';
if (!$owner && !in_array($p, ['home', 'ping', 'print', 'patient', 'appts', 'edit', 'new', 'leaves', 'me'], true)) go('p=home', 'यह पेज सिर्फ़ मालिक वाले लॉगिन से खुलेगा।', true);
$get = fn(string $k) => is_string($_GET[$k] ?? null) ? mb_substr($_GET[$k], 0, 60) : '';

/** Rows and filters for the appointment list and its CSV. */
function appt_rows(string $v, string $d, string $doc, string $s): array {
    $w = []; $a = [];
    if ($s !== '') { $w[] = '(name LIKE ? OR phone LIKE ? OR ref LIKE ?)'; $x = '%' . addcslashes($s, '%_') . '%'; array_push($a, $x, $x, $x); }
    elseif ($v === 'new') $w[] = "status='new'";
    elseif ($v === 'last') { $w[] = 'created>=?'; $a[] = date('Y-m-d', strtotime('-3 days')); }
    elseif ($v === 'day') { $w[] = 'date=?'; $a[] = $d; }
    elseif ($v === 'next') { $w[] = "date>? AND status IN ('new','confirmed')"; $a[] = date('Y-m-d'); }
    if ($doc !== '') { $w[] = 'doctor=?'; $a[] = $doc; }
    return q('SELECT * FROM appts' . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY ' . (in_array($v, ['new', 'last'], true) && $s === '' ? 'id DESC' : "date, slot='', slot, id") . ' LIMIT 1000', $a)->fetchAll();
}
function wa_text(array $a): string {
    $d = any_doctor($a['doctor']); $en = $a['lang'] === 'en'; $l = (int)$en;
    if ($a['status'] === 'cancelled') return $en ? "Hello {$a['name']}, your appointment {$a['ref']} at Noble Care Hospital, Sikar has been cancelled. For a new time call " . h_phone() . '.' : "नमस्ते {$a['name']} जी, Noble Care Hospital, सीकर में आपका अपॉइंटमेंट {$a['ref']} रद्द हो गया है। नए समय के लिए " . h_phone() . ' पर कॉल करें।';
    $lines = $en ? ["Hello {$a['name']},", $a['status'] === 'new' ? 'We have your appointment request at Noble Care Hospital, Sikar.' : 'Your appointment at Noble Care Hospital, Sikar is confirmed.'] : ["नमस्ते {$a['name']} जी,", $a['status'] === 'new' ? 'Noble Care Hospital, सीकर में आपका अपॉइंटमेंट का अनुरोध मिला है।' : 'Noble Care Hospital, सीकर में आपका अपॉइंटमेंट पक्का है।'];
    if ($d) $lines[] = ($en ? 'Doctor: ' : 'डॉक्टर: ') . $d['name'][$l];
    if ($a['date']) $lines[] = ($en ? 'Date: ' : 'तारीख़: ') . dmy($a['date']);
    if ($a['slot']) $lines[] = ($en ? 'Time: ' : 'समय: ') . date('g:i A', strtotime($a['slot']));
    elseif ($a['status'] === 'confirmed') $lines[] = $en ? 'Time: please call before you come' : 'समय: आने से पहले फ़ोन पर पूछ लें';
    $lines[] = ($en ? 'Booking number: ' : 'बुकिंग नंबर: ') . $a['ref'];
    $lines[] = $en ? h_place(1) . ', Sikar. Phone ' . h_phone() : h_place() . ', सीकर। फ़ोन ' . h_phone();
    return implode("\n", $lines);
}

/** Text for the button that opens WhatsApp with a message to the doctor. */
function wa_doctor_text(array $a): string {
    [$doc, $name, $date, $time, $phone, $ref] = wa_values($a);
    return "नमस्ते $doc,\n" . ($a['status'] === 'cancelled' ? 'यह अपॉइंटमेंट रद्द हो गया है।' : 'Noble Care Hospital, सीकर में आपके लिए अपॉइंटमेंट है।') . "\nमरीज़: $name\nतारीख़: $date\nसमय: $time\nमरीज़ का फ़ोन: $phone\nबुकिंग नंबर: $ref";
}

if (in_array($p, ['home', 'ping', 'print', 'patient', 'stats'], true)) require __DIR__ . '/home.php';
if ($p === 'appts' || $p === 'csv') {
    $v = in_array($get('v'), ['new', 'last', 'day', 'next', 'all'], true) ? $get('v') : (auto_ok() && !new_count() ? 'last' : 'new');
    $d = is_date($get('d')) ? $get('d') : date('Y-m-d'); $doc = doctor($get('doc')) ? $get('doc') : ''; $s = trim($get('q'));
    if (($digits = mobile($s)) !== '') $s = $digits;
    $rows = appt_rows($v, $d, $doc, $s);
    if ($p === 'csv') {
        audit('सूची डाउनलोड की (' . count($rows) . ')');
        header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="appointments-' . date('Y-m-d') . '.csv"');
        write_csv(fopen('php://output', 'w'), $rows);
        exit;
    }
    $n = new_count(); $today = date('Y-m-d');
    $h = '<div class="tabs">';
    foreach (['new' => (auto_ok() ? 'पक्का करना बाकी' : 'नए') . " ($n)", 'last' => 'हाल में आए', 'day' => $d === $today ? 'आज' : dmy($d), 'next' => 'आगे के', 'all' => 'सभी'] as $k => $name) $h .= '<a href="./?p=appts&amp;v=' . $k . ($k === 'day' ? '&amp;d=' . $d : '') . '"' . ($k === $v && $s === '' ? ' aria-current="page"' : '') . '>' . $name . '</a>';
    $h .= '<a class="btn main sm" href="./?p=new">' . ic('plus') . 'फ़ोन वाला अपॉइंटमेंट जोड़ें</a></div>';
    if (!booking_on() && $owner) $h .= '<p class="note em"><span>वेबसाइट से बुकिंग अभी बंद है, मरीज़ का फ़ॉर्म WhatsApp पर जाता है। <a href="./?p=settings">अस्पताल की जानकारी</a> में जाकर चालू करें।</span></p>';
    // The week ahead, with the number of patients on each day
    $week = q("SELECT date, COUNT(*) FROM appts WHERE date BETWEEN ? AND ? AND status<>'cancelled' GROUP BY date", [$today, date('Y-m-d', strtotime('+6 days'))])->fetchAll(PDO::FETCH_KEY_PAIR);
    $h .= '<div class="days">';
    for ($i = 0; $i < 7; $i++) { $x = date('Y-m-d', strtotime("+$i days")); $c = (int)($week[$x] ?? 0); $h .= '<a href="./?p=appts&amp;v=day&amp;d=' . $x . '"' . ($v === 'day' && $s === '' && $d === $x ? ' aria-current="date"' : '') . '><small>' . ($i === 0 ? 'आज' : ($i === 1 ? 'कल' : mb_substr(DAYS[(int)date('w', strtotime($x))], 0, -3))) . '</small><b>' . (int)date('j', strtotime($x)) . '</b><span>' . ($c ? "$c मरीज़" : 'ख़ाली') . '</span></a>'; }
    $h .= '</div><form class="filter"><input type="hidden" name="p" value="appts"><input type="hidden" name="v" value="' . ($s !== '' ? 'all' : 'day') . '"><label>तारीख़ <input type="date" name="d" value="' . e($d) . '"></label><label>डॉक्टर <select name="doc">' . doctor_options($doc, 'सभी') . '</select></label><label class="by">खोजें <input name="q" value="' . e($s) . '" placeholder="नाम, मोबाइल या नंबर"></label><button class="btn line sm">देखें</button>' . ($v === 'day' && $s === '' ? '<a class="btn line sm" href="./?p=print&amp;d=' . $d . '&amp;doc=' . e($doc) . '">' . ic('print') . 'सूची छापें</a>' : '') . '</form>';
    if ($s !== '') $h .= '<p class="found">"' . e($s) . '" के लिए ' . count($rows) . ' अपॉइंटमेंट मिले। <a href="./?p=appts">खोज हटाएँ</a></p>';
    if (!$rows) $h .= '<div class="empty">' . ic('appts') . '<p>' . ($v === 'new' && $s === '' ? 'कोई नया अपॉइंटमेंट बाकी नहीं है।' : 'यहाँ कोई अपॉइंटमेंट नहीं है।') . '</p></div>';
    $auto = wa_on(); $nums = q("SELECT slug, wa FROM doctors WHERE wa<>''")->fetchAll(PDO::FETCH_KEY_PAIR);
    $times = $rows ? q('SELECT phone, COUNT(*) FROM appts GROUP BY phone HAVING COUNT(*)>1')->fetchAll(PDO::FETCH_KEY_PAIR) : [];
    foreach ($rows as $a) {
        $keep = '<input type="hidden" name="id" value="' . $a['id'] . '">'; foreach (['v' => $v, 'd' => $d, 'doc' => $doc, 'q' => $s] as $k => $x) $keep .= '<input type="hidden" name="' . $k . '" value="' . e($x) . '">';
        $btn = fn(string $st, string $label, string $c = 'line') => '<form method="post">' . act('status') . $keep . '<input type="hidden" name="status" value="' . $st . '"><button class="btn sm ' . $c . '">' . $label . '</button></form>';
        $wn = $nums[$a['doctor']] ?? ''; $live = in_array($a['status'], ['new', 'confirmed'], true); $wa = ''; $told = '';
        if ($a['wa_state'] === 'sent') $told = '<p class="dim">डॉक्टर को WhatsApp भेजा ' . date('d-m, g:i A', strtotime($a['wa_at'])) . '</p>';
        elseif ($a['wa_state'] === 'failed' && $live) $told = '<p class="bad">डॉक्टर को WhatsApp नहीं गया। ' . e($a['wa_err']) . '</p>';
        if ($wn && $live && $auto && $a['wa_state'] !== 'sent') $wa = '<form method="post">' . act('wa') . $keep . '<button class="btn line sm">डॉक्टर को भेजें</button></form>';
        if ($wn && (($live && !$auto) || ($live && $a['wa_state'] === 'failed') || $a['status'] === 'cancelled')) $wa .= '<a class="btn line sm" target="_blank" rel="noopener" href="https://wa.me/91' . e($wn) . '?text=' . rawurlencode(wa_doctor_text($a)) . '">' . ($auto && $live ? 'अपने WhatsApp से भेजें' : 'डॉक्टर को भेजें') . '</a>';
        $h .= '<article class="appt s-' . $a['status'] . '"><div class="when2">' . ($a['date'] ? '<b>' . ($a['slot'] ? clock12($a['slot']) : 'समय नहीं') . '</b><small>' . ($a['date'] === $today ? 'आज' : (int)date('j', strtotime($a['date'])) . ' ' . HI_MONTHS[(int)date('n', strtotime($a['date']))]) . '</small>' : '<b>तारीख़</b><small>तय नहीं</small>') . '</div><div class="pt"><h2>' . e($a['name']) . ' <span class="tag">' . STATUSES[$a['status']] . '</span></h2><p>' . e(any_doctor($a['doctor'])['name'][0] ?? 'कोई भी डॉक्टर') . ($a['dept'] ? ' · ' . e(dept_name($a['dept'])) : '') . '</p>' . ($a['note'] ? '<p class="saying">' . nl2br(e($a['note'])) . '</p>' : '')
            . '<p class="dim"><a href="tel:+91' . e($a['phone']) . '">' . e($a['phone']) . '</a> · ' . e($a['ref']) . ' · भेजा ' . date('d-m, g:i A', strtotime($a['created'])) . (isset($times[$a['phone']]) ? ' · <a href="./?p=patient&amp;phone=' . e($a['phone']) . '">इस नंबर से ' . $times[$a['phone']] . ' बुकिंग</a>' : '') . '</p>' . $told . '</div><div class="acts">'
            . ($a['status'] === 'new' ? $btn('confirmed', 'पक्का करें', 'main') : '') . ($a['status'] === 'confirmed' ? $btn('done', 'दिखा दिया', 'main') . $btn('noshow', 'नहीं आए') : '')
            . '<a class="btn line sm" target="_blank" rel="noopener" href="https://wa.me/91' . e($a['phone']) . '?text=' . rawurlencode(wa_text($a)) . '">मरीज़ को WhatsApp</a>' . $wa
            . ($live ? $btn('cancelled', 'रद्द करें', 'plain') : '') . '<a class="btn plain sm" href="./?p=edit&amp;id=' . $a['id'] . '">बदलें</a></div></article>';
    }
    if ($rows && $owner) $h .= '<p class="gap"><a class="btn line sm" href="./?' . e(http_build_query(['p' => 'csv', 'v' => $v, 'd' => $d, 'doc' => $doc, 'q' => $s])) . '">' . ic('download') . 'Excel के लिए डाउनलोड करें</a></p>';
    page('अपॉइंटमेंट', '<div' . ($s === '' ? ' data-refresh' : '') . '>' . $h . '</div>', 'appts');
}
if ($p === 'new') page('फ़ोन वाला अपॉइंटमेंट', '<form method="post" class="box">' . act('add') . field('name', 'मरीज़ का नाम', $get('name'), '', 'text', 'required') . field('phone', 'मोबाइल नंबर', mobile($get('phone')), '', 'tel', 'required') . '<div class="f"><label for="doctor">डॉक्टर</label><select id="doctor" name="doctor" required>' . doctor_options('', 'चुनें') . '</select></div>' . field('date', 'तारीख़', date('Y-m-d'), '', 'date', 'required') . field('slot', 'समय', '', 'टाइम-टेबल के हिसाब से, जैसे 10:15। टाइम-टेबल न भरा हो तो ख़ाली छोड़ें।', 'time') . area('note', 'तकलीफ़') . '<button class="btn main">जोड़ें</button></form>', 'appts');
if ($p === 'edit') {
    $a = q('SELECT * FROM appts WHERE id=?', [(int)$get('id')])->fetch() ?: go('p=appts');
    page($a['name'], '<p>' . e($a['ref']) . ' · ' . e($a['phone']) . ' · ' . STATUSES[$a['status']] . '</p><form method="post" class="box">' . act('move') . '<input type="hidden" name="id" value="' . $a['id'] . '"><div class="f"><label for="doctor">डॉक्टर</label><select id="doctor" name="doctor">' . doctor_options($a['doctor'], 'कोई भी') . '</select></div>' . field('date', 'तारीख़', $a['date'], '', 'date', 'required') . field('slot', 'समय', $a['slot'], 'यहाँ भरा हुआ समय भी दे सकते हैं।', 'time') . '<button class="btn main">बदलें</button></form>'
        . '<form method="post" class="box">' . act('status') . '<input type="hidden" name="id" value="' . $a['id'] . '"><div class="f"><label for="status">स्थिति</label><select id="status" name="status">' . options(STATUSES, $a['status']) . '</select></div><button class="btn line">स्थिति बदलें</button></form>'
        . ($owner ? '<form method="post" data-confirm="' . e($a['name']) . ' का अपॉइंटमेंट हमेशा के लिए हटाएँ?">' . act('delappt') . '<input type="hidden" name="id" value="' . $a['id'] . '"><button class="link red">हमेशा के लिए हटाएँ</button></form>' : ''), 'appts');
}
if ($p === 'leaves') {
    $h = '<p>छुट्टी जोड़ते ही एक-दो मिनट में वेबसाइट पर उस डॉक्टर के नाम के साथ "छुट्टी पर हैं" दिखने लगता है, और उन दिनों की बुकिंग अपने आप बंद रहती है। तारीख़ निकलने पर सूचना ख़ुद हट जाती है।</p><div class="duo"><form method="post" class="box">' . act('leave') . '<div class="f"><label for="slug">डॉक्टर</label><select id="slug" name="slug" required>' . doctor_options('', 'चुनें') . '</select></div>' . field('d1', 'कब से', '', '', 'date', 'required') . field('d2', 'कब तक', '', 'एक दिन की छुट्टी हो तो ख़ाली छोड़ें', 'date') . '<button class="btn main">छुट्टी जोड़ें</button></form><section class="card2"><div class="ch"><h2>चल रही और आने वाली</h2></div><ul class="plist">'; $h0 = $h;
    foreach (q('SELECT * FROM leaves WHERE d2>=? ORDER BY d1', [date('Y-m-d')]) as $l) $h .= '<li><span><b>' . e(any_doctor($l['slug'])['name'][0] ?? $l['slug']) . '</b>: ' . dmy($l['d1']) . ($l['d2'] !== $l['d1'] ? ' से ' . dmy($l['d2']) : '') . '</span><form method="post" data-confirm="यह छुट्टी हटाएँ? इन दिनों की बुकिंग फिर खुल जाएगी।">' . act('unleave') . '<input type="hidden" name="id" value="' . $l['id'] . '"><button class="link red">हटाएँ</button></form></li>';
    page('डॉक्टर की छुट्टी', $h . ($h === $h0 ? '<li class="none">कोई छुट्टी दर्ज नहीं है।</li>' : '') . '</ul></section></div>', 'leaves');
}
if (in_array($p, ['site', 'sitecontact', 'sitedoc', 'sitedept', 'sitefaqs', 'sitefaq', 'siteschemes', 'sitescheme', 'siteposts', 'sitepost', 'sitehide'], true)) { require __DIR__ . '/site.php'; text_page($p, $slug); site_page($p, $slug); }
if ($p === 'doctors') {
    $h = '<p>यहाँ OPD का समय, डिग्री और फ़ोटो भरें। डॉक्टर जोड़ने, हटाने या नाम और विभाग बदलने के लिए <a href="./?p=site">वेबसाइट बदलें</a> खोलें।</p><ul class="plist people">';
    foreach (panel_doctors() as $d) {
        $r = q('SELECT * FROM doctors WHERE slug=?', [$d['slug']])->fetch() ?: [];
        $need = array_filter(['डिग्री' => empty($r['degree']), 'रजिस्ट्रेशन' => empty($r['reg']), 'OPD का समय' => !q('SELECT 1 FROM shifts WHERE slug=?', [$d['slug']])->fetchColumn(), 'फ़ोटो' => empty($r['photo'])]);
        $h .= '<li>' . (empty($r['photo']) ? '<i class="face">' . ic('doctors') . '</i>' : '<img class="face" src="../api/photo.php?f=' . e($r['photo']) . '" alt="">') . '<span><b>' . e($d['name'][0]) . '</b><br><small>' . e($d['speciality'][0]) . '</small><br><small class="' . ($need ? 'need' : 'full') . '">' . ($need ? 'बाकी: ' . implode(', ', array_keys($need)) : 'सब भरा है') . '</small></span><a class="btn line sm" href="./?p=doctor&amp;slug=' . e($d['slug']) . '">बदलें</a></li>';
    }
    page('डॉक्टर और OPD', $h . '</ul>', 'doctors');
}
if ($p === 'doctor') {
    $d = panel_doctor($slug) ?? go('p=doctors');
    $r = q('SELECT * FROM doctors WHERE slug=?', [$slug])->fetch() ?: ['degree' => '', 'reg' => '', 'exp_hi' => '', 'exp_en' => '', 'slot_min' => 15, 'per_slot' => 2, 'photo' => ''];
    $w = []; foreach (q('SELECT * FROM shifts WHERE slug=? ORDER BY s', [$slug]) as $s) $w[$s['dow']][] = $s;
    $h = '<form method="post" class="box wide">' . act('doctor') . '<input type="hidden" name="slug" value="' . e($slug) . '">' . field('degree', 'डिग्री', $r['degree'], 'जैसे MBBS, MS (Ortho)') . field('reg', 'रजिस्ट्रेशन नंबर', $r['reg']) . field('exp_hi', 'अनुभव (हिंदी)', $r['exp_hi'], 'जैसे 12 वर्ष') . field('exp_en', 'अनुभव (English)', $r['exp_en'], 'जैसे 12 years')
        . '<fieldset><legend>OPD का साप्ताहिक समय</legend><p><small>जिस दिन OPD नहीं है उसे ख़ाली छोड़ें। दूसरी पाली हो तो आगे के दो ख़ाने भरें।</small></p><table class="week"><tr><th>दिन</th><th>पहली पाली</th><th>दूसरी पाली</th></tr>';
    foreach ([1, 2, 3, 4, 5, 6, 0] as $n) {
        $h .= '<tr><th>' . DAYS[$n] . '</th>';
        for ($i = 0; $i < 2; $i++) $h .= '<td><input type="time" name="s' . $n . '_' . $i . '" value="' . e($w[$n][$i]['s'] ?? '') . '" aria-label="' . DAYS[$n] . ' पाली ' . ($i + 1) . ' शुरू"> से <input type="time" name="e' . $n . '_' . $i . '" value="' . e($w[$n][$i]['e'] ?? '') . '" aria-label="' . DAYS[$n] . ' पाली ' . ($i + 1) . ' ख़त्म"></td>';
        $h .= '</tr>';
    }
    $h .= '</table></fieldset>' . field('slot_min', 'हर कितने मिनट पर नया समय', (string)$r['slot_min'], '', 'number', 'min="5" max="120"') . field('per_slot', 'एक समय पर कितने मरीज़', (string)$r['per_slot'], '', 'number', 'min="1" max="50"') . '<button class="btn main">सेव करें</button></form>'
        . '<h2>फ़ोटो</h2>' . ($r['photo'] ? '<img class="thumb" src="../api/photo.php?f=' . e($r['photo']) . '" alt="' . e($d['name'][0]) . '">' : '') . '<form method="post" enctype="multipart/form-data" class="box">' . act('docphoto') . '<input type="hidden" name="slug" value="' . e($slug) . '">' . field('photo', 'नई फ़ोटो', '', 'खड़ी फ़ोटो, चेहरा बीच में', 'file', 'accept="image/jpeg,image/png,image/webp" required') . '<button class="btn main">फ़ोटो लगाएँ</button></form>'
        . ($r['photo'] ? '<form method="post" data-confirm="फ़ोटो हटाएँ?">' . act('docphoto') . '<input type="hidden" name="slug" value="' . e($slug) . '"><input type="hidden" name="remove" value="1"><button class="link red">फ़ोटो हटाएँ</button></form>' : '');
    page($d['name'][0], $h, 'doctors');
}
if ($p === 'items') {
    $x = $get('id') !== '' ? q('SELECT * FROM items WHERE id=?', [(int)$get('id')])->fetch() ?: go('p=items') : ['id' => 0, 'type' => 'notice', 'title_hi' => '', 'title_en' => '', 'body_hi' => '', 'body_en' => '', 'extra' => '', 'until' => ''];
    $h = '<form method="post" class="box">' . act('item') . '<input type="hidden" name="id" value="' . $x['id'] . '"><div class="f"><label for="type">' . ($x['id'] ? 'यह क्या है' : 'क्या जोड़ना है') . '</label><select id="type" name="type">' . options(ITEM_TYPES, $x['type']) . '</select></div>' . field('title_hi', 'शीर्षक (हिंदी)', $x['title_hi'], 'रिव्यू में मरीज़ का नाम, जैसा Google पर है', 'text', 'required') . field('title_en', 'शीर्षक (English)', $x['title_en'], 'ख़ाली छोड़ने पर हिंदी वाला दिखेगा') . area('body_hi', 'पूरा विवरण (हिंदी)', $x['body_hi'], 'पैकेज में हर जाँच अलग लाइन में लिखें। रिव्यू में Google का असली रिव्यू, शब्दशः।') . area('body_en', 'पूरा विवरण (English)', $x['body_en']) . field('extra', 'क़ीमत, तारीख़ या रेटिंग', $x['extra'], 'पैकेज: ₹999। कैंप: 12 जनवरी, सुबह 9 बजे। रिव्यू: 1 से 5') . field('until', 'इस तारीख़ के बाद अपने आप हटे', $x['until'], 'ज़रूरी नहीं', 'date') . '<button class="btn main">' . ($x['id'] ? 'सेव करें' : 'जोड़ें') . '</button>' . ($x['id'] ? '<a href="./?p=items">वापस जाएँ</a>' : '') . '</form>';
    if ($x['id']) page($x['title_hi'], $h, 'items');
    $h = '<div class="duo">' . $h . '<section class="card2"><div class="ch"><h2>वेबसाइट पर अभी</h2></div><ul class="plist">'; $h0 = $h;
    foreach (q('SELECT * FROM items ORDER BY id DESC') as $i) $h .= '<li><span><b>' . ITEM_TYPES[$i['type']] . ':</b> ' . e($i['title_hi']) . ' <small>' . e($i['extra']) . ($i['until'] ? ' · ' . dmy($i['until']) . ' तक' . ($i['until'] < date('Y-m-d') ? ' (हट चुका)' : '') : '') . '</small></span><span class="side"><a class="btn line sm" href="./?p=items&amp;id=' . $i['id'] . '">सुधारें</a><form method="post" data-confirm="इसे हटाएँ?">' . act('delitem') . '<input type="hidden" name="id" value="' . $i['id'] . '"><button class="link red">हटाएँ</button></form></span></li>';
    page('सूचना, पैकेज और रिव्यू', $h . ($h === $h0 ? '<li class="none">अभी कुछ नहीं जोड़ा है।</li>' : '') . '</ul></section></div>', 'items');
}
if ($p === 'photos') {
    $h = '<p>मरीज़ का चेहरा दिखे तो उनकी लिखित अनुमति के बिना फ़ोटो न लगाएँ।</p><form method="post" enctype="multipart/form-data" class="box">' . act('photo') . '<div class="f"><label for="kind">कहाँ दिखे</label><select id="kind" name="kind"><option value="gallery">गैलरी में</option><option value="hero">वेबसाइट की पहली स्क्रीन पर (अस्पताल की इमारत)</option></select></div>' . field('photo', 'फ़ोटो', '', '', 'file', 'accept="image/jpeg,image/png,image/webp" required') . field('cap_hi', 'नाम (हिंदी)', '', 'जैसे रिसेप्शन, ICU') . field('cap_en', 'नाम (English)') . '<button class="btn main">फ़ोटो जोड़ें</button></form><div class="thumbs">';
    foreach (q('SELECT * FROM photos ORDER BY id DESC') as $x) $h .= '<figure><img src="../api/photo.php?f=' . e($x['file']) . '" alt=""><figcaption>' . ($x['kind'] === 'hero' ? 'पहली स्क्रीन' : e($x['cap_hi'])) . '</figcaption><form method="post" data-confirm="फ़ोटो हटाएँ?">' . act('delphoto') . '<input type="hidden" name="id" value="' . $x['id'] . '"><button class="link red">हटाएँ</button></form></figure>';
    page('फ़ोटो', $h . '</div>', 'photos');
}
/** How the approved message stands at Meta, and what the owner can do about it. */
function wa_template_box(): string {
    $s = json_decode(setting('wa_tpl'), true) ?: []; $s = wa_template_state(($s['state'] ?? '') === 'ok' ? 10800 : 600); $ok = $s['state'] === 'ok';
    $h = '<h2 id="tpl">मैसेज का नमूना</h2><p class="note' . ($ok ? '' : ' em') . '"><span>' . e(wa_template_say($s)) . '</span></p>';
    if (!$ok) $h .= '<p><b>तब तक सूचना ऐसे पाएँ:</b> डॉक्टर अपने WhatsApp से अस्पताल के नंबर ' . h_phone() . ' पर "Hi" भेज दें। अगले 23 घंटे की सूचना बिना नमूने के पहुँचेगी, और रुकी हुई भी उसी समय मिल जाएँगी। अस्पताल का नंबर भी ऐसे ही कर सकता है।</p>';
    $h .= '<form method="post">' . act('watpl') . '<button class="btn' . ($ok ? '' : ' main') . '">Meta से जाँचें और रुकी हुई सूचनाएँ भेजें</button></form>';
    if (in_array($s['state'], ['missing', 'pending', 'rejected', 'stopped', 'shape'], true)) $h .= '<form method="post" class="gap" data-confirm="मंज़ूरी के लिए एक नया नमूना Meta को भेजना है?">' . act('watplnew') . '<button class="btn line">नया नमूना Meta को भेजें</button></form>' . ($s['state'] === 'pending' ? '<p><small>यह तभी दबाएँ जब जाँच में 24 घंटे से ज़्यादा हो गए हों। जो पहले मंज़ूर होगा, पैनल उसी को चुन लेगा।</small></p>' : '');
    return $h . '<p><small>आख़िरी बार देखा: ' . date('d-m-Y, g:i A', $s['at']) . '</small></p>';
}

if ($p === 'wa') {
    $nums = q('SELECT slug, wa FROM doctors')->fetchAll(PDO::FETCH_KEY_PAIR); $have = count(array_filter($nums)) || hospital_wa() !== ''; $bad = wa_on() ? setting('wa_self_err') : '';
    $h = '<p class="note' . (wa_on() && $have ? '' : ' em') . '"><span>' . (wa_on() ? ($have ? 'अपने आप मैसेज चालू है। वेबसाइट से बुकिंग आते ही अस्पताल के नंबर और उस डॉक्टर को मैसेज जाएगा।' : 'सेवा जुड़ गई है, पर कोई नंबर नहीं भरा है।') : 'अपने आप मैसेज बंद है। डॉक्टर का नंबर भरते ही अपॉइंटमेंट के आगे "डॉक्टर को भेजें" बटन आ जाएगा।') . '</span></p>'
        . ($bad !== '' ? '<p class="note em"><span>अस्पताल के नंबर पर पिछला मैसेज नहीं गया। ' . e($bad) . '</span></p>' : '')
        . (wa_on() && setting('wa_mode') === 'meta' ? wa_template_box() : '')
        . (setting('wa_mode') === 'meta' && setting('wa_key') !== '' ? '<p><a href="#cost">Meta का ख़र्च और बचे पैसे देखें</a></p>' : '')
        . '<h2>1. किसे मैसेज जाए</h2><p>डॉक्टरों के नंबर वेबसाइट पर कहीं नहीं दिखते। जिसे मैसेज नहीं चाहिए उसका ख़ाली छोड़ दें।</p><form method="post" class="box">' . act('wadocs') . field('wa_self', 'अस्पताल का नंबर (हर नई बुकिंग की सूचना)', hospital_wa(), 'अपने आप वाला मैसेज चालू होने पर ही आएगा।', 'tel', 'inputmode="numeric" autocomplete="off"');
    foreach (panel_doctors() as $d) $h .= field('wa_' . $d['slug'], $d['name'][0], $nums[$d['slug']] ?? '', '', 'tel', 'inputmode="numeric" autocomplete="off"');
    $h .= '<button class="btn main">नंबर सेव करें</button></form><h2>2. अपने आप मैसेज</h2><ol class="steps"><li>एक <b>नई SIM</b> लें जिस पर WhatsApp न चल रहा हो। मैसेज इसी नंबर से जाएँगे। अस्पताल वाला नंबर यहाँ न जोड़ें, वरना उस पर सूचना नहीं आएगी।</li><li><a href="https://developers.facebook.com/apps/" target="_blank" rel="noopener">Meta के इस पेज</a> पर Facebook से लॉगिन करें, Create App दबाएँ और "Connect with customers through WhatsApp" चुनें। Privacy policy का लिंक माँगे तो यह दें: https://noblecarehospital.com/privacy.html</li><li>उस app के API Setup पेज पर नई SIM का नंबर जोड़ें और OTP डालें। वहाँ लिखा <b>Phone number ID</b> नीचे भरें।</li><li><a href="https://business.facebook.com/wa/manage/home/" target="_blank" rel="noopener">WhatsApp Manager</a> में भुगतान के लिए कार्ड जोड़ें।</li><li>वहीं Message templates में नया नमूना बनाएँ: नाम new_appointment, प्रकार Utility, भाषा Hindi। मैसेज नीचे से कॉपी करें और मंज़ूरी के लिए भेजें। {{1}} से {{6}} के उदाहरण माँगे तो कोई भी नकली नाम, तारीख़ और नंबर लिखें।</li><li><a href="https://business.facebook.com/settings/system-users" target="_blank" rel="noopener">Business Settings</a> के System users में नया user बनाएँ, उसे यह app और WhatsApp खाता दें, फिर बिना मियाद (Never) वाला token बनाएँ। अनुमति में whatsapp_business_messaging और whatsapp_business_management चुनें। API Setup पेज वाला token 24 घंटे में बंद हो जाता है, उसे न लें।</li><li>नीचे "Meta से सीधे" चुनकर सब भरें और सेव करें। फिर पेज के आख़िर में पहले नंबर चालू करें, उसके बाद जाँच मैसेज भेजें।</li></ol><div class="f gap"><label for="tpl">मैसेज का नमूना (ज्यों का त्यों कॉपी करें)</label><textarea id="tpl" rows="15" readonly>' . e(WA_TEMPLATE) . '</textarea></div>'
        . '<form method="post" class="box">' . act('waset') . '<div class="f"><label for="wa_mode">कौन-सी सेवा</label><select id="wa_mode" name="wa_mode">' . options(WA_MODES, setting('wa_mode')) . '</select></div>' . field('wa_key', 'API key या Access token', '', setting('wa_key') !== '' ? 'सेव है। बदलना हो तभी नया लिखें।' : 'यह किसी को WhatsApp या फ़ोन पर न बताएँ।', 'password', 'autocomplete="off"') . field('wa_template', 'नमूने का नाम (AiSensy में campaign का नाम)', setting('wa_template'), 'जैसे new_appointment', 'text', 'autocomplete="off"') . field('wa_phone_id', 'Phone number ID', setting('wa_phone_id'), 'सिर्फ़ Meta के लिए। यह मोबाइल नंबर नहीं है।', 'text', 'inputmode="numeric" autocomplete="off"') . '<button class="btn main">सेव करें</button></form>';
    if (setting('wa_mode') === 'meta' && setting('wa_key') !== '' && setting('wa_phone_id') !== '') $h .= '<h2>नया नंबर चालू करें</h2><p>यह एक ही बार करना है। पहले Meta में OTP डालकर नंबर की पुष्टि कर लें।</p><form method="post" class="box">' . act('wareg') . field('pin', '6 अंकों का PIN', '', 'कोई भी 6 अंक ख़ुद चुनें और लिखकर रख लें। यह OTP नहीं है।', 'text', 'required inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="off"') . '<button class="btn main">नंबर चालू करें</button></form>';
    if (wa_on()) $h .= '<h2>जाँच मैसेज</h2><form method="post" class="box">' . act('watest') . field('to', 'किस WhatsApp नंबर पर भेजें', '', 'पहले अपने किसी दूसरे नंबर पर भेजकर देखें।', 'tel', 'required inputmode="numeric"') . '<button class="btn main">जाँच मैसेज भेजें</button></form>';
    if (setting('wa_mode') === 'meta' && setting('wa_key') !== '' && function_exists('curl_init')) {
        $u = wa_usage(setting('bot_account', BOT_ACCOUNT)); $fund = setting('wa_fund'); $since = setting('wa_fund_day'); $inr = $u['cur'] === 'INR';
        $money = fn(float $x) => (['INR' => '₹', 'USD' => '$'][$u['cur']] ?? e($u['cur']) . ' ') . number_format($x, $x > 0 && $x < 0.1 ? 4 : 2);
        $add = function (string $from, int $k) use ($u) { $n = 0; foreach ($u['days'] as $d => $v) if ($d >= $from) $n += $v[$k]; return $n; };
        $month = date('Y-m-01'); $spent = $add($since, 0); $left = (float)$fund - $spent; $row = fn(string $a, string $b) => "<tr><th>$a</th><td>$b</td></tr>";
        $h .= '<h2 id="cost">Meta का ख़र्च</h2>' . ($u['err'] !== '' ? '<p class="note em"><span>हिसाब नहीं आया। ' . e($u['err']) . ($u['days'] ? ' नीचे पिछला हिसाब है।' : '') . '</span></p>' : '');
        if ($fund !== '' && $inr && $left < 50) $h .= '<p class="note em"><span>Meta में पैसे कम बचे हैं। ख़त्म होने पर सूचना वाले मैसेज रुक सकते हैं।</span></p>';
        if ($u['err'] === '' || $u['days']) $h .= '<table class="ptable">'
            . ($fund !== '' ? $row('जमा किए', '₹' . number_format((float)$fund, 2)) . $row(dmy($since) . ' से अब तक ख़र्च (अनुमान)', $money($spent)) . $row('बचे होंगे (अनुमान)', $inr ? '<b>₹' . number_format(max(0, $left), 2) . '</b>' : 'नहीं बता सकते, Meta का हिसाब रुपये में नहीं है') : '')
            . $row('इस महीने ख़र्च (अनुमान)', $money($add($month, 0))) . $row('इस महीने शुल्क वाले मैसेज', (string)$add($month, 1)) . $row('इस महीने मुफ़्त मैसेज', (string)$add($month, 2)) . '</table>'
            . (!$u['days'] ? '<p>Meta के हिसाब में अभी कोई मैसेज नहीं दिखा है। नए मैसेज कुछ देर से जुड़ते हैं।</p>' : '');
        $h .= '<p><small>आख़िरी बार देखा: ' . date('d-m-Y, g:i A', $u['at']) . '। इसमें टैक्स नहीं जुड़ा है। पक्का बैलेंस <a href="https://business.facebook.com/billing_hub/accounts" target="_blank" rel="noopener">Meta के Billing पेज</a> पर Available funds में दिखता है।</small></p><form method="post">' . act('wacost') . '<button class="btn">अभी ताज़ा करें</button></form>'
            . '<form method="post" class="box">' . act('wafund') . field('fund', 'Meta में कुल कितने रुपये डाले', $fund, 'पहली बार से अब तक का जोड़। दोबारा पैसे डालें तो यहाँ नया जोड़ लिखें।', 'text', 'inputmode="decimal" autocomplete="off"') . field('fund_day', 'पहली बार किस तारीख़ को डाले', $since ?: date('Y-m-d'), '', 'date', 'max="' . date('Y-m-d') . '"') . '<button class="btn main">सेव करें</button></form>';
    }
    page('WhatsApp सूचना', $h, 'wa');
}
if ($p === 'bot') {
    $mode = bot_ready() ? setting('bot_mode') : ''; $bad = $mode === '' ? '' : setting('bot_err'); $seen = setting('bot_seen');
    $n = (int)q("SELECT COUNT(*) FROM appts WHERE note='[WhatsApp से बुकिंग]' AND created>=?", [date('Y-m-d', strtotime('-29 days'))])->fetchColumn();
    $h = '<p class="note' . ($mode === 'on' ? '' : ' em') . '"><span>' . ['' => 'बॉट बंद है। मरीज़ों को कोई जवाब नहीं जाता।', 'test' => 'जाँच चल रही है। बॉट सिर्फ़ ' . e(bot_test()) . ' को जवाब देगा।', 'on' => "बॉट चालू है। पिछले 30 दिन में बॉट से $n बुकिंग आईं।"][$mode] . ' ' . ($seen === '' ? 'Meta से अभी कोई मैसेज यहाँ नहीं पहुँचा है।' : 'Meta से मैसेज यहाँ पहुँच रहे हैं।') . '</span></p>'
        . ($bad !== '' ? '<p class="note em"><span>बॉट का पिछला जवाब नहीं गया। ' . e($bad) . '</span></p>' : '')
        . (setting('bot_badsign') !== '' ? '<p class="note em"><span>' . date('d-m-Y, g:i A', (int)setting('bot_badsign')) . ' पर मैसेज आया, पर App secret मेल नहीं खाया। Meta से App secret दोबारा कॉपी करके नीचे सेव करें।</span></p>' : '')
        . (setting('bot_note') !== '' ? '<p class="note"><span>आख़िरी मैसेज, ' . e(setting('bot_note')) . '</span></p>' : '')
        . '<p>मरीज़ अस्पताल के Meta वाले नंबर पर WhatsApp करके पहले भाषा (हिंदी या English), फिर विभाग, डॉक्टर, तारीख़ और समय चुनता है। बुकिंग "अपॉइंटमेंट" पेज पर आती है। बॉट इलाज की सलाह नहीं देता।</p>'
        . '<h2>1. सेटिंग</h2><form method="post" class="box">' . act('botset') . '<div class="f"><label for="bot_mode">बॉट</label><select id="bot_mode" name="bot_mode">' . options(BOT_MODES, $mode) . '</select></div>' . field('bot_test', 'जाँच वाला नंबर', bot_test(), 'जाँच के समय बॉट सिर्फ़ इसी को जवाब देगा।', 'tel', 'required inputmode="numeric" autocomplete="off"') . field('bot_secret', 'App secret', '', setting('bot_secret') !== '' ? 'सेव है। बदलना हो तभी नया लिखें।' : 'Meta में App settings, फिर Basic पेज पर मिलता है। यह किसी को न बताएँ।', 'password', 'autocomplete="off"') . '<button class="btn main">सेव करें</button></form>'
        . (bot_ready() ? '<h2>Meta से जोड़ें</h2><p>मैसेज यहाँ नहीं पहुँच रहे हों तो यह बटन दबाएँ। यह Meta में messages और Subscribe webhooks दोनों ख़ुद चालू करता है।</p><form method="post" class="box">' . act('botlink') . field('bot_app', 'App ID', setting('bot_app', BOT_APP), '', 'text', 'required inputmode="numeric" autocomplete="off"') . field('bot_account', 'WhatsApp account ID', setting('bot_account', BOT_ACCOUNT), 'दोनों पहले से भरे हैं, बदलने की ज़रूरत नहीं।', 'text', 'required inputmode="numeric" autocomplete="off"') . '<button class="btn main">Meta से जोड़ें</button></form>' : '')
        . '<h2>2. Meta में भरने की जानकारी</h2><div class="box">' . field('cb', 'Callback URL', BOT_CALLBACK, '', 'text', 'readonly') . field('vt', 'Verify token', bot_verify(), 'इसे सिर्फ़ Meta के Verify token वाले ख़ाने में डालें।', 'text', 'readonly') . '</div>'
        . '<h2>3. चालू करने के कदम</h2><ol class="steps"><li><a href="https://developers.facebook.com/apps/" target="_blank" rel="noopener">Meta में अपना app</a> खोलें। App settings, फिर Basic पेज पर App secret के आगे Show दबाएँ, कॉपी करके ऊपर भरें, "जाँच" चुनें और सेव करें।</li><li>उसी Basic पेज पर Privacy policy URL में https://noblecarehospital.com/privacy.html भरें और सेव करें।</li><li>app के Step 2. Production setup पेज पर Configure Webhooks खोलें। ऊपर वाला Callback URL और Verify token डालकर Verify and save दबाएँ। फिर messages के आगे Subscribe चालू करें।</li><li>उसी पेज पर अपने नंबर के ऊपर वाला Subscribe webhooks चालू करें।</li><li>बाईं ओर Publish खोलकर app को publish करें। इसके बिना असली मैसेज बॉट तक नहीं आते।</li><li>जाँच वाले फ़ोन से अस्पताल के Meta वाले नंबर पर WhatsApp में "नमस्ते" भेजें और एक बुकिंग करके देखें। जाँच की बुकिंग की सूचना डॉक्टर को नहीं जाती। बाद में उसे "अपॉइंटमेंट" पेज से हटा दें।</li><li>सब ठीक लगे तो ऊपर "चालू" चुनकर सेव करें।</li></ol>';
    page('WhatsApp बॉट', $h, 'bot');
}
if ($p === 'settings') {
    $f = fn($k, $label, $hint = '', $type = 'text', $attr = '') => field($k, $label, setting($k), $hint, $type, $attr);
    $on = explode(',', setting('schemes'));
    $h = '<form method="post" class="box wide">' . act('settings') . '<fieldset><legend>वेबसाइट से बुकिंग</legend><label class="chk"><input type="checkbox" name="booking" value="1"' . (booking_on() ? ' checked' : '') . '> चालू रखें। बुकिंग सीधे इस पैनल में आएगी।</label><p><small>तभी चालू करें जब कोई रोज़ यह पैनल देखे। बंद रहने पर फ़ॉर्म WhatsApp पर जाता है।</small></p><label class="chk"><input type="checkbox" name="auto_ok" value="1"' . (auto_ok() ? ' checked' : '') . '> बुकिंग अपने आप पक्की हो जाए।</label><p><small>जिसमें डॉक्टर और तारीख़ चुनी हो, वही अपने आप पक्की होती है। डॉक्टर या तारीख़ न चुनी हो या वीडियो परामर्श माँगा हो, तो पहले की तरह आप पक्का करेंगे।</small></p><label class="chk"><input type="checkbox" name="video" value="1"' . (setting('video') === '1' ? ' checked' : '') . '> मरीज़ वीडियो परामर्श माँग सके। वीडियो का लिंक आप WhatsApp पर भेजेंगे।</label>' . field('notify_email', 'नई बुकिंग की सूचना इस ईमेल पर', setting('notify_email', HOSPITAL_EMAIL), '', 'email') . '</fieldset><fieldset id="schemes"><legend>अभी मान्य योजनाएँ</legend>';
    foreach (content()['schemes'] as $s) $h .= '<label class="chk"><input type="checkbox" name="schemes[]" value="' . e($s['slug']) . '"' . (in_array($s['slug'], $on, true) ? ' checked' : '') . '> ' . e($s['name'][0]) . '</label>';
    $h .= '</fieldset><fieldset><legend>जानकारी</legend><p><small>सिर्फ़ सही आँकड़े भरें। ख़ाली छोड़ी हुई चीज़ वेबसाइट पर नहीं दिखती।</small></p>' . $f('opd_hi', 'OPD का समय (हिंदी)', 'जैसे सोमवार से शनिवार, सुबह 9 से शाम 6') . $f('opd_en', 'OPD का समय (English)', 'जैसे Mon to Sat, 9 am to 6 pm') . $f('established', 'स्थापना वर्ष') . $f('beds', 'बेड') . $f('surgeries', 'अब तक की सर्जरी') . $f('rating', 'Google रेटिंग', 'जैसे 4.6') . $f('rating_count', 'Google रिव्यू की संख्या') . $f('review_url', 'Google रिव्यू का लिंक', 'Google Business Profile में "Ask for reviews" से मिलता है। QR पोस्टर भी इसी पर ले जाता है।', 'url') . $f('pay_url', 'ऑनलाइन भुगतान का लिंक', 'जैसे Razorpay Payment Page। पक्के अपॉइंटमेंट वाले मरीज़ को दिखता है।', 'url') . '</fieldset><fieldset><legend>निदेशक का संदेश</legend>' . area('message_hi', 'संदेश (हिंदी)', setting('message_hi')) . area('message_en', 'संदेश (English)', setting('message_en')) . $f('message_by_hi', 'नाम और पद (हिंदी)') . $f('message_by_en', 'नाम और पद (English)') . '</fieldset><button class="btn main">सेव करें</button></form>';
    page('अस्पताल की जानकारी', $h, 'settings');
}
if ($p === 'users') {
    $h = '<div class="duo"><form method="post" class="box">' . act('user') . field('name', 'नाम', '', '', 'text', 'required autocomplete="off"') . field('pw', 'पासवर्ड', '', 'कम से कम 10 अक्षर', 'password', 'required minlength="10" autocomplete="new-password"') . '<div class="f"><label for="role">क्या कर सके</label><select id="role" name="role"><option value="staff">सिर्फ़ अपॉइंटमेंट और छुट्टी (रिसेप्शन)</option><option value="owner">सब कुछ (मालिक)</option></select></div><button class="btn main">स्टाफ़ जोड़ें</button></form><section class="card2"><div class="ch"><h2>पैनल चलाने वाले</h2></div><ul class="plist">';
    foreach (q('SELECT * FROM users ORDER BY id') as $x) $h .= '<li><span><b>' . e($x['name']) . '</b>, ' . ($x['role'] === 'owner' ? 'मालिक' : 'रिसेप्शन') . '</span>' . ($x['id'] !== $me['id'] ? '<form method="post" data-confirm="' . e($x['name']) . ' का लॉगिन हटाएँ?">' . act('deluser') . '<input type="hidden" name="id" value="' . $x['id'] . '"><button class="link red">हटाएँ</button></form>' : '') . '</li>';
    $h .= '</ul></section></div><h2>हाल के बदलाव</h2><table class="ptable log">';
    foreach (q('SELECT * FROM log ORDER BY rowid DESC LIMIT 50') as $x) $h .= '<tr><th>' . date('d-m, g:i A', strtotime($x['at'])) . '</th><td>' . e($x['who']) . ': ' . e($x['what']) . '</td></tr>';
    page('स्टाफ़', $h . '</table>', 'users');
}
if ($p === 'me') page('पासवर्ड बदलें', '<form method="post" class="box">' . act('password') . field('old', 'पुराना पासवर्ड', '', '', 'password', 'required autocomplete="current-password"') . field('pw', 'नया पासवर्ड', '', 'कम से कम 10 अक्षर', 'password', 'required minlength="10" autocomplete="new-password"') . '<button class="btn main">बदलें</button></form>', 'me');
go('p=home');
