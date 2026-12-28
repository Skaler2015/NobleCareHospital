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
    if ((int)$p->query('PRAGMA user_version')->fetchColumn() < 5) {
        $p->exec('BEGIN IMMEDIATE');
        if ((int)$p->query('PRAGMA user_version')->fetchColumn() < 5) $p->exec("
        ALTER TABLE items ADD COLUMN more TEXT NOT NULL DEFAULT '';
        CREATE TABLE IF NOT EXISTS applicants(id INTEGER PRIMARY KEY, created TEXT NOT NULL, item INTEGER NOT NULL, job TEXT NOT NULL, name TEXT NOT NULL, phone TEXT NOT NULL, qual TEXT NOT NULL, exp TEXT NOT NULL, place TEXT NOT NULL, note TEXT NOT NULL, lang TEXT NOT NULL, cv TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'new');
        PRAGMA user_version=5;");
        $p->exec('COMMIT');
    }
    if ((int)$p->query('PRAGMA user_version')->fetchColumn() < 6) {
        $p->exec('BEGIN IMMEDIATE');
        if ((int)$p->query('PRAGMA user_version')->fetchColumn() < 6) $p->exec("
        CREATE TABLE IF NOT EXISTS feedback(id INTEGER PRIMARY KEY, created TEXT NOT NULL, kind TEXT NOT NULL, about TEXT NOT NULL, note TEXT NOT NULL, name TEXT NOT NULL, phone TEXT NOT NULL, lang TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'new');
        PRAGMA user_version=6;");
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
const SITE_PARTS_KEYS = ['pages' => ['schemes', 'packages', 'blog', 'faq', 'tools', 'notices', 'jobs', 'admission', 'feedback', 'about'], 'home' => ['today', 'gallery', 'reviews']];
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
/**
 * Health tools on the website. Those marked doc give health advice and stay off until the owner, after a doctor
 * has looked at them, switches them on in the panel. The setting holds only what the owner chose: {slug: true|false}.
 */
function tools_on(): array {
    $set = db() ? (json_decode(setting('tools'), true) ?: []) : []; $o = [];
    foreach (base_content()['tools'] as $t) if ($set[$t['slug']] ?? !$t['doc']) $o[] = $t['slug'];
    return $o;
}
/** True for somebody who opened the link for checking the tools, usually a doctor. Sees all of them, also those that are off. */
function checking(): bool {
    $k = $_COOKIE['nch_check'] ?? '';
    return is_string($k) && strlen($k) === 32 && db() && hash_equals(setting('tools_key'), $k);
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

/** Bookings are kept for 180 days after the visit, job applications and complaints for 180 days, then removed (see the privacy page). Unfinished WhatsApp chats go after an hour. */
function purge(): void {
    $old = date('Y-m-d', strtotime('-180 days'));
    foreach (q("SELECT cv FROM applicants WHERE created<? AND cv<>''", [$old])->fetchAll(PDO::FETCH_COLUMN) as $f) drop_cv($f);
    q('DELETE FROM applicants WHERE created<?', [$old]); q('DELETE FROM feedback WHERE created<?', [$old]);
    q("DELETE FROM settings WHERE k LIKE 'wa_open_%' AND CAST(v AS INTEGER)<?", [time() - 90000]); q('DELETE FROM wa_chat WHERE at<?', [time() - 3600]); q("DELETE FROM appts WHERE COALESCE(NULLIF(date,''), substr(created,1,10)) < ?", [$old]);
}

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

/** An e-mail to the hospital. Nothing about a person goes in it, only that something is waiting. */
function mail_hospital(string $subject, string $body): void {
    $to = setting('notify_email', HOSPITAL_EMAIL);
    if (filter_var($to, FILTER_VALIDATE_EMAIL)) @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', chunk_split(base64_encode($body)),
        "From: Noble Care Hospital <no-reply@noblecarehospital.com>\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64");
}
/** Tells reception that something is waiting. No name, number or illness goes by e-mail. */
function notify(string $ref, array $a): void {
    $d = any_doctor($a['doctor']);
    mail_hospital("नया अपॉइंटमेंट $ref", "वेबसाइट से नया अपॉइंटमेंट आया है।\n\nबुकिंग नंबर: $ref\nविभाग: " . (dept_name($a['dept']) ?: 'सलाह चाहिए') . "\nडॉक्टर: " . ($d ? $d['name'][0] : 'कोई भी')
        . "\nतारीख़: " . ($a['date'] ? date('d-m-Y', strtotime($a['date'])) : 'तय नहीं') . ' ' . $a['slot'] . "\n\n" . (($a['status'] ?? 'new') === 'confirmed' ? 'यह अपने आप पक्का हो गया है। मरीज़ की जानकारी देखने के लिए:' : 'मरीज़ की जानकारी देखने और पक्का करने के लिए:') . "\nhttps://noblecarehospital.com/admin/\n");
}

// ---- jobs ----
/** The words for a choice in the job forms, such as kind 'full'. Empty for an unknown one. */
function job_word(string $list, string $v, int $l = 0, string $form = 'jobs'): string { foreach (base_content()[$form][$list] as $x) if ((string)$x[0] === $v) return $x[$l + 1]; return ''; }
/** The same for the complaint form. */
function voice_word(string $list, string $v): string { return job_word($list, $v, 0, 'voice'); }
/** Draws an uploaded picture anew: fixes rotation, shrinks it and drops location data. Returns '' or what went wrong. */
function redraw(string $from, string $to, int $side, int $pixels): string {
    if (!extension_loaded('gd')) return 'gd';
    $i = @getimagesize($from);
    $open = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_WEBP => 'imagecreatefromwebp'][$i[2] ?? 0] ?? null;
    if (!$i || !$open || !function_exists($open)) return 'type';
    if ($i[0] * $i[1] > $pixels) return 'big';
    ini_set('memory_limit', '512M');
    $im = @$open($from);
    if (!$im) return 'open';
    $turn = $i[2] === IMAGETYPE_JPEG && function_exists('exif_read_data') ? ([3 => 180, 6 => 270, 8 => 90][@exif_read_data($from)['Orientation'] ?? 1] ?? 0) : 0;
    $r = min(1, $side / max($i[0], $i[1]));
    $w = max(1, (int)round($i[0] * $r)); $h = max(1, (int)round($i[1] * $r));
    $o = imagecreatetruecolor($w, $h);
    imagefill($o, 0, 0, imagecolorallocate($o, 255, 255, 255));
    imagecopyresampled($o, $im, 0, 0, 0, 0, $w, $h, $i[0], $i[1]);
    if ($turn) $o = imagerotate($o, $turn, 0);
    if (!is_dir(dirname($to))) mkdir(dirname($to), 0700, true);
    return imagejpeg($o, $to, 82) ? '' : 'save';
}
/** Stores a CV: a PDF as it is, a photo drawn anew. Returns the stored name, or '' when it is neither. */
function keep_cv(string $tmp): string {
    $dir = data_dir() . '/cv'; $n = bin2hex(random_bytes(10));
    if (str_starts_with((string)file_get_contents($tmp, false, null, 0, 8), '%PDF-')) {
        if (!is_dir($dir)) mkdir($dir, 0700, true);
        return move_uploaded_file($tmp, "$dir/$n.pdf") ? "$n.pdf" : '';
    }
    return redraw($tmp, "$dir/$n.jpg", 2000, 40_000_000) === '' ? "$n.jpg" : '';
}
function cv_path(string $f): string { $p = data_dir() . '/cv/' . $f; return preg_match('/^[a-f0-9]{20}\.(pdf|jpg)$/', $f) && is_file($p) ? $p : ''; }
function drop_cv(string $f): void { if (($p = cv_path($f)) !== '') @unlink($p); }

// ---- WhatsApp message to the doctor ----
const BOT_ACCOUNT = '1152582131138015';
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

// ---- The approved message ("template") at Meta ----
/** Simpler wording, sent for approval when the first one was refused or is stuck. */
const WA_TEMPLATE_2 = "नमस्ते {{1}},\nNoble Care Hospital, सीकर में आपके लिए एक अपॉइंटमेंट दर्ज हुआ है।\n\nमरीज़: {{2}}\nतारीख़: {{3}}\nसमय: {{4}}\nमरीज़ का फ़ोन: {{5}}\nबुकिंग नंबर: {{6}}\n\nयह सूचना अस्पताल की वेबसाइट से अपने आप भेजी गई है।";
/** Meta's answers when the template itself is the trouble: not there, not approved, paused, switched off. */
const WA_TPL_CODES = [132001, 132007, 132015, 132016];

function wa_get(string $url): ?array {
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . setting('wa_key')], CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 8]);
    $raw = curl_exec($c); $r = json_decode((string)$raw, true);
    return $raw === false || !is_array($r) ? null : [(int)curl_getinfo($c, CURLINFO_RESPONSE_CODE), $r];
}

/**
 * Asks Meta how our template stands and, when an approved one with the same six blanks exists, uses that one from now on.
 * ['at', 'state' => ok|pending|rejected|stopped|shape|missing|account|perm|error, 'name', 'why', 'names']
 */
function wa_template_state(int $age): array {
    $old = json_decode(setting('wa_tpl'), true) ?: [];
    if (($old['at'] ?? 0) > time() - $age) return $old;
    $want = setting('wa_template'); $base = preg_replace('/_\d+$/', '', $want); $acc = setting('bot_account', BOT_ACCOUNT);
    $s = ['at' => time(), 'state' => 'error', 'name' => $want, 'why' => '', 'names' => []];
    $a = wa_get(meta_url('/message_templates', $acc) . '?limit=200&fields=' . rawurlencode('name,language,status,rejected_reason,components'));
    if (!$a) $s['why'] = 'Meta से जवाब नहीं मिला।';
    elseif ($a[0] !== 200) { if (in_array((int)($a[1]['error']['code'] ?? 0), [10, 100, 200], true)) $s['state'] = 'perm'; else $s['why'] = wa_why(...$a); }
    else {
        $s['state'] = 'missing'; $best = -1;
        foreach ((array)($a[1]['data'] ?? []) as $t) {
            $name = (string)($t['name'] ?? ''); $s['names'][] = $name;
            if ($name !== $want && !preg_match('/^' . preg_quote($base, '/') . '(_\d+)?$/', $name)) continue;
            $body = ''; foreach ((array)($t['components'] ?? []) as $c) if (($c['type'] ?? '') === 'BODY') $body = (string)($c['text'] ?? '');
            preg_match_all('/\{\{(\w+)\}\}/', $body, $m); $n = array_unique($m[1]); sort($n);
            $st = strtoupper((string)($t['status'] ?? '')); $lang = (string)($t['language'] ?? 'hi');
            $state = $n !== ['1', '2', '3', '4', '5', '6'] ? 'shape' : (['APPROVED' => 'ok', 'PENDING' => 'pending', 'IN_APPEAL' => 'pending', 'REJECTED' => 'rejected'][$st] ?? 'stopped');
            // The best one speaks for all: approved first, then Hindi, then the name written in the panel
            $rank = ['ok' => 40, 'pending' => 30, 'stopped' => 20, 'rejected' => 10, 'shape' => 0][$state] + ($lang === 'hi' ? 2 : 0) + ($name === $want ? 1 : 0);
            if ($rank <= $best) continue;
            $best = $rank; $s = ['state' => $state, 'name' => $name, 'lang' => $lang, 'why' => $state === 'rejected' && is_string($t['rejected_reason'] ?? null) && $t['rejected_reason'] !== 'NONE' ? $t['rejected_reason'] : ''] + $s;
        }
        $s['names'] = array_values(array_unique($s['names']));
        // A template works only for numbers of the same WhatsApp account
        $p = wa_get(meta_url('/phone_numbers', $acc) . '?limit=100&fields=id');
        if ($p && $p[0] === 200 && !empty($p[1]['data']) && !in_array(setting('wa_phone_id'), array_map(fn($x) => (string)($x['id'] ?? ''), (array)$p[1]['data']), true)) $s['state'] = 'account';
        if ($s['state'] === 'ok') { set_setting('wa_template', $s['name']); set_setting('wa_lang', $s['lang']); }
    }
    set_setting('wa_tpl', json_encode($s, JSON_UNESCAPED_UNICODE));
    return $s;
}
function wa_template_say(array $s): string {
    $n = $s['name'];
    return ['ok' => "नमूना $n मंज़ूर है।", 'pending' => "नमूना $n अभी Meta की जाँच में है। मंज़ूरी मिलते ही सूचना अपने आप जाने लगेगी।",
        'rejected' => "Meta ने नमूना $n नामंज़ूर कर दिया" . ($s['why'] !== '' ? " ({$s['why']})" : '') . '।', 'stopped' => "Meta ने नमूना $n रोक रखा है।", 'shape' => "नमूना $n में {{1}} से {{6}} तक के ख़ाने पूरे नहीं हैं।",
        'missing' => "Meta के खाते में $n नाम का नमूना है ही नहीं।", 'account' => 'नमूना और भेजने वाला नंबर Meta के अलग-अलग खातों में हैं। Phone number ID या WhatsApp account ID मिलाएँ।',
        'perm' => 'Token को नमूना देखने की अनुमति नहीं है। Meta में whatsapp_business_management और whatsapp_business_messaging, दोनों अनुमति वाला नया token बनाकर सेव करें।'][$s['state']] ?? 'नमूने की हालत पता नहीं चली। ' . $s['why'];
}
/** Sends a new template to Meta for approval, under the first free name. */
function wa_template_new(): string {
    $s = wa_template_state(0);
    if (!in_array($s['state'], ['missing', 'pending', 'rejected', 'stopped', 'shape'], true)) return wa_template_say($s);
    $base = preg_replace('/_\d+$/', '', setting('wa_template')); $name = $base;
    for ($i = 2; in_array($name, $s['names'], true); $i++) $name = $base . '_' . $i;
    $a = wa_post(meta_url('/message_templates', setting('bot_account', BOT_ACCOUNT)), ['Authorization: Bearer ' . setting('wa_key')], ['name' => $name, 'language' => 'hi', 'category' => 'UTILITY',
        'components' => [['type' => 'BODY', 'text' => $s['state'] === 'missing' ? WA_TEMPLATE : WA_TEMPLATE_2, 'example' => ['body_text' => [['डॉ. नमूना', 'रमेश कुमार', '05-01-2027', '10:30 AM', '0000000000', 'NCH-001']]]]]]);
    if (!$a) return 'Meta से जवाब नहीं मिला। थोड़ी देर बाद करें।';
    if ($a[0] !== 200 || empty($a[1]['id'])) return in_array((int)($a[1]['error']['code'] ?? 0), [10, 200], true) ? wa_template_say(['state' => 'perm'] + $s) : wa_why($a[0], ['error' => ['message' => $a[1]['error']['error_user_msg'] ?? $a[1]['error']['message'] ?? '']]);
    wa_template_state(0);
    return '';
}

/** A person who wrote to the hospital's number in the last day may get a plain message, without any template. */
function wa_heard(string $phone, int $at): void {
    if ($phone === '' || $at < time() - 82800 || ($phone !== hospital_wa() && !q('SELECT 1 FROM doctors WHERE wa=?', [$phone])->fetchColumn())) return;
    set_setting('wa_open_' . $phone, (string)$at); wa_resend($phone);
}
/** Sends the notices of coming visits that were held back only by the template. Returns how many went. */
function wa_resend(string $phone = ''): int {
    $n = 0;
    if (wa_on()) foreach (q("SELECT a.* FROM appts a JOIN doctors d ON d.slug=a.doctor WHERE a.wa_state='failed' AND a.wa_err LIKE '%नमून%' AND a.status IN ('new','confirmed') AND a.date>=? AND d.wa<>'' AND (?='' OR d.wa=?) ORDER BY a.date, a.slot LIMIT 15", [date('Y-m-d'), $phone, $phone])->fetchAll() as $a) {
        if (!q("UPDATE appts SET wa_state='wait' WHERE id=? AND wa_state='failed'", [$a['id']])->rowCount()) continue;
        if (wa_doctor($a) !== '') break;
        $n++;
    }
    return $n;
}

/** Switches a new number on at Meta, once, before its first message. The PIN is not kept. */
function wa_register(string $pin): string {
    if (!function_exists('curl_init')) return 'Hostinger के PHP Configuration में curl extension चालू करें।';
    $a = wa_post(meta_url('/register'), ['Authorization: Bearer ' . setting('wa_key')], ['messaging_product' => 'whatsapp', 'pin' => $pin]);
    if (!$a) return 'WhatsApp सेवा से जवाब नहीं मिला। थोड़ी देर बाद करें।';
    return $a[0] === 200 && ($a[1]['success'] ?? false) ? '' : wa_why(...$a);
}

/** Sends the approved template. Returns '' when WhatsApp accepted it, otherwise the reason in Hindi. */
function wa_send(string $to, array $values, bool $again = false): string {
    if (!function_exists('curl_init')) return 'Hostinger के PHP Configuration में curl extension चालू करें।';
    $key = setting('wa_key'); $tpl = setting('wa_template');
    if (setting('wa_mode') === 'meta') {
        $url = meta_url('/messages');
        $head = ['Authorization: Bearer ' . $key];
        $body = ['messaging_product' => 'whatsapp', 'to' => '91' . $to, 'type' => 'template', 'template' => ['name' => $tpl, 'language' => ['code' => setting('wa_lang') ?: 'hi'], 'components' => [['type' => 'body', 'parameters' => array_map(fn($v) => ['type' => 'text', 'text' => $v], $values)]]]];
    } else {
        $url = (getenv('NCH_AISENSY_URL') ?: 'https://backend.aisensy.com') . '/campaign/t1/api/v2';
        $head = [];
        $body = ['apiKey' => $key, 'campaignName' => $tpl, 'destination' => '91' . $to, 'userName' => $values[0], 'source' => 'website', 'templateParams' => $values];
    }
    $a = wa_post($url, $head, $body);
    if (!$a) return 'WhatsApp सेवा से जवाब नहीं मिला। मैसेज शायद पहुँच गया हो, दोबारा भेजने से पहले उस फ़ोन पर देख लें।';
    [$code, $r] = $a;
    if (setting('wa_mode') === 'meta' ? $code === 200 && !empty($r['messages'][0]['id']) : $code >= 200 && $code < 300 && !in_array($r['success'] ?? true, [false, 'false'], true)) return '';
    if (setting('wa_mode') === 'meta' && in_array((int)($r['error']['code'] ?? 0), WA_TPL_CODES, true)) {
        $was = [$tpl, setting('wa_lang') ?: 'hi']; $s = wa_template_state(120);
        if (!$again && $was !== [setting('wa_template'), setting('wa_lang') ?: 'hi']) return wa_send($to, $values, true);
        if ((int)setting('wa_open_' . $to) > time() - 82800) {
            $x = wa_post($url, $head, ['messaging_product' => 'whatsapp', 'to' => '91' . $to, 'type' => 'text', 'text' => ['body' => strtr(WA_TEMPLATE, array_combine(['{{1}}', '{{2}}', '{{3}}', '{{4}}', '{{5}}', '{{6}}'], $values))]]);
            if ($x && $x[0] === 200 && !empty($x[1]['messages'][0]['id'])) return '';
        }
        return $s['state'] === 'ok' ? 'Meta ने नमूना अभी-अभी मंज़ूर किया है, थोड़ी देर बाद दोबारा भेजें।' : wa_template_say($s);
    }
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
