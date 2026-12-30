<?php
// Staff panel: health tools of the website, switched on one by one. For the owner only.
declare(strict_types=1);
if (!isset($me) || $me['role'] !== 'owner') { http_response_code(404); exit; }

function tool_action(string $do): never {
    if ($do === 'toolskey') { set_setting('tools_key', bin2hex(random_bytes(16))); audit('सेहत के टूल: डॉक्टर वाला लिंक बदला'); go('p=tools', 'नया लिंक बन गया। पुराना लिंक अब नहीं चलेगा।'); }
    $all = base_content()['tools']; $was = tools_on(); $o = [];
    $on = is_array($_POST['on'] ?? null) ? $_POST['on'] : [];
    foreach ($all as $t) $o[$t['slug']] = in_array($t['slug'], $on, true);
    set_setting('tools', json_encode($o)); $now = tools_on(); $name = array_column($all, 'name', 'slug');
    $up = array_map(fn($s) => $name[$s][0], array_diff($now, $was)); $down = array_map(fn($s) => $name[$s][0], array_diff($was, $now));
    if ($up) audit('सेहत के टूल चालू: ' . implode(', ', $up));
    if ($down) audit('सेहत के टूल बंद: ' . implode(', ', $down));
    go('p=tools', $up || $down ? 'सेव हो गया। ' . ($up ? count($up) . ' टूल चालू हुए। ' : '') . ($down ? count($down) . ' टूल बंद हुए।' : '') : 'सेव हो गया।');
}

function tool_page(): never {
    if (setting('tools_key') === '') set_setting('tools_key', bin2hex(random_bytes(16)));
    $c = base_content(); $on = tools_on(); $key = setting('tools_key'); $wait = count(array_filter($c['tools'], fn($t) => $t['doc'] && !in_array($t['slug'], $on, true)));
    $site = (PHP_SAPI === 'cli-server' ? 'http://' : 'https://') . preg_replace('/[^A-Za-z0-9.:-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'noblecarehospital.com')); $link = "$site/tools.html?check=$key";
    $h = in_array('tools', content()['hide'], true) ? band('warn', 'सेहत के सारे टूल अभी छिपे हैं', 'नीचे चालू करने पर भी वेबसाइट पर नहीं दिखेंगे।', '<a class="btn line sm" href="./?p=sitehide">फिर दिखाएँ</a>') : '';
    $h .= card($wait ? 'पहले डॉक्टर को दिखाएँ' : 'डॉक्टर को दिखाएँ', '<p>' . ($wait ? '"डॉक्टर देखें" वाले टूल इलाज से जुड़ी सलाह देते हैं। इन्हें चालू करने से पहले अपने डॉक्टर से एक बार जँचवा लें। ' : '') . 'इस लिंक से डॉक्टर बिना लॉगिन के सारे टूल देख सकते हैं, बंद वाले भी।</p>'
        . '<div class="acts start"><a class="btn main sm" target="_blank" rel="noopener" href="https://wa.me/?text=' . rawurlencode("नमस्ते डॉक्टर साहब, ये अस्पताल की वेबसाइट के सेहत के टूल हैं। कृपया एक बार देखकर बताएँ कि जानकारी सही है या कुछ बदलना है:\n$link") . '">' . ic('bot') . 'डॉक्टर को WhatsApp पर भेजें</a><a class="btn line sm" target="_blank" rel="noopener" href="' . e($link) . '">' . ic('eye') . 'ख़ुद देखें</a></div>'
        . '<form method="post" class="gap" data-confirm="नया लिंक बनाएँ? पहले भेजा हुआ लिंक बंद हो जाएगा।">' . act('toolskey') . '<button class="link">लिंक बदलें</button></form>', $wait ? '<span class="tag amb">' . $wait . ' बाकी</span>' : '', 'users');
    $h .= '<form method="post" class="stack"' . ($wait ? ' data-confirm="क्या डॉक्टर ने चालू किए जा रहे टूल देख लिए हैं?"' : '') . '>' . act('tools') . '<div class="work even">';
    foreach ($c['toolGroups'] as [$g, $name]) {
        $l = '';
        foreach ($c['tools'] as $t) if ($t['group'] === $g) {
            $l .= '<label class="chk sw"><input type="checkbox" name="on[]" value="' . $t['slug'] . '"' . (in_array($t['slug'], $on, true) ? ' checked' : '') . '><span><b>' . $t['name'][0] . '</b>' . ($t['doc'] ? ' <span class="tag amb">डॉक्टर देखें</span>' : '') . '<small>' . $t['line'][0] . ($t['base'][0] !== '' ? '<br>आधार: ' . $t['base'][0] : '') . '</small></span></label>';
        }
        $h .= card($name[0], '<div class="stack">' . $l . '</div>', '', ['urgent' => 'alert'][$g] ?? 'tools');
    }
    page('सेहत के टूल', '<div class="stack">' . $h . '</div>' . save_bar() . '</form></div>', 'tools', count($c['tools']) . ' में से ' . count($on) . ' टूल वेबसाइट पर चालू हैं', '<a class="btn line sm" href="../tools.html" target="_blank" rel="noopener">वेबसाइट पर देखें</a>');
}
