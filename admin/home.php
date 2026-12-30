<?php
// Staff panel: the first screen, one patient's bookings, the day's list on paper, and the report.
declare(strict_types=1);
if (!isset($me)) { http_response_code(404); exit; }

/** How many patients the timetable has room for on a day, whatever the hour is now. */
function day_room(string $slug, string $date): array {
    $s = q('SELECT s,e FROM shifts WHERE slug=? AND dow=? ORDER BY s', [$slug, (int)date('w', strtotime($date))])->fetchAll(); $n = 0;
    $d = q('SELECT slot_min, per_slot FROM doctors WHERE slug=?', [$slug])->fetch() ?: ['slot_min' => 15, 'per_slot' => 2];
    foreach ($s as $x) $n += intdiv((int)((strtotime($x['e']) - strtotime($x['s'])) / 60), max(5, (int)$d['slot_min'])) * (int)$d['per_slot'];
    return [$n, implode(', ', array_map(fn($x) => clock12($x['s']) . ' से ' . clock12($x['e']), $s))];
}
/** This many against the same number of days before. */
function trend(int $now, int $was, int $days): string {
    if (!$was) return '';
    $x = $now - $was; return $x === 0 ? "पहले के $days दिन जितना" : '<em class="' . ($x > 0 ? 'up' : 'down') . '">' . ($x > 0 ? '+' : '−') . number_format(abs($x)) . "</em> पहले के $days दिन से";
}
function count_days(string $sql, string $from, string $to): array {
    $got = q($sql, [$from, $to])->fetchAll(PDO::FETCH_KEY_PAIR); $o = [];
    for ($d = $from; $d <= $to; $d = date('Y-m-d', strtotime("$d +1 day"))) $o[$d] = (int)($got[$d] ?? 0);
    return $o;
}
/** Patients booked for a day on which their doctor is away. */
function clashes(): array {
    $o = [];
    foreach (q("SELECT a.date, a.doctor, COUNT(*) n FROM appts a JOIN leaves l ON l.slug=a.doctor AND a.date BETWEEN l.d1 AND l.d2 WHERE a.date>=? AND a.status IN ('new','confirmed') GROUP BY a.date, a.doctor ORDER BY a.date LIMIT 5", [date('Y-m-d')]) as $r)
        $o[] = ['leaves', (any_doctor($r['doctor'])['name'][0] ?? $r['doctor']) . ' ' . dmy($r['date']) . ' को छुट्टी पर हैं, पर ' . $r['n'] . ' मरीज़ की बुकिंग है।', 'appts&v=day&d=' . $r['date'] . '&doc=' . $r['doctor'], 'देखें'];
    return $o;
}
/** What needs the owner's hand: [icon, text, link, link text]. Only things that are really so. */
function to_do(): array {
    $o = clashes(); $names = []; $docs = content()['doctors'];
    if ($j = new_voices()) $o[] = ['feedback', "वेबसाइट से $j नए संदेश आए हैं: शिकायत, सुझाव या तारीफ़।", 'feedback', 'पढ़ें'];
    if ($j = new_applicants()) $o[] = ['jobs', "नौकरी के $j नए आवेदन आए हैं।", 'jobs', 'देखें'];
    if (setting('site_draft') !== '') $o[] = ['site', 'वेबसाइट के कुछ बदलाव सेव हैं, पर डले नहीं हैं।', 'site', 'देखें'];
    if (!booking_on()) $o[] = ['alert', 'वेबसाइट से बुकिंग बंद है, मरीज़ का फ़ॉर्म WhatsApp पर जाता है।', 'settings', 'चालू करें'];
    $has = q('SELECT DISTINCT slug FROM shifts')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($docs as $d) if (!in_array($d['slug'], $has, true)) $names[] = $d['name'][0];
    if ($names) $o[] = ['clock', 'OPD का समय नहीं भरा: ' . implode(', ', $names) . '। इनकी बुकिंग बिना समय के आती है, और "आज के OPD डॉक्टर" में ये नहीं दिखते।', 'doctors', 'भरें'];
    $n = (int)q("SELECT COUNT(*) FROM appts WHERE wa_state='failed' AND status IN ('new','confirmed') AND date>=?", [date('Y-m-d')])->fetchColumn();
    if ($n) $o[] = ['wa', "$n आने वाले अपॉइंटमेंट की सूचना डॉक्टर को नहीं गई।", 'appts&v=next', 'देखें'];
    if (!wa_on()) $o[] = ['wa', 'डॉक्टर को अपने आप WhatsApp सूचना बंद है।', 'wa', 'चालू करें'];
    elseif (setting('wa_self_err') !== '') $o[] = ['wa', 'अस्पताल के नंबर पर पिछली सूचना नहीं गई।', 'wa', 'देखें'];
    if (bot_ready() && setting('bot_mode') !== '' && setting('bot_err') !== '') $o[] = ['bot', 'WhatsApp बॉट का पिछला जवाब नहीं गया।', 'bot', 'देखें'];
    elseif (bot_ready() && setting('bot_mode') === 'test') $o[] = ['bot', 'WhatsApp बॉट अभी जाँच में है, बाकी मरीज़ों को जवाब नहीं देता।', 'bot', 'चालू करें'];
    if (setting('tools') === '' && ($n = count(array_filter(base_content()['tools'], fn($t) => $t['doc'])))) $o[] = ['tools', $n . ' सेहत के टूल डॉक्टर के देखने का इंतज़ार कर रहे हैं।', 'tools', 'देखें'];
    $b = setting('backup_at');
    if ($b === '') $o[] = ['download', 'अभी तक कोई बैकअप नहीं लिया है।', 'site#backup', 'बैकअप लें'];
    elseif (strtotime($b) < strtotime('-30 days')) $o[] = ['download', 'पिछला बैकअप ' . dmy(substr($b, 0, 10)) . ' का है।', 'site#backup', 'बैकअप लें'];
    return $o;
}

/** The heading of a website page, for a file name such as en/doctors.html. */
function page_label(string $f): string {
    $en = str_starts_with($f, 'en/') ? ' (English)' : '';
    if (in_array($f, ['index.html', 'en/index.html'], true)) return 'होम पेज' . $en;
    if (preg_match('#tools/([a-z0-9-]+)\.html$#', $f, $m) && ($t = array_column(base_content()['tools'], 'name', 'slug')[$m[1]] ?? null)) return $t[0] . $en;
    $x = preg_match('#^[a-z0-9/-]+\.html$#', $f) && is_file(__DIR__ . '/../' . $f) ? (string)file_get_contents(__DIR__ . '/../' . $f, false, null, 0, 2000) : '';
    return preg_match('#<title>([^|<]+)#', $x, $m) ? trim(html_entity_decode($m[1])) . $en : $f;
}

if ($p === 'ping') {
    session_write_close(); header('Content-Type: application/json');
    exit(json_encode(['new' => new_count(), 'last' => (int)q('SELECT MAX(id) FROM appts')->fetchColumn(), 'log' => last_change()]));
}

if ($p === 'slots') {
    // Free times for the booking forms of the panel
    session_write_close(); header('Content-Type: application/json'); $d = $get('date'); $s = $get('doctor');
    exit(json_encode(doctor($s) && is_date($d) ? slots($s, $d, (int)$get('id')) : ['state' => 'none', 'slots' => []]));
}

if ($p === 'home') {
    $today = date('Y-m-d'); $rows = appt_rows('day', $today, '', '');
    $by = array_count_values(array_column($rows, 'status')); $live = array_values(array_filter($rows, fn($a) => $a['status'] !== 'cancelled')); $n = new_count();
    $next = (int)q("SELECT COUNT(*) FROM appts WHERE date>? AND date<=? AND status IN ('new','confirmed')", [$today, date('Y-m-d', strtotime('+7 days'))])->fetchColumn();
    $range = fn(int $a, int $b) => (int)q('SELECT COUNT(*) FROM appts WHERE substr(created,1,10) BETWEEN ? AND ?', [date('Y-m-d', strtotime("-$a days")), date('Y-m-d', strtotime("-$b days"))])->fetchColumn();
    $m = $range(29, 0); $was = $range(59, 30); $diff = $m - $was;
    $parts = []; foreach (['new' => 'नए', 'confirmed' => 'पक्के', 'done' => 'दिखा चुके'] as $k => $w) if (!empty($by[$k])) $parts[] = $by[$k] . ' ' . $w;
    $do = '<a class="btn main sm" href="./?p=new">' . ic('plus') . 'अपॉइंटमेंट जोड़ें</a><a class="btn line sm" href="./?p=leaves">' . ic('leaves') . 'छुट्टी जोड़ें</a><a class="btn line sm" href="./?p=print&amp;d=' . $today . '">' . ic('print') . 'आज की सूची छापें</a>';
    $h = '<div class="tiles">' . tile('appts', 'आज के अपॉइंटमेंट', (string)count($live), $parts ? implode(', ', $parts) : 'आज कोई नहीं', './?p=appts&v=day') . tile('bell', 'जवाब बाकी', (string)$n, $n ? 'पक्का करें या मरीज़ को फ़ोन करें' : 'सब नए देख लिए गए', './?p=appts&v=new', $n ? 'hot' : '')
        . tile('clock', 'अगले 7 दिन', (string)$next, 'पक्के और नए मिलाकर', './?p=appts&v=next') . tile('stats', '30 दिन की बुकिंग', (string)$m, $was ? trend($m, $was, 30) : 'पहले के 30 दिन में कोई नहीं', $owner ? './?p=stats' : '') . '</div>';
    $end = date('Y-m-d', strtotime('+6 days'));
    $h .= '<section class="cal" aria-label="अगले 7 दिन">' . week_strip($today, q("SELECT date, COUNT(*) FROM appts WHERE date BETWEEN ? AND ? AND status<>'cancelled' GROUP BY date", [$today, $end])->fetchAll(PDO::FETCH_KEY_PAIR), q('SELECT slug, d1, d2 FROM leaves WHERE d2>=? AND d1<=?', [$today, $end])->fetchAll(), fn($x) => './?p=appts&amp;v=day&amp;d=' . $x) . '</section>';
    // Today, in the order of the clock
    $h .= '<div class="duo"><section class="card2"><div class="ch"><h2>' . ic('appts') . 'आज के मरीज़</h2><a href="./?p=appts&amp;v=day">सभी देखें' . ic('go') . '</a></div>';
    if ($live) $h .= '<div class="state"><p><b>' . count($live) . ' में से ' . ($by['done'] ?? 0) . '</b> दिखा चुके</p>' . meter($by['done'] ?? 0, count($live)) . '</div>';
    $left = array_values(array_filter($live, fn($a) => in_array($a['status'], ['new', 'confirmed'], true)));
    if (!$left) $h .= '<p class="empty small">' . ($live ? 'आज के सभी मरीज़ निपट गए।' : 'आज कोई अपॉइंटमेंट नहीं है।') . '</p>';
    else {
        $h .= '<ol class="line">';
        foreach (array_slice($left, 0, 8) as $a) $h .= '<li class="s-' . $a['status'] . '"><div class="when2"><b>' . ($a['slot'] ? clock12($a['slot']) : 'समय नहीं') . '</b></div><div><a href="./?p=edit&amp;id=' . $a['id'] . '"><b>' . e($a['name']) . '</b></a><small>' . e(any_doctor($a['doctor'])['name'][0] ?? 'डॉक्टर तय नहीं') . ' · ' . e($a['phone']) . '</small></div><form method="post">' . act('status') . '<input type="hidden" name="id" value="' . $a['id'] . '"><input type="hidden" name="back" value="home"><input type="hidden" name="status" value="' . ($a['status'] === 'new' ? 'confirmed' : 'done') . '"><button class="btn sm ' . ($a['status'] === 'new' ? 'main' : 'line') . '">' . ($a['status'] === 'new' ? 'पक्का करें' : 'दिखा दिया') . '</button></form></li>';
        $h .= '</ol>' . (count($left) > 8 ? '<p class="more2">और ' . (count($left) - 8) . ' मरीज़ हैं।</p>' : '');
    }
    $h .= '</section><section class="card2"><div class="ch"><h2>' . ic('doctors') . 'आज डॉक्टर</h2>' . ($owner ? '<a href="./?p=doctors">OPD का समय' . ic('go') . '</a>' : '') . '</div><ul class="today">';
    foreach (content()['doctors'] as $d) {
        $s = slots($d['slug'], $today)['state']; [$room, $time] = day_room($d['slug'], $today); $got = count(array_filter($live, fn($a) => $a['doctor'] === $d['slug']));
        $say = ['leave' => 'छुट्टी पर हैं', 'off' => 'आज OPD नहीं है', 'unknown' => 'OPD का समय नहीं भरा', 'open' => $time][$s];
        $h .= '<li class="' . $s . '">' . face($d['slug']) . '<div><b>' . e($d['name'][0]) . '</b><small>' . e($say) . '</small></div><span>' . ($s === 'open' ? '<b>' . $got . '</b> / ' . $room : ($got ? '<b>' . $got . '</b> बुकिंग' : '')) . '</span>' . ($s === 'open' ? meter($got, $room) : '') . '</li>';
    }
    $h .= '</ul></section></div>';
    $h .= '<div class="duo wide-left"><section class="card2"><div class="ch"><h2>' . ic('stats') . 'पिछले 14 दिन में आई बुकिंग</h2>' . ($owner ? '<a href="./?p=stats">पूरी रिपोर्ट' . ic('go') . '</a>' : '') . '</div>' . day_chart(count_days('SELECT substr(created,1,10), COUNT(*) FROM appts WHERE substr(created,1,10) BETWEEN ? AND ? GROUP BY 1', date('Y-m-d', strtotime('-13 days')), $today), 'बुकिंग') . '</section>';
    $li = fn($x) => '<li><i class="tic">' . ic($x[0]) . '</i><span>' . e($x[1]) . '</span><a href="./?p=' . e($x[2]) . '">' . $x[3] . '</a></li>';
    if ($owner) {
        $h .= '<section class="card2"><div class="ch"><h2>' . ic('alert') . 'ध्यान दें</h2>' . (($todo = to_do()) ? '<span class="tag amb">' . count($todo) . '</span>' : '') . '</div>';
        $h .= $todo ? '<ul class="todo">' . implode('', array_map($li, $todo)) . '</ul>' : '<p class="fine">' . ic('ok') . 'सब ठीक चल रहा है।</p>';
        $h .= '</section>';
    } else {
        $l = q('SELECT * FROM leaves WHERE d2>=? ORDER BY d1 LIMIT 6', [$today])->fetchAll();
        $h .= '<section class="card2"><div class="ch"><h2>' . ic('leaves') . 'आने वाली छुट्टियाँ</h2></div>' . ($l ? '<ul class="todo">' . implode('', array_map($li, clashes())) . implode('', array_map(fn($x) => '<li><i class="tic">' . ic('leaves') . '</i><span>' . e(any_doctor($x['slug'])['name'][0] ?? $x['slug']) . ': ' . dmy($x['d1']) . ($x['d2'] !== $x['d1'] ? ' से ' . dmy($x['d2']) : '') . '</span></li>', $l)) . '</ul>' : '<p class="empty small">कोई छुट्टी दर्ज नहीं है।</p>') . '</section>';
    }
    page('नमस्ते, ' . $me['name'], '<div data-refresh>' . $h . '</div></div>', 'home', day_name($today, true), $do);
}

if ($p === 'patient') {
    $f = mobile($get('phone')); if ($f === '') go('p=appts');
    $rows = q('SELECT * FROM appts WHERE phone=? ORDER BY COALESCE(NULLIF(date,\'\'), created) DESC LIMIT 100', [$f])->fetchAll();
    if (!$rows) go('p=appts', 'इस नंबर का कोई अपॉइंटमेंट नहीं मिला।');
    $names = array_values(array_unique(array_column($rows, 'name'))); $c = array_count_values(array_column($rows, 'status'));
    $do = '<a class="btn main sm" href="./?p=new&amp;phone=' . $f . '&amp;name=' . rawurlencode($rows[0]['name']) . '">' . ic('plus') . 'नया अपॉइंटमेंट</a><a class="btn line sm" href="tel:+91' . $f . '">' . ic('phone') . 'कॉल करें</a><a class="btn line sm" target="_blank" rel="noopener" href="https://wa.me/91' . $f . '">' . ic('bot') . 'WhatsApp</a>';
    $h = '<div class="tiles three">' . tile('appts', 'कुल बुकिंग', (string)count($rows), 'पिछले 180 दिन की') . tile('ok', 'दिखाने आए', (string)($c['done'] ?? 0), 'जिन पर "दिखा दिया" लगा है') . tile('x', 'नहीं आए', (string)($c['noshow'] ?? 0), ($c['cancelled'] ?? 0) . ' रद्द हुए') . '</div><section class="card2"><div class="ch"><h2>' . ic('history') . 'सारी बुकिंग</h2></div><ul class="plist people">';
    foreach ($rows as $a) $h .= '<li class="s-' . $a['status'] . '"><div class="when2">' . ($a['date'] ? '<b>' . (int)date('j', strtotime($a['date'])) . ' ' . HI_MONTHS[(int)date('n', strtotime($a['date']))] . '</b><small>' . ($a['slot'] ? clock12($a['slot']) : date('Y', strtotime($a['date']))) . '</small>' : '<b>तारीख़</b><small>तय नहीं</small>') . '</div><span><b>' . e(any_doctor($a['doctor'])['name'][0] ?? 'डॉक्टर तय नहीं') . '</b> <span class="tag">' . STATUSES[$a['status']] . '</span><br><small>' . e($a['name']) . ' · ' . e($a['ref']) . (note_parts($a['note'])[1] !== '' ? '<br>' . e(note_parts($a['note'])[1]) : '') . '</small></span><a class="btn line sm" href="./?p=edit&amp;id=' . $a['id'] . '">खोलें</a></li>';
    page($names[0], $h . '</ul></section>', 'appts', e($f) . (count($names) > 1 ? ' · इसी नंबर से: ' . e(implode(', ', array_slice($names, 1, 5))) : ''), $do, ['./?p=appts', 'अपॉइंटमेंट']);
}

if ($p === 'print') {
    $d = is_date($get('d')) ? $get('d') : date('Y-m-d'); $doc = any_doctor($get('doc')) ? $get('doc') : ''; $group = [];
    foreach (appt_rows('day', $d, $doc, '') as $a) if ($a['status'] !== 'cancelled') $group[$a['doctor']][] = $a;
    audit('सूची छापने के लिए खोली: ' . dmy($d));
    $h = '<form class="card2 filter noprint"><input type="hidden" name="p" value="print"><label>तारीख़ <input type="date" name="d" value="' . $d . '"></label><label>डॉक्टर <select name="doc">' . doctor_options($doc, 'सभी') . '</select></label><button class="btn line sm">देखें</button><button type="button" class="btn main sm" data-print>' . ic('print') . 'छापें</button></form>';
    if (!$group) $h .= '<p class="empty">इस दिन कोई अपॉइंटमेंट नहीं है।</p>';
    foreach ($group as $s => $rows) {
        $h .= '<section class="sheet"><h2>' . e(any_doctor((string)$s)['name'][0] ?? 'डॉक्टर तय नहीं') . ' <small>' . count($rows) . ' मरीज़</small></h2><div class="scroll" tabindex="0"><table class="ptable"><thead><tr><th>क्रम</th><th>समय</th><th>मरीज़</th><th>मोबाइल</th><th>तकलीफ़</th><th>नंबर</th></tr></thead><tbody>';
        foreach ($rows as $i => $a) $h .= '<tr><td>' . ($i + 1) . '</td><td>' . ($a['slot'] ? clock12($a['slot']) : '') . '</td><td><b>' . e($a['name']) . '</b></td><td>' . e($a['phone']) . '</td><td>' . e(implode('। ', array_filter([str_contains($a['note'], '[वीडियो परामर्श]') ? 'वीडियो परामर्श' : '', note_parts($a['note'])[1]]))) . '</td><td>' . e($a['ref']) . '</td></tr>';
        $h .= '</tbody></table></div></section>';
    }
    page('अपॉइंटमेंट की सूची', $h, 'appts', 'Noble Care Hospital, सीकर · ' . day_name($d, true), '', ['./?p=appts&amp;v=day&amp;d=' . $d, 'अपॉइंटमेंट']);
}

if ($p === 'stats') {
    $n = in_array($get('n'), ['7', '30', '90'], true) ? (int)$get('n') : 30; $to = date('Y-m-d'); $from = date('Y-m-d', strtotime('-' . ($n - 1) . ' days'));
    $t = q('SELECT event, SUM(n) FROM hits WHERE day>=? GROUP BY event', [$from])->fetchAll(PDO::FETCH_KEY_PAIR); $v = fn(string $k) => number_format((int)($t[$k] ?? 0));
    $in = 'FROM appts WHERE substr(created,1,10)>=?'; $all = (int)q("SELECT COUNT(*) $in", [$from])->fetchColumn();
    $st = q("SELECT status, COUNT(*) $in GROUP BY 1", [$from])->fetchAll(PDO::FETCH_KEY_PAIR); $seen = (int)($st['done'] ?? 0); $miss = (int)($st['noshow'] ?? 0);
    $bot = (int)q("SELECT COUNT(*) $in AND note='[WhatsApp से बुकिंग]'", [$from])->fetchColumn();
    $p0 = date('Y-m-d', strtotime("$from -$n days")); $p1 = date('Y-m-d', strtotime("$from -1 day"));
    $was = q('SELECT event, SUM(n) FROM hits WHERE day BETWEEN ? AND ? GROUP BY event', [$p0, $p1])->fetchAll(PDO::FETCH_KEY_PAIR); $old = (int)q('SELECT COUNT(*) FROM appts WHERE substr(created,1,10) BETWEEN ? AND ?', [$p0, $p1])->fetchColumn();
    $h = '<div class="topline"><nav class="tabs" aria-label="कितने दिन">'; foreach (['7' => '7 दिन', '30' => '30 दिन', '90' => '90 दिन'] as $k => $w) $h .= '<a href="./?p=stats&amp;n=' . $k . '"' . ((int)$k === $n ? ' aria-current="page"' : '') . '>' . $w . '</a>';
    $h .= '</nav></div><div class="tiles">' . tile('appts', 'अपॉइंटमेंट आए', number_format($all), trend($all, $old, $n) . ($bot ? ($old ? '<br>' : '') . "$bot WhatsApp बॉट से" : ($old ? '' : 'वेबसाइट, फ़ोन और काउंटर से'))) . tile('ok', 'दिखाने आए', $seen + $miss ? round($seen / ($seen + $miss) * 100) . '%' : '–', $seen + $miss ? "$seen आए, $miss नहीं आए" : 'जिन पर "दिखा दिया" लगाएँगे वे यहाँ गिने जाएँगे') . tile('eye', 'वेबसाइट के पेज खुले', $v('view'), trend((int)($t['view'] ?? 0), (int)($was['view'] ?? 0), $n) ?: 'किसी विज़िटर की पहचान नहीं रखी जाती') . tile('phone', 'कॉल बटन दबा', $v('call'), 'WhatsApp ' . $v('wa') . ', रास्ता ' . $v('map')) . '</div>';
    $h .= '<div class="' . ($n > 30 ? 'stack' : 'duo') . '"><section class="card2"><div class="ch"><h2>' . ic('appts') . 'रोज़ आई बुकिंग</h2></div>' . day_chart(count_days('SELECT substr(created,1,10), COUNT(*) FROM appts WHERE substr(created,1,10) BETWEEN ? AND ? GROUP BY 1', $from, $to), 'बुकिंग') . '</section>'
        . '<section class="card2"><div class="ch"><h2>' . ic('eye') . 'रोज़ खुले पेज</h2></div>' . day_chart(count_days("SELECT day, SUM(n) FROM hits WHERE event='view' AND day BETWEEN ? AND ? GROUP BY 1", $from, $to), 'पेज') . '</section></div>';
    $doc = []; foreach (q("SELECT doctor, COUNT(*) $in GROUP BY 1 ORDER BY 2 DESC LIMIT 12", [$from])->fetchAll(PDO::FETCH_KEY_PAIR) as $s => $c) $doc[any_doctor((string)$s)['name'][0] ?? 'डॉक्टर तय नहीं'] = ($doc[any_doctor((string)$s)['name'][0] ?? 'डॉक्टर तय नहीं'] ?? 0) + (int)$c;
    $week = array_fill_keys([1, 2, 3, 4, 5, 6, 0], 0); foreach (q("SELECT CAST(strftime('%w', date) AS INTEGER), COUNT(*) $in AND date<>'' AND status<>'cancelled' GROUP BY 1", [$from])->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $c) $week[$k] = (int)$c;
    $state = []; foreach (STATUSES as $k => $w) $state[$w] = (int)($st[$k] ?? 0);
    $pages = []; foreach (q("SELECT page, SUM(n) c FROM hits WHERE event='view' AND day>=? GROUP BY page ORDER BY c DESC LIMIT 10", [$from]) as $r) { $k = page_label($r['page']); $pages[$k] = ($pages[$k] ?? 0) + (int)$r['c']; }
    $week = array_combine(array_map(fn($k) => DAYS[$k], array_keys($week)), $week); $top = fn(array $x) => $x && max($x) ? '<small>सबसे ज़्यादा: ' . e((string)array_search(max($x), $x, true)) . '</small>' : '';
    $h .= '<div class="duo">' . card('किस डॉक्टर की कितनी बुकिंग', bar_list($doc), $top($doc), 'doctors') . card('मरीज़ किस दिन आते हैं', bar_list($week), $top($week), 'clock') . card('बुकिंग की स्थिति', bar_list($state), '', 'ok')
        . card('सबसे ज़्यादा देखे गए पेज', bar_list($pages), '', 'site') . '</div>';
    page('रिपोर्ट', $h, 'stats', dmy($from) . ' से ' . dmy($to));
}
