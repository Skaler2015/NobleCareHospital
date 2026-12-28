<?php
// Noble Care Hospital: shared code for the booking API and the staff panel.
// All data lives in a folder OUTSIDE the website folder (../nch-data), so it is
// never reachable by URL and a new deploy never touches it.
declare(strict_types=1);
date_default_timezone_set('Asia/Kolkata');
ini_set('display_errors', '0');

const STATUSES = ['new' => 'नया', 'confirmed' => 'पक्का', 'done' => 'दिखा दिया', 'noshow' => 'नहीं आए', 'cancelled' => 'रद्द'];
const DAYS = ['रविवार', 'सोमवार', 'मंगलवार', 'बुधवार', 'गुरुवार', 'शुक्रवार', 'शनिवार'];
// Who gets booking messages and the bot's test chat until the panel says otherwise
const HOSPITAL_WHATSAPP = '9462538430';
const HOSPITAL_EMAIL = 'noblesikar@gmail.com';

function data_dir(): string {
    return rtrim(getenv('NCH_DATA_DIR') ?: dirname(__DIR__, 2) . '/nch-data', '/');
}

/** Opens the database. Returns null when the panel has never been set up, unless $create. */
function db(bool $create = false): ?PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $file = data_dir() . '/hospital.sqlite';
    if (!is_file($file)) {
        if (!$create) return null;
        if (!is_dir(data_dir()) && !@mkdir(data_dir(), 0700, true)) return null;
    }
    $p = new PDO('sqlite:' . $file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $p->exec('PRAGMA busy_timeout=5000; PRAGMA foreign_keys=ON');
    if ((int)$p->query('PRAGMA user_version')->fetchColumn() < 1) {
        $p->exec("
        BEGIN IMMEDIATE;
        CREATE TABLE IF NOT EXISTS settings(k TEXT PRIMARY KEY, v TEXT NOT NULL);
        CREATE TABLE IF NOT EXISTS users(id INTEGER PRIMARY KEY, name TEXT UNIQUE NOT NULL, hash TEXT NOT NULL, role TEXT NOT NULL);
        CREATE TABLE IF NOT EXISTS doctors(slug TEXT PRIMARY KEY, degree TEXT NOT NULL DEFAULT '', reg TEXT NOT NULL DEFAULT '', exp_hi TEXT NOT NULL DEFAULT '', exp_en TEXT NOT NULL DEFAULT '', slot_min INTEGER NOT NULL DEFAULT 15, per_slot INTEGER NOT NULL DEFAULT 2, photo TEXT NOT NULL DEFAULT '');
        CREATE TABLE IF NOT EXISTS shifts(slug TEXT NOT NULL, dow INTEGER NOT NULL, s TEXT NOT NULL, e TEXT NOT NULL);
        CREATE TABLE IF NOT EXISTS leaves(id INTEGER PRIMARY KEY, slug TEXT NOT NULL, d1 TEXT NOT NULL, d2 TEXT NOT NULL);
        CREATE TABLE IF NOT EXISTS items(id INTEGER PRIMARY KEY, type TEXT NOT NULL, title_hi TEXT NOT NULL, title_en TEXT NOT NULL, body_hi TEXT NOT NULL, body_en TEXT NOT NULL, extra TEXT NOT NULL, until TEXT NOT NULL, created TEXT NOT NULL);
        CREATE TABLE IF NOT EXISTS photos(id INTEGER PRIMARY KEY, kind TEXT NOT NULL, cap_hi TEXT NOT NULL, cap_en TEXT NOT NULL, file TEXT NOT NULL);
        CREATE TABLE IF NOT EXISTS appts(id INTEGER PRIMARY KEY, ref TEXT UNIQUE NOT NULL, created TEXT NOT NULL, name TEXT NOT NULL, phone TEXT NOT NULL, dept TEXT NOT NULL, doctor TEXT NOT NULL, date TEXT NOT NULL, slot TEXT NOT NULL, note TEXT NOT NULL, lang TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'new');
        CREATE INDEX IF NOT EXISTS appts_day ON appts(date, doctor, slot);
        CREATE TABLE IF NOT EXISTS hits(day TEXT NOT NULL, event TEXT NOT NULL, page TEXT NOT NULL, n INTEGER NOT NULL, PRIMARY KEY(day, event, page));
        CREATE TABLE IF NOT EXISTS throttle(k TEXT NOT NULL, at INTEGER NOT NULL);
        CREATE INDEX IF NOT EXISTS throttle_k ON throttle(k, at);
        CREATE TABLE IF NOT EXISTS log(at TEXT NOT NULL, who TEXT NOT NULL, what TEXT NOT NULL);
        PRAGMA user_version=1;
        COMMIT;");
        @chmod($file, 0600);
    }
    if ((int)$p->query('PRAGMA user_version')->fetchColumn() < 2) {
        $p->exec('BEGIN IMMEDIATE');
        if ((int)$p->query('PRAGMA user_version')->fetchColumn() < 2) $p->exec("
        ALTER TABLE doctors ADD COLUMN wa TEXT NOT NULL DEFAULT '';
        ALTER TABLE appts ADD COLUMN wa_state TEXT NOT NULL DEFAULT '';
        ALTER TABLE appts ADD COLUMN wa_at TEXT NOT NULL DEFAULT '';
        ALTER TABLE appts ADD COLUMN wa_err TEXT NOT NULL DEFAULT '';
        PRAGMA user_version=2;");
        $p->exec('COMMIT');
    }
    if ((int)$p->query('PRAGMA user_version')->fetchColumn() < 3) {
        $p->exec('BEGIN IMMEDIATE');
        if ((int)$p->query('PRAGMA user_version')->fetchColumn() < 3) $p->exec('
        CREATE TABLE IF NOT EXISTS wa_chat(phone TEXT PRIMARY KEY, step TEXT NOT NULL, data TEXT NOT NULL, at INTEGER NOT NULL);
        PRAGMA user_version=3;');
        $p->exec('COMMIT');
    }
    if ((int)$p->query('PRAGMA user_version')->fetchColumn() < 4) {
        $p->exec('BEGIN IMMEDIATE');
        if ((int)$p->query('PRAGMA user_version')->fetchColumn() < 4) $p->exec('
        CREATE TABLE IF NOT EXISTS versions(id INTEGER PRIMARY KEY, at TEXT NOT NULL, who TEXT NOT NULL, what TEXT NOT NULL, data TEXT NOT NULL);
        PRAGMA user_version=4;');
        $p->exec('COMMIT');
    }
    return $pdo = $p;
}

function q(string $sql, array $args = []): PDOStatement { $s = db()->prepare($sql); $s->execute($args); return $s; }
function setting(string $k, string $default = ''): string { $v = q('SELECT v FROM settings WHERE k=?', [$k])->fetchColumn(); return $v === false ? $default : $v; }
function set_setting(string $k, string $v): void { q('INSERT INTO settings(k,v) VALUES(?,?) ON CONFLICT(k) DO UPDATE SET v=excluded.v', [$k, $v]); }
function booking_on(): bool { return db() !== null && setting('booking') === '1'; }

// ---- doctors, departments and contact details ----
// The website as built is in content.json (made by _build/build.mjs). What the owner changes in
// the panel is kept apart, as a small list of changes: {contact:{…}, depts:{slug:{…}}, doctors:{slug:{…}},
// schemes:{slug:{…}}, posts:{slug:{…}}, faqs:{id:{…}}, hide:[…]}.
// 'site_draft' holds changes only the owner sees; 'site_live' is the number of the published version.
// What the owner can hide: whole pages, and parts of the home page
const SITE_PARTS_KEYS = ['pages' => ['schemes', 'packages', 'blog', 'faq', 'tools', 'notices', 'about'], 'home' => ['gallery', 'reviews']];
function base_content(): array { static $c = null; return $c ??= json_decode((string)file_get_contents(__DIR__ . '/content.json'), true); }
function site_changes(string $which): array {
    if (!db()) return [];
    if ($which === 'draft' && ($j = setting('site_draft')) !== '') return json_decode($j, true) ?: [];
    $id = setting('site_live');
    return $id === '' ? [] : (json_decode((string)q('SELECT data FROM versions WHERE id=?', [$id])->fetchColumn(), true) ?: []);
}
/** Same phone number written for people, for tel: links and for WhatsApp links. */
function contact_forms(array $h): array {
    $n = fn(string $v) => ltrim(preg_replace('/\D/', '', $v), '0');
    $wa = $n($h['whatsapp']);
    return ['phone' => $h['phone'], 'tel' => '+91' . $n($h['phone']), 'intl' => '+91-' . ltrim($h['phone'], '0'), 'wa' => $h['whatsapp'], 'wan' => '91' . $wa, 'email' => $h['email'], 'place' => $h['place']];
}
/** The built website with a list of changes laid over it. */
function merge_content(array $c, array $ch): array {
    $h = contact_forms(array_replace($c['hospital'], $ch['contact'] ?? []));
    $care = $fac = [];
    $depts = $c['departments'];
    $built = array_column($depts, 'slug'); // one that has since been built in keeps its place
    foreach ($ch['depts'] ?? [] as $slug => $d) if (!empty($d['new']) && !in_array($slug, $built, true)) $depts[] = ['slug' => $slug] + $d + ['emergency' => false];
    foreach ($depts as $d) {
        $d = array_replace($d, $ch['depts'][$d['slug']] ?? []) + ['article' => ['', '']];
        $d['intro'] = str_replace('{phone}', $h['phone'], $d['intro']);
        if ($d['facility']) $fac[] = $d; else $care[] = $d;
    }
    $depts = array_merge($care, $fac);
    $docs = $gone = [];
    $all = $c['doctors'];
    $built = array_column($all, 'slug');
    foreach ($ch['doctors'] ?? [] as $slug => $d) if (!empty($d['new']) && !in_array($slug, $built, true)) $all[] = ['slug' => $slug] + $d;
    $known = array_column($depts, null, 'slug');
    foreach ($all as $d) {
        $d = array_replace($d, $ch['doctors'][$d['slug']] ?? []);
        if (!isset($known[$d['also'] ?? '']) || $d['also'] === $d['dept']) $d['also'] = '';
        if (!isset($known[$d['dept']]) && $d['also'] !== '') { $d['dept'] = $d['also']; $d['also'] = ''; }
        if (!empty($d['gone']) || !isset($known[$d['dept']])) $gone[] = $d; else $docs[] = $d;
    }
    // Schemes, health articles (newest first) and questions
    $lay = function (array $all, array $ch, bool $first): array {
        $new = []; foreach ($ch as $slug => $d) if (!empty($d['new'])) $new[] = ['slug' => $slug] + $d;
        $here = $gone = [];
        foreach ($first ? array_merge(array_reverse($new), $all) : array_merge($all, $new) as $d) { $d = array_replace($d, $ch[$d['slug']] ?? []); if (empty($d['gone'])) $here[] = $d; else $gone[] = $d; }
        return [$here, $gone];
    };
    [$schemes] = $lay($c['schemes'], $ch['schemes'] ?? [], false);
    [$posts, $postsGone] = $lay($c['posts'], $ch['posts'] ?? [], true);
    foreach ($posts as &$b) { $b['en'] = $b['title'][1] !== ''; if (!isset($known[$b['dept']])) $b['dept'] = ''; }
    unset($b);
    $faqs = $faqsGone = [];
    foreach ($c['faqs'] as $g) {
        foreach ($ch['faqs'] ?? [] as $id => $d) if (!empty($d['new']) && $d['group'] === $g['id']) $g['items'][] = ['id' => $id] + $d;
        $keep = []; foreach ($g['items'] as $i) { $i = array_replace($i, $ch['faqs'][$i['id']] ?? []); if (empty($i['gone'])) $keep[] = $i; else $faqsGone[] = $i; }
        $faqs[] = ['items' => $keep] + $g;
    }
    return ['schemes' => $schemes, 'posts' => $posts, 'postsGone' => $postsGone, 'faqs' => $faqs, 'faqsGone' => $faqsGone, 'hide' => $ch['hide'] ?? [], 'hospital' => $h, 'departments' => $depts, 'depts' => array_map(fn($d) => $d['name'], $known), 'doctors' => $docs, 'gone' => $gone] + $c;
}
/** True while the owner is looking at unpublished changes: a random key in the cookie, its hash and end time here. */
function previewing(): bool {
    static $on = null;
    if ($on !== null) return $on;
    $k = $_COOKIE['nch_view'] ?? '';
    if (!is_string($k) || strlen($k) !== 48 || !db()) return $on = false;
    [$hash, $end] = explode('|', setting('site_view', '|0'));
    return $on = $hash !== '' && time() < (int)$end && hash_equals($hash, hash('sha256', $k));
}
/** What everybody sees now. */
function content(): array { static $c = null; return $c ??= merge_content(base_content(), site_changes('live')); }
/** Schemes ticked in the panel. One that is not on the website yet counts as ticked, so its preview is complete. */
function active_schemes(array $c): array {
    if (!db()) return [];
    $on = explode(',', setting('schemes')); $live = array_column(content()['schemes'], 'slug');
    return array_values(array_filter($c['schemes'], fn($s) => in_array($s['slug'], $on, true) || !in_array($s['slug'], $live, true)));
}
/** The same with the owner's unpublished changes. */
function draft_content(): array { return merge_content(base_content(), site_changes('draft')); }
function find_doctor(array $c, string $slug): ?array { foreach ($c['doctors'] as $d) if ($d['slug'] === $slug) return $d; return null; }
function doctor(string $slug): ?array { return find_doctor(content(), $slug); }
/** Also finds a doctor who has left, for the name on old bookings. */
function any_doctor(string $slug): ?array { return doctor($slug) ?? find_doctor(['doctors' => content()['gone']], $slug); }
/** A doctor can sit in two departments: dept and also. */
function in_dept(array $d, string $dept): bool { return $dept !== '' && ($d['dept'] === $dept || ($d['also'] ?? '') === $dept); }
/** The department a booking belongs to: the one asked for if the doctor sits there, else the first. */
function booked_dept(?array $d, string $want): string { return !$d ? '' : (in_dept($d, $want) ? $want : $d['dept']); }
function dept_name(string $slug, int $l = 0): string { return content()['depts'][$slug][$l] ?? ''; }
function h_phone(): string { return content()['hospital']['phone']; }
/** The hospital's own WhatsApp for patients. A landline here is the bot's number, so then the usual mobile is given. */
function h_whatsapp(): string { $n = substr(content()['hospital']['wan'], 2); return preg_match('/^[6-9]\d{9}$/', $n) ? $n : HOSPITAL_WHATSAPP; }
function h_place(int $l = 0): string { return content()['hospital']['place'][$l]; }

function json_send(array $data, int $code = 200, string $cache = 'no-store'): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: ' . $cache);
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
function json_out(array $data, int $code = 200, string $cache = 'no-store'): never { json_send($data, $code, $cache); exit; }

/** Answers the visitor now and lets the script go on with slower work such as messages. */
function json_then(array $data): void {
    ignore_user_abort(true);
    json_send($data);
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
}

/** Public POST endpoints: same-site requests only. */
function need_post(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['error' => 'method'], 405);
    if (!in_array($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin', ['same-origin'], true)) json_out(['error' => 'origin'], 403);
}

function str(string $k, int $max = 200): string {
    $v = $_POST[$k] ?? '';
    $v = is_string($v) && mb_check_encoding($v, 'UTF-8') ? $v : '';
    $v = preg_replace('/[^\P{C}\n\x{200C}\x{200D}]/u', '', str_replace("\r\n", "\n", $v));
    return mb_substr(trim($v), 0, $max);
}

/** 10-digit Indian mobile, or '' */
function mobile(string $v): string {
    $v = strtr($v, ['०' => '0', '१' => '1', '२' => '2', '३' => '3', '४' => '4', '५' => '5', '६' => '6', '७' => '7', '८' => '8', '९' => '9']);
    $v = preg_replace('/\D/', '', $v);
    if (strlen($v) === 12 && str_starts_with($v, '91')) $v = substr($v, 2);
    if (strlen($v) === 11 && $v[0] === '0') $v = substr($v, 1);
    return preg_match('/^[6-9]\d{9}$/', $v) ? $v : '';
}

function is_date(string $d): bool { $x = DateTime::createFromFormat('!Y-m-d', $d); return $x && $x->format('Y-m-d') === $d; }
function is_time(string $t): bool { return (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t); }

/** True while under the limit; records this attempt. */
function allow(string $key, int $limit, int $seconds): bool {
    $k = hash('sha256', $key); $now = time();
    q('DELETE FROM throttle WHERE at < ?', [$now - 86400]);
    if ((int)q('SELECT COUNT(*) FROM throttle WHERE k=? AND at>?', [$k, $now - $seconds])->fetchColumn() >= $limit) return false;
    q('INSERT INTO throttle(k,at) VALUES(?,?)', [$k, $now]);
    return true;
}
// The address is only ever stored hashed, for a day, to stop repeated abuse.
function client(): string { return ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . substr($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '', 0, 100); }

/**
 * Free times for a doctor on a day.
 * state: unknown (no timetable entered), leave, off (no OPD that day), open
 */
function slots(string $slug, string $date, int $ignore = 0): array {
    if (q('SELECT 1 FROM leaves WHERE slug=? AND ? BETWEEN d1 AND d2', [$slug, $date])->fetchColumn()) return ['state' => 'leave', 'slots' => []];
    if (!q('SELECT 1 FROM shifts WHERE slug=? LIMIT 1', [$slug])->fetchColumn()) return ['state' => 'unknown', 'slots' => []];
    $shifts = q('SELECT s,e FROM shifts WHERE slug=? AND dow=? ORDER BY s', [$slug, (int)date('w', strtotime($date))])->fetchAll();
    if (!$shifts) return ['state' => 'off', 'slots' => []];
    $d = q('SELECT slot_min, per_slot FROM doctors WHERE slug=?', [$slug])->fetch() ?: ['slot_min' => 15, 'per_slot' => 2];
    $taken = q("SELECT slot, COUNT(*) FROM appts WHERE doctor=? AND date=? AND status IN ('new','confirmed') AND id<>? GROUP BY slot", [$slug, $date, $ignore])->fetchAll(PDO::FETCH_KEY_PAIR);
    $from = $date === date('Y-m-d') ? date('H:i', time() + 1800) : '';
    if ($date === date('Y-m-d') && time() + 1800 >= strtotime('tomorrow')) $from = '24:00';
    $out = [];
    foreach ($shifts as $x) {
        for ($t = strtotime("$date {$x['s']}"), $end = strtotime("$date {$x['e']}"), $step = max(5, (int)$d['slot_min']) * 60; $t + $step <= $end; $t += $step) {
            $hm = date('H:i', $t);
            if ($hm >= $from && ($taken[$hm] ?? 0) < (int)$d['per_slot']) $out[$hm] = true;
        }
    }
    return ['state' => 'open', 'slots' => array_keys($out)];
}

/** Bookings are kept for 180 days after the visit, then removed (see the privacy page). Unfinished WhatsApp chats go after an hour. */
function purge(): void { q('DELETE FROM wa_chat WHERE at<?', [time() - 3600]); q("DELETE FROM appts WHERE COALESCE(NULLIF(date,''), substr(created,1,10)) < ?", [date('Y-m-d', strtotime('-180 days'))]); }

/** NCH-001, NCH-002 and so on. Call it only inside a write lock; a number is never used twice, even after its booking is deleted. */
function new_ref(): string {
    $n = (int)setting('ref_last', '0') + 1; set_setting('ref_last', (string)$n);
    return sprintf('NCH-%03d', $n);
}
/** The booking numbers a patient may mean: "NCH-007", "nch 7" or "7", and the older kind such as NC-X2MP2E. */
function refs(string $typed): array {
    $v = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $typed)); $out = [];
    if (preg_match('/^(?:NCH)?0*([1-9]\d{0,6})$/', $v, $m)) $out[] = sprintf('NCH-%03d', $m[1]);
    if (preg_match('/^(?:NC)?([A-Z0-9]{6})$/', $v, $m)) $out[] = 'NC-' . $m[1];
    return $out;
}

/** Bookings with a doctor and a date are confirmed by themselves, unless the owner switched that off. A video visit still needs its link sent by hand. */
function auto_ok(): bool { return setting('auto_ok', '1') === '1'; }
function first_status(array $a): string { return auto_ok() && $a['doctor'] !== '' && $a['date'] !== '' && !str_contains($a['note'], '[वीडियो परामर्श]') ? 'confirmed' : 'new'; }

/** Saves a booking inside one write lock, so two people can never take the last place. */
function book(array $a): array {
    db()->exec('BEGIN IMMEDIATE');
    try {
        if ($a['doctor'] !== '' && $a['date'] !== '') {
            $s = slots($a['doctor'], $a['date']);
            if ($s['state'] === 'leave' || $s['state'] === 'off') { db()->exec('ROLLBACK'); return ['error' => $s['state']]; }
            if ($s['state'] === 'open' && !in_array($a['slot'], $s['slots'], true)) { db()->exec('ROLLBACK'); return ['error' => 'slot']; }
            if ($s['state'] === 'unknown') $a['slot'] = '';
        } else $a['slot'] = '';
        $ref = new_ref(); $a['status'] ??= first_status($a);
        q('INSERT INTO appts(ref,created,name,phone,dept,doctor,date,slot,note,lang,status) VALUES(?,?,?,?,?,?,?,?,?,?,?)',
            [$ref, date('Y-m-d H:i:s'), $a['name'], $a['phone'], $a['dept'], $a['doctor'], $a['date'], $a['slot'], $a['note'], $a['lang'], $a['status']]);
        db()->exec('COMMIT');
        return ['ref' => $ref, 'slot' => $a['slot'], 'status' => $a['status']];
    } catch (Throwable $e) { try { db()->exec('ROLLBACK'); } catch (Throwable) {} throw $e; }
}

/** Tells reception that something is waiting. No name, number or illness goes by e-mail. */
function notify(string $ref, array $a): void {
    $to = setting('notify_email', HOSPITAL_EMAIL);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return;
    $d = any_doctor($a['doctor']);
    $body = "वेबसाइट से नया अपॉइंटमेंट आया है।\n\nबुकिंग नंबर: $ref\nविभाग: " . (dept_name($a['dept']) ?: 'सलाह चाहिए') . "\nडॉक्टर: " . ($d ? $d['name'][0] : 'कोई भी')
        . "\nतारीख़: " . ($a['date'] ? date('d-m-Y', strtotime($a['date'])) : 'तय नहीं') . ' ' . $a['slot'] . "\n\n" . (($a['status'] ?? 'new') === 'confirmed' ? 'यह अपने आप पक्का हो गया है। मरीज़ की जानकारी देखने के लिए:' : 'मरीज़ की जानकारी देखने और पक्का करने के लिए:') . "\nhttps://noblecarehospital.com/admin/\n";
    @mail($to, '=?UTF-8?B?' . base64_encode("नया अपॉइंटमेंट $ref") . '?=', chunk_split(base64_encode($body)),
        "From: Noble Care Hospital <no-reply@noblecarehospital.com>\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64");
}

// ---- WhatsApp message to the doctor ----
const WA_MODES = ['' => 'बंद', 'meta' => 'Meta से सीधे', 'aisensy' => 'AiSensy'];
const WA_TEMPLATE = "*नया अपॉइंटमेंट*\nNoble Care Hospital, सीकर\n\nनमस्ते {{1}},\nआपके लिए एक नया अपॉइंटमेंट आया है।\n\n*मरीज़:* {{2}}\n*तारीख़:* {{3}}\n*समय:* {{4}}\n*मरीज़ का फ़ोन:* {{5}}\n*बुकिंग नंबर:* {{6}}\n\n_यह सूचना अस्पताल की वेबसाइट से अपने आप भेजी गई है।_";

function wa_on(): bool { return setting('wa_mode') !== '' && setting('wa_key') !== '' && setting('wa_template') !== '' && (setting('wa_mode') !== 'meta' || setting('wa_phone_id') !== ''); }
/** The hospital's own number that hears about every website booking. */
function hospital_wa(): string { return setting('wa_self', HOSPITAL_WHATSAPP); }
function doctor_wa(string $slug): string { return $slug === '' ? '' : (string)q('SELECT wa FROM doctors WHERE slug=?', [$slug])->fetchColumn(); }

/** The six values of WA_TEMPLATE, in order. The illness note is left out on purpose. */
function wa_values(array $a): array {
    // Letters only: a name typed on the website can never carry a link or a number to the doctor.
    $name = trim(preg_replace('/\s+/u', ' ', preg_replace("/[^\\p{L}\\p{M}\\x{200C}\\x{200D} '-]/u", ' ', $a['name'])));
    return [any_doctor($a['doctor'])['name'][0] ?? 'डॉक्टर साहब', mb_substr($name, 0, 40) ?: 'नाम पैनल में देखें', $a['date'] ? date('d-m-Y', strtotime($a['date'])) : 'तय नहीं', $a['slot'] ? date('g:i A', strtotime($a['slot'])) : 'तय नहीं', $a['phone'], $a['ref']];
}

/** The address of this hospital's sending number at Meta. */
function meta_url(string $end, string $id = ''): string { return (getenv('NCH_META_URL') ?: 'https://graph.facebook.com') . '/v23.0/' . rawurlencode($id ?: setting('wa_phone_id')) . $end; }

/** One JSON call to the WhatsApp service: [HTTP code, answer], or null when nothing came back. */
function wa_post(string $url, array $head, array $body): ?array {
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body ?: new stdClass, JSON_UNESCAPED_UNICODE), CURLOPT_HTTPHEADER => [...$head, 'Content-Type: application/json'], CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 12]);
    $raw = curl_exec($c); $r = json_decode((string)$raw, true);
    return $raw === false ? null : [(int)curl_getinfo($c, CURLINFO_RESPONSE_CODE), is_array($r) ? $r : []];
}

/** Why the service refused, in Hindi. The key never appears in it. */
function wa_why(int $code, array $r): string {
    $why = [190 => 'Access token ग़लत है या उसकी मियाद ख़त्म हो गई है।', 131026 => 'इस नंबर पर मैसेज नहीं पहुँच सकता। नंबर जाँचें।', 131030 => 'Meta खाता अभी जाँच मोड में है, यह नंबर उसकी सूची में नहीं है।', 131042 => 'Meta खाते में पैसे ख़त्म हो गए हैं या भुगतान का तरीका नहीं जुड़ा है।', 132000 => 'नमूने में ख़ानों की गिनती अलग है। नमूना ठीक वैसा ही बनाएँ जैसा पैनल में लिखा है।', 132001 => 'इस नाम का मंज़ूर नमूना हिंदी में नहीं मिला।',
        133005 => 'PIN मेल नहीं खाया। इस नंबर का पुराना PIN लिखें या WhatsApp Manager में PIN बदलें।', 133006 => 'पहले Meta में OTP डालकर नंबर की पुष्टि करें।', 133010 => 'नंबर अभी चालू नहीं है। पैनल के "WhatsApp सूचना" पेज पर "नंबर चालू करें" दबाएँ।', 133016 => 'बहुत बार कोशिश हो गई। तीन दिन बाद दोबारा करें।'][(int)($r['error']['code'] ?? 0)] ?? '';
    if ($why !== '') return $why;
    $m = $r['error']['message'] ?? $r['errorMessage'] ?? $r['message'] ?? '';
    return "WhatsApp सेवा ने मना किया ($code)" . (is_string($m) && $m !== '' ? ': ' . mb_substr(str_replace(setting('wa_key'), '***', $m), 0, 160) : '।');
}

/**
 * What Meta charged, day by day: ['at','acc','cur','err','days' => [date => [cost, charged messages, free messages]]].
 * Meta gives out charges but never the prepaid balance, and only for recent weeks, so each day is kept here.
 */
function wa_usage(string $account, bool $now = false): array {
    $u = json_decode(setting('wa_usage'), true) ?: [];
    if (($u['acc'] ?? '') !== $account) $u = ['at' => 0, 'acc' => $account, 'cur' => '', 'err' => '', 'days' => []];
    if (!$now && $u['at'] > time() - ($u['err'] === '' ? 10800 : 600)) return $u;
    $from = intdiv(time(), 86400) * 86400 - 80 * 86400;
    $c = curl_init(meta_url('', $account) . '?fields=' . rawurlencode("currency,pricing_analytics.start($from).end(" . time() . ').granularity(DAILY).dimensions(PRICING_CATEGORY,PRICING_TYPE)'));
    curl_setopt_array($c, [CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . setting('wa_key')], CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 8]);
    $raw = curl_exec($c); $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE); $r = json_decode((string)$raw, true); $u['at'] = time();
    if (!is_array($r)) $u['err'] = 'Meta से जवाब नहीं मिला।';
    elseif ($code !== 200) $u['err'] = in_array((int)($r['error']['code'] ?? 0), [10, 100, 200], true) ? 'Token को इस खाते का हिसाब देखने की अनुमति नहीं है (whatsapp_business_management)।' : wa_why($code, $r);
    else {
        $new = [];
        foreach ((array)($r['pricing_analytics']['data'] ?? []) as $set) foreach ((array)($set['data_points'] ?? []) as $p) {
            $d = date('Y-m-d', (int)($p['start'] ?? 0)); $new[$d] ??= [0, 0, 0];
            $new[$d][0] += (float)($p['cost'] ?? 0);
            $new[$d][str_starts_with((string)($p['pricing_type'] ?? ''), 'FREE') ? 2 : 1] += (int)($p['volume'] ?? 0);
        }
        // The first day may be cut short by Meta: a full figure kept earlier is better
        $edge = date('Y-m-d', $from); if (isset($u['days'][$edge])) unset($new[$edge]);
        $u['days'] = array_filter($new + $u['days'], fn($k) => $k >= date('Y-m-d', strtotime('-800 days')), ARRAY_FILTER_USE_KEY);
        $u['cur'] = is_string($r['currency'] ?? null) ? $r['currency'] : $u['cur']; $u['err'] = '';
    }
    set_setting('wa_usage', json_encode($u, JSON_UNESCAPED_UNICODE));
    return $u;
}

/** Switches a new number on at Meta, once, before its first message. The PIN is not kept. */
function wa_register(string $pin): string {
    if (!function_exists('curl_init')) return 'Hostinger के PHP Configuration में curl extension चालू करें।';
    $a = wa_post(meta_url('/register'), ['Authorization: Bearer ' . setting('wa_key')], ['messaging_product' => 'whatsapp', 'pin' => $pin]);
    if (!$a) return 'WhatsApp सेवा से जवाब नहीं मिला। थोड़ी देर बाद करें।';
    return $a[0] === 200 && ($a[1]['success'] ?? false) ? '' : wa_why(...$a);
}

/** Sends the approved template. Returns '' when WhatsApp accepted it, otherwise the reason in Hindi. */
function wa_send(string $to, array $values): string {
    if (!function_exists('curl_init')) return 'Hostinger के PHP Configuration में curl extension चालू करें।';
    $key = setting('wa_key'); $tpl = setting('wa_template');
    if (setting('wa_mode') === 'meta') {
        $url = meta_url('/messages');
        $head = ['Authorization: Bearer ' . $key];
        $body = ['messaging_product' => 'whatsapp', 'to' => '91' . $to, 'type' => 'template', 'template' => ['name' => $tpl, 'language' => ['code' => 'hi'], 'components' => [['type' => 'body', 'parameters' => array_map(fn($v) => ['type' => 'text', 'text' => $v], $values)]]]];
    } else {
        $url = (getenv('NCH_AISENSY_URL') ?: 'https://backend.aisensy.com') . '/campaign/t1/api/v2';
        $head = [];
        $body = ['apiKey' => $key, 'campaignName' => $tpl, 'destination' => '91' . $to, 'userName' => $values[0], 'source' => 'website', 'templateParams' => $values];
    }
    $a = wa_post($url, $head, $body);
    if (!$a) return 'WhatsApp सेवा से जवाब नहीं मिला। मैसेज शायद पहुँच गया हो, दोबारा भेजने से पहले उस फ़ोन पर देख लें।';
    [$code, $r] = $a;
    if (setting('wa_mode') === 'meta' ? $code === 200 && !empty($r['messages'][0]['id']) : $code >= 200 && $code < 300 && !in_array($r['success'] ?? true, [false, 'false'], true)) return '';
    return wa_why($code, $r);
}

/** Tells the hospital's own number about one booking; the last problem is shown in the panel. */
function wa_hospital(array $a): void {
    $to = hospital_wa(); $d = any_doctor($a['doctor']);
    if (!wa_on() || $to === '' || $to === doctor_wa($a['doctor'])) return;
    $v = wa_values($a); $v[0] = 'Noble Care टीम (' . ($d ? $d['name'][0] : 'डॉक्टर तय नहीं') . ')';
    set_setting('wa_self_err', allow('wa-day', 300, 86400) ? wa_send($to, $v) : 'आज के 300 मैसेज पूरे हो गए।');
}

/** Tells the doctor about one booking and notes the result on it. */
function wa_doctor(array $a): string {
    $to = doctor_wa($a['doctor']);
    if (!wa_on()) return 'अपने आप मैसेज की सेवा चालू नहीं है।';
    if ($to === '') return 'डॉक्टर का WhatsApp नंबर नहीं भरा है।';
    $err = allow('wa-day', 300, 86400) ? wa_send($to, wa_values($a)) : 'आज के 300 मैसेज पूरे हो गए।';
    q('UPDATE appts SET wa_state=?, wa_at=?, wa_err=? WHERE ref=?', [$err === '' ? 'sent' : 'failed', date('Y-m-d H:i:s'), $err, $a['ref']]);
    return $err;
}

set_exception_handler(function (Throwable $e) {
    error_log('nch: ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
    if (!headers_sent()) http_response_code(500);
    echo str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/admin/') ? 'कुछ गड़बड़ हुई। थोड़ी देर बाद फिर कोशिश करें।' : '{"error":"server"}';
});
