<?php
// Appointment assistant on the hospital's own WhatsApp number (Meta Cloud API).
// It only books, shows bookings and gives contact details. It never gives medical advice.
declare(strict_types=1);
if (!function_exists('db')) { http_response_code(404); exit; }

const BOT_MODES = ['' => 'बंद', 'test' => 'जाँच: सिर्फ़ नीचे लिखे नंबर को जवाब दे', 'on' => 'चालू: सभी मरीज़ों को जवाब दे'];
// The hospital's own ids at Meta. They are names, not keys; the panel can change them.
const BOT_APP = '1707703597461540';
const BOT_ACCOUNT = '1152582131138015';
const BOT_CALLBACK = 'https://noblecarehospital.com/api/whatsapp.php';
const MONTHS = ['जनवरी', 'फ़रवरी', 'मार्च', 'अप्रैल', 'मई', 'जून', 'जुलाई', 'अगस्त', 'सितंबर', 'अक्टूबर', 'नवंबर', 'दिसंबर'];

function bot_ready(): bool { return setting('wa_mode') === 'meta' && setting('wa_key') !== '' && setting('wa_phone_id') !== '' && setting('bot_secret') !== '' && function_exists('curl_init'); }
function bot_test(): string { return setting('bot_test', HOSPITAL_WHATSAPP); }
/** The word Meta must repeat when the webhook is connected. Made once. */
function bot_verify(): string {
    if (setting('bot_verify') === '') set_setting('bot_verify', bin2hex(random_bytes(16)));
    return setting('bot_verify');
}

/** What happened to the last message, for the panel. Only the last 4 digits of a number are kept. */
function bot_note(string $what, string $from = ''): void { set_setting('bot_note', date('d-m-Y, g:i A') . ($from !== '' ? ', आख़िरी 4 अंक ' . substr($from, -4) . ' वाले नंबर से' : '') . ': ' . $what); }

/**
 * Tells Meta to bring patients' messages here: the app's webhook first, then the WhatsApp account.
 * Pressing it again is harmless. Returns '' when both were accepted, otherwise the reason in Hindi.
 */
function bot_link(string $app, string $account): string {
    // The app speaks for itself with "id|secret"; a wrong secret is refused here
    $a = wa_post(meta_url('/subscriptions', $app), ["Authorization: Bearer $app|" . setting('bot_secret')], ['object' => 'whatsapp_business_account', 'callback_url' => BOT_CALLBACK, 'verify_token' => bot_verify(), 'fields' => 'messages']);
    if (!$a) return 'Meta से जवाब नहीं मिला। थोड़ी देर बाद करें।';
    if ($a[0] !== 200 || !($a[1]['success'] ?? false)) return 'पहला कदम (messages) नहीं हुआ। ' . (in_array((int)($a[1]['error']['code'] ?? 0), [1, 101, 190], true) ? 'App ID या App secret मेल नहीं खाया। Meta के Basic पेज से दोनों दोबारा कॉपी करें।' : str_replace(setting('bot_secret'), '***', wa_why(...$a)));
    $a = wa_post(meta_url('/subscribed_apps', $account), ['Authorization: Bearer ' . setting('wa_key')], []);
    if (!$a) return 'पहला कदम हो गया, दूसरे पर Meta से जवाब नहीं मिला। दोबारा दबाएँ।';
    if ($a[0] === 200 && ($a[1]['success'] ?? false)) return '';
    $code = (int)($a[1]['error']['code'] ?? 0);
    return 'पहला कदम हो गया, दूसरा (Subscribe webhooks) नहीं हुआ। ' . ($code === 100 ? 'WhatsApp account ID ग़लत है या token को इस खाते की अनुमति नहीं है।' : ($code === 10 || ($code >= 200 && $code < 300) ? 'Token में whatsapp_business_management की अनुमति नहीं है।' : wa_why(...$a)));
}

// ---- sending ----
function bot_send(string $to, array $msg): void {
    $a = wa_post(meta_url('/messages'), ['Authorization: Bearer ' . setting('wa_key')], ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $to] + $msg);
    $err = !$a ? 'WhatsApp सेवा से जवाब नहीं मिला।' : ($a[0] === 200 && !empty($a[1]['messages'][0]['id']) ? '' : wa_why(...$a));
    if ($err !== setting('bot_err')) set_setting('bot_err', $err);
}
function bot_text(string $to, string $text): void { bot_send($to, ['type' => 'text', 'text' => ['preview_url' => false, 'body' => $text]]); }
/** At most 3 buttons of 20 letters: WhatsApp's limit. */
function bot_buttons(string $to, string $text, array $b): void {
    $x = []; foreach ($b as $id => $t) $x[] = ['type' => 'reply', 'reply' => ['id' => (string)$id, 'title' => mb_substr($t, 0, 20)]];
    bot_send($to, ['type' => 'interactive', 'interactive' => ['type' => 'button', 'body' => ['text' => $text], 'action' => ['buttons' => $x]]]);
}
/** At most 10 rows of 24 letters: WhatsApp's limit. */
function bot_list(string $to, string $text, string $button, array $rows): void {
    $x = array_map(fn($r) => array_filter(['id' => $r[0], 'title' => mb_substr($r[1], 0, 24), 'description' => mb_substr($r[2] ?? '', 0, 72)], fn($v) => $v !== ''), array_slice($rows, 0, 10));
    bot_send($to, ['type' => 'interactive', 'interactive' => ['type' => 'list', 'body' => ['text' => $text], 'action' => ['button' => $button, 'sections' => [['rows' => $x]]]]]);
}

// ---- words ----
function hi_day(string $d): string { $t = strtotime($d); return DAYS[(int)date('w', $t)] . ', ' . date('j', $t) . ' ' . MONTHS[(int)date('n', $t) - 1]; }
function hi_date(string $d): string { $t = strtotime($d); return date('j', $t) . ' ' . MONTHS[(int)date('n', $t) - 1]; }
function hi_time(string $t): string { $h = (int)substr($t, 0, 2); return ($h < 12 ? 'सुबह' : ($h < 16 ? 'दोपहर' : ($h < 20 ? 'शाम' : 'रात'))) . ' ' . (($h % 12) ?: 12) . ':' . substr($t, 3); }
/** Lower case, without nukta and with one nasal sign, so different spellings match. */
function bot_norm(string $v): string {
    $v = strtr($v, ['क़' => 'क', 'ख़' => 'ख', 'ग़' => 'ग', 'ज़' => 'ज', 'ड़' => 'ड', 'ढ़' => 'ढ', 'फ़' => 'फ', 'य़' => 'य', "\u{0958}" => 'क', "\u{0959}" => 'ख', "\u{095A}" => 'ग', "\u{095B}" => 'ज', "\u{095C}" => 'ड', "\u{095D}" => 'ढ', "\u{095E}" => 'फ', "\u{095F}" => 'य', "\u{093C}" => '', 'ँ' => 'ं']);
    return trim(preg_replace('/\s+/u', ' ', mb_strtolower($v)));
}

// ---- one conversation: kept only while booking, wiped after an hour ----
function bot_state(string $phone): array {
    q('DELETE FROM wa_chat WHERE at<?', [time() - 3600]);
    $r = q('SELECT step,data FROM wa_chat WHERE phone=?', [$phone])->fetch();
    return $r ? [$r['step'], json_decode($r['data'], true) ?: []] : ['', []];
}
function bot_keep(string $phone, string $step, array $d): void { q('INSERT INTO wa_chat(phone,step,data,at) VALUES(?,?,?,?) ON CONFLICT(phone) DO UPDATE SET step=excluded.step, data=excluded.data, at=excluded.at', [$phone, $step, json_encode($d, JSON_UNESCAPED_UNICODE), time()]); }
function bot_drop(string $phone): void { q('DELETE FROM wa_chat WHERE phone=?', [$phone]); }

// ---- screens ----
function bot_menu(string $to, string $phone, string $first = ''): void {
    bot_drop($phone);
    bot_buttons($to, ($first !== '' ? $first . "\n\n" : "नमस्ते, *Noble Care Hospital, सीकर* में आपका स्वागत है।\n\n") . "यहाँ से आप अपॉइंटमेंट ले सकते हैं। यहाँ जवाब अपने आप आते हैं, इलाज की सलाह नहीं मिलती।\n\n*इमरजेंसी (24×7):* " . HOSPITAL_PHONE . ' पर कॉल करें।',
        ['book' => 'अपॉइंटमेंट लें', 'mine' => 'मेरी बुकिंग देखें', 'talk' => 'अस्पताल से बात करें']);
}
function bot_contact(string $to): void {
    $opd = setting('opd_hi');
    bot_text($to, "*Noble Care Hospital*\nबस डिपो तिराहा, सीकर\n\n*फ़ोन:* " . HOSPITAL_PHONE . "\n*WhatsApp:* https://wa.me/91" . HOSPITAL_WHATSAPP . ($opd !== '' ? "\n*OPD:* $opd" : '') . "\n*इमरजेंसी:* 24×7\n\nअपॉइंटमेंट के लिए \"मेनू\" लिखें।");
}
function bot_mine(string $to, string $phone): void {
    $rows = q("SELECT ref,doctor,date,slot,status FROM appts WHERE phone=? AND (date>=? OR (date='' AND created>=?)) ORDER BY date='', date, slot LIMIT 5", [$phone, date('Y-m-d'), date('Y-m-d', strtotime('-7 days'))])->fetchAll();
    if (!$rows) { bot_buttons($to, 'इस WhatsApp नंबर से आगे का कोई अपॉइंटमेंट नहीं मिला। किसी दूसरे नंबर से बुक किया हो तो ' . HOSPITAL_PHONE . ' पर पूछें।', ['book' => 'अपॉइंटमेंट लें', 'talk' => 'अस्पताल से बात करें']); return; }
    $say = ['new' => 'अस्पताल की पुष्टि बाकी है', 'confirmed' => 'पक्का है', 'done' => 'दिखा दिया', 'noshow' => 'इस समय आप नहीं आए', 'cancelled' => 'रद्द हो गया है'];
    bot_text($to, "*आपकी बुकिंग*\n\n" . implode("\n\n", array_map(fn($a) => '*' . $a['ref'] . "*\n" . (doctor($a['doctor'])['name'][0] ?? 'डॉक्टर अस्पताल बताएगा') . "\n" . ($a['date'] ? hi_day($a['date']) : 'तारीख़ तय नहीं') . ($a['slot'] ? ', ' . hi_time($a['slot']) : '') . "\n" . $say[$a['status']], $rows)) . "\n\nबदलने या रद्द करने के लिए " . HOSPITAL_PHONE . ' पर कॉल करें।');
}
function bot_doctors(string $to, string $phone, string $first = ''): void {
    if (!booking_on()) { bot_drop($phone); bot_text($to, 'ऑनलाइन बुकिंग अभी बंद है। अपॉइंटमेंट के लिए ' . HOSPITAL_PHONE . ' पर कॉल करें।'); return; }
    bot_keep($phone, 'doctor', []);
    $rows = array_map(fn($d) => ['d:' . $d['slug'], $d['name'][0], $d['speciality'][0]], array_slice(content()['doctors'], 0, 9));
    $rows[] = ['d:any', 'पता नहीं, सलाह चाहिए', 'अस्पताल बताएगा कि किस डॉक्टर को दिखाएँ'];
    bot_list($to, ($first !== '' ? $first . "\n\n" : '') . 'किस डॉक्टर को दिखाना है?', 'डॉक्टर चुनें', $rows);
}
/** Up to 9 days with room from $from on, and the day the next page starts at. */
function bot_days(string $slug, string $from): array {
    $out = []; $end = date('Y-m-d', strtotime('+60 days'));
    for ($day = max($from, date('Y-m-d', date('G') >= 20 ? strtotime('tomorrow') : time())); $day <= $end; $day = date('Y-m-d', strtotime("$day +1 day"))) {
        $s = $slug === '' ? ['state' => 'unknown', 'slots' => []] : slots($slug, $day);
        if ($s['state'] !== 'unknown' && !$s['slots']) continue;
        if (count($out) === 9) return [$out, $day];
        $near = $day === date('Y-m-d') ? 'आज' : ($day === date('Y-m-d', strtotime('tomorrow')) ? 'कल' : '');
        $out[] = ['t:' . $day, hi_day($day), implode(', ', array_filter([$near, $s['slots'] ? count($s['slots']) . ' समय ख़ाली' : '']))];
    }
    return [$out, ''];
}
function bot_dates(string $to, string $phone, array $d, string $from = '', string $first = ''): void {
    [$rows, $next] = bot_days($d['doctor'], $from);
    $who = doctor($d['doctor'])['name'][0] ?? '';
    if (!$rows) { bot_doctors($to, $phone, ($who ?: 'अस्पताल') . ' के लिए अभी ऑनलाइन कोई दिन ख़ाली नहीं है। ' . HOSPITAL_PHONE . ' पर पूछें या दूसरा डॉक्टर चुनें।'); return; }
    bot_keep($phone, 'date', ['doctor' => $d['doctor']]);
    if ($next !== '') $rows[] = ['t+:' . $next, 'और आगे की तारीख़ें'];
    $off = $who === '' ? [] : q('SELECT d1,d2 FROM leaves WHERE slug=? AND d2>=? AND d1<=? ORDER BY d1 LIMIT 3', [$d['doctor'], date('Y-m-d'), date('Y-m-d', strtotime('+14 days'))])->fetchAll();
    $away = implode("\n", array_map(fn($l) => $who . ' ' . ($l['d1'] === $l['d2'] ? hi_date($l['d1']) . ' को' : hi_date($l['d1']) . ' से ' . hi_date($l['d2']) . ' तक') . ' छुट्टी पर हैं।', $off));
    bot_list($to, ($first !== '' ? $first . "\n\n" : '') . ($away !== '' ? $away . "\n\n" : '') . ($who !== '' ? "*$who*\n" : '') . 'किस दिन आना है?', 'तारीख़ चुनें', $rows);
}
function bot_slots(string $to, string $phone, array $d, string $from = '', string $first = ''): void {
    $s = $d['doctor'] === '' ? ['state' => 'unknown', 'slots' => []] : slots($d['doctor'], $d['date']);
    if ($s['state'] === 'unknown') { bot_ask_name($to, $phone, ['slot' => ''] + $d); return; }
    if (!$s['slots']) { bot_dates($to, $phone, $d, '', 'इस दिन अब कोई समय ख़ाली नहीं है। दूसरी तारीख़ चुनें।'); return; }
    $left = array_values(array_filter($s['slots'], fn($t) => $t >= $from)) ?: $s['slots'];
    $rows = array_map(fn($t) => ['s:' . $t, hi_time($t)], array_slice($left, 0, 9));
    if (count($left) > 9) $rows[] = ['s+:' . $left[9], 'और बाद के समय'];
    bot_keep($phone, 'slot', ['doctor' => $d['doctor'], 'date' => $d['date']]);
    bot_list($to, ($first !== '' ? $first . "\n\n" : '') . '*' . hi_day($d['date']) . "*\nकिस समय आना है?", 'समय चुनें', $rows);
}
function bot_ask_name(string $to, string $phone, array $d, string $first = ''): void {
    bot_keep($phone, 'name', $d);
    bot_text($to, ($first !== '' ? $first . "\n\n" : '') . 'मरीज़ का पूरा नाम लिखकर भेजें।');
}
function bot_sign(array $d): string { return substr(hash('sha256', json_encode([$d['doctor'], $d['date'], $d['slot'], $d['name']])), 0, 12); }
function bot_confirm(string $to, string $phone, array $d): void {
    bot_keep($phone, 'confirm', $d);
    bot_buttons($to, "*एक बार देख लें*\n\n*मरीज़:* {$d['name']}\n*डॉक्टर:* " . (doctor($d['doctor'])['name'][0] ?? 'अस्पताल बताएगा') . "\n*तारीख़:* " . hi_day($d['date']) . "\n*समय:* " . ($d['slot'] ? hi_time($d['slot']) : 'अस्पताल बताएगा') . "\n*मोबाइल:* $phone\n\n\"सहमत हूँ\" दबाने पर यह जानकारी अस्पताल सेव करेगा और डॉक्टर को भेजेगा।\nप्राइवेसी पॉलिसी: https://noblecarehospital.com/privacy.html",
        ['ok:' . bot_sign($d) => 'सहमत हूँ, बुक करें', 'book' => 'बदलें', 'stop' => 'रहने दें']);
}
function bot_book(string $to, string $phone, array $d, bool $test): void {
    if (!booking_on()) { bot_doctors($to, $phone); return; }
    if ((int)q("SELECT COUNT(*) FROM appts WHERE phone=? AND created>=? AND status IN ('new','confirmed')", [$phone, date('Y-m-d H:i:s', time() - 86400)])->fetchColumn() >= 4 || !allow('book-day', 400, 86400)) {
        bot_drop($phone); bot_text($to, 'इस नंबर से आज और बुकिंग नहीं हो सकती। ' . HOSPITAL_PHONE . ' पर कॉल करें।'); return;
    }
    $a = ['name' => $d['name'], 'phone' => $phone, 'dept' => doctor($d['doctor'])['dept'] ?? '', 'doctor' => $d['doctor'], 'date' => $d['date'], 'slot' => $d['slot'], 'note' => $test ? '[WhatsApp बॉट की जाँच]' : '[WhatsApp से बुकिंग]', 'lang' => 'hi'];
    purge();
    $r = book($a);
    if (($r['error'] ?? '') === 'slot') { bot_slots($to, $phone, $d, '', 'यह समय अभी-अभी भर गया। दूसरा समय चुनें।'); return; }
    if (isset($r['error'])) { bot_dates($to, $phone, $d, '', 'इस दिन डॉक्टर नहीं मिलेंगे। दूसरी तारीख़ चुनें।'); return; }
    bot_drop($phone);
    bot_text($to, "*अनुरोध अस्पताल पहुँच गया*\n\n*बुकिंग नंबर:* {$r['ref']}\n*डॉक्टर:* " . (doctor($a['doctor'])['name'][0] ?? 'अस्पताल बताएगा') . "\n*तारीख़:* " . hi_day($a['date']) . ($r['slot'] ? "\n*समय:* " . hi_time($r['slot']) : '') . "\n\nअस्पताल फ़ोन या WhatsApp पर पुष्टि करेगा, तभी अपॉइंटमेंट पक्का मानें।\nपुराने पर्चे और रिपोर्ट साथ लाएँ।");
    $a = ['ref' => $r['ref'], 'slot' => $r['slot']] + $a;
    try { notify($r['ref'], $a); wa_hospital($a); if (!$test && wa_on() && doctor_wa($a['doctor']) !== '') wa_doctor($a); }
    catch (Throwable $e) { error_log('nch: message for ' . $r['ref'] . ': ' . $e->getMessage()); }
}

/** One incoming message. */
function bot_handle(array $m): void {
    $mode = setting('bot_mode'); $to = is_string($m['from'] ?? null) ? $m['from'] : ''; $type = $m['type'] ?? '';
    if ($mode === '' || in_array($type, ['reaction', 'system', 'ephemeral'], true)) return;
    // Meta repeats undelivered messages for days: an old one must not get a sudden answer
    if ((int)($m['timestamp'] ?? 0) < time() - 1800) { bot_note('मैसेज आधे घंटे से ज़्यादा देर से पहुँचा, इसलिए जवाब नहीं दिया।', $to); return; }
    if (!preg_match('/^\d{8,15}$/', $to)) { bot_note('मैसेज आया, पर Meta ने भेजने वाले का नंबर नहीं बताया।'); if ($mode === 'on') set_setting('bot_err', 'एक मरीज़ का मोबाइल नंबर Meta से नहीं आया, इसलिए बॉट जवाब नहीं दे सका।'); return; }
    $phone = preg_match('/^91([6-9]\d{9})$/', $to, $x) ? $x[1] : '';
    if ($mode === 'test' && $phone !== bot_test()) { bot_note('मैसेज आया, पर यह जाँच वाला नंबर नहीं है, इसलिए जवाब नहीं दिया।', $to); return; }

    // One message at a time from each person, and each message only once
    $lock = fopen(data_dir() . '/bot-' . (crc32($to) % 8) . '.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) return;
    if (!allow('wam|' . ($m['id'] ?? ''), 1, 86400) || !allow('bot|' . $to, 60, 3600) || !allow('bot-day', 1500, 86400)) return;
    if ($phone === '') { bot_text($to, 'यहाँ से बुकिंग सिर्फ़ भारत के मोबाइल नंबर से हो सकती है। कृपया +91 1572 271272 पर कॉल करें।'); return; }

    bot_note('मैसेज आया और बॉट ने उसे पढ़ा।', $to);
    [$step, $d] = bot_state($phone);
    $tap = ''; $text = '';
    if ($type === 'interactive') $tap = (string)($m['interactive']['button_reply']['id'] ?? $m['interactive']['list_reply']['id'] ?? '');
    elseif ($type === 'text') $text = mb_substr(trim((string)($m['text']['body'] ?? '')), 0, 500);
    elseif ($type === 'button') $text = (string)($m['button']['text'] ?? '');
    $n = bot_norm($text);
    $hello = (bool)preg_match('/^[^\p{L}\p{N}]*(h+i+|hy+|he+y+|hel+o+|hlo+|menu|start|0|good (morning|afternoon|evening|night)|gm|namaste|namaskar|ram ram|jai shri ram|मेनू|मेन्यू|नमस्ते|नमस्कार|प्रणाम|राम राम|जय श्री राम|हाय|हेलो|हैलो|गुड (मॉर्निंग|इवनिंग))([^\p{L}\p{N}]+(sir|ji|mam|maam|madam|doctor|dr|bhai|sa|there|सर|जी|मैडम|मैम|डॉक्टर|साहब|भाई|सा))*[^\p{L}\p{N}]*$/u', $n);

    // A doctor or the reception answering "ok" to a notice is not a patient
    if ($mode === 'on' && $tap === '' && $step === '' && !$hello && ($phone === hospital_wa() || q('SELECT 1 FROM doctors WHERE wa=?', [$phone])->fetchColumn())) return;

    if ($text !== '' && preg_match('/इमरजेंसी|इमर्जेंसी|emergency|एक्सीडेंट|एक्सिडेंट|accident|दुर्घटना|बेहोश|unconscious|(सीने|छाती) (में|मे) (तेज )?दर्द|chest pain|heart attack|हार्ट अटैक|दिल का दौरा|सांस नही|सांस नहीं|सांस लेने (में|मे)|खून (बह|नही रुक|नहीं रुक)|जहर|सांप|snake|लकवा/u', $n)) {
        bot_drop($phone);
        bot_text($to, "*इमरजेंसी हो तो यहाँ इंतज़ार न करें, अभी कॉल करें।*\n\n*अस्पताल (24×7):* " . HOSPITAL_PHONE . "\n*सरकारी एम्बुलेंस:* 108\n*आपातकालीन सेवा:* 112\n\nसामान्य अपॉइंटमेंट के लिए \"मेनू\" लिखें।");
        return;
    }
    if ($tap === '' && $text === '') { bot_text($to, "यहाँ सिर्फ़ लिखे हुए मैसेज पढ़े जाते हैं। फ़ोटो, रिपोर्ट या आवाज़ वाला मैसेज अस्पताल को यहाँ भेजें: https://wa.me/91" . HOSPITAL_WHATSAPP . "\n\nअपॉइंटमेंट के लिए \"मेनू\" लिखें।"); return; }
    if ($hello) { bot_menu($to, $phone); return; }

    if ($tap === 'book') { bot_doctors($to, $phone); return; }
    if ($tap === 'mine') { bot_mine($to, $phone); return; }
    if ($tap === 'talk') { bot_contact($to); return; }
    if ($tap === 'stop' || ($text !== '' && preg_match('/^(रद्द|रद्द करें|cancel|stop|रहने दें|बंद)$/u', $n))) { bot_menu($to, $phone, $step !== '' ? 'ठीक है, कुछ बुक नहीं हुआ।' : 'पहले की बुकिंग बदलने या रद्द करने के लिए ' . HOSPITAL_PHONE . ' पर कॉल करें।'); return; }
    if ($tap !== '') {
        [$k, $v] = explode(':', $tap, 2) + ['', ''];
        if ($k === 'd' && ($v === 'any' || doctor($v))) { bot_dates($to, $phone, ['doctor' => $v === 'any' ? '' : $v]); return; }
        if (isset($d['doctor']) && ($k === 't' || $k === 't+') && is_date($v)) {
            if ($k === 't+') { bot_dates($to, $phone, $d, $v); return; }
            if ($v < date('Y-m-d') || $v > date('Y-m-d', strtotime('+60 days'))) { bot_dates($to, $phone, $d); return; }
            bot_slots($to, $phone, ['doctor' => $d['doctor'], 'date' => $v]); return;
        }
        if (isset($d['date']) && ($k === 's' || $k === 's+') && is_time($v)) {
            if ($k === 's+') { bot_slots($to, $phone, $d, $v); return; }
            if (!in_array($v, slots($d['doctor'], $d['date'])['slots'], true)) { bot_slots($to, $phone, $d, '', 'यह समय अब ख़ाली नहीं है। दूसरा समय चुनें।'); return; }
            bot_ask_name($to, $phone, ['doctor' => $d['doctor'], 'date' => $d['date'], 'slot' => $v]); return;
        }
        if ($k === 'ok' && $step === 'confirm' && hash_equals(bot_sign($d), $v)) { bot_book($to, $phone, $d, $mode === 'test'); return; }
        // A button from an older message
        if ($step === 'confirm') { bot_confirm($to, $phone, $d); return; }
        bot_menu($to, $phone, 'यह बटन पुराना हो गया है। यहाँ से दोबारा शुरू करें।'); return;
    }
    if ($step === 'name') {
        $name = trim(preg_replace('/\s+/u', ' ', $text));
        if (!preg_match("/^[\\p{L}\\p{M}\\x{200C}\\x{200D} .'-]{2,60}$/u", $name) || preg_match_all('/\p{L}/u', $name) < 2) { bot_ask_name($to, $phone, $d, 'नाम में सिर्फ़ अक्षर लिखें, जैसे रमेश कुमार।'); return; }
        bot_confirm($to, $phone, ['name' => $name] + $d); return;
    }
    if ($step === 'confirm') { bot_confirm($to, $phone, $d); return; }
    if ($step === 'doctor') { bot_doctors($to, $phone, 'कृपया नीचे की सूची से चुनें।'); return; }
    if ($step === 'date') { bot_dates($to, $phone, $d, '', 'कृपया नीचे की सूची से चुनें।'); return; }
    if ($step === 'slot') { bot_slots($to, $phone, $d, '', 'कृपया नीचे की सूची से चुनें।'); return; }
    if (preg_match('/appoint|apoint|अपॉइंट|अपाइंट|अपॉइन्ट|अपोइंट|बुक कर|नंबर लगा/u', $n)) { bot_doctors($to, $phone); return; }
    bot_menu($to, $phone);
}
