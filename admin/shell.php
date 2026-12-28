<?php
// Staff panel: the frame around every screen, and the small pieces the screens share.
declare(strict_types=1);
if (!function_exists('act')) { http_response_code(404); exit; }

const HI_MONTHS = ['', 'जनवरी', 'फ़रवरी', 'मार्च', 'अप्रैल', 'मई', 'जून', 'जुलाई', 'अगस्त', 'सितंबर', 'अक्टूबर', 'नवंबर', 'दिसंबर'];
const DAY2 = ['र', 'सो', 'मं', 'बु', 'गु', 'शु', 'श'];
const NAV = [
    'रोज़ का काम' => ['home' => 'होम', 'appts' => 'अपॉइंटमेंट', 'leaves' => 'डॉक्टर की छुट्टी'],
    'वेबसाइट' => ['site' => 'वेबसाइट बदलें', 'doctors' => 'डॉक्टर और OPD', 'items' => 'सूचना, पैकेज, रिव्यू', 'photos' => 'फ़ोटो', 'tools' => 'सेहत के टूल'],
    'WhatsApp' => ['wa' => 'WhatsApp सूचना', 'bot' => 'WhatsApp बॉट'],
    'अस्पताल' => ['stats' => 'रिपोर्ट', 'feedback' => 'शिकायत और सुझाव', 'jobs' => 'नौकरी', 'settings' => 'अस्पताल की जानकारी', 'users' => 'स्टाफ़'],
];
function ic(string $n, string $cls = ''): string { static $i = null; $i ??= require __DIR__ . '/icons.php'; return '<svg class="i ' . $cls . '" viewBox="0 0 24 24" aria-hidden="true">' . $i[$n] . '</svg>'; }
/** सोमवार, 28 दिसंबर */
function day_name(string $d, bool $year = false): string { $t = strtotime($d); return DAYS[(int)date('w', $t)] . ', ' . (int)date('j', $t) . ' ' . HI_MONTHS[(int)date('n', $t)] . ($year ? ' ' . date('Y', $t) : ''); }
function clock12(string $t): string { return date('g:i A', strtotime($t)); }
/** Grows with every booking changed in the panel, so an open screen knows it is out of date. */
function last_change(): int { return (int)q('SELECT MAX(rowid) FROM log')->fetchColumn(); }
function new_applicants(): int { return (int)q("SELECT COUNT(*) FROM applicants WHERE status='new'")->fetchColumn(); }
function new_voices(): int { return (int)q("SELECT COUNT(*) FROM feedback WHERE status='new'")->fetchColumn(); }
function new_count(): int { return (int)q("SELECT COUNT(*) FROM appts WHERE status='new'")->fetchColumn(); }

/** Columns over days. $days: Y-m-d => number, oldest first. Works without scripts; the numbers are also in a table. */
function day_chart(array $days, string $what): string {
    $max = max(1, ...array_values($days)); $step = $max <= 4 ? 1 : (int)ceil($max / 4 / ($r = 10 ** max(0, strlen((string)(int)ceil($max / 4)) - 1))) * $r; $top = max($step, (int)ceil($max / $step) * $step);
    $h = '<div class="chart"><div class="grid" aria-hidden="true">'; for ($v = $top; $v >= 0; $v -= $step) $h .= '<span><i>' . number_format($v) . '</i></span>';
    $h .= '</div><div class="cols' . (count($days) > 31 ? ' thin' : '') . '">'; $n = 0; $every = count($days) > 31 ? 14 : (count($days) > 14 ? 5 : (count($days) > 7 ? 2 : 1));
    $last = count($days) - 1;
    foreach ($days as $d => $v) {
        $p = round($v / $top * 100, 2); $t = strtotime((string)$d); $say = (int)date('j', $t) . ' ' . HI_MONTHS[(int)date('n', $t)] . ': ' . number_format($v) . ' ' . $what;
        $h .= '<div class="col" tabindex="0" role="img" aria-label="' . e($say) . '"><svg aria-hidden="true">' . ($v ? '<rect x="0" y="' . (100 - $p) . '%" width="100%" height="' . ($p + 20) . '%" rx="4"/>' : '') . '</svg><small aria-hidden="true">' . (($last - $n) % $every === 0 ? date('j', $t) . '/' . date('n', $t) : '') . '</small><span class="tip" aria-hidden="true">' . e($say) . '</span></div>'; $n++;
    }
    $h .= '</div></div><details class="nums"><summary>सारी संख्याएँ देखें</summary><div class="scroll"><table class="ptable">'; foreach (array_reverse($days, true) as $d => $v) $h .= '<tr><th>' . day_name((string)$d) . '</th><td>' . number_format($v) . '</td></tr>';
    return $h . '</table></div></details>';
}
/** Rows with a bar and one number each. */
function bar_list(array $rows): string {
    if (!$rows || !max($rows)) return '<p class="empty small">इन दिनों का कोई आँकड़ा नहीं है।</p>';
    $max = max($rows); $h = '<dl class="bars">';
    foreach ($rows as $n => $v) $h .= '<div><dt>' . e($n) . '</dt><dd><svg aria-hidden="true">' . ($v ? '<rect x="-4" width="' . round($v / $max * 100, 2) . '%" height="100%" rx="4"/>' : '') . '</svg><b>' . number_format($v) . '</b></dd></div>';
    return $h . '</dl>';
}
function meter(int $v, int $of): string { return '<svg class="meter" aria-hidden="true"><rect class="bg" width="100%" height="100%" rx="4"/>' . ($v ? '<rect width="' . min(100, round($v / max(1, $of) * 100, 1)) . '%" height="100%" rx="4"/>' : '') . '</svg>'; }
function tile(string $icon, string $label, string $value, string $sub, string $href = '', string $cls = ''): string {
    $x = '<span class="tic">' . ic($icon) . '</span><span class="tla">' . $label . '</span><b>' . $value . '</b><small>' . $sub . '</small>';
    return $href !== '' ? '<a class="tile ' . $cls . '" href="' . e($href) . '">' . $x . '</a>' : '<div class="tile ' . $cls . '">' . $x . '</div>';
}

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
/** Seven days from $from: how many patients on each and how many doctors away. $off: rows of leaves. */
function week_strip(string $from, array $on, array $off, callable $href, string $cur = ''): string {
    $h = '<div class="days">'; $most = 1; for ($i = 0; $i < 7; $i++) $most = max($most, (int)($on[date('Y-m-d', strtotime("$from +$i days"))] ?? 0));
    for ($i = 0; $i < 7; $i++) {
        $x = date('Y-m-d', strtotime("$from +$i days")); $c = (int)($on[$x] ?? 0); $o = count(array_unique(array_column(array_filter($off, fn($l) => $x >= $l['d1'] && $x <= $l['d2']), 'slug'))); $now = $x === date('Y-m-d');
        $h .= '<a href="' . $href($x) . '"' . ($cur === $x ? ' aria-current="date"' : '') . ($now ? ' class="now"' : '') . '><small>' . ($now ? 'आज' : mb_substr(DAYS[(int)date('w', strtotime($x))], 0, -3)) . '</small><b>' . (int)date('j', strtotime($x)) . '</b><span>' . ($c ? "$c मरीज़" : 'ख़ाली') . '</span>' . meter($c, $most) . ($o ? '<i>' . $o . ' छुट्टी पर</i>' : '') . '</a>';
    }
    return $h . '</div>';
}
/** 28 दिसंबर */
function short_day(string $d): string { $t = strtotime($d); return (int)date('j', $t) . ' ' . HI_MONTHS[(int)date('n', $t)]; }

function card(string $title, string $body, string $side = '', string $icon = '', string $id = '', string $cls = ''): string {
    return '<section class="card2 ' . $cls . '"' . ($id !== '' ? ' id="' . $id . '"' : '') . '><div class="ch"><h2>' . ($icon !== '' ? ic($icon) : '') . $title . '</h2>' . $side . '</div>' . $body . '</section>';
}
/** A part that is only needed now and then. */
function fold(string $title, string $body, bool $open = false, string $sub = '', string $icon = '', string $id = ''): string {
    return '<details class="card2 fold"' . ($id !== '' ? ' id="' . $id . '"' : '') . ($open ? ' open' : '') . '><summary>' . ($icon !== '' ? ic($icon) : '') . '<span><b>' . $title . '</b>' . ($sub !== '' ? '<small>' . $sub . '</small>' : '') . '</span></summary><div>' . $body . '</div></details>';
}
/** How things stand, in one line. $how: ok, warn or off. */
function band(string $how, string $title, string $text = '', string $do = ''): string {
    return '<div class="stand is-' . $how . '">' . ic(['ok' => 'ok', 'warn' => 'clock', 'off' => 'alert'][$how]) . '<p><b>' . $title . '</b>' . ($text !== '' ? '<span>' . $text . '</span>' : '') . '</p>' . $do . '</div>';
}
function face(string $slug): string {
    static $pics = null; $pics ??= q("SELECT slug, photo FROM doctors WHERE photo<>''")->fetchAll(PDO::FETCH_KEY_PAIR);
    return isset($pics[$slug]) ? '<img class="face" src="../api/photo.php?f=' . e($pics[$slug]) . '" alt="">' : '<i class="face">' . ic('doctors') . '</i>';
}
/** The first letter of a name in a round spot. */
function initial(string $name): string { return '<i class="face let" aria-hidden="true">' . e(preg_match('/^\s*\X/u', $name, $m) ? mb_strtoupper(trim($m[0])) : '?') . '</i>'; }
/** A drawing of the website, such as the bone of a department. */
function pic(string $n): string { $i = content()['icons']; return '<svg class="i" viewBox="0 0 24 24" aria-hidden="true">' . ($i[$n] ?? $i['steth']) . '</svg>'; }
/** Doctors as cards of which one can be chosen. $away: slug => true for those on leave today. */
function doctor_cards(string $name, string $cur, string $any = ''): string {
    $away = array_flip(q('SELECT slug FROM leaves WHERE ? BETWEEN d1 AND d2', [date('Y-m-d')])->fetchAll(PDO::FETCH_COLUMN));
    $one = fn(string $v, string $pic, string $a, string $b) => '<label class="opt"><input type="radio" name="' . $name . '" value="' . e($v) . '"' . ($v === $cur ? ' checked' : '') . ($any === '' ? ' required' : '') . '>' . $pic . '<span><b>' . $a . '</b><small>' . $b . '</small></span></label>';
    $h = '<div class="opts" role="radiogroup" aria-label="डॉक्टर">' . ($any !== '' ? $one('', '<i class="face">' . ic('users') . '</i>', $any, 'अभी तय नहीं') : '');
    foreach (content()['doctors'] as $d) $h .= $one($d['slug'], face($d['slug']), e($d['name'][0]), isset($away[$d['slug']]) ? '<mark>आज छुट्टी पर</mark>' : e(dept_name($d['dept'])));
    return $h . '</div>';
}
/** A few choices side by side; one is on. */
function seg(string $name, array $o, string $cur, string $label): string {
    $h = '<fieldset class="seg"><legend>' . $label . '</legend><div>'; foreach ($o as $k => $v) $h .= '<label><input type="radio" name="' . $name . '" value="' . e($k) . '"' . ((string)$k === $cur ? ' checked' : '') . ' required><span>' . $v . '</span></label>';
    return $h . '</div></fieldset>';
}
/** Date and time, with the free times of the chosen doctor as buttons (admin.js). */
function when_fields(string $date, string $slot, string $hint, int $id = 0): string {
    return '<div class="twin">' . field('date', 'तारीख़', $date, '', 'date', 'required data-quick="0:आज,1:कल,2:परसों"') . field('slot', 'समय', $slot, $hint, 'time') . '</div><div class="free" data-free="' . $id . '" aria-live="polite" hidden></div>';
}
function save_bar(string $label = 'सेव करें', string $more = ''): string { return '<div class="save"><button class="btn main">' . $label . '</button>' . $more . '</div>'; }

function asset(string $f): string { return $f . '?v=' . substr(md5_file(__DIR__ . '/' . $f), 0, 8); }
/** $do: buttons beside the heading. $up: [link, name] of the page this one belongs to. */
function page(string $title, string $body, string $cur = '', string $sub = '', string $do = '', array $up = []): never {
    global $me;
    $flash = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); $undo = $flash && !empty($_SESSION['undo']['show']); if ($undo) $_SESSION['undo']['show'] = false;
    $note = $flash ? '<p class="toast' . ($flash[1] ? ' bad' : '') . '" role="status">' . ic($flash[1] ? 'alert' : 'ok') . '<span>' . e($flash[0]) . '</span></p>' : '';
    if ($undo) $note = '<div class="undo">' . $note . '<form method="post">' . act('undo') . '<button class="btn line sm">' . ic('undo') . 'वापस लें</button></form></div>';
    echo '<!DOCTYPE html><html lang="hi"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#0B4F4A"><title>' . e($title) . ' | Noble Care पैनल</title><link rel="icon" href="../images/favicon.svg"><script src="' . asset('theme.js') . '"></script><link rel="stylesheet" href="' . asset('../css/style.css') . '"><link rel="stylesheet" href="' . asset('admin.css') . '"></head>';
    $mark = '<svg viewBox="0 0 44 44" aria-hidden="true"><rect width="44" height="44" rx="12" fill="#fff"/><path d="M18 9h8v9h9v8h-9v9h-8v-9H9v-8h9z" fill="#0F766E"/></svg>';
    $foot = '<script src="' . asset('admin.js') . '" defer></script></body></html>';
    if (!$me) {
        // The hospital seen through the arch of the website
        $arch = '<path d="M0 500V206A37.4 37.4 0 0 1 17.7 141.7A36.4 36.4 0 0 1 58.1 90.7A42.8 42.8 0 0 1 121.4 48.0Q168 22 200 0Q232 22 278.6 48.0A42.8 42.8 0 0 1 341.9 90.7A36.4 36.4 0 0 1 382.3 141.7A37.4 37.4 0 0 1 400.0 206.0V500Z"/>'; $ring = fn(string $s) => '<g class="ring" transform="translate(280 640) scale(' . $s . ') translate(-200 -500)">' . $arch . '</g>';
        echo '<body class="panel door"><header><p>' . $mark . '<span><b>Noble Care Hospital</b><small>सीकर</small></span></p><svg class="gate" viewBox="0 0 560 640" preserveAspectRatio="xMidYMax meet" aria-hidden="true"><clipPath id="arch">' . $arch . '</clipPath>' . $ring('1.28') . $ring('1.14') . '<g transform="translate(80 140)" clip-path="url(#arch)"><image href="../images/hero.jpg" width="400" height="536"/></g></svg></header>'
            . '<main class="pmain"><div class="ttl"><h1>' . e($title) . '</h1>' . ($sub !== '' ? '<p>' . $sub . '</p>' : '') . '</div>' . $note . $body . '</main>' . $foot; exit;
    }
    $owner = $me['role'] === 'owner'; $n = new_count(); $wait = $owner && setting('site_draft') !== '';
    $here = fn(string $k) => $k === $cur ? ' aria-current="page"' : '';
    echo '<body class="panel" data-new="' . $n . '" data-last="' . (int)q('SELECT MAX(id) FROM appts')->fetchColumn() . '" data-log="' . last_change() . '"><a class="skip" href="#main">सीधे काम पर जाएँ</a><aside class="side-nav" id="pnav"><div class="brand">' . $mark . '<span><b>Noble Care</b><small>स्टाफ़ पैनल</small></span><button type="button" class="ibtn shut" aria-label="मेन्यू बंद करें">' . ic('x') . '</button></div><nav aria-label="पैनल">';
    foreach (NAV as $g => $list) {
        if (!$owner && $g !== 'रोज़ का काम') continue;
        echo '<h2>' . $g . '</h2>';
        foreach ($list as $k => $name) echo '<a href="./?p=' . $k . '"' . $here($k) . '>' . ic($k) . '<span>' . $name . '</span>' . ($k === 'appts' ? '<em class="cnt" data-count' . ($n ? '' : ' hidden') . '>' . $n . '</em>' : '') . (($j = ['jobs' => 'new_applicants', 'feedback' => 'new_voices'][$k] ?? null) && ($j = $j()) ? '<em class="cnt">' . $j . '</em>' : '') . ($k === 'site' && $wait ? '<em class="cnt" title="बदलाव वेबसाइट पर डालने बाकी हैं">बाकी</em>' : '') . '</a>';
    }
    echo '</nav><div class="who"><a href="./?p=me"' . $here('me') . '>' . ic('me') . '<span><b>' . e($me['name']) . '</b><small>' . ($owner ? 'मालिक' : 'रिसेप्शन') . ' · पासवर्ड बदलें</small></span></a><form method="post">' . act('logout') . '<button class="ibtn" title="बाहर निकलें">' . ic('out') . '<span class="sr">बाहर निकलें</span></button></form></div></aside><div class="veil" hidden></div>'
        . '<div class="stage"><header class="ptop"><button type="button" class="ibtn open" aria-label="मेन्यू" aria-expanded="false" aria-controls="pnav">' . ic('menu') . '</button><form class="quick" role="search"><input type="hidden" name="p" value="appts"><input type="hidden" name="v" value="all">' . ic('search') . '<input name="q" type="search" placeholder="मरीज़ का नाम, मोबाइल या बुकिंग नंबर" aria-label="मरीज़ खोजें" autocomplete="off"></form>'
        . '<button type="button" class="ibtn sound" aria-pressed="false" aria-label="नई बुकिंग पर आवाज़" title="नई बुकिंग पर आवाज़">' . ic('sound', 'ear') . ic('mute', 'deaf') . '</button><button type="button" class="ibtn shade" aria-label="हल्का या गहरा रंग" title="हल्का या गहरा रंग">' . ic('moon', 'm') . ic('sun', 's') . '</button><a class="ibtn" href="./?p=appts&amp;v=new" aria-label="नए अपॉइंटमेंट" title="नए अपॉइंटमेंट">' . ic('bell') . '<em class="cnt" data-count' . ($n ? '' : ' hidden') . '>' . $n . '</em></a></header>'
        . '<main class="pmain" id="main">' . $note . ($up ? '<p class="up"><a href="' . $up[0] . '">' . ic('back') . e($up[1]) . '</a></p>' : '') . '<div class="ttl"><div><h1>' . e($title) . '</h1>' . ($sub !== '' ? '<p>' . $sub . '</p>' : '') . '</div>' . ($do !== '' ? '<div class="doit">' . $do . '</div>' : '') . '</div>' . $body . '</main></div>'
        . '<nav class="pdock" aria-label="रोज़ के काम"><a href="./?p=home"' . $here('home') . '>' . ic('home') . 'होम</a><a href="./?p=appts"' . $here('appts') . '>' . ic('appts') . 'अपॉइंटमेंट<em class="cnt" data-count' . ($n ? '' : ' hidden') . '>' . $n . '</em></a><a class="add" href="./?p=new"><span>' . ic('plus') . '</span>जोड़ें</a><a href="./?p=leaves"' . $here('leaves') . '>' . ic('leaves') . 'छुट्टी</a><button type="button" class="open" aria-controls="pnav" aria-expanded="false">' . ic('menu') . 'मेन्यू</button></nav>'
        . '<dialog class="sure"><p></p><div><button type="button" class="btn line sm no">नहीं</button><button type="button" class="btn main sm yes">हाँ</button></div></dialog>' . $foot;
    exit;
}
