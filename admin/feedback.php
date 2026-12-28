<?php
// Staff panel: complaints and suggestions from the website. For the owner only.
declare(strict_types=1);
if (!isset($me) || $me['role'] !== 'owner') { http_response_code(404); exit; }

const VOICE = ['new' => 'नया', 'work' => 'देख रहे हैं', 'done' => 'पूरा हुआ'];

function voice_action(string $do, int $id): never {
    $a = q('SELECT * FROM feedback WHERE id=?', [$id])->fetch(); $s = str('status', 6); $back = 'p=feedback' . (isset(VOICE[str('v', 6)]) || str('v', 6) === 'all' ? '&v=' . str('v', 6) : '');
    if (!$a) go($back);
    if ($do === 'voicedel') { q('DELETE FROM feedback WHERE id=?', [$id]); audit('वेबसाइट से आया एक संदेश हटाया'); go($back, 'संदेश हट गया।'); }
    if (isset(VOICE[$s])) { q('UPDATE feedback SET status=? WHERE id=?', [$s, $id]); audit(voice_word('kind', $a['kind']) . ' नंबर ' . $id . ': ' . VOICE[$s]); go($back, 'सेव हो गया: ' . VOICE[$s]); }
    go($back);
}

function voice_page(): never {
    global $get;
    $v = isset(VOICE[$get('v')]) || $get('v') === 'all' ? $get('v') : 'new';
    $c = q('SELECT status, COUNT(*) FROM feedback GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
    $h = in_array('feedback', content()['hide'], true) ? band('warn', 'शिकायत और सुझाव का पेज अभी छिपा है', 'वेबसाइट से नए संदेश नहीं आएँगे।', '<a class="btn line sm" href="./?p=sitehide">फिर दिखाएँ</a>') : '';
    $h .= '<div class="topline"><nav class="tabs" aria-label="कौन-से संदेश">';
    foreach (['new' => 'नए', 'work' => 'देख रहे हैं', 'done' => 'पूरे हुए', 'all' => 'सभी'] as $k => $w) $h .= '<a href="./?p=feedback&amp;v=' . $k . '"' . ($k === $v ? ' aria-current="page"' : '') . '>' . $w . ' <em>' . ($k === 'all' ? array_sum($c) : $c[$k] ?? 0) . '</em></a>';
    $h .= '</nav></div>'; $list = '';
    foreach (q('SELECT * FROM feedback' . ($v === 'all' ? '' : ' WHERE status=?') . ' ORDER BY id DESC LIMIT 300', $v === 'all' ? [] : [$v]) as $a) {
        $in = '<input type="hidden" name="id" value="' . $a['id'] . '"><input type="hidden" name="v" value="' . $v . '">';
        $btn = fn(string $s, string $label, string $cls = 'line') => '<form method="post">' . act('voice') . $in . '<input type="hidden" name="status" value="' . $s . '"><button class="btn sm ' . $cls . '">' . $label . '</button></form>';
        $kind = voice_word('kind', $a['kind']); $who = $a['name'] !== '' ? $a['name'] : 'नाम नहीं लिखा';
        $say = $a['lang'] === 'en' ? 'Hello, this is Noble Care Hospital, Sikar. You wrote to us on our website. ' : 'नमस्ते, Noble Care Hospital, सीकर से। आपने हमारी वेबसाइट पर अपनी बात लिखी थी। ';
        $list .= '<li class="apl"><i class="face">' . ic(['bad' => 'alert', 'idea' => 'feedback', 'good' => 'ok'][$a['kind']]) . '</i><div><h3>' . $kind . ': ' . voice_word('about', $a['about']) . ' <span class="tag">' . VOICE[$a['status']] . '</span></h3><p class="own">' . nl2br(e($a['note'])) . '</p><p class="dim">' . e($who) . ($a['phone'] !== '' ? ' · <a href="tel:+91' . e($a['phone']) . '">' . e($a['phone']) . '</a>' : ' · मोबाइल नहीं दिया') . ' · ' . date('d-m-Y, g:i A', strtotime($a['created'])) . '</p></div><div class="side">'
            . ($a['status'] === 'new' ? $btn('work', 'देख रहे हैं', 'main') . $btn('done', 'पूरा हुआ') : ($a['status'] === 'work' ? $btn('done', 'पूरा हुआ', 'main') . $btn('new', 'फिर नया') : $btn('work', 'फिर खोलें')))
            . ($a['phone'] !== '' ? '<a class="btn line sm" target="_blank" rel="noopener" href="https://wa.me/91' . e($a['phone']) . '?text=' . rawurlencode($say) . '">' . ic('bot') . 'WhatsApp<span class="sr">, ' . e($a['phone']) . '</span></a>' : '') . '<form method="post" data-confirm="यह संदेश हमेशा के लिए हटाएँ?">' . act('voicedel') . $in . '<button class="link red">हटाएँ</button></form></div></li>';
    }
    $h .= card('वेबसाइट से आए संदेश', $list !== '' ? '<ul class="plist apls">' . $list . '</ul>' : '<div class="empty">' . ic('feedback') . '<p>' . ($v === 'new' ? 'कोई नया संदेश नहीं है।' : 'यहाँ कोई संदेश नहीं है।') . '</p></div>', '<a href="../feedback.html" target="_blank" rel="noopener">पेज देखें</a>', 'feedback')
        . '<p class="dim">ये संदेश सिर्फ़ मालिक वाले लॉगिन में दिखते हैं और 180 दिन बाद अपने आप हट जाते हैं।</p>';
    page('शिकायत और सुझाव', '<div class="stack">' . $h . '</div>', 'feedback', 'मरीज़ और परिवार ने वेबसाइट से जो लिखकर भेजा है');
}
