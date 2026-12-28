<?php
// Staff panel: the appointments screen (calendar, doctors, list) and its Excel file.
declare(strict_types=1);
if (!isset($me)) { http_response_code(404); exit; }

/** "आज · सोमवार, 28 दिसंबर" */
function day_head(string $d): string {
    if ($d === '') return 'तारीख़ तय नहीं';
    $near = [date('Y-m-d') => 'आज · ', date('Y-m-d', strtotime('+1 day')) => 'कल · '][$d] ?? '';
    return $near . day_name($d, substr($d, 0, 4) !== date('Y')) . ($d < date('Y-m-d') ? ' · निकल चुकी' : '');
}
/** What the website and the bot write in front of the note, as short labels, and the patient's own words. */
function note_parts(string $note): array {
    $tags = [];
    foreach (['[WhatsApp से बुकिंग]' => ['bot', 'WhatsApp से'], '[WhatsApp बॉट की जाँच]' => ['bot', 'बॉट की जाँच'], '[वीडियो परामर्श]' => ['video', 'वीडियो परामर्श']] as $mark => $t)
        if (str_contains($note, $mark)) { $tags[] = $t; $note = str_replace($mark, '', $note); }
    return [$tags, trim($note)];
}

$v = in_array($get('v'), ['new', 'last', 'day', 'next', 'all'], true) ? $get('v') : (auto_ok() && !new_count() ? 'last' : 'new');
$d = is_date($get('d')) ? $get('d') : date('Y-m-d'); $doc = doctor($get('doc')) ? $get('doc') : ''; $s = trim($get('q'));
if (($digits = mobile($s)) !== '') $s = $digits;
if ($p === 'csv') {
    $rows = appt_rows($v, $d, $doc, $s);
    audit('सूची डाउनलोड की (' . count($rows) . ')');
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="appointments-' . date('Y-m-d') . '.csv"');
    write_csv(fopen('php://output', 'w'), $rows);
    exit;
}

$today = date('Y-m-d'); $n = new_count(); $find = $s !== '';
$url = fn(array $x) => './?' . e(http_build_query(array_filter($x + ['p' => 'appts', 'v' => $v, 'd' => $v === 'day' ? $d : '', 'doc' => $doc, 'q' => $s], fn($y) => $y !== '')));
$every = appt_rows($v, $d, '', $s); $rows = $doc === '' ? $every : array_values(array_filter($every, fn($a) => $a['doctor'] === $doc));

// ---- which list ----
$tab = fn(string $label, string $href, bool $on, ?int $c = null) => '<a href="' . $href . '"' . ($on && !$find ? ' aria-current="page"' : '') . '>' . $label . ($c === null ? '' : ' <em>' . $c . '</em>') . '</a>';
$on = q("SELECT date, COUNT(*) FROM appts WHERE date>=? AND status<>'cancelled' GROUP BY date", [min($today, date('Y-m-d', strtotime("$d -6 days")))])->fetchAll(PDO::FETCH_KEY_PAIR);
$next = (int)q("SELECT COUNT(*) FROM appts WHERE date>? AND status IN ('new','confirmed')", [$today])->fetchColumn();
$h = '<div class="topline"><nav class="tabs" aria-label="कौन-सी सूची">' . $tab(auto_ok() ? 'पक्का करना बाकी' : 'नए', $url(['v' => 'new', 'd' => '', 'q' => '']), $v === 'new', $n) . $tab('हाल में आए', $url(['v' => 'last', 'd' => '', 'q' => '']), $v === 'last')
    . $tab('आज', $url(['v' => 'day', 'd' => $today, 'q' => '']), $v === 'day' && $d === $today, (int)($on[$today] ?? 0)) . ($v === 'day' && $d !== $today ? $tab(dmy($d), $url([]), true, (int)($on[$d] ?? 0)) : '')
    . $tab('आगे के', $url(['v' => 'next', 'd' => '', 'q' => '']), $v === 'next', $next) . $tab('सभी', $url(['v' => 'all', 'd' => '', 'q' => '']), $v === 'all') . '</nav><a class="btn main sm" href="./?p=new">' . ic('plus') . 'फ़ोन वाला अपॉइंटमेंट जोड़ें</a></div>';
if (!booking_on() && $owner) $h .= '<p class="note em"><span>वेबसाइट से बुकिंग अभी बंद है, मरीज़ का फ़ॉर्म WhatsApp पर जाता है। <a href="./?p=settings">अस्पताल की जानकारी</a> में जाकर चालू करें।</span></p>';

// ---- doctors who have not heard, said once instead of on every booking ----
$held = q("SELECT COUNT(*) n, MAX(id) id FROM appts WHERE wa_state='failed' AND status IN ('new','confirmed') AND date>=?", [$today])->fetch();
if ($held['n'] && wa_on()) {
    $why = (string)q('SELECT wa_err FROM appts WHERE id=?', [$held['id']])->fetchColumn(); $t = json_decode(setting('wa_tpl'), true); $tpl = str_contains($why, 'नमून');
    if ($tpl && $t) $why = wa_template_say($t);
    $h .= '<div class="held">' . ic('wa') . '<p><b>' . $held['n'] . ' बुकिंग की सूचना डॉक्टर को नहीं पहुँची</b><span>' . e($why) . ($tpl && ($t['state'] ?? '') !== 'ok' ? ' तब तक डॉक्टर ' . h_phone() . ' पर WhatsApp में "Hi" भेज दें, तो रुकी हुई सूचनाएँ उन्हें मिल जाएँगी।' : '') . '</span></p>' . ($owner ? '<a class="btn line sm" href="./?p=wa#tpl">देखें और ठीक करें</a>' : '') . '</div>';
}

// ---- the week ----
$gap = (int)floor((strtotime($d) - strtotime($today)) / 86400 + .1); $from = date('Y-m-d', strtotime("$today " . sprintf('%+d', (int)floor($gap / 7) * 7) . ' days')); $to = date('Y-m-d', strtotime("$from +6 days"));
$off = q('SELECT slug, d1, d2 FROM leaves WHERE d2>=? AND d1<=?', [$from, $to])->fetchAll(); $away = fn(string $x) => array_column(array_filter($off, fn($l) => $x >= $l['d1'] && $x <= $l['d2']), 'slug');
$jump = fn(int $k, string $i, string $say) => '<a class="ibtn" href="' . $url(['v' => 'day', 'd' => date('Y-m-d', strtotime("$from " . sprintf('%+d', $k) . ' days')), 'q' => '']) . '" aria-label="' . $say . '" title="' . $say . '">' . ic($i) . '</a>';
$most = 1; for ($i = 0; $i < 7; $i++) $most = max($most, (int)($on[date('Y-m-d', strtotime("$from +$i days"))] ?? 0));
$h .= '<section class="cal" aria-label="तारीख़ चुनें">' . $jump(-7, 'back', 'पिछले 7 दिन') . '<div class="days">';
for ($i = 0; $i < 7; $i++) {
    $x = date('Y-m-d', strtotime("$from +$i days")); $c = (int)($on[$x] ?? 0); $o = count($away($x)); $k = (int)date('w', strtotime($x));
    $h .= '<a href="' . $url(['v' => 'day', 'd' => $x, 'q' => '']) . '"' . ($v === 'day' && !$find && $d === $x ? ' aria-current="date"' : '') . ($x === $today ? ' class="now"' : '') . '><small>' . ($x === $today ? 'आज' : mb_substr(DAYS[$k], 0, -3)) . '</small><b>' . (int)date('j', strtotime($x)) . '</b><span>' . ($c ? "$c मरीज़" : 'ख़ाली') . '</span>' . meter($c, $most) . ($o ? '<i>' . $o . ' छुट्टी पर</i>' : '') . '</a>';
}
$h .= '</div>' . $jump(7, 'go', 'अगले 7 दिन') . '<form class="pick"><input type="hidden" name="p" value="appts"><input type="hidden" name="v" value="day">' . ($doc !== '' ? '<input type="hidden" name="doc" value="' . e($doc) . '">' : '') . '<label>तारीख़ चुनें <input type="date" name="d" value="' . $d . '" data-go></label><button class="btn line sm">देखें</button></form></section>';

// ---- doctors: who has how many in this list; one press shows only theirs ----
$many = array_count_values(array_column($every, 'doctor')); $pics = q("SELECT slug, photo FROM doctors WHERE photo<>''")->fetchAll(PDO::FETCH_KEY_PAIR); $gone = $away($v === 'day' ? $d : $today);
$line = fn(string $slug, string $name, string $sub, int $c, string $face) => '<li><a href="' . $url(['doc' => $slug]) . '"' . ($doc === $slug ? ' aria-current="true"' : '') . '>' . $face . '<span><b>' . $name . '</b><small>' . $sub . '</small></span><em>' . $c . '</em></a></li>';
$side = '<aside class="drs" aria-label="डॉक्टर चुनें"><h2>डॉक्टर</h2><ul>' . $line('', 'सभी डॉक्टर', 'पूरी सूची', count($every), '<i class="face">' . ic('users') . '</i>');
foreach (content()['doctors'] as $x) $side .= $line($x['slug'], e($x['name'][0]), in_array($x['slug'], $gone, true) ? '<mark>' . ($v === 'day' && $d !== $today ? 'इस दिन' : 'आज') . ' छुट्टी पर</mark>' : e(dept_name($x['dept'])), $many[$x['slug']] ?? 0, isset($pics[$x['slug']]) ? '<img class="face" src="../api/photo.php?f=' . e($pics[$x['slug']]) . '" alt="">' : '<i class="face">' . ic('doctors') . '</i>');
$side .= '</ul></aside>';

// ---- the list ----
$cap = max(100, min(1000, (int)$get('n'))); $total = count($rows);
if ($v === 'new' && !$find) usort($rows, fn($a, $b) => [$a['date'] !== '' && $a['date'] < $today, $a['date'], $a['slot'] === '', $a['slot'], $a['id']] <=> [$b['date'] !== '' && $b['date'] < $today, $b['date'], $b['slot'] === '', $b['slot'], $b['id']]);
$name = fn(string $slug) => any_doctor($slug)['name'][0] ?? 'कोई भी डॉक्टर';
$title = $find ? '"' . e($s) . '" की खोज' : ($v === 'day' ? day_head($d) : ['new' => auto_ok() ? 'इन्हें पक्का करना बाकी है' : 'नए अपॉइंटमेंट', 'last' => 'पिछले 3 दिन में आई बुकिंग', 'next' => 'आगे के अपॉइंटमेंट', 'all' => 'सभी अपॉइंटमेंट'][$v]) . ($doc !== '' ? ' · ' . e($name($doc)) : '');
$h .= '<div class="split">' . $side . '<section class="list" id="list"><div class="lh">' . ($rows ? '<label class="tick"><input type="checkbox" data-all><span class="sr">सब चुनें</span></label>' : '') . '<h2>' . $title . ' <small>' . $total . '</small></h2><div>'
    . ($v === 'day' && !$find ? '<a class="btn plain sm" href="./?p=print&amp;d=' . $d . '&amp;doc=' . e($doc) . '">' . ic('print') . '<span class="lb">सूची छापें</span></a>' : '') . ($rows && $owner ? '<a class="btn plain sm" href="./?' . e(http_build_query(['p' => 'csv', 'v' => $v, 'd' => $d, 'doc' => $doc, 'q' => $s])) . '">' . ic('download') . '<span class="lb">Excel</span></a>' : '') . '</div></div>';
if ($find) $h .= '<p class="found">' . $total . ' अपॉइंटमेंट मिले। <a href="./?p=appts">खोज हटाएँ</a></p>';
if ($v === 'day' && !$find && $rows) {
    $c = array_count_values(array_column($rows, 'status')); $live = $total - ($c['cancelled'] ?? 0); $seen = $c['done'] ?? 0; $bits = [];
    foreach (['confirmed' => 'पक्के', 'new' => 'पक्का करना बाकी', 'noshow' => 'नहीं आए', 'cancelled' => 'रद्द'] as $k => $w) if (!empty($c[$k])) $bits[] = "$w <b>{$c[$k]}</b>";
    $h .= '<div class="state"><p><b>' . $live . ' में से ' . $seen . '</b> मरीज़ दिखा चुके</p>' . meter($seen, $live) . '<p>' . implode('<span></span>', $bits) . '</p></div>';
}
if (!$rows) $h .= '<div class="empty">' . ic($v === 'new' && !$find ? 'ok' : 'appts') . '<p>' . ($v === 'new' && !$find && $doc === '' ? 'कोई नया अपॉइंटमेंट बाकी नहीं है।' : 'यहाँ कोई अपॉइंटमेंट नहीं है।') . '</p></div>';

$auto = wa_on(); $nums = q("SELECT slug, wa FROM doctors WHERE wa<>''")->fetchAll(PDO::FETCH_KEY_PAIR);
$times = $rows ? q('SELECT phone, COUNT(*) FROM appts GROUP BY phone HAVING COUNT(*)>1')->fetchAll(PDO::FETCH_KEY_PAIR) : [];
$back = ''; foreach (['v' => $v, 'd' => $d, 'doc' => $doc, 'q' => $s] as $k => $x) $back .= '<input type="hidden" name="' . $k . '" value="' . e($x) . '">';
$group = null; if ($v === 'day' && !$find && $doc === '') { $order = array_flip(array_keys(array_column(content()['doctors'], null, 'slug'))); usort($rows, fn($a, $b) => [$order[$a['doctor']] ?? 99, $a['slot'] === '', $a['slot'], $a['id']] <=> [$order[$b['doctor']] ?? 99, $b['slot'] === '', $b['slot'], $b['id']]); }
foreach (array_slice($rows, 0, $cap) as $a) {
    $came = substr($a['created'], 0, 10);
    $g = $v === 'day' && !$find ? $name($a['doctor']) : ($v === 'last' && !$find ? ($came === $today ? 'आज आईं' : ($came === date('Y-m-d', strtotime('-1 day')) ? 'कल आईं' : day_name($came) . ' को आईं')) : day_head($a['date']));
    if ($g !== $group) { $h .= '<h3>' . e($g) . '</h3>'; $group = $g; }
    $keep = '<input type="hidden" name="id" value="' . $a['id'] . '">' . $back;
    $btn = fn(string $st, string $label, string $c = 'line') => '<form method="post">' . act('status') . $keep . '<input type="hidden" name="status" value="' . $st . '"><button class="' . ($c === '' ? '' : "btn sm $c") . '">' . $label . '</button></form>';
    $wn = $nums[$a['doctor']] ?? ''; $live = in_array($a['status'], ['new', 'confirmed'], true); $due = $a['date'] !== '' && $a['date'] <= $today; [$tags, $words] = note_parts($a['note']);
    $told = $a['wa_state'] === 'sent' ? '<p>' . ic('check') . 'डॉक्टर को WhatsApp भेजा ' . date('d-m, g:i A', strtotime($a['wa_at'])) . '</p>' : ($a['wa_state'] === 'failed' && $live ? '<p class="bad">डॉक्टर को WhatsApp नहीं गया। ' . e($a['wa_err']) . '</p>' : '');
    $more = ($a['status'] === 'confirmed' && !$due ? $btn('done', ic('check') . 'दिखा दिया', '') : '')
        . ($wn && $live && $auto && $a['wa_state'] !== 'sent' ? '<form method="post">' . act('wa') . $keep . '<button>' . ic('wa') . 'डॉक्टर को भेजें</button></form>' : '')
        . ($wn && (($live && !$auto) || ($live && $a['wa_state'] === 'failed') || $a['status'] === 'cancelled') ? '<a target="_blank" rel="noopener" href="https://wa.me/91' . e($wn) . '?text=' . rawurlencode(wa_doctor_text($a)) . '">' . ic('bot') . ($auto && $live ? 'डॉक्टर को अपने WhatsApp से भेजें' : 'डॉक्टर को भेजें') . '</a>' : '')
        . '<a href="./?p=edit&amp;id=' . $a['id'] . '">' . ic('edit') . 'समय, डॉक्टर या स्थिति बदलें</a>' . (isset($times[$a['phone']]) ? '<a href="./?p=patient&amp;phone=' . e($a['phone']) . '">' . ic('history') . 'इस नंबर की सारी बुकिंग</a>' : '') . ($live ? $btn('cancelled', ic('x') . 'रद्द करें', '') : '');
    $chips = ''; foreach ($tags as $t) $chips .= '<span class="chip">' . ic($t[0]) . $t[1] . '</span>';
    if (isset($times[$a['phone']])) $chips .= '<a class="chip" href="./?p=patient&amp;phone=' . e($a['phone']) . '">इस नंबर से ' . $times[$a['phone']] . ' बुकिंग</a>';
    if ($a['wa_state'] === 'failed' && $live) $chips .= '<span class="chip off">' . ic('alert') . 'डॉक्टर को सूचना बाकी</span>';
    $h .= '<article class="appt s-' . $a['status'] . '"><label class="tick"><input type="checkbox" name="ids[]" value="' . $a['id'] . '" form="bulk"><span class="sr">' . e($a['name']) . ' को चुनें</span></label><div class="when2">' . ($a['date'] ? '<b>' . ($a['slot'] ? clock12($a['slot']) : 'समय नहीं') . '</b><small>' . ($a['date'] === $today ? 'आज' : (int)date('j', strtotime($a['date'])) . ' ' . HI_MONTHS[(int)date('n', strtotime($a['date']))]) . '</small>' : '<b>तारीख़</b><small>तय नहीं</small>') . '</div>'
        . '<div class="pt"><h4>' . e($a['name']) . ' <span class="tag">' . STATUSES[$a['status']] . '</span></h4><p class="dim"><a href="tel:+91' . e($a['phone']) . '">' . e($a['phone']) . '</a> · ' . e($a['ref']) . '</p>' . ($words !== '' ? '<p class="saying">' . nl2br(e($words)) . '</p>' : '') . ($chips !== '' ? '<p class="chips">' . $chips . '</p>' : '') . '</div>'
        . '<div class="dr"><b>' . e($name($a['doctor'])) . '</b><small>' . ($a['dept'] ? e(dept_name($a['dept'])) : 'विभाग तय नहीं') . '</small></div><div class="acts">'
        . ($a['status'] === 'new' ? $btn('confirmed', 'पक्का करें', 'main') : '') . ($a['status'] === 'confirmed' && $due ? $btn('done', 'दिखा दिया', 'main') . $btn('noshow', 'नहीं आए') : '')
        . '<a class="btn line sm" target="_blank" rel="noopener" title="मरीज़ को WhatsApp" href="https://wa.me/91' . e($a['phone']) . '?text=' . rawurlencode(wa_text($a)) . '">' . ic('bot') . 'WhatsApp<span class="sr"> मरीज़ को</span></a>'
        . '<details class="more"><summary class="ibtn" title="और काम">' . ic('more') . '<span class="sr">' . e($a['name']) . ': और काम</span></summary><div><p>' . 'बुकिंग आई ' . date('d-m, g:i A', strtotime($a['created'])) . '</p>' . $told . $more . '</div></details></div></article>';
}
if ($total > $cap) $h .= '<p class="gap"><a class="btn line sm" href="' . $url(['n' => $cap + 200]) . '#list">और ' . ($total - $cap) . ' दिखाएँ</a></p>';

// ---- several at once ----
$do = fn(string $what, string $label, string $c, string $ask = '') => '<button class="btn sm ' . $c . '" name="what" value="' . $what . '"' . ($ask ? ' data-confirm="' . $ask . '"' : '') . '>' . $label . '</button>';
$h .= '</section></div><form method="post" id="bulk" class="bulk" hidden>' . act('bulk') . $back . '<b><span data-picked>0</span> चुने</b><div>' . $do('confirmed', 'पक्का करें', 'main') . $do('done', 'दिखा दिया', 'line') . $do('noshow', 'नहीं आए', 'line') . ($auto ? $do('wa', 'डॉक्टर को भेजें', 'line') : '') . $do('cancelled', 'रद्द करें', 'line red-ink', 'चुने हुए अपॉइंटमेंट रद्द करने हैं?') . '</div><button type="button" class="ibtn" data-none aria-label="चुनना हटाएँ" title="चुनना हटाएँ">' . ic('x') . '</button></form>';
page('अपॉइंटमेंट', '<div class="board"' . (!$find ? ' data-refresh' : '') . '>' . $h . '</div>', 'appts', day_name($today, true));
