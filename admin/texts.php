<?php
// Staff panel: questions, schemes, health articles and hidden parts of the website.
// Saved, previewed and published together with the changes in site.php, which loads this file.
declare(strict_types=1);
if (!isset($me) || $me['role'] !== 'owner') { http_response_code(404); exit; }

const PART_NAMES = [
    'today' => ['आज के OPD डॉक्टर', 'होम पेज पर आज बैठने वाले डॉक्टरों की सूची'], 'admission' => ['भर्ती की जानकारी', 'काग़ज़, कमरे, मिलने का समय और छुट्टी का पेज'], 'feedback' => ['शिकायत और सुझाव', 'वेबसाइट से संदेश भेजने का पेज'],
    'gallery' => ['अस्पताल की तस्वीरें', 'होम पेज पर फ़ोटो गैलरी'], 'reviews' => ['मरीज़ क्या कहते हैं', 'होम पेज पर रिव्यू वाला हिस्सा'],
    'schemes' => ['योजनाएँ', 'योजनाओं के पेज और होम पेज पर इनका हिस्सा'], 'packages' => ['हेल्थ पैकेज', 'पैकेज और नियमित जाँच का पेज'], 'blog' => ['हेल्थ ब्लॉग', 'सेहत के सारे लेख'],
    'faq' => ['सवाल-जवाब', 'आम सवालों का पेज'], 'tools' => ['सेहत के टूल', 'सारे टूल एक साथ। एक-एक टूल "सेहत के टूल" से चालू या बंद होता है'], 'notices' => ['सूचना और हेल्थ कैंप', 'सूचनाओं का पेज और होम पेज पर सूचना की पट्टी'], 'jobs' => ['नौकरी', 'ख़ाली पद और आवेदन के पेज'], 'about' => ['अस्पताल का परिचय', 'परिचय का पेज और निदेशक का संदेश'],
];
const POST_ICONS = ['steth' => 'स्टेथोस्कोप (कोई भी विषय)', 'heart' => 'दिल', 'baby' => 'माँ और बच्चा', 'bone' => 'हड्डी', 'pill' => 'दवा और खानपान', 'physio' => 'कसरत', 'lab' => 'जाँच', 'sun' => 'गर्मी और मौसम', 'alert' => 'सावधानी'];
const SAVED = 'सेव हो गया। अब "पहले देखें" दबाकर देखें, फिर वेबसाइट पर डालें।';
const RICH_HINT = 'नई बात नई लाइन में लिखें। शीर्षक या सूची के लिए लाइन पर जाकर ऊपर का बटन दबाएँ।';

/** Numbers and the address inside a text are kept as {tel}, {wa}, {mail} and {place}, so they change by themselves with the contact details. */
function text_words(array $c, int $l): array { $h = $c['hospital']; return ['{tel}' => $h['phone'], '{wa}' => $h['wa'], '{mail}' => $h['email'], '{place}' => $h['place'][$l]]; }
function text_show(string $s, array $c, int $l = 0): string { return strtr($s, text_words($c, $l)); }
function text_keep(string $typed, string $was, array $c, int $l): string { return $typed === text_show($was, $c, $l) ? $was : strtr($typed, array_flip(text_words($c, $l))); }
/** A pair of texts from the form. $was: the pair on file. */
function text_pair(string $k, int $max, array $was, array $c, bool $one = true): array {
    $o = []; foreach (['hi', 'en'] as $n => $l) { $v = str("{$k}_$l", $max); $o[] = text_keep($one ? trim(preg_replace('/\s+/u', ' ', $v)) : $v, $was[$n] ?? '', $c, $n); }
    return $o;
}
function all_questions(array $c): array { $o = []; foreach ($c['faqs'] as $g) foreach ($g['items'] as $i) $o[$i['id']] = $i + ['group' => $g['id'], 'locked' => $g['locked']]; return $o; }

function text_action(string $do, string $slug): void {
    $ch = site_changes('draft'); $c = draft_content(); $built = base_content(); $live = site_changes('live');
    $id = static fn(string $k) => preg_match('/^[a-z0-9-]{1,60}$/', $k) ? $k : '';
    $slug = $id($slug);
    // Out of the website, and back. A new one that was never published is simply forgotten.
    $out = function (string $kind) use (&$ch, $slug, $live): void { if (!empty($ch[$kind][$slug]['new']) && !isset($live[$kind][$slug])) unset($ch[$kind][$slug]); else $ch[$kind][$slug]['gone'] = true; keep_draft($ch); };
    $in = function (string $kind) use (&$ch, $slug): void { unset($ch[$kind][$slug]['gone']); keep_draft($ch); };

    if ($do === 'sitefaq') {
        $all = all_questions($c); $old = $slug !== '' ? $all[$slug] ?? null : null; $back = 'p=sitefaq' . ($slug !== '' ? '&slug=' . $slug : '');
        if ($slug !== '' && (!$old || $old['locked'])) go('p=sitefaqs');
        $new = ['q' => text_pair('q', 200, $old['q'] ?? [], $c), 'a' => text_pair('a', 1500, $old['a'] ?? [], $c)];
        if ($new['q'][0] === '' || $new['a'][0] === '') retry($back, 'सवाल और जवाब हिंदी में लिखें।');
        if (($new['q'][1] === '') !== ($new['a'][1] === '')) retry($back, 'English में सवाल और जवाब दोनों लिखें या दोनों ख़ाली छोड़ें।');
        if ($slug === '') {
            $open = array_column(array_filter($c['faqs'], fn($g) => !$g['locked']), 'id'); $g = str('group', 20);
            if (!in_array($g, $open, true)) retry($back, 'सवाल किस हिस्से में दिखे, यह चुनें।');
            $ch['faqs'][bin2hex(random_bytes(4))] = ['new' => true, 'group' => $g] + $new;
        } else {
            $was = all_questions(merge_content($built, []))[$slug] ?? null;
            $ch['faqs'][$slug] = $was ? differs($new, $was) : $new + $ch['faqs'][$slug];
        }
        keep_draft($ch); go('p=sitefaqs', SAVED);
    }
    if ($do === 'sitefaqgone') { $i = all_questions($c)[$slug] ?? null; if (!$i || $i['locked']) go('p=sitefaqs'); $out('faqs'); go('p=sitefaqs', 'यह सवाल तब हटेगा जब आप "वेबसाइट पर डालें" दबाएँगे।'); }
    if ($do === 'sitefaqback') { $in('faqs'); go('p=sitefaqs', 'सवाल वापस आ गया।'); }

    if ($do === 'sitescheme') {
        $old = array_column($c['schemes'], null, 'slug')[$slug] ?? null; $back = 'p=sitescheme' . ($slug !== '' ? '&slug=' . $slug : '');
        if ($slug !== '' && !$old) go('p=siteschemes');
        $new = ['name' => text_pair('name', 60, $old['name'] ?? [], $c), 'full' => text_pair('full', 160, $old['full'] ?? [], $c), 'who' => text_pair('who', 400, $old['who'] ?? [], $c)];
        foreach (['name' => 'नाम', 'full' => 'पूरा नाम', 'who' => 'किसके लिए'] as $k => $n) if ($new[$k][0] === '' || $new[$k][1] === '') retry($back, "\"$n\" हिंदी और English दोनों में लिखें।");
        $hi = lines('docs_hi'); $en = lines('docs_en');
        if (count($hi) !== count($en)) retry($back, 'काग़ज़ हिंदी में ' . count($hi) . ' लाइनों में हैं और English में ' . count($en) . ' में। दोनों में बराबर लाइनें रखें।');
        if (!$hi || count($hi) > 12) retry($back, 'काग़ज़ों की सूची में 1 से 12 लाइनें रखें।');
        $new['docs'] = array_map(null, $hi, $en);
        if ($slug === '') {
            $slug = web_name($new['name'][1], array_merge(array_column($built['schemes'], 'slug'), array_keys($ch['schemes'] ?? []), array_keys($live['schemes'] ?? [])));
            if ($slug === '') retry($back, 'English नाम अंग्रेज़ी अक्षरों में लिखें।');
        }
        $was = array_column($built['schemes'], null, 'slug')[$slug] ?? null;
        $ch['schemes'][$slug] = $was ? differs($new, $was) : ['new' => true] + $new;
        keep_draft($ch); go('p=siteschemes', $old ? SAVED : 'योजना जुड़ गई। वेबसाइट पर डालते ही यह "अभी मान्य" सूची में चालू हो जाएगी।');
    }
    if ($do === 'siteschemegone') {
        if (empty($ch['schemes'][$slug]['new'])) go('p=siteschemes', 'यह योजना हटती नहीं। "अस्पताल की जानकारी" में इसका टिक हटा दें, तो वेबसाइट पर नहीं दिखेगी।', true);
        unset($ch['schemes'][$slug]); keep_draft($ch); go('p=siteschemes', 'योजना हटा दी। वेबसाइट से तब हटेगी जब आप "वेबसाइट पर डालें" दबाएँगे।');
    }

    if ($do === 'sitepost') {
        $old = array_column($c['posts'], null, 'slug')[$slug] ?? null; $back = 'p=sitepost' . ($slug !== '' ? '&slug=' . $slug : '');
        if ($slug !== '' && !$old) go('p=siteposts');
        $new = ['title' => text_pair('title', 120, $old['title'] ?? [], $c), 'desc' => text_pair('desc', 220, $old['desc'] ?? [], $c), 'tag' => text_pair('tag', 40, $old['tag'] ?? [], $c), 'body' => text_pair('body', 12000, $old['body'] ?? [], $c, false)];
        $en = array_filter(array_column($new, 1), fn($v) => $v !== '');
        foreach (['title' => 'शीर्षक', 'desc' => 'छोटा परिचय', 'tag' => 'विषय', 'body' => 'लेख'] as $k => $n) {
            if ($new[$k][0] === '') retry($back, "\"$n\" हिंदी में लिखें।");
            if ($en && $new[$k][1] === '') retry($back, "\"$n\" English में भी लिखें, या English के सारे ख़ाने ख़ाली छोड़ दें।");
        }
        $new += ['dept' => isset($c['depts'][str('dept', 60)]) ? str('dept', 60) : '', 'icon' => isset(POST_ICONS[str('icon', 20)]) ? str('icon', 20) : 'steth'];
        if ($slug === '') {
            // The address is in English letters; without an English title it is numbered by date
            $slug = web_name($new['title'][1] !== '' ? $new['title'][1] : 'lekh-' . date('Y-m-d'), array_merge(array_column($built['posts'], 'slug'), array_keys($ch['posts'] ?? []), array_keys($live['posts'] ?? [])));
            if ($slug === '') retry($back, 'English शीर्षक अंग्रेज़ी अक्षरों में लिखें।');
        }
        $was = array_column($built['posts'], null, 'slug')[$slug] ?? null;
        $ch['posts'][$slug] = $was ? differs($new, $was) : ['new' => true] + $new;
        keep_draft($ch); go('p=siteposts', SAVED);
    }
    if ($do === 'sitepostgone') { if (!in_array($slug, array_column($c['posts'], 'slug'), true)) go('p=siteposts'); $out('posts'); go('p=siteposts', 'यह लेख तब हटेगा जब आप "वेबसाइट पर डालें" दबाएँगे।'); }
    if ($do === 'sitepostback') { $in('posts'); go('p=siteposts', 'लेख वापस आ गया।'); }

    if ($do === 'sitehide') {
        $show = is_array($_POST['show'] ?? null) ? $_POST['show'] : [];
        $ch['hide'] = array_values(array_filter(array_keys(PART_NAMES), fn($k) => !in_array($k, $show, true)));
        keep_draft($ch); go('p=sitehide', SAVED);
    }
}

/** What changed in these texts between two states, in words. */
function text_diff(array $a, array $b): array {
    $o = [];
    foreach (['schemes' => ['योजना', 'जुड़ी', 'बदली', 'हटी', fn($x) => $x['name'][0]], 'posts' => ['लेख', 'जुड़ा', 'बदला', 'हटा', fn($x) => $x['title'][0]]] as $k => [$n, $new, $mod, $del, $name]) {
        $A = array_column($a[$k], null, 'slug'); $B = array_column($b[$k], null, 'slug');
        foreach ($B as $s => $x) if (!isset($A[$s])) $o[] = "$n $new: " . $name($x); elseif ($A[$s] != $x) $o[] = "$n $mod: " . $name($x);
        foreach (array_diff_key($A, $B) as $x) $o[] = "$n $del: " . $name($x);
    }
    $A = all_questions($a); $B = all_questions($b);
    foreach ($B as $s => $x) if (!isset($A[$s])) $o[] = 'सवाल जुड़ा: ' . $x['q'][0]; elseif ($A[$s] != $x) $o[] = 'सवाल बदला: ' . $x['q'][0];
    foreach (array_diff_key($A, $B) as $x) $o[] = 'सवाल हटा: ' . $x['q'][0];
    foreach (PART_NAMES as $k => $n) { $was = in_array($k, $a['hide'], true); $now = in_array($k, $b['hide'], true); if ($was !== $now) $o[] = ($now ? 'छिपेगा: ' : 'फिर दिखेगा: ') . $n[0]; }
    return $o;
}

function text_page(string $p, string $slug): void {
    if (!in_array($p, ['sitefaqs', 'sitefaq', 'siteschemes', 'sitescheme', 'siteposts', 'sitepost', 'sitehide'], true)) return;
    $c = draft_content(); $live = content(); $old = $_SESSION['old'] ?? []; unset($_SESSION['old']);
    $f = fn(string $k, string $v) => $old[$k] ?? text_show($v, $c, str_ends_with($k, '_en') ? 1 : 0);
    $id = '<input type="hidden" name="slug" value="' . e($slug) . '">'; $row = fn(string $a, string $b) => '<div class="twin">' . $a . $b . '</div>';
    $pair = fn(string $k, string $label, array $v, int $max, string $hint = '', bool $need = true) => $row(field($k . '_hi', "$label (हिंदी)", $f($k . '_hi', $v[0]), $hint, 'text', "required maxlength=\"$max\""), field($k . '_en', "$label (English)", $f($k . '_en', $v[1]), '', 'text', ($need ? 'required ' : '') . "maxlength=\"$max\""));
    $small = fn(string $do, string $s, string $label, string $ask = '') => '<form method="post"' . ($ask ? ' data-confirm="' . e($ask) . '"' : '') . '>' . act($do) . '<input type="hidden" name="slug" value="' . e($s) . '"><button class="link' . ($ask ? ' red' : '') . '">' . $label . '</button></form>';
    $up = ['./?p=site', 'वेबसाइट बदलें']; $gone = fn(array $l, string $do, string $title, callable $name) => $l ? fold($title, '<ul class="plist">' . implode('', array_map(fn($x) => '<li><span>' . e($name($x)) . '</span>' . $small($do, $x['id'] ?? $x['slug'], 'वापस रखें') . '</li>', $l)) . '</ul>', true, count($l) . ' यहाँ रखे हैं', 'history') : '';
    $off = fn(string $part) => in_array($part, $c['hide'], true) ? band('warn', 'यह हिस्सा अभी छिपा है', 'मरीज़ों को नहीं दिखेगा।', '<a class="btn line sm" href="./?p=sitehide">फिर दिखाएँ</a>') : '';

    if ($p === 'sitefaqs') {
        $h = pending_box($c, 'faq.html') . $off('faq') . '<div class="sift" hidden><input type="search" placeholder="सवाल खोजें" aria-label="सवाल खोजें" data-sift="#qs li"><p class="found" hidden>इस शब्द वाला कोई सवाल नहीं है।</p></div><div class="stack" id="qs">'; $was = all_questions($live);
        foreach ($c['faqs'] as $g) {
            $l = $g['locked'] ? '<p><small>इमरजेंसी की सलाह यहाँ से नहीं बदलती, उसे डॉक्टर से जँचवाकर ही बदला जाता है।</small></p>' : ''; $l .= '<ul class="plist">';
            foreach ($g['items'] as $i) $l .= '<li><span><b>' . e($i['q'][0]) . '</b>' . (isset($was[$i['id']]) ? '' : ' <span class="tag">नया</span>') . '<br><small>' . e(mb_strimwidth(text_show($i['a'][0], $c), 0, 130, '…')) . ($i['q'][1] === '' ? ' · सिर्फ़ हिंदी में' : '') . '</small></span>' . ($g['locked'] ? '' : '<a class="btn line sm" href="./?p=sitefaq&amp;slug=' . e($i['id']) . '">बदलें</a>') . '</li>';
            $h .= card(e($g['title'][0]), $l . ($g['items'] ? '' : '<li class="none">इस हिस्से में कोई सवाल नहीं है।</li>') . '</ul>', '<span class="tag">' . count($g['items']) . '</span>', $g['locked'] ? 'lock' : 'bot');
        }
        page('आम सवाल', $h . $gone($c['faqsGone'], 'sitefaqback', 'हटाए हुए सवाल', fn($x) => $x['q'][0]) . '</div>', 'site', 'सवाल-जवाब वाले पेज पर दिखते हैं', '<a class="btn main sm" href="./?p=sitefaq">' . ic('plus') . 'नया सवाल जोड़ें</a>', $up);
    }
    if ($p === 'sitefaq') {
        $i = $slug !== '' ? all_questions($c)[$slug] ?? go('p=sitefaqs') : ['q' => ['', ''], 'a' => ['', ''], 'locked' => false];
        if ($i['locked']) go('p=sitefaqs', 'इमरजेंसी की सलाह यहाँ से नहीं बदलती।', true);
        $auto = str_contains(implode($i['a']), '{doc') || str_contains(implode($i['a']), '{dep') ? '{…} वाले शब्द न बदलें, वहाँ डॉक्टर या विभाग के नाम अपने आप आते हैं।' : 'इलाज या दवा की सलाह हो तो डॉक्टर से जँचवाकर लिखें।';
        $h = '<form method="post" class="card2 stack">' . act('sitefaq') . $id;
        if ($slug === '') $h .= '<div class="f"><label for="group">किस हिस्से में</label><select id="group" name="group" required>' . options(['' => 'चुनें'] + array_column(array_map(fn($g) => ['i' => $g['id'], 't' => $g['title'][0]], array_filter($c['faqs'], fn($g) => !$g['locked'])), 't', 'i'), $old['group'] ?? '') . '</select></div>';
        $h .= $pair('q', 'सवाल', $i['q'], 200, 'जैसे क्या अस्पताल में पार्किंग है?', false) . $row(area('a_hi', 'जवाब (हिंदी)', $f('a_hi', $i['a'][0]), $auto, 'required maxlength="1500"'), area('a_en', 'जवाब (English)', $f('a_en', $i['a'][1]), 'English के दोनों ख़ाने ख़ाली छोड़ें तो सवाल सिर्फ़ हिंदी पेज पर आएगा।', 'maxlength="1500"'))
            . save_bar() . '</form>' . ($slug !== '' ? $small('sitefaqgone', $slug, 'यह सवाल हटाएँ', 'यह सवाल वेबसाइट से हटाना है?') : '');
        page($slug !== '' ? 'सवाल बदलें' : 'नया सवाल', $h, 'site', '', '', ['./?p=sitefaqs', 'आम सवाल']);
    }

    if ($p === 'siteschemes') {
        $on = array_column(active_schemes($c), 'slug'); $was = array_column($live['schemes'], 'slug');
        $h = pending_box($c, 'schemes.html') . $off('schemes') . '<section class="card2"><ul class="plist people">';
        foreach ($c['schemes'] as $s) $h .= '<li><i class="face">' . ic(in_array($s['slug'], $on, true) ? 'ok' : 'x') . '</i><span><b>' . e($s['name'][0]) . '</b> <span class="tag' . (in_array($s['slug'], $on, true) ? '' : ' mute') . '">' . (!in_array($s['slug'], $was, true) ? 'नई' : (in_array($s['slug'], $on, true) ? 'चालू' : 'बंद')) . '</span><br><small>' . e($s['full'][0]) . '</small></span><a class="btn line sm" href="./?p=sitescheme&amp;slug=' . e($s['slug']) . '">बदलें</a></li>';
        page('योजनाएँ', $h . '</ul></section>', 'site', 'मरीज़ों को सिर्फ़ चालू योजनाएँ दिखती हैं, और हर चालू योजना का अपना पेज बनता है', '<a class="btn main sm" href="./?p=sitescheme">' . ic('plus') . 'नई योजना जोड़ें</a><a class="btn line sm" href="./?p=settings#schemes">चालू या बंद करें</a>', $up);
    }
    if ($p === 'sitescheme') {
        $s = $slug !== '' ? array_column($c['schemes'], null, 'slug')[$slug] ?? go('p=siteschemes') : ['name' => ['', ''], 'full' => ['', ''], 'who' => ['', ''], 'docs' => [], 'new' => true];
        $h = ($slug === '' ? '<p class="note"><span>वही योजना जोड़ें जिसकी मान्यता अस्पताल के पास अभी है। मरीज़ इसी भरोसे पर आते हैं।</span></p>' : '') . '<form method="post" class="card2 stack">' . act('sitescheme') . $id . $pair('name', 'छोटा नाम', $s['name'], 60, 'जैसे RGHS') . $pair('full', 'पूरा नाम', $s['full'], 160) . $pair('who', 'किसके लिए', $s['who'], 400, 'जैसे राज्य सरकार के कर्मचारी और उनके आश्रित')
            . $row(area('docs_hi', 'ज़रूरी काग़ज़ (हिंदी)', $f('docs_hi', implode("\n", array_column($s['docs'], 0))), 'हर काग़ज़ नई लाइन में', 'required'), area('docs_en', 'ज़रूरी काग़ज़ (English)', $f('docs_en', implode("\n", array_column($s['docs'], 1))), 'उतनी ही लाइनें, उसी क्रम में', 'required'))
            . save_bar() . '</form>' . ($slug !== '' && !empty($s['new']) ? $small('siteschemegone', $slug, 'यह योजना हटाएँ', $s['name'][0] . ' हटानी है?') : '');
        page($slug !== '' ? $s['name'][0] : 'नई योजना जोड़ें', $h, 'site', '', '', ['./?p=siteschemes', 'योजनाएँ']);
    }

    if ($p === 'siteposts') {
        $was = array_column($live['posts'], 'slug');
        $h = pending_box($c, 'blog.html') . $off('blog') . '<div class="stack"><section class="card2"><ul class="mini">';
        foreach ($c['posts'] as $b) $h .= '<li><a href="./?p=sitepost&amp;slug=' . e($b['slug']) . '"><i class="face">' . pic($b['icon']) . '</i><span><b>' . e($b['title'][0]) . '</b>' . (in_array($b['slug'], $was, true) ? '' : ' <span class="tag">नया</span>') . '<small>' . e($b['tag'][0]) . ($b['en'] ? '' : ' · सिर्फ़ हिंदी में') . '</small></span>' . ic('edit') . '</a></li>';
        page('हेल्थ ब्लॉग', $h . ($c['posts'] ? '' : '<li class="none">अभी कोई लेख नहीं है।</li>') . '</ul></section>' . $gone($c['postsGone'], 'sitepostback', 'हटाए हुए लेख', fn($x) => $x['title'][0]) . '</div>', 'site', 'नया लेख सूची में सबसे ऊपर आता है', '<a class="btn main sm" href="./?p=sitepost">' . ic('plus') . 'नया लेख लिखें</a>', $up);
    }
    if ($p === 'sitepost') {
        $b = $slug !== '' ? array_column($c['posts'], null, 'slug')[$slug] ?? go('p=siteposts') : ['title' => ['', ''], 'desc' => ['', ''], 'tag' => ['', ''], 'body' => ['', ''], 'dept' => '', 'icon' => 'steth'];
        $h = '<p class="note"><span>सेहत की सलाह डॉक्टर से जँचवाकर ही डालें। हर लेख के नीचे "यह सामान्य जानकारी है" अपने आप लिखा आता है। English के सारे ख़ाने ख़ाली छोड़ें तो लेख सिर्फ़ हिंदी वेबसाइट पर आएगा।' . (str_contains($b['body'][0], '![') ? ' लेख में ![ से शुरू होने वाली लाइन एक फ़ोटो है। फ़ोटो हटानी हो तो पूरी लाइन मिटाएँ।' : '') . '</span></p><form method="post" class="card2 stack">' . act('sitepost') . $id
            . $pair('title', 'शीर्षक', $b['title'], 120, 'जैसे सर्दी में जोड़ों का दर्द कैसे कम करें', false) . $pair('desc', 'छोटा परिचय', $b['desc'], 220, 'एक या दो लाइन, सूची में शीर्षक के नीचे', false) . $pair('tag', 'विषय', $b['tag'], 40, 'जैसे हड्डी और जोड़', false)
            . $row(area('body_hi', 'लेख (हिंदी)', $f('body_hi', $b['body'][0]), RICH_HINT, 'required data-rich rows="16" maxlength="12000"'), area('body_en', 'लेख (English)', $f('body_en', $b['body'][1]), '', 'data-rich rows="16" maxlength="12000"'))
            . $row('<div class="f"><label for="dept">किस विभाग से जुड़ा है</label><select id="dept" name="dept">' . options(['' => 'किसी से नहीं'] + array_map(fn($n) => $n[0], $c['depts']), $old['dept'] ?? $b['dept']) . '</select></div>', '<div class="f"><label for="icon">चित्र</label><select id="icon" name="icon">' . options(POST_ICONS, $old['icon'] ?? $b['icon']) . '</select></div>')
            . save_bar() . '</form>' . ($slug !== '' ? $small('sitepostgone', $slug, 'यह लेख हटाएँ', 'यह लेख वेबसाइट से हटाना है?') : '');
        page($slug !== '' ? 'लेख बदलें' : 'नया लेख', $h, 'site', '', '', ['./?p=siteposts', 'हेल्थ ब्लॉग']);
    }

    if ($p === 'sitehide') {
        $h = pending_box($c) . '<form method="post" class="stack">' . act('sitehide') . '<div class="work even">';
        foreach (['pages' => ['पूरे पेज', 'items'], 'home' => ['होम पेज के हिस्से', 'home']] as $g => [$t, $i]) {
            $l = ''; foreach (SITE_PARTS_KEYS[$g] as $k) $l .= '<label class="chk sw"><input type="checkbox" name="show[]" value="' . $k . '"' . (in_array($k, $c['hide'], true) ? '' : ' checked') . '><span><b>' . PART_NAMES[$k][0] . '</b><small>' . PART_NAMES[$k][1] . '</small></span></label>';
            $h .= card($t, '<div class="stack">' . $l . '</div>', '', $i);
        }
        page('हिस्से दिखाना और छिपाना', $h . '</div>' . save_bar() . '</form><p class="gap"><small>इमरजेंसी, फ़ोन, डॉक्टर, विभाग, अपॉइंटमेंट और प्राइवेसी वाले हिस्से नहीं छिपते, क्योंकि मरीज़ को इनकी हमेशा ज़रूरत होती है।</small></p>', 'site', 'बंद करने पर वह पेज, उसके लिंक और खोज से भी हट जाता है। लिखा हुआ मिटता नहीं, चालू करते ही वापस आ जाता है।', '', $up);
    }
}
