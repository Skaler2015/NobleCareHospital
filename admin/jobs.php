<?php
// Staff panel: job openings on the website and the applications for them. For the owner only.
declare(strict_types=1);
if (!isset($me) || $me['role'] !== 'owner') { http_response_code(404); exit; }

const APPL = ['new' => 'नया', 'call' => 'बुलाया', 'hired' => 'चुन लिया', 'no' => 'नहीं चुना'];

function job_action(string $do, int $id): never {
    if ($do === 'job') {
        $back = 'p=job' . ($id ? '&id=' . $id : ''); $until = str('until', 10); $posts = str('posts', 3);
        $_SESSION['halfjob'] = $_POST;
        if (str('title_hi', 150) === '') go($back, 'पद का नाम हिंदी में लिखें।', true);
        if ($posts !== '' && !preg_match('/^[1-9]\d{0,2}$/', $posts)) go($back, 'कितने लोग चाहिए, यह अंकों में लिखें।', true);
        if ($until !== '' && !is_date($until)) go($back, 'आख़िरी तारीख़ ठीक से भरें।', true);
        if (job_word('kind', str('kind', 6)) === '') go($back, 'काम का तरीका चुनें।', true);
        $more = json_encode(['posts' => $posts, 'kind' => str('kind', 6), 'need' => job_word('need', str('need', 2)) === '' ? '' : str('need', 2), 'qual_hi' => str('qual_hi', 150), 'qual_en' => str('qual_en', 150)], JSON_UNESCAPED_UNICODE);
        $v = [str('title_hi', 150), str('title_en', 150), str('body_hi', 3000), str('body_en', 3000), str('extra', 60), $until, $more];
        if ($id && !q("SELECT 1 FROM items WHERE id=? AND type='job'", [$id])->fetchColumn()) go('p=jobs', 'यह पद पहले ही हट चुका है।', true);
        if ($id) q('UPDATE items SET title_hi=?, title_en=?, body_hi=?, body_en=?, extra=?, until=?, more=? WHERE id=?', [...$v, $id]);
        else q("INSERT INTO items(type,title_hi,title_en,body_hi,body_en,extra,until,more,created) VALUES('job',?,?,?,?,?,?,?,?)", [...$v, date('Y-m-d')]);
        unset($_SESSION['halfjob']); audit('नौकरी का पद ' . ($id ? 'बदला: ' : 'निकाला: ') . $v[0]);
        go('p=jobs', $until !== '' && $until < date('Y-m-d') ? 'सेव हो गया। आख़िरी तारीख़ निकल चुकी है, इसलिए यह वेबसाइट पर नहीं दिखेगा।' : 'सेव हो गया। वेबसाइट पर एक-दो मिनट में दिखेगा।');
    }
    if ($do === 'jobdel') { q("DELETE FROM items WHERE id=? AND type='job'", [$id]); audit('नौकरी का पद हटाया'); go('p=jobs', 'पद हट गया। उस पर आए आवेदन बने रहेंगे।'); }
    $a = q('SELECT * FROM applicants WHERE id=?', [$id])->fetch(); $s = str('status', 6); $back = 'p=jobs&' . http_build_query(array_filter(['v' => str('v', 6), 'post' => str('post', 12)]));
    if (!$a) go($back);
    if ($do === 'appldel') { drop_cv($a['cv']); q('DELETE FROM applicants WHERE id=?', [$id]); audit('नौकरी का एक आवेदन हटाया'); go($back, 'आवेदन हट गया।'); }
    if (isset(APPL[$s])) { q('UPDATE applicants SET status=? WHERE id=?', [$s, $id]); audit('नौकरी का आवेदन, ' . $a['name'] . ': ' . APPL[$s]); }
    go($back, $a['name'] . ': ' . (APPL[$s] ?? ''));
}

function job_page(string $p): never {
    global $get;
    if ($p === 'cv') {
        $a = q('SELECT * FROM applicants WHERE id=?', [(int)$get('id')])->fetch(); $f = $a ? cv_path($a['cv']) : '';
        if ($f === '') go('p=jobs', 'यह बायोडाटा नहीं मिला।', true);
        // A visitor made this file, so it is only ever handed over as a download
        $pdf = str_ends_with($f, '.pdf');
        header('Content-Type: ' . ($pdf ? 'application/pdf' : 'image/jpeg')); header('Content-Length: ' . filesize($f));
        header("Content-Disposition: attachment; filename=\"cv-{$a['id']}." . ($pdf ? 'pdf' : 'jpg') . "\"; filename*=UTF-8''" . rawurlencode(preg_replace('/[^\p{L}\p{M}\p{N} ]+/u', '', $a['name']) . ($pdf ? '.pdf' : '.jpg')));
        readfile($f); exit;
    }
    $hidden = in_array('jobs', content()['hide'], true) ? band('warn', 'नौकरी के पेज अभी छिपे हैं', 'वेबसाइट पर पद नहीं दिखेंगे और आवेदन नहीं आएँगे।', '<a class="btn line sm" href="./?p=sitehide">फिर दिखाएँ</a>') : '';
    if ($p === 'job') {
        $x = $get('id') !== '' ? (q("SELECT * FROM items WHERE id=? AND type='job'", [(int)$get('id')])->fetch() ?: go('p=jobs')) : ['id' => 0, 'title_hi' => '', 'title_en' => '', 'body_hi' => '', 'body_en' => '', 'extra' => '', 'until' => '', 'more' => ''];
        $x += (json_decode($x['more'], true) ?: []) + ['posts' => '', 'kind' => 'full', 'need' => '', 'qual_hi' => '', 'qual_en' => ''];
        $typed = $_SESSION['halfjob'] ?? null; unset($_SESSION['halfjob']);
        if ($typed && (int)($typed['id'] ?? 0) === (int)$x['id']) foreach ($x as $k => $v) if ($k !== 'id' && is_string($typed[$k] ?? null)) $x[$k] = $typed[$k];
        $words = base_content()['jobs']; $pick = array_column($words['need'], 1, 0);
        $f = '<form method="post" class="stack">' . act('job') . '<input type="hidden" name="id" value="' . $x['id'] . '">'
            . card('पद', '<div class="stack"><div class="twin">' . field('title_hi', 'पद का नाम (हिंदी)', $x['title_hi'], 'जैसे स्टाफ़ नर्स, लैब टेक्नीशियन, रिसेप्शनिस्ट', 'text', 'required maxlength="150"') . field('title_en', 'पद का नाम (English)', $x['title_en'], 'ख़ाली छोड़ने पर हिंदी वाला दिखेगा', 'text', 'maxlength="150"') . '</div>' . seg('kind', array_column($words['kind'], 1, 0), $x['kind'], 'काम का तरीका') . '<div class="twin">' . field('posts', 'कितने लोग चाहिए', $x['posts'], 'ज़रूरी नहीं', 'number', 'min="1" max="999" inputmode="numeric"') . field('until', 'आवेदन की आख़िरी तारीख़', $x['until'], 'इसके बाद पद वेबसाइट से अपने आप हट जाएगा', 'date') . '</div></div>', '', 'jobs')
            . card('कैसा व्यक्ति चाहिए', '<div class="stack"><div class="twin">' . field('qual_hi', 'योग्यता (हिंदी)', $x['qual_hi'], 'जैसे GNM या B.Sc. नर्सिंग', 'text', 'maxlength="150"') . field('qual_en', 'योग्यता (English)', $x['qual_en'], 'ख़ाली छोड़ने पर हिंदी वाली दिखेगी', 'text', 'maxlength="150"')
                . '<div class="f"><label for="need">अनुभव</label><select id="need" name="need">' . options($pick, $x['need']) . '</select></div>' . field('extra', 'वेतन', $x['extra'], 'ज़रूरी नहीं। जैसे ₹15,000 से ₹18,000 महीना', 'text', 'maxlength="60"') . area('body_hi', 'काम की जानकारी (हिंदी)', $x['body_hi'], 'ड्यूटी का समय, काम और सुविधा') . area('body_en', 'काम की जानकारी (English)', $x['body_en']) . '</div></div>', '', 'me')
            . save_bar($x['id'] ? 'सेव करें' : 'वेबसाइट पर डालें') . '</form>';
        page($x['id'] ? $x['title_hi'] : 'नया पद निकालें', $hidden . $f, 'jobs', $x['id'] ? 'नौकरी का पद' : 'सेव करते ही यह वेबसाइट के नौकरी पेज पर दिखेगा', '', ['./?p=jobs', 'नौकरी']);
    }
    // ---- openings and applications ----
    $jobs = q("SELECT i.*, (SELECT COUNT(*) FROM applicants a WHERE a.item=i.id) n FROM items i WHERE type='job' ORDER BY id DESC")->fetchAll(); $today = date('Y-m-d');
    $v = isset(APPL[$get('v')]) || $get('v') === 'all' ? $get('v') : 'new'; $post = ctype_digit($get('post')) ? (int)$get('post') : null;
    $c = q('SELECT status, COUNT(*) FROM applicants' . ($post === null ? '' : ' WHERE item=' . $post) . ' GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
    $keep = $post === null ? '' : '&amp;post=' . $post;
    $h = $hidden . '<div class="topline"><nav class="tabs" aria-label="कौन-से आवेदन">';
    foreach (['new' => 'नए', 'call' => 'बुलाए हुए', 'hired' => 'चुने हुए', 'no' => 'नहीं चुने', 'all' => 'सभी'] as $k => $w) $h .= '<a href="./?p=jobs&amp;v=' . $k . $keep . '"' . ($k === $v ? ' aria-current="page"' : '') . '>' . $w . ' <em>' . ($k === 'all' ? array_sum($c) : $c[$k] ?? 0) . '</em></a>';
    $h .= '</nav></div>';
    $w = []; $args = []; if ($v !== 'all') { $w[] = 'status=?'; $args[] = $v; } if ($post !== null) { $w[] = 'item=?'; $args[] = $post; }
    $rows = q('SELECT * FROM applicants' . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY id DESC LIMIT 300', $args)->fetchAll();
    $list = '';
    foreach ($rows as $a) {
        $in = '<input type="hidden" name="id" value="' . $a['id'] . '"><input type="hidden" name="v" value="' . e($v) . '"><input type="hidden" name="post" value="' . $post . '">';
        $btn = fn(string $s, string $label, string $cls = 'line') => '<form method="post">' . act('appl') . $in . '<input type="hidden" name="status" value="' . $s . '"><button class="btn sm ' . $cls . '">' . $label . '</button></form>';
        $job = $a['job'] !== '' ? $a['job'] : 'कोई भी सही पद';
        $say = $a['lang'] === 'en' ? "Hello {$a['name']}, this is Noble Care Hospital, Sikar. You applied to us for a job. " : "नमस्ते {$a['name']} जी, Noble Care Hospital, सीकर से। आपने हमारे यहाँ " . ($a['job'] !== '' ? "\"{$a['job']}\" पद" : 'नौकरी') . ' के लिए आवेदन किया था। ';
        $list .= '<li class="apl s-' . ['new' => 'new', 'call' => 'confirmed', 'hired' => 'done', 'no' => 'noshow'][$a['status']] . '">' . initial($a['name']) . '<div><h3>' . e($a['name']) . ' <span class="tag">' . APPL[$a['status']] . '</span></h3><p><b>' . e($job) . '</b></p><p class="dim"><a href="tel:+91' . e($a['phone']) . '">' . e($a['phone']) . '</a>' . ($a['place'] !== '' ? ' · ' . e($a['place']) : '') . ' · ' . date('d-m, g:i A', strtotime($a['created'])) . '</p>'
            . '<p class="chips"><span class="chip">' . e($a['qual']) . '</span><span class="chip">' . e(job_word('have', $a['exp'])) . '</span></p>' . ($a['note'] !== '' ? '<p class="own">' . nl2br(e($a['note'])) . '</p>' : '') . '</div><div class="side">'
            . ($a['status'] === 'new' ? $btn('call', 'बुलाया', 'main') . $btn('no', 'नहीं चुना') : ($a['status'] === 'call' ? $btn('hired', 'चुन लिया', 'main') . $btn('no', 'नहीं चुना') : $btn('new', 'फिर नए में रखें')))
            . ($a['cv'] !== '' ? '<a class="btn line sm" href="./?p=cv&amp;id=' . $a['id'] . '">' . ic('download') . 'बायोडाटा<span class="sr">, ' . e($a['name']) . '</span></a>' : '<small>बायोडाटा नहीं लगाया</small>')
            . '<a class="btn line sm" target="_blank" rel="noopener" href="https://wa.me/91' . e($a['phone']) . '?text=' . rawurlencode($say) . '">' . ic('bot') . 'WhatsApp<span class="sr">, ' . e($a['name']) . '</span></a><form method="post" data-confirm="यह आवेदन और इसका बायोडाटा हमेशा के लिए हटाएँ?">' . act('appldel') . $in . '<button class="link red">हटाएँ</button></form></div></li>';
    }
    $open = '';
    foreach ($jobs as $j) {
        $past = $j['until'] !== '' && $j['until'] < $today; $m = json_decode($j['more'], true) ?: [];
        $open .= '<li' . ($past ? ' class="gone"' : '') . '><span><b>' . e($j['title_hi']) . '</b> <span class="tag' . ($past ? ' mute' : '') . '">' . ($past ? 'बंद' : 'चालू') . '</span><br><small>' . e(implode(' · ', array_filter([($m['posts'] ?? '') !== '' ? $m['posts'] . ' पद' : '', job_word('kind', $m['kind'] ?? ''), $j['until'] !== '' ? dmy($j['until']) . ' तक' : '']))) . '</small></span><span class="side">'
            . ($j['n'] ? '<a class="btn line sm" href="./?p=jobs&amp;v=all&amp;post=' . $j['id'] . '">' . $j['n'] . ' आवेदन</a>' : '<small>आवेदन नहीं आया</small>') . '<a class="btn line sm" href="./?p=job&amp;id=' . $j['id'] . '">बदलें<span class="sr">: ' . e($j['title_hi']) . '</span></a><form method="post" data-confirm="यह पद वेबसाइट से हटाएँ? आए हुए आवेदन बने रहेंगे।">' . act('jobdel') . '<input type="hidden" name="id" value="' . $j['id'] . '"><button class="link red">हटाएँ</button></form></span></li>';
    }
    $which = $post === null ? '' : (string)(array_column($jobs, 'title_hi', 'id')[$post] ?? '');
    $h .= '<div class="work">' . card('आवेदन' . ($which !== '' ? ': ' . e($which) : ''), $list !== '' ? '<ul class="plist apls">' . $list . '</ul>' : '<div class="empty">' . ic('jobs') . '<p>' . ($v === 'new' ? 'कोई नया आवेदन नहीं है।' : 'यहाँ कोई आवेदन नहीं है।') . '</p></div>', $post !== null ? '<a href="./?p=jobs">सभी पदों के देखें</a>' : '', 'users')
        . '<div class="stack">' . card('वेबसाइट पर पद', $open !== '' ? '<ul class="plist people">' . $open . '</ul>' : '<div class="empty"><p>अभी कोई पद नहीं निकाला है। वेबसाइट पर लोग फिर भी अपनी जानकारी भेज सकते हैं।</p></div>', '<a href="../careers.html" target="_blank" rel="noopener">पेज देखें</a>', 'jobs') . '<p class="dim">आवेदन और बायोडाटा सिर्फ़ मालिक वाले लॉगिन में दिखते हैं और 180 दिन बाद अपने आप हट जाते हैं।</p></div></div>';
    page('नौकरी', $h, 'jobs', 'यहाँ से पद निकालें और आए हुए आवेदन देखें', '<a class="btn main sm" href="./?p=job">' . ic('plus') . 'नया पद निकालें</a>');
}
