<?php
// Staff panel: doctors, departments and contact details of the website (other texts are in texts.php), with preview, publishing,
// earlier versions and the backup. Loaded by index.php, for the owner only.
declare(strict_types=1);
if (!isset($me) || $me['role'] !== 'owner') { http_response_code(404); exit; }

require __DIR__ . '/texts.php';
const DEPT_ICONS = ['steth' => 'स्टेथोस्कोप (कोई भी विभाग)', 'heart' => 'दिल', 'baby' => 'माँ और बच्चा', 'bone' => 'हड्डी', 'surgery' => 'ऑपरेशन', 'physio' => 'कसरत', 'lab' => 'जाँच', 'pill' => 'दवा', 'drop' => 'खून', 'bed' => 'भर्ती'];
const NEW_URGENT = ['साँस लेने में तकलीफ़, सीने में तेज़ दर्द, बेहोशी या बहुत खून बहने पर OPD का इंतज़ार न करें, तुरंत कॉल करें।', 'Do not wait for the OPD if there is trouble breathing, severe chest pain, fainting or heavy bleeding. Call at once.'];

/** Back to a form with a message; what was typed is kept. */
function retry(string $to, string $msg): never { $_SESSION['old'] = array_map(fn($v) => is_string($v) ? mb_substr($v, 0, 12000) : '', array_diff_key($_POST, ['t' => 1])); go($to, $msg, true); }
function keep_draft(array $ch): void {
    foreach (['doctors', 'depts', 'schemes', 'posts', 'faqs'] as $k) $ch[$k] = array_filter($ch[$k] ?? []);
    $ch = array_filter($ch); $live = site_changes('live');
    set_setting('site_draft', $ch == $live ? '' : json_encode($ch, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
}
/** Only what differs from the website as built, so later improvements to the rest still arrive. */
function differs(array $new, array $built): array { return array_filter($new, fn($v, $k) => ($built[$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH); }
/** A web address from an English name: "Dr. Asha Verma" becomes dr-asha-verma. */
function web_name(string $en, array $taken): string {
    $s = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($en)), '-'); $s = rtrim(substr($s, 0, 50), '-');
    for ($n = 2, $x = $s; in_array($x, $taken, true); $n++) $x = "$s-$n";
    return $x;
}
/** What changed between two states, in words. */
function site_diff(array $a, array $b): array {
    $o = []; $A = array_column($a['doctors'], null, 'slug'); $B = array_column($b['doctors'], null, 'slug');
    foreach ($B as $s => $d) {
        if (!isset($A[$s])) { $o[] = 'डॉक्टर जुड़े: ' . $d['name'][0] . ' (' . $b['depts'][$d['dept']][0] . ($d['also'] !== '' ? ', ' . $b['depts'][$d['also']][0] : '') . ')'; continue; }
        $w = [];
        if ($A[$s]['name'] !== $d['name']) $w[] = 'नाम बदला';
        if ($A[$s]['speciality'] !== $d['speciality']) $w[] = 'विशेषज्ञता बदली';
        if ($A[$s]['dept'] !== $d['dept']) $w[] = 'विभाग अब ' . $b['depts'][$d['dept']][0];
        if ($A[$s]['also'] !== $d['also']) $w[] = $d['also'] === '' ? 'दूसरा विभाग हटा' : 'दूसरा विभाग ' . $b['depts'][$d['also']][0];
        if ($w) $o[] = $d['name'][0] . ': ' . implode(', ', $w);
    }
    foreach (array_diff_key($A, $B) as $d) $o[] = 'डॉक्टर हटे: ' . $d['name'][0];
    $A = array_column($a['departments'], null, 'slug'); $B = array_column($b['departments'], null, 'slug');
    $phone = $a['hospital']['phone'] !== $b['hospital']['phone'];
    foreach ($B as $s => $d) {
        if (!isset($A[$s])) { $o[] = 'विभाग जुड़ा: ' . $d['name'][0]; continue; }
        $was = $A[$s]; if ($phone) $was['intro'] = str_replace($a['hospital']['phone'], $b['hospital']['phone'], $was['intro']);
        if ($was != $d) $o[] = 'विभाग बदला: ' . $d['name'][0];
    }
    foreach (array_diff_key($A, $B) as $d) $o[] = 'विभाग हटा: ' . $d['name'][0];
    foreach (['phone' => 'फ़ोन', 'wa' => 'WhatsApp', 'email' => 'ईमेल'] as $k => $n) if ($a['hospital'][$k] !== $b['hospital'][$k]) $o[] = "$n अब " . $b['hospital'][$k];
    if ($a['hospital']['place'] !== $b['hospital']['place']) $o[] = 'पता अब ' . $b['hospital']['place'][0];
    return array_merge($o, text_diff($a, $b));
}
/** What is saved but not on the website yet, with the buttons for it. $to: the page the preview opens. */
function pending_box(array $c, string $to = ''): string {
    if (setting('site_draft') === '') return '';
    $l = site_diff(content(), $c) ?: ['छोटा बदलाव'];
    return '<section class="card2 pend"><div class="ch"><h2>' . ic('clock') . 'ये बदलाव अभी वेबसाइट पर नहीं हैं</h2><span class="tag amb">' . count($l) . '</span></div><ul class="ticks">' . implode('', array_map(fn($x) => '<li>' . ic('edit') . '<span>' . e($x) . '</span></li>', $l)) . '</ul><div class="doit"><form method="post" data-confirm="ये बदलाव वेबसाइट पर डालने हैं?">' . act('sitepub') . '<input type="hidden" name="seen" value="' . md5(setting('site_draft')) . '"><button class="btn main sm">वेबसाइट पर डालें</button></form><form method="post" target="_blank">' . act('sitelook') . '<input type="hidden" name="to" value="' . e($to) . '"><button class="btn line sm">' . ic('eye') . 'पहले देखें</button></form><form method="post" data-confirm="बिना डाले ये सारे बदलाव हटाने हैं?">' . act('sitedrop') . '<button class="link red">बदलाव छोड़ दें</button></form></div></section>';
}
function publish(array $ch, string $what): void {
    global $me;
    db()->beginTransaction();
    q('INSERT INTO versions(at,who,what,data) VALUES(?,?,?,?)', [date('Y-m-d H:i:s'), $me['name'], $what, json_encode((object)$ch, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
    set_setting('site_live', (string)db()->lastInsertId()); set_setting('site_draft', '');
    q('DELETE FROM versions WHERE id NOT IN (SELECT id FROM versions ORDER BY id DESC LIMIT 60)');
    db()->commit();
}
function view_cookie(string $v, int $until): void { setcookie('nch_view', $v, ['expires' => $until, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => PHP_SAPI !== 'cli-server']); }
/** Every page is made once before it goes live; an error here stops the publishing. */
function pages_work(array $c): bool {
    require_once __DIR__ . '/../api/web.php';
    try {
        $c['check'] = true; // also the tools that are switched off
        $dir = __DIR__ . '/../api/tpl/'; $all = array_merge(glob($dir . '*.html'), glob($dir . '*/*.html'), glob($dir . 'en/*/*.html'));
        if (count($all) < 50) return false;
        foreach ($all as $f) { $p = substr($f, strlen($dir)); if (!str_ends_with($f, '/_.html') && !in_array(web_part($p), $c['hide'], true) && !web_page($p, $c)) return false; }
        foreach (['', 'en/'] as $l) {
            foreach ($c['doctors'] as $d) if (!web_page($l . 'doctors/' . $d['slug'] . '.html', $c)) return false;
            foreach ($c['departments'] as $d) if (!web_page($l . 'departments/' . $d['slug'] . '.html', $c)) return false;
            if (!in_array('blog', $c['hide'], true)) foreach ($c['posts'] as $b) if ((!$l || $b['en']) && !web_page($l . 'blog/' . $b['slug'] . '.html', $c)) return false;
            if (!in_array('schemes', $c['hide'], true)) foreach (active_schemes($c) as $s) if (!web_page($l . 'schemes/' . $s['slug'] . '.html', $c)) return false;
        }
        return true;
    } catch (Throwable $e) { error_log('nch: publish: ' . $e->getMessage()); return false; }
}
/** Lines of a text box without empty ones. */
function lines(string $k): array { return array_values(array_filter(array_map('trim', explode("\n", str($k, 4000))), fn($x) => $x !== '')); }

function site_action(string $do, string $slug): void {
    text_action($do, $slug);
    $ch = site_changes('draft'); $c = draft_content(); $built = base_content();
    if ($do === 'sitecontact') {
        $phone = str('phone', 30); $wa = str('whatsapp', 30); $mail = str('email', 120); $place = [preg_replace('/[\s,]*सीकर(?!\p{M}).*$/u', '', str('place_hi', 80)), preg_replace('/[\s,]*\bSikar\b.*$/iu', '', str('place_en', 80))]; // the town is added on the page
        $form = function (string $v): string { // 01572-271272, 94625 38430, or '' when it is not an Indian number
            if (($m = mobile($v)) !== '') return substr($m, 0, 5) . ' ' . substr($m, 5);
            $v = strtr($v, ['०' => '0', '१' => '1', '२' => '2', '३' => '3', '४' => '4', '५' => '5', '६' => '6', '७' => '7', '८' => '8', '९' => '9']);
            $n = preg_replace('/\D/', '', preg_replace('/^\s*\+91/', '0', $v));
            if (!preg_match('/^0[1-8]\d{9}$/', $n)) return '';
            return preg_match('/^(0\d{2,4})[-\s](\d+)$/', trim($v), $x) ? "$x[1]-$x[2]" : (str_starts_with($n, '01572') ? '01572-' . substr($n, 5) : $n);
        };
        $new = ['phone' => $form($phone), 'whatsapp' => $form($wa), 'email' => $mail, 'place' => $place];
        if ($new['phone'] === '') retry('p=sitecontact', 'फ़ोन नंबर ठीक से लिखें, जैसे 01572-271272 या 94625 38430।');
        if ($new['whatsapp'] === '') retry('p=sitecontact', 'WhatsApp नंबर ठीक से लिखें।');
        if (!filter_var($mail, FILTER_VALIDATE_EMAIL)) retry('p=sitecontact', 'ईमेल ठीक से लिखें।');
        if (mb_strlen($place[0]) < 3 || mb_strlen($place[1]) < 3) retry('p=sitecontact', 'पता हिंदी और English दोनों में लिखें।');
        $ch['contact'] = differs($new, $built['hospital']); keep_draft($ch);
        go('p=site', 'सेव हो गया। अब "पहले देखें" दबाकर देखें, फिर वेबसाइट पर डालें।');
    }
    if ($do === 'sitedoc') {
        $old = $slug !== '' ? find_doctor($c, $slug) : null; $back = 'p=sitedoc' . ($slug !== '' ? '&slug=' . $slug : '');
        if ($slug !== '' && !$old) go('p=site');
        $new = ['name' => [str('name_hi', 60), str('name_en', 60)], 'dept' => str('dept', 60), 'also' => str('also', 60), 'speciality' => [str('spec_hi', 80), str('spec_en', 80)]];
        if (mb_strlen($new['name'][0]) < 3 || mb_strlen($new['name'][1]) < 3) retry($back, 'डॉक्टर का नाम हिंदी और English दोनों में लिखें।');
        if (!isset($c['depts'][$new['dept']])) retry($back, 'विभाग चुनें।');
        if (!isset($c['depts'][$new['also']]) || $new['also'] === $new['dept']) $new['also'] = '';
        if ($new['speciality'][0] === '' || $new['speciality'][1] === '') retry($back, 'विशेषज्ञता हिंदी और English दोनों में लिखें।');
        if ($slug === '') {
            $slug = web_name($new['name'][1], array_merge(array_column($built['doctors'], 'slug'), array_keys($ch['doctors'] ?? []), array_keys(site_changes('live')['doctors'] ?? [])));
            if ($slug === '') retry($back, 'English नाम अंग्रेज़ी अक्षरों में लिखें।');
            $ch['doctors'][$slug] = ['new' => true] + $new; keep_draft($ch);
            go('p=site', $new['name'][0] . ' जुड़ गए। "डॉक्टर और OPD" में इनका OPD का समय और फ़ोटो भरें, फिर वेबसाइट पर डालें।');
        }
        $was = array_column($built['doctors'], null, 'slug')[$slug] ?? null;
        $ch['doctors'][$slug] = $was ? differs($new, $was) : ['new' => true] + $new;
        keep_draft($ch); go('p=site', 'सेव हो गया। अब "पहले देखें" दबाकर देखें, फिर वेबसाइट पर डालें।');
    }
    if ($do === 'sitedocgone') {
        $d = find_doctor($c, $slug);
        if (!$d) go('p=site');
        if (count($c['doctors']) < 2) go('p=site', 'कम से कम एक डॉक्टर वेबसाइट पर रहने चाहिए।', true);
        // Never published: nothing to remember
        if (!empty($ch['doctors'][$slug]['new']) && !any_doctor($slug)) unset($ch['doctors'][$slug]); else $ch['doctors'][$slug]['gone'] = true;
        keep_draft($ch);
        $n = (int)q("SELECT COUNT(*) FROM appts WHERE doctor=? AND date>=? AND status IN ('new','confirmed')", [$slug, date('Y-m-d')])->fetchColumn();
        go('p=site', $d['name'][0] . ' वेबसाइट, फ़ॉर्म और बॉट से तब हटेंगे जब आप "वेबसाइट पर डालें" दबाएँगे।' . ($n ? " ध्यान दें: इनके आगे के $n अपॉइंटमेंट हैं, उन मरीज़ों को दूसरा डॉक्टर या समय दें।" : ''));
    }
    if ($do === 'sitedocback') {
        if (!isset($ch['doctors'][$slug]['gone'])) go('p=site');
        unset($ch['doctors'][$slug]['gone']); keep_draft($ch); go('p=site', 'डॉक्टर वापस आ गए।');
    }
    if ($do === 'sitedept') {
        $old = $slug !== '' ? array_column($c['departments'], null, 'slug')[$slug] ?? null : null; $back = 'p=sitedept' . ($slug !== '' ? '&slug=' . $slug : '');
        if ($slug !== '' && !$old) go('p=site');
        $was = array_column($built['departments'], null, 'slug')[$slug] ?? null;
        $new = ['name' => [str('name_hi', 60), str('name_en', 60)], 'line' => [str('line_hi', 120), str('line_en', 120)], 'intro' => [str('intro_hi', 1200), str('intro_en', 1200)]];
        foreach (['name' => 'नाम', 'line' => 'एक लाइन का परिचय', 'intro' => 'पूरा परिचय'] as $k => $n) if ($new[$k][0] === '' || $new[$k][1] === '') retry($back, "$n हिंदी और English दोनों में लिखें।");
        $new['intro'] = str_replace($c['hospital']['phone'], '{phone}', $new['intro']);
        if (empty($old['emergency'])) {
            $hi = lines('signs_hi'); $en = lines('signs_en');
            if (count($hi) !== count($en)) retry($back, 'हिंदी में ' . count($hi) . ' लाइनें हैं और English में ' . count($en) . '। दोनों में बराबर लाइनें रखें।');
            if (count($hi) > 12) retry($back, 'सूची में 12 से ज़्यादा लाइनें न रखें।');
            $new['signs'] = array_map(null, $hi, $en); $new['bring'] = [str('bring_hi', 300), str('bring_en', 300)];
            if (($new['bring'][0] === '') !== ($new['bring'][1] === '')) retry($back, '"साथ क्या लाएँ" हिंदी और English दोनों में लिखें या दोनों ख़ाली छोड़ें।');
            $new['article'] = text_pair('article', 12000, $old['article'] ?? [], $c, false);
            if ($new['article'][0] === '' && $new['article'][1] !== '') retry($back, 'विभाग का लेख हिंदी में भी लिखें।');
        }
        if (!$was) $new += ['facility' => str('kind') === 'facility', 'icon' => isset(DEPT_ICONS[str('icon')]) ? str('icon') : 'steth', 'urgent' => NEW_URGENT, 'kw' => strtolower($new['name'][1])];
        if ($slug === '') {
            $slug = web_name($new['name'][1], array_merge(array_column($built['departments'], 'slug'), array_keys($ch['depts'] ?? []), array_keys(site_changes('live')['depts'] ?? [])));
            if ($slug === '') retry($back, 'English नाम अंग्रेज़ी अक्षरों में लिखें।');
        }
        $ch['depts'][$slug] = $was ? differs($new, $was) : ['new' => true] + $new;
        keep_draft($ch); go('p=site', $old ? 'सेव हो गया। अब "पहले देखें" दबाकर देखें, फिर वेबसाइट पर डालें।' : $new['name'][0] . ' विभाग जुड़ गया। अब इसमें डॉक्टर जोड़ें या किसी डॉक्टर का विभाग बदलें।');
    }
    if ($do === 'sitedeptgone') {
        if (empty($ch['depts'][$slug]['new'])) go('p=site', 'यह विभाग वेबसाइट के लेखों से जुड़ा है, इसलिए यहाँ से नहीं हटता।', true);
        if (array_filter($c['doctors'], fn($d) => in_dept($d, $slug))) go('p=site', 'पहले इस विभाग के डॉक्टरों का विभाग बदलें या उन्हें हटाएँ।', true);
        unset($ch['depts'][$slug]); keep_draft($ch); go('p=site', 'विभाग हटा दिया।');
    }
    if ($do === 'sitelook') {
        $k = bin2hex(random_bytes(24)); $end = time() + 3600;
        set_setting('site_view', hash('sha256', $k) . '|' . $end); view_cookie($k, $end);
        $to = str('to', 100); if (!preg_match('#^(?:[a-z0-9-]+/)?[a-z0-9-]+\.html$#', $to)) $to = '';
        header('Location: ../' . $to, true, 303); exit;
    }
    if ($do === 'sitepub') {
        if (setting('site_draft') === '') go('p=site', 'डालने के लिए कोई नया बदलाव नहीं है।');
        // The form carries what the owner saw; a change made meanwhile elsewhere must be seen first
        if (!hash_equals(md5(setting('site_draft')), str('seen', 40))) go('p=site', 'इस बीच कुछ और बदला है। नीचे देखकर दोबारा दबाएँ।', true);
        if (!pages_work($c)) go('p=site', 'पेज नहीं बन पाए, इसलिए वेबसाइट नहीं बदली। पुरानी वेबसाइट चल रही है।', true);
        $what = implode('। ', site_diff(content(), $c)) ?: 'छोटा बदलाव';
        // A scheme added in the panel is accepted from the moment it is published
        $add = array_diff(array_column($c['schemes'], 'slug'), array_column(content()['schemes'], 'slug'));
        if ($add) set_setting('schemes', implode(',', array_unique(array_filter([...explode(',', setting('schemes')), ...$add]))));
        publish($ch, $what); set_setting('site_view', ''); view_cookie('', 1);
        audit('वेबसाइट बदली: ' . mb_substr($what, 0, 200)); go('p=site', 'बदलाव वेबसाइट पर आ गए। फ़ॉर्म, WhatsApp बॉट और यह पैनल भी अब यही दिखाएँगे।');
    }
    if ($do === 'sitedrop') { set_setting('site_draft', ''); audit('बिना डाले बदलाव छोड़े'); go('p=site', 'बिना डाले बदलाव हटा दिए। वेबसाइट जैसी थी वैसी ही है।'); }
    if ($do === 'siteback') {
        $id = (int)str('id', 12); $v = $id ? q('SELECT * FROM versions WHERE id=?', [$id])->fetch() : ['data' => '{}', 'at' => ''];
        if (!$v) go('p=site');
        $data = json_decode($v['data'], true) ?: [];
        if (!pages_work(merge_content($built, $data))) go('p=site', 'पुराना रूप नहीं बन पाया, इसलिए वेबसाइट नहीं बदली।', true);
        $name = $id ? date('d-m-Y, g:i A', strtotime($v['at'])) . ' वाला रूप' : 'शुरुआती रूप';
        publish($data, 'वापस लाया: ' . $name); set_setting('site_view', ''); view_cookie('', 1);
        audit('वेबसाइट का पुराना रूप लाया: ' . $name); go('p=site', "$name वेबसाइट पर वापस आ गया।");
    }
    if ($do === 'backup') make_backup();
}

/** One zip: the database without keys and passwords, the photos, and the bookings for Excel. */
function make_backup(): never {
    if (!class_exists('ZipArchive')) go('p=site', 'Hostinger के PHP Configuration में zip extension चालू करें।', true);
    if (!allow('backup', 10, 3600)) go('p=site', 'बहुत बार बैकअप लिया है। एक घंटे बाद करें।', true);
    @set_time_limit(300);
    $dir = data_dir(); foreach (glob("$dir/tmp-*") ?: [] as $f) if (filemtime($f) < time() - 3600) @unlink($f);
    $base = "$dir/tmp-" . bin2hex(random_bytes(8)); $name = 'noble-care-backup-' . date('Y-m-d');
    register_shutdown_function(function () use ($base) { @unlink("$base.db"); @unlink("$base.zip"); });
    try {
        q('VACUUM INTO ?', ["$base.db"]);
        $x = new PDO("sqlite:$base.db", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $x->exec("DELETE FROM settings WHERE k IN ('wa_key','bot_secret','bot_verify','site_view','wa_usage'); DELETE FROM throttle; DELETE FROM wa_chat; UPDATE users SET hash=''; VACUUM");
        $x = null;
        $z = new ZipArchive();
        if ($z->open("$base.zip", ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('zip');
        $z->addFile("$base.db", "$name/hospital.sqlite");
        foreach (glob("$dir/photos/*.jpg") ?: [] as $f) { $z->addFile($f, "$name/photos/" . basename($f)); $z->setCompressionName("$name/photos/" . basename($f), ZipArchive::CM_STORE); }
        $o = fopen('php://temp', 'w+'); write_csv($o, q('SELECT * FROM appts ORDER BY id')); rewind($o);
        $z->addFromString("$name/appointments.csv", stream_get_contents($o));
        $z->addFromString("$name/READ-ME.txt", "\xEF\xBB\xBFNoble Care Hospital का बैकअप, " . date('d-m-Y, g:i A') . "\r\n\r\nappointments.csv: सारे अपॉइंटमेंट, Excel में खुलेगा।\r\nhospital.sqlite: पैनल का पूरा डेटा।\r\nphotos: वेबसाइट की फ़ोटो।\r\nनौकरी के आवेदन hospital.sqlite में हैं, पर साथ लगे बायोडाटा नहीं।\r\n\r\nइसमें मरीज़ों के नाम और नंबर हैं, इसे सुरक्षित रखें।\r\nसुरक्षा के लिए पासवर्ड और WhatsApp की key इसमें नहीं हैं।\r\n");
        if (!$z->close()) throw new RuntimeException('zip close');
    } catch (Throwable $e) { error_log('nch: backup: ' . $e->getMessage()); go('p=site', 'बैकअप नहीं बन पाया। शायद Hostinger पर जगह भर गई है।', true); }
    set_setting('backup_at', date('Y-m-d H:i:s')); audit('बैकअप डाउनलोड किया');
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/zip'); header('Content-Disposition: attachment; filename="' . $name . '.zip"'); header('Content-Length: ' . filesize("$base.zip"));
    readfile("$base.zip"); exit;
}

function site_page(string $p, string $slug): void {
    $c = draft_content(); $old = $_SESSION['old'] ?? []; unset($_SESSION['old']);
    $id = fn(string $s) => '<input type="hidden" name="slug" value="' . e($s) . '">';
    $small = fn(string $do, string $s, string $label, string $ask = '') => '<form method="post"' . ($ask ? ' data-confirm="' . e($ask) . '"' : '') . '>' . act($do) . $id($s) . '<button class="link' . ($ask ? ' red' : '') . '">' . $label . '</button></form>';
    $two = fn(string $hi, string $en) => '<div class="twin">' . $hi . $en . '</div>';
    if ($p === 'sitecontact') {
        $h = $c['hospital']; $f = fn($k, $v) => $old[$k] ?? $v;
        page('फ़ोन और पता', '<form method="post" class="card2 stack">' . act('sitecontact') . '<div class="twin">' . field('phone', 'फ़ोन नंबर', $f('phone', $h['phone']), 'हर पेज, कॉल बटन और बॉट में यही दिखेगा।', 'tel', 'required') . field('whatsapp', 'WhatsApp नंबर', $f('whatsapp', $h['wa']), 'वेबसाइट के WhatsApp बटन इसी पर ले जाएँगे।', 'tel', 'required') . field('email', 'ईमेल', $f('email', $h['email']), '', 'email', 'required')
            . field('place_hi', 'पता (हिंदी)', $f('place_hi', $h['place'][0]), 'सिर्फ़ जगह लिखें। "सीकर, राजस्थान" अपने आप जुड़ता है।', 'text', 'required') . field('place_en', 'पता (English)', $f('place_en', $h['place'][1]), '', 'text', 'required') . '</div>' . save_bar() . '</form><p><small>नई बुकिंग की सूचना किस नंबर और ईमेल पर आए, यह "WhatsApp सूचना" और "अस्पताल की जानकारी" में बदलता है। शेयर करने पर दिखने वाली तस्वीर और छपे हुए पोस्टर में पुराना नंबर रहेगा, उन्हें अलग से बदलवाएँ।</small></p>', 'site', 'हर पेज, कॉल बटन और बॉट में यहीं से जाता है', '', ['./?p=site', 'वेबसाइट बदलें']);
    }
    if ($p === 'sitedoc') {
        $d = $slug !== '' ? find_doctor($c, $slug) ?? go('p=site') : ['name' => ['', ''], 'dept' => '', 'also' => '', 'speciality' => ['', '']]; $f = fn($k, $v) => $old[$k] ?? $v;
        page($slug !== '' ? $d['name'][0] : 'नए डॉक्टर जोड़ें', '<form method="post" class="card2 stack">' . act('sitedoc') . $id($slug) . '<div class="twin">' . field('name_hi', 'नाम (हिंदी)', $f('name_hi', $d['name'][0]), 'जैसे डॉ. महेश राव', 'text', 'required maxlength="60"') . field('name_en', 'नाम (English)', $f('name_en', $d['name'][1]), 'जैसे Dr. Mahesh Rao। WhatsApp बॉट में पहले 24 अक्षर दिखते हैं।', 'text', 'required maxlength="60"')
            . '<div class="f"><label for="dept">विभाग</label><select id="dept" name="dept" required>' . options(['' => 'चुनें'] + array_map(fn($n) => $n[0], $c['depts']), $f('dept', $d['dept'])) . '</select></div><div class="f"><label for="also">दूसरा विभाग (ज़रूरी नहीं)</label><select id="also" name="also">' . options(['' => 'कोई नहीं'] + array_map(fn($n) => $n[0], $c['depts']), $f('also', $d['also'])) . '</select><small>एक ही डॉक्टर दो विभागों में देखते हों तभी चुनें।</small></div>' . field('spec_hi', 'विशेषज्ञता (हिंदी)', $f('spec_hi', $d['speciality'][0]), 'जैसे जनरल सर्जरी', 'text', 'required maxlength="80"') . field('spec_en', 'विशेषज्ञता (English)', $f('spec_en', $d['speciality'][1]), 'जैसे General Surgery', 'text', 'required maxlength="80"')
            . '</div>' . save_bar() . '</form>' . ($slug !== '' ? $small('sitedocgone', $slug, 'इन डॉक्टर को वेबसाइट से हटाएँ', $d['name'][0] . ' को वेबसाइट से हटाना है?') : ''), 'site', '', $slug !== '' ? '<a class="btn line sm" href="./?p=doctor&amp;slug=' . e($slug) . '">' . ic('clock') . 'OPD का समय, डिग्री और फ़ोटो</a>' : '', ['./?p=site#doctors', 'वेबसाइट बदलें']);
    }
    if ($p === 'sitedept') {
        $d = $slug !== '' ? array_column($c['departments'], null, 'slug')[$slug] ?? go('p=site') : ['name' => ['', ''], 'line' => ['', ''], 'intro' => ['', ''], 'signs' => [], 'bring' => ['', ''], 'emergency' => false, 'facility' => false, 'icon' => 'steth', 'new' => true]; $f = fn($k, $v) => $old[$k] ?? $v;
        $h = '<form method="post" class="card2 stack">' . act('sitedept') . $id($slug) . $two(field('name_hi', 'नाम (हिंदी)', $f('name_hi', $d['name'][0]), 'जैसे बाल रोग', 'text', 'required maxlength="60"'), field('name_en', 'नाम (English)', $f('name_en', $d['name'][1]), 'जैसे Paediatrics', 'text', 'required maxlength="60"'))
            . $two(field('line_hi', 'एक लाइन का परिचय (हिंदी)', $f('line_hi', $d['line'][0]), 'सूची में नाम के नीचे दिखता है', 'text', 'required maxlength="120"'), field('line_en', 'एक लाइन का परिचय (English)', $f('line_en', $d['line'][1]), '', 'text', 'required maxlength="120"'))
            . $two(area('intro_hi', 'पूरा परिचय (हिंदी)', $f('intro_hi', $d['intro'][0]), 'विभाग के पेज पर सबसे ऊपर'), area('intro_en', 'पूरा परिचय (English)', $f('intro_en', $d['intro'][1])));
        if (empty($d['emergency'])) $h .= $two(area('signs_hi', isset($d['signsTitle']) ? 'सूची (हिंदी)' : 'कब दिखाना चाहिए (हिंदी)', $f('signs_hi', implode("\n", array_column($d['signs'], 0))), 'हर बात नई लाइन में। डॉक्टर से जँचवाकर लिखें।'), area('signs_en', 'यही सूची (English)', $f('signs_en', implode("\n", array_column($d['signs'], 1))), 'उतनी ही लाइनें, उसी क्रम में'))
            . $two(field('bring_hi', 'साथ क्या लाएँ (हिंदी)', $f('bring_hi', $d['bring'][0])), field('bring_en', 'साथ क्या लाएँ (English)', $f('bring_en', $d['bring'][1]))) . $two(area('article_hi', 'विभाग का लेख (हिंदी)', $f('article_hi', text_show($d['article'][0] ?? '', $c)), 'यहाँ कौन-सा इलाज और सुविधाएँ हैं, अपने शब्दों में। ' . RICH_HINT, 'data-rich rows="10" maxlength="12000"'), area('article_en', 'विभाग का लेख (English)', $f('article_en', text_show($d['article'][1] ?? '', $c, 1)), 'ख़ाली छोड़ें तो लेख सिर्फ़ हिंदी पेज पर दिखेगा।', 'data-rich rows="10" maxlength="12000"'));
        else $h .= '<p><small>इमरजेंसी की चिकित्सा सूची यहाँ से नहीं बदलती, उसे डॉक्टर से जँचवाकर ही बदला जाता है।</small></p>';
        if (!empty($d['new'])) $h .= $two('<div class="f"><label for="kind">किस हिस्से में दिखे</label><select id="kind" name="kind">' . options(['care' => 'विभाग (डॉक्टर वाले)', 'facility' => 'सुविधाएँ (लैब, फ़ार्मेसी जैसी)'], $f('kind', $d['facility'] ? 'facility' : 'care')) . '</select></div>', '<div class="f"><label for="icon">चित्र</label><select id="icon" name="icon">' . options(DEPT_ICONS, $f('icon', $d['icon'])) . '</select></div>');
        $h .= save_bar() . '</form>' . ($slug !== '' && !empty($d['new']) ? $small('sitedeptgone', $slug, 'यह विभाग हटाएँ', $d['name'][0] . ' विभाग हटाना है?') : '');
        page($slug !== '' ? $d['name'][0] : 'नया विभाग जोड़ें', $h, 'site', '', '', ['./?p=site#depts', 'वेबसाइट बदलें']);
    }

    if (($_GET['look'] ?? '') === 'off') { set_setting('site_view', ''); view_cookie('', 1); }
    $live = content(); $has = setting('site_draft') !== '';
    $h = $has ? pending_box($c) : band('ok', 'अभी कोई बदलाव बाकी नहीं है', 'कुछ बदलकर सेव करेंगे तो यहाँ "पहले देखें" और "वेबसाइट पर डालें" के बटन आएँगे।');
    $n = fn(int $x, string $w) => "$x $w"; $hid = count($c['hide']);
    $h .= '<div class="tiles jump">';
    foreach ([['phone', 'फ़ोन और पता', $c['hospital']['phone'], '#contact'], ['doctors', 'डॉक्टर', $n(count($c['doctors']), 'डॉक्टर'), '#doctors'], ['settings', 'विभाग और उनके लेख', $n(count($c['departments']), 'विभाग और सुविधाएँ'), '#depts'], ['bot', 'आम सवाल', $n(count(all_questions($c)), 'सवाल'), './?p=sitefaqs'], ['me', 'योजनाएँ', $n(count(active_schemes($c)), 'चालू'), './?p=siteschemes'], ['items', 'हेल्थ ब्लॉग', $n(count($c['posts']), 'लेख'), './?p=siteposts'], ['eye', 'दिखाना और छिपाना', $hid ? $n($hid, 'छिपे हैं') : 'सब दिख रहा है', './?p=sitehide'], ['history', 'पुराना वापस लाएँ', 'और बैकअप', '#old']] as [$i, $a, $b, $to])
        $h .= '<a class="tile" href="' . $to . '"><span class="tic">' . ic($i) . '</span><span class="tla">' . $a . '<small>' . e($b) . '</small></span></a>';
    $o = $c['hospital'];
    $go = fn(string $href, string $label) => '<a class="btn line sm" href="' . $href . '">' . $label . '</a>'; $was = array_column($live['doctors'], 'slug');
    $h .= '</div><div class="stack">' . card('फ़ोन और पता', '<dl class="datas row4"><div><dt>फ़ोन</dt><dd>' . e($o['phone']) . '</dd></div><div><dt>WhatsApp</dt><dd>' . e($o['wa']) . '</dd></div><div><dt>ईमेल</dt><dd>' . e($o['email']) . '</dd></div><div><dt>पता</dt><dd>' . e($o['place'][0]) . ', सीकर</dd></div></dl>', $go('./?p=sitecontact', 'बदलें'), 'phone', 'contact');
    $l = '<ul class="mini">';
    foreach ($c['doctors'] as $d) $l .= '<li><a href="./?p=sitedoc&amp;slug=' . e($d['slug']) . '">' . face($d['slug']) . '<span><b>' . e($d['name'][0]) . '</b>' . (in_array($d['slug'], $was, true) ? '' : ' <span class="tag">नए</span>') . '<small>' . e($c['depts'][$d['dept']][0] . ($d['also'] !== '' ? ', ' . $c['depts'][$d['also']][0] : '')) . '</small></span>' . ic('edit') . '</a></li>';
    foreach ($c['gone'] as $d) $l .= '<li class="gone"><div><i class="face">' . ic('x') . '</i><span>' . e($d['name'][0]) . '<small>' . (in_array($d['slug'], $was, true) ? 'वेबसाइट पर डालते ही हट जाएँगे' : 'वेबसाइट से हटे हुए') . '</small></span>' . $small('sitedocback', $d['slug'], 'वापस रखें') . '</div></li>';
    $h .= card('डॉक्टर', $l . '</ul>', $go('./?p=sitedoc', ic('plus') . 'नए डॉक्टर जोड़ें'), 'doctors', 'doctors'); $l = '<ul class="mini">';
    foreach ($c['departments'] as $d) $l .= '<li><a href="./?p=sitedept&amp;slug=' . e($d['slug']) . '"><i class="face">' . pic($d['icon']) . '</i><span><b>' . e($d['name'][0]) . '</b>' . (isset($live['depts'][$d['slug']]) ? '' : ' <span class="tag">नया</span>') . '<small>' . e($d['line'][0]) . '</small></span>' . ic('edit') . '</a></li>';
    $h .= card('विभाग और सुविधाएँ', $l . '</ul>', $go('./?p=sitedept', ic('plus') . 'नया विभाग जोड़ें'), 'settings', 'depts') . '<div class="work even">';
    $vs = q('SELECT * FROM versions ORDER BY id DESC LIMIT 20')->fetchAll(); $on = setting('site_live');
    if (!$vs) $l = '<p>वेबसाइट पर पहली बार बदलाव डालने के बाद पुराने रूप यहाँ दिखेंगे।</p>';
    else {
        $l = '<ul class="plist past">'; $vs[] = ['id' => 0, 'at' => '', 'who' => '', 'what' => 'जैसी वेबसाइट इस पैनल से बदलने से पहले थी'];
        foreach ($vs as $v) $l .= '<li' . ((string)$v['id'] === $on ? ' class="on"' : '') . '><span><b>' . ($v['id'] ? date('d-m-Y, g:i A', strtotime($v['at'])) : 'शुरुआती रूप') . '</b>' . ((string)$v['id'] === $on ? ' <span class="tag">अभी यही चल रहा है</span>' : '') . '<br><small>' . e($v['what']) . ($v['who'] ? ' · ' . e($v['who']) : '') . '</small></span>' . ((string)$v['id'] === $on ? '' : '<form method="post" data-confirm="यह पुराना रूप अभी वेबसाइट पर लाना है?' . ($has ? ' जो बदलाव अभी नहीं डाले हैं वे हट जाएँगे।' : '') . '">' . act('siteback') . '<input type="hidden" name="id" value="' . $v['id'] . '"><button class="btn line sm">वापस लाएँ</button></form>') . '</li>';
        $l .= '</ul>';
    }
    $at = setting('backup_at');
    $h .= card('पुराना वापस लाएँ', $l, '', 'history', 'old') . card('बैकअप', '<p>अपॉइंटमेंट, OPD का समय, सूचनाएँ, फ़ोटो और वेबसाइट के बदलाव एक ZIP फ़ाइल में आते हैं। नौकरी के आवेदन के साथ आए बायोडाटा इसमें नहीं आते। हर महीने एक बार लें। इसमें मरीज़ों के नाम और नंबर होते हैं, इसे किसी को न भेजें।</p><form method="post" class="gap">' . act('backup') . '<button class="btn main">' . ic('download') . 'बैकअप डाउनलोड करें</button></form><p class="gap"><small>' . ($at !== '' ? 'पिछला बैकअप: ' . date('d-m-Y, g:i A', strtotime($at)) : 'अभी तक कोई बैकअप नहीं लिया।') . '</small></p>', '', 'download', 'backup') . '</div></div>';
    page('वेबसाइट बदलें', $h, 'site', 'पहले सेव करें, फिर देखकर वेबसाइट पर डालें', '<a class="btn line sm" href="../" target="_blank">' . ic('ext') . 'वेबसाइट खोलें</a>');
}
