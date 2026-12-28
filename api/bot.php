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
/** The language of this chat: hi, en, or '' while the patient has not chosen. */
function bot_lang(?string $set = null): string { static $l = ''; if ($set !== null) $l = in_array($set, ['hi', 'en'], true) ? $set : ''; return $l; }
function bot_l(): int { return bot_lang() === 'en' ? 1 : 0; }
/** One text in the patient's language; in both while the language is not known. */
function bot_t(string $hi, string $en): string { return ['hi' => $hi, 'en' => $en, '' => "$hi\n\n$en"][bot_lang()]; }
function bot_date(string $d): string { $t = strtotime($d); return bot_l() ? date('j F', $t) : date('j', $t) . ' ' . MONTHS[(int)date('n', $t) - 1]; }
function bot_day(string $d): string { $t = strtotime($d); return (bot_l() ? date('l', $t) : DAYS[(int)date('w', $t)]) . ', ' . bot_date($d); }
function bot_time(string $t): string { $h = (int)substr($t, 0, 2); return bot_l() ? date('g:i A', strtotime($t)) : ($h < 12 ? 'सुबह' : ($h < 16 ? 'दोपहर' : ($h < 20 ? 'शाम' : 'रात'))) . ' ' . (($h % 12) ?: 12) . ':' . substr($t, 3); }
function bot_who(string $slug): string { return any_doctor($slug)['name'][bot_l()] ?? bot_t('अस्पताल बताएगा', 'The hospital will advise'); }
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
function bot_keep(string $phone, string $step, array $d): void { q('INSERT INTO wa_chat(phone,step,data,at) VALUES(?,?,?,?) ON CONFLICT(phone) DO UPDATE SET step=excluded.step, data=excluded.data, at=excluded.at', [$phone, $step, json_encode(['lang' => bot_lang()] + $d, JSON_UNESCAPED_UNICODE), time()]); }
/** Forgets the booking; only the chosen language stays, for the rest of the hour. */
function bot_drop(string $phone): void { if (bot_lang() === '') q('DELETE FROM wa_chat WHERE phone=?', [$phone]); else bot_keep($phone, '', []); }

// ---- screens ----
/** The first screen of every chat. */
function bot_language(string $to, string $phone, string $first = ''): void {
    q('DELETE FROM wa_chat WHERE phone=?', [$phone]);
    bot_buttons($to, ($first !== '' ? $first . "\n\n" : '') . "नमस्ते, *Noble Care Hospital, सीकर* में आपका स्वागत है।\nWelcome to *Noble Care Hospital, Sikar*.\n\nअपनी भाषा चुनें।\nPlease choose your language.\n\n*इमरजेंसी / Emergency (24×7):* " . h_phone(), ['l:hi' => 'हिंदी', 'l:en' => 'English']);
}
function bot_menu(string $to, string $phone, string $first = ''): void {
    bot_drop($phone);
    bot_buttons($to, ($first !== '' ? $first . "\n\n" : '') . bot_t("यहाँ से आप अपॉइंटमेंट ले सकते हैं। यहाँ जवाब अपने आप आते हैं, इलाज की सलाह नहीं मिलती।\n\n*इमरजेंसी (24×7):* " . h_phone() . " पर कॉल करें।\n\nFor English, type \"English\".", "You can book an appointment here. Replies are automatic and do not give medical advice.\n\n*Emergency (24×7):* call " . h_phone() . ".\n\nहिंदी के लिए \"हिंदी\" लिखें।"),
        ['book' => bot_t('अपॉइंटमेंट लें', 'Book appointment'), 'mine' => bot_t('मेरी बुकिंग देखें', 'My bookings'), 'talk' => bot_t('अस्पताल से बात करें', 'Contact hospital')]);
}
function bot_contact(string $to): void {
    $opd = setting(bot_l() ? 'opd_en' : 'opd_hi');
    bot_text($to, "*Noble Care Hospital*\n" . bot_t(h_place() . ', सीकर', h_place(1) . ', Sikar') . "\n\n*" . bot_t('फ़ोन', 'Phone') . ':* ' . h_phone() . "\n*WhatsApp:* https://wa.me/91" . h_whatsapp() . ($opd !== '' ? "\n*OPD:* $opd" : '') . "\n*" . bot_t('इमरजेंसी', 'Emergency') . ":* 24×7\n\n" . bot_t('अपॉइंटमेंट के लिए "मेनू" लिखें।', 'To book an appointment, type "menu".'));
}
function bot_mine(string $to, string $phone): void {
    $rows = q("SELECT ref,doctor,date,slot,status FROM appts WHERE phone=? AND (date>=? OR (date='' AND created>=?)) ORDER BY date='', date, slot LIMIT 5", [$phone, date('Y-m-d'), date('Y-m-d', strtotime('-7 days'))])->fetchAll();
    if (!$rows) { bot_buttons($to, bot_t('इस WhatsApp नंबर से आगे का कोई अपॉइंटमेंट नहीं मिला। किसी दूसरे नंबर से बुक किया हो तो ' . h_phone() . ' पर पूछें।', 'No upcoming appointment was found for this WhatsApp number. If you booked with another number, call ' . h_phone() . '.'), ['book' => bot_t('अपॉइंटमेंट लें', 'Book appointment'), 'talk' => bot_t('अस्पताल से बात करें', 'Contact hospital')]); return; }
    $say = ['new' => bot_t('अस्पताल की पुष्टि बाकी है', 'Waiting for the hospital to confirm'), 'confirmed' => bot_t('पक्का है', 'Confirmed'), 'done' => bot_t('दिखा दिया', 'Visit done'), 'noshow' => bot_t('इस समय आप नहीं आए', 'Missed'), 'cancelled' => bot_t('रद्द हो गया है', 'Cancelled')];
    bot_text($to, '*' . bot_t('आपकी बुकिंग', 'Your bookings') . "*\n\n" . implode("\n\n", array_map(fn($a) => '*' . $a['ref'] . "*\n" . ($a['doctor'] !== '' ? bot_who($a['doctor']) : bot_t('डॉक्टर अस्पताल बताएगा', 'The hospital will advise which doctor')) . "\n" . ($a['date'] ? bot_day($a['date']) : bot_t('तारीख़ तय नहीं', 'Date not fixed')) . ($a['slot'] ? ', ' . bot_time($a['slot']) : '') . "\n" . $say[$a['status']], $rows)) . "\n\n" . bot_t('बदलने या रद्द करने के लिए ' . h_phone() . ' पर कॉल करें।', 'To change or cancel, call ' . h_phone() . '.'));
}
/** The departments that have a doctor, in the website's order. */
function bot_dept_list(): array { return array_values(array_intersect(array_keys(content()['depts']), array_merge(array_column(content()['doctors'], 'dept'), array_column(content()['doctors'], 'also')))); }
function bot_depts(string $to, string $phone, string $first = ''): void {
    if (!booking_on()) { bot_drop($phone); bot_text($to, bot_t('ऑनलाइन बुकिंग अभी बंद है। अपॉइंटमेंट के लिए ' . h_phone() . ' पर कॉल करें।', 'Online booking is closed at the moment. Please call ' . h_phone() . ' for an appointment.')); return; }
    bot_keep($phone, 'dept', []);
    $rows = array_map(fn($s) => ['p:' . $s, dept_name($s, bot_l())], array_slice(bot_dept_list(), 0, 9));
    $rows[] = ['p:any', bot_t('पता नहीं, सलाह चाहिए', 'Not sure, please advise'), bot_t('अस्पताल बताएगा कि किस डॉक्टर को दिखाएँ', 'The hospital will tell you which doctor to see')];
    bot_list($to, ($first !== '' ? $first . "\n\n" : '') . bot_t('किस विभाग में दिखाना है?', 'Which department do you want to visit?'), bot_t('विभाग चुनें', 'Choose department'), $rows);
}
/** Only the doctors of the chosen department. */
function bot_doctors(string $to, string $phone, string $dept, string $first = ''): void {
    if (!booking_on() || !in_array($dept, bot_dept_list(), true)) { bot_depts($to, $phone); return; }
    bot_keep($phone, 'doctor', ['dept' => $dept]);
    $rows = array_map(fn($d) => ['d:' . $d['slug'], $d['name'][bot_l()], $d['speciality'][bot_l()]], array_slice(array_values(array_filter(content()['doctors'], fn($d) => in_dept($d, $dept))), 0, 9));
    $rows[] = ['book', bot_t('दूसरा विभाग चुनें', 'Other departments')];
    bot_list($to, ($first !== '' ? $first . "\n\n" : '') . '*' . dept_name($dept, bot_l()) . "*\n" . bot_t('किस डॉक्टर को दिखाना है?', 'Which doctor do you want to see?'), bot_t('डॉक्टर चुनें', 'Choose doctor'), $rows);
}
/** Up to 9 days with room from $from on, and the day the next page starts at. */
function bot_days(string $slug, string $from): array {
    $out = []; $end = date('Y-m-d', strtotime('+60 days'));
    for ($day = max($from, date('Y-m-d', date('G') >= 20 ? strtotime('tomorrow') : time())); $day <= $end; $day = date('Y-m-d', strtotime("$day +1 day"))) {
        $s = $slug === '' ? ['state' => 'unknown', 'slots' => []] : slots($slug, $day);
        if ($s['state'] !== 'unknown' && !$s['slots']) continue;
        if (count($out) === 9) return [$out, $day];
        $near = $day === date('Y-m-d') ? bot_t('आज', 'Today') : ($day === date('Y-m-d', strtotime('tomorrow')) ? bot_t('कल', 'Tomorrow') : '');
        $out[] = ['t:' . $day, bot_day($day), implode(', ', array_filter([$near, $s['slots'] ? count($s['slots']) . bot_t(' समय ख़ाली', count($s['slots']) === 1 ? ' time free' : ' times free') : '']))];
    }
    return [$out, ''];
}
function bot_dates(string $to, string $phone, array $d, string $from = '', string $first = ''): void {
    [$rows, $next] = bot_days($d['doctor'], $from);
    $who = doctor($d['doctor'])['name'][bot_l()] ?? '';
    if (!$rows) { bot_depts($to, $phone, bot_t(($who ?: 'अस्पताल') . ' के लिए अभी ऑनलाइन कोई दिन ख़ाली नहीं है। ' . h_phone() . ' पर पूछें या दोबारा चुनें।', 'No day is free online for ' . ($who ?: 'the hospital') . ' right now. Call ' . h_phone() . ' or choose again.')); return; }
    bot_keep($phone, 'date', ['doctor' => $d['doctor'], 'dept' => $d['dept'] ?? '']);
    if ($next !== '') $rows[] = ['t+:' . $next, bot_t('और आगे की तारीख़ें', 'Later dates')];
    $off = $who === '' ? [] : q('SELECT d1,d2 FROM leaves WHERE slug=? AND d2>=? AND d1<=? ORDER BY d1 LIMIT 3', [$d['doctor'], date('Y-m-d'), date('Y-m-d', strtotime('+14 days'))])->fetchAll();
    $away = implode("\n", array_map(function ($l) use ($who) {
        [$a, $b] = [bot_date($l['d1']), bot_date($l['d2'])];
        return $a === $b ? bot_t("$who $a को छुट्टी पर हैं।", "$who is on leave on $a.") : bot_t("$who $a से $b तक छुट्टी पर हैं।", "$who is on leave from $a to $b.");
    }, $off));
    bot_list($to, ($first !== '' ? $first . "\n\n" : '') . ($away !== '' ? $away . "\n\n" : '') . ($who !== '' ? "*$who*\n" : '') . bot_t('किस दिन आना है?', 'Which day do you want to come?'), bot_t('तारीख़ चुनें', 'Choose date'), $rows);
}
function bot_slots(string $to, string $phone, array $d, string $from = '', string $first = ''): void {
    $s = $d['doctor'] === '' ? ['state' => 'unknown', 'slots' => []] : slots($d['doctor'], $d['date']);
    if ($s['state'] === 'unknown') { bot_ask_name($to, $phone, ['slot' => ''] + $d); return; }
    if (!$s['slots']) { bot_dates($to, $phone, $d, '', bot_t('इस दिन अब कोई समय ख़ाली नहीं है। दूसरी तारीख़ चुनें।', 'No time is left on this day. Please choose another date.')); return; }
    $left = array_values(array_filter($s['slots'], fn($t) => $t >= $from)) ?: $s['slots'];
    $rows = array_map(fn($t) => ['s:' . $t, bot_time($t)], array_slice($left, 0, 9));
    if (count($left) > 9) $rows[] = ['s+:' . $left[9], bot_t('और बाद के समय', 'Later times')];
    bot_keep($phone, 'slot', ['doctor' => $d['doctor'], 'dept' => $d['dept'] ?? '', 'date' => $d['date']]);
    bot_list($to, ($first !== '' ? $first . "\n\n" : '') . '*' . bot_day($d['date']) . "*\n" . bot_t('किस समय आना है?', 'What time do you want to come?'), bot_t('समय चुनें', 'Choose time'), $rows);
}
function bot_ask_name(string $to, string $phone, array $d, string $first = ''): void {
    bot_keep($phone, 'name', $d);
    bot_text($to, ($first !== '' ? $first . "\n\n" : '') . bot_t('मरीज़ का पूरा नाम लिखकर भेजें।', "Please type the patient's full name."));
}
function bot_sign(array $d): string { return substr(hash('sha256', json_encode([$d['doctor'], $d['date'], $d['slot'], $d['name']])), 0, 12); }
function bot_confirm(string $to, string $phone, array $d): void {
    bot_keep($phone, 'confirm', $d);
    $dept = dept_name(booked_dept(doctor($d['doctor']), $d['dept'] ?? ''), bot_l());
    bot_buttons($to, '*' . bot_t('एक बार देख लें', 'Please check once') . "*\n\n*" . bot_t('मरीज़', 'Patient') . ":* {$d['name']}\n" . ($dept !== '' ? '*' . bot_t('विभाग', 'Department') . ":* $dept\n" : '') . '*' . bot_t('डॉक्टर', 'Doctor') . ':* ' . bot_who($d['doctor']) . "\n*" . bot_t('तारीख़', 'Date') . ':* ' . bot_day($d['date']) . "\n*" . bot_t('समय', 'Time') . ':* ' . ($d['slot'] ? bot_time($d['slot']) : bot_t('अस्पताल बताएगा', 'The hospital will tell you')) . "\n*" . bot_t('मोबाइल', 'Mobile') . ":* $phone\n\n" . bot_t("\"सहमत हूँ\" दबाने पर यह जानकारी अस्पताल सेव करेगा और डॉक्टर को भेजेगा।\nप्राइवेसी पॉलिसी: https://noblecarehospital.com/privacy.html", "When you press \"Agree\", the hospital will save these details and send them to the doctor.\nPrivacy policy: https://noblecarehospital.com/en/privacy.html"),
        ['ok:' . bot_sign($d) => bot_t('सहमत हूँ, बुक करें', 'Agree and book'), 'book' => bot_t('बदलें', 'Change'), 'stop' => bot_t('रहने दें', 'Do not book')]);
}
function bot_book(string $to, string $phone, array $d, bool $test): void {
    if (!booking_on()) { bot_depts($to, $phone); return; }
    if ((int)q("SELECT COUNT(*) FROM appts WHERE phone=? AND created>=? AND status IN ('new','confirmed')", [$phone, date('Y-m-d H:i:s', time() - 86400)])->fetchColumn() >= 4 || !allow('book-day', 400, 86400)) {
        bot_drop($phone); bot_text($to, bot_t('इस नंबर से आज और बुकिंग नहीं हो सकती। ' . h_phone() . ' पर कॉल करें।', 'No more bookings can be made from this number today. Please call ' . h_phone() . '.')); return;
    }
    $a = ['name' => $d['name'], 'phone' => $phone, 'dept' => booked_dept(doctor($d['doctor']), $d['dept'] ?? ''), 'doctor' => $d['doctor'], 'date' => $d['date'], 'slot' => $d['slot'], 'note' => $test ? '[WhatsApp बॉट की जाँच]' : '[WhatsApp से बुकिंग]', 'lang' => bot_lang()];
    purge();
    $r = book($a);
    if (($r['error'] ?? '') === 'slot') { bot_slots($to, $phone, $d, '', bot_t('यह समय अभी-अभी भर गया। दूसरा समय चुनें।', 'This time was just taken. Please choose another.')); return; }
    if (isset($r['error'])) { bot_dates($to, $phone, $d, '', bot_t('इस दिन डॉक्टर नहीं मिलेंगे। दूसरी तारीख़ चुनें।', 'The doctor is not available on this day. Please choose another date.')); return; }
    bot_drop($phone);
    $ok = $r['status'] === 'confirmed';
    bot_text($to, '*' . ($ok ? bot_t('आपका अपॉइंटमेंट पक्का हो गया', 'Your appointment is confirmed') : bot_t('अनुरोध अस्पताल पहुँच गया', 'Your request has reached the hospital')) . "*\n\n*" . bot_t('बुकिंग नंबर', 'Booking number') . ":* {$r['ref']}\n*" . bot_t('डॉक्टर', 'Doctor') . ':* ' . bot_who($a['doctor']) . "\n*" . bot_t('तारीख़', 'Date') . ':* ' . bot_day($a['date']) . ($r['slot'] ? "\n*" . bot_t('समय', 'Time') . ':* ' . bot_time($r['slot']) : '') . "\n\n" . ($ok ? ($r['slot'] ? '' : bot_t('डॉक्टर के बैठने का समय आने से पहले ' . h_phone() . ' पर पूछ लें।', 'Please call ' . h_phone() . ' before you come to ask the doctor\'s hours.') . "\n") . bot_t('पुराने पर्चे और रिपोर्ट साथ लाएँ। न आ सकें तो ' . h_phone() . ' पर बता दें।', 'Please bring old prescriptions and reports. If you cannot come, tell us on ' . h_phone() . '.') : bot_t("अस्पताल फ़ोन या WhatsApp पर पुष्टि करेगा, तभी अपॉइंटमेंट पक्का मानें।\nपुराने पर्चे और रिपोर्ट साथ लाएँ।", "The appointment is fixed only after the hospital confirms it by phone or WhatsApp.\nPlease bring old prescriptions and reports.")));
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
    bot_lang('');
    if ($phone === '') { bot_text($to, bot_t('यहाँ से बुकिंग सिर्फ़ भारत के मोबाइल नंबर से हो सकती है। कृपया +91 1572 271272 पर कॉल करें।', 'Booking here works only with an Indian mobile number. Please call +91 1572 271272.')); return; }

    bot_note('मैसेज आया और बॉट ने उसे पढ़ा।', $to);
    [$step, $d] = bot_state($phone); bot_lang($d['lang'] ?? '');
    $tap = ''; $text = '';
    if ($type === 'interactive') $tap = (string)($m['interactive']['button_reply']['id'] ?? $m['interactive']['list_reply']['id'] ?? '');
    elseif ($type === 'text') $text = mb_substr(trim((string)($m['text']['body'] ?? '')), 0, 500);
    elseif ($type === 'button') $text = (string)($m['button']['text'] ?? '');
    $n = bot_norm($text);
    $hello = (bool)preg_match('/^[^\p{L}\p{N}]*(h+i+|hy+|he+y+|hel+o+|hlo+|menu|start|0|good (morning|afternoon|evening|night)|gm|namaste|namaskar|ram ram|jai shri ram|मेनू|मेन्यू|नमस्ते|नमस्कार|प्रणाम|राम राम|जय श्री राम|हाय|हेलो|हैलो|गुड (मॉर्निंग|इवनिंग))([^\p{L}\p{N}]+(sir|ji|mam|maam|madam|doctor|dr|bhai|sa|there|सर|जी|मैडम|मैम|डॉक्टर|साहब|भाई|सा))*[^\p{L}\p{N}]*$/u', $n);

    $menu = (bool)preg_match('/^[^\p{L}\p{N}]*(menu|start|0|मेनू|मेन्यू)[^\p{L}\p{N}]*$/u', $n);
    $speak = $tap === 'l:hi' || preg_match('/^(hindi|हिंदी|हिन्दी)$/u', $n) ? 'hi' : ($tap === 'l:en' || preg_match('/^(english|angrezi|इंग्लिश|अंग्रेजी)$/u', $n) ? 'en' : '');

    // A doctor or the reception answering "ok" to a notice is not a patient
    if ($mode === 'on' && $tap === '' && $step === '' && !$hello && ($phone === hospital_wa() || q('SELECT 1 FROM doctors WHERE wa=?', [$phone])->fetchColumn())) return;

    if ($text !== '' && preg_match('/इमरजेंसी|इमर्जेंसी|emergency|एक्सीडेंट|एक्सिडेंट|accident|दुर्घटना|बेहोश|unconscious|(सीने|छाती) (में|मे) (तेज )?दर्द|chest pain|heart attack|हार्ट अटैक|दिल का दौरा|सांस नही|सांस नहीं|सांस लेने (में|मे)|खून (बह|नही रुक|नहीं रुक)|जहर|सांप|snake|लकवा|(can ?not|can.?t|not) breath|bleeding|poison|snake ?bite|paralysis/u', $n)) {
        bot_drop($phone);
        bot_text($to, bot_t("*इमरजेंसी हो तो यहाँ इंतज़ार न करें, अभी कॉल करें।*\n\n*अस्पताल (24×7):* " . h_phone() . "\n*सरकारी एम्बुलेंस:* 108\n*आपातकालीन सेवा:* 112\n\nसामान्य अपॉइंटमेंट के लिए \"मेनू\" लिखें।", "*In an emergency do not wait here, call now.*\n\n*Hospital (24×7):* " . h_phone() . "\n*Government ambulance:* 108\n*Emergency services:* 112\n\nFor a normal appointment, type \"menu\"."));
        return;
    }
    if ($tap === '' && $text === '') { bot_text($to, bot_t("यहाँ सिर्फ़ लिखे हुए मैसेज पढ़े जाते हैं। फ़ोटो, रिपोर्ट या आवाज़ वाला मैसेज अस्पताल को यहाँ भेजें: https://wa.me/91" . h_whatsapp() . "\n\nअपॉइंटमेंट के लिए \"मेनू\" लिखें।", "Only typed messages are read here. Send photos, reports or voice messages to the hospital here: https://wa.me/91" . h_whatsapp() . "\n\nTo book an appointment, type \"menu\".")); return; }
    if ($speak !== '') { bot_lang($speak); bot_menu($to, $phone); return; }
    // The language comes first, whatever the patient wrote or pressed
    if (bot_lang() === '') { bot_language($to, $phone, $tap === '' || in_array($tap, ['book', 'mine', 'talk'], true) ? '' : "यह बटन पुराना हो गया है, इससे कुछ बुक नहीं हुआ।\nThis button has expired. Nothing was booked."); return; }
    if ($menu) { bot_menu($to, $phone); return; }
    if ($hello) { bot_language($to, $phone); return; }

    if ($tap === 'book') { bot_depts($to, $phone); return; }
    if ($tap === 'mine') { bot_mine($to, $phone); return; }
    if ($tap === 'talk') { bot_contact($to); return; }
    if ($tap === 'stop' || ($text !== '' && preg_match('/^(रद्द|रद्द करें|cancel|stop|रहने दें|बंद)$/u', $n))) { bot_menu($to, $phone, $step !== '' ? bot_t('ठीक है, कुछ बुक नहीं हुआ।', 'All right, nothing was booked.') : bot_t('पहले की बुकिंग बदलने या रद्द करने के लिए ' . h_phone() . ' पर कॉल करें।', 'To change or cancel an earlier booking, call ' . h_phone() . '.')); return; }
    if ($tap !== '') {
        [$k, $v] = explode(':', $tap, 2) + ['', ''];
        if ($k === 'p' && $v === 'any') { bot_dates($to, $phone, ['doctor' => '']); return; }
        if ($k === 'p' && in_array($v, bot_dept_list(), true)) { bot_doctors($to, $phone, $v); return; }
        if ($k === 'd' && doctor($v)) { bot_dates($to, $phone, ['doctor' => $v, 'dept' => $d['dept'] ?? '']); return; }
        if (isset($d['doctor']) && ($k === 't' || $k === 't+') && is_date($v)) {
            if ($k === 't+') { bot_dates($to, $phone, $d, $v); return; }
            if ($v < date('Y-m-d') || $v > date('Y-m-d', strtotime('+60 days'))) { bot_dates($to, $phone, $d); return; }
            bot_slots($to, $phone, ['doctor' => $d['doctor'], 'dept' => $d['dept'] ?? '', 'date' => $v]); return;
        }
        if (isset($d['date']) && ($k === 's' || $k === 's+') && is_time($v)) {
            if ($k === 's+') { bot_slots($to, $phone, $d, $v); return; }
            if (!in_array($v, slots($d['doctor'], $d['date'])['slots'], true)) { bot_slots($to, $phone, $d, '', bot_t('यह समय अब ख़ाली नहीं है। दूसरा समय चुनें।', 'This time is no longer free. Please choose another.')); return; }
            bot_ask_name($to, $phone, ['doctor' => $d['doctor'], 'dept' => $d['dept'] ?? '', 'date' => $d['date'], 'slot' => $v]); return;
        }
        if ($k === 'ok' && $step === 'confirm' && hash_equals(bot_sign($d), $v)) { bot_book($to, $phone, $d, $mode === 'test'); return; }
        // A button from an older message
        if ($step === 'confirm') { bot_confirm($to, $phone, $d); return; }
        bot_menu($to, $phone, bot_t('यह बटन पुराना हो गया है। यहाँ से दोबारा शुरू करें।', 'This button has expired. Please start again here.')); return;
    }
    if ($step === 'name') {
        $name = trim(preg_replace('/\s+/u', ' ', $text));
        if (!preg_match("/^[\\p{L}\\p{M}\\x{200C}\\x{200D} .'-]{2,60}$/u", $name) || preg_match_all('/\p{L}/u', $name) < 2) { bot_ask_name($to, $phone, $d, bot_t('नाम में सिर्फ़ अक्षर लिखें, जैसे रमेश कुमार।', 'Please use letters only, for example Ramesh Kumar.')); return; }
        bot_confirm($to, $phone, ['name' => $name] + $d); return;
    }
    if ($step === 'confirm') { bot_confirm($to, $phone, $d); return; }
    $pick = bot_t('कृपया नीचे की सूची से चुनें।', 'Please choose from the list below.');
    if ($step === 'dept') { bot_depts($to, $phone, $pick); return; }
    if ($step === 'doctor') { bot_doctors($to, $phone, $d['dept'] ?? '', $pick); return; }
    if ($step === 'date') { bot_dates($to, $phone, $d, '', $pick); return; }
    if ($step === 'slot') { bot_slots($to, $phone, $d, '', $pick); return; }
    if (preg_match('/appoint|apoint|अपॉइंट|अपाइंट|अपॉइन्ट|अपोइंट|बुक कर|नंबर लगा|\bbook\b/u', $n)) { bot_depts($to, $phone); return; }
    bot_menu($to, $phone);
}
