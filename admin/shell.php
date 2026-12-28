<?php
// Staff panel: the frame around every screen, and the small pieces the screens share.
declare(strict_types=1);
if (!function_exists('act')) { http_response_code(404); exit; }

const HI_MONTHS = ['', 'जनवरी', 'फ़रवरी', 'मार्च', 'अप्रैल', 'मई', 'जून', 'जुलाई', 'अगस्त', 'सितंबर', 'अक्टूबर', 'नवंबर', 'दिसंबर'];
const NAV = [
    'रोज़ का काम' => ['home' => 'होम', 'appts' => 'अपॉइंटमेंट', 'leaves' => 'डॉक्टर की छुट्टी'],
    'वेबसाइट' => ['site' => 'वेबसाइट बदलें', 'doctors' => 'डॉक्टर और OPD', 'items' => 'सूचना, पैकेज, रिव्यू', 'photos' => 'फ़ोटो'],
    'WhatsApp' => ['wa' => 'WhatsApp सूचना', 'bot' => 'WhatsApp बॉट'],
    'अस्पताल' => ['stats' => 'रिपोर्ट', 'settings' => 'अस्पताल की जानकारी', 'users' => 'स्टाफ़'],
];
function ic(string $n, string $cls = ''): string { static $i = null; $i ??= require __DIR__ . '/icons.php'; return '<svg class="i ' . $cls . '" viewBox="0 0 24 24" aria-hidden="true">' . $i[$n] . '</svg>'; }
/** सोमवार, 28 दिसंबर */
function day_name(string $d, bool $year = false): string { $t = strtotime($d); return DAYS[(int)date('w', $t)] . ', ' . (int)date('j', $t) . ' ' . HI_MONTHS[(int)date('n', $t)] . ($year ? ' ' . date('Y', $t) : ''); }
function clock12(string $t): string { return date('g:i A', strtotime($t)); }
/** Grows with every booking changed in the panel, so an open screen knows it is out of date. */
function last_change(): int { return (int)q('SELECT MAX(rowid) FROM log')->fetchColumn(); }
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

function asset(string $f): string { return $f . '?v=' . substr(md5_file(__DIR__ . '/' . $f), 0, 8); }
function page(string $title, string $body, string $cur = '', string $sub = ''): never {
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
        foreach ($list as $k => $name) echo '<a href="./?p=' . $k . '"' . $here($k) . '>' . ic($k) . '<span>' . $name . '</span>' . ($k === 'appts' ? '<em class="cnt" data-count' . ($n ? '' : ' hidden') . '>' . $n . '</em>' : '') . ($k === 'site' && $wait ? '<em class="cnt" title="बदलाव वेबसाइट पर डालने बाकी हैं">बाकी</em>' : '') . '</a>';
    }
    echo '</nav><div class="who"><a href="./?p=me"' . $here('me') . '>' . ic('me') . '<span><b>' . e($me['name']) . '</b><small>' . ($owner ? 'मालिक' : 'रिसेप्शन') . ' · पासवर्ड बदलें</small></span></a><form method="post">' . act('logout') . '<button class="ibtn" title="बाहर निकलें">' . ic('out') . '<span class="sr">बाहर निकलें</span></button></form></div></aside><div class="veil" hidden></div>'
        . '<div class="stage"><header class="ptop"><button type="button" class="ibtn open" aria-label="मेन्यू" aria-expanded="false" aria-controls="pnav">' . ic('menu') . '</button><form class="quick" role="search"><input type="hidden" name="p" value="appts"><input type="hidden" name="v" value="all">' . ic('search') . '<input name="q" type="search" placeholder="मरीज़ का नाम, मोबाइल या बुकिंग नंबर" aria-label="मरीज़ खोजें" autocomplete="off"></form>'
        . '<button type="button" class="ibtn sound" aria-pressed="false" aria-label="नई बुकिंग पर आवाज़" title="नई बुकिंग पर आवाज़">' . ic('sound', 'ear') . ic('mute', 'deaf') . '</button><button type="button" class="ibtn shade" aria-label="हल्का या गहरा रंग" title="हल्का या गहरा रंग">' . ic('moon', 'm') . ic('sun', 's') . '</button><a class="ibtn" href="./?p=appts&amp;v=new" aria-label="नए अपॉइंटमेंट" title="नए अपॉइंटमेंट">' . ic('bell') . '<em class="cnt" data-count' . ($n ? '' : ' hidden') . '>' . $n . '</em></a></header>'
        . '<main class="pmain" id="main">' . $note . '<div class="ttl"><h1>' . e($title) . '</h1>' . ($sub !== '' ? '<p>' . $sub . '</p>' : '') . '</div>' . $body . '</main></div>'
        . '<nav class="pdock" aria-label="रोज़ के काम"><a href="./?p=home"' . $here('home') . '>' . ic('home') . 'होम</a><a href="./?p=appts"' . $here('appts') . '>' . ic('appts') . 'अपॉइंटमेंट<em class="cnt" data-count' . ($n ? '' : ' hidden') . '>' . $n . '</em></a><a class="add" href="./?p=new"><span>' . ic('plus') . '</span>जोड़ें</a><a href="./?p=leaves"' . $here('leaves') . '>' . ic('leaves') . 'छुट्टी</a><button type="button" class="open" aria-controls="pnav" aria-expanded="false">' . ic('menu') . 'मेन्यू</button></nav>'
        . '<dialog class="sure"><p></p><div><button type="button" class="btn line sm no">नहीं</button><button type="button" class="btn main sm yes">हाँ</button></div></dialog>' . $foot;
    exit;
}
