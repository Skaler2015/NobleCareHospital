<?php
// A complaint or suggestion from the website. A name and number are optional; only the owner can read it.
declare(strict_types=1);
require __DIR__ . '/lib.php';
need_post();
if (!db() || in_array('feedback', content()['hide'], true)) json_out(['error' => 'off'], 503);
if (str('website') !== '') json_out(['ok' => true]); // hidden field: only bots fill it
$a = ['kind' => str('kind', 6), 'about' => str('about', 6), 'note' => str('note', 1500), 'name' => str('name', 80), 'phone' => mobile(str('phone', 30)), 'lang' => str('lang', 2) === 'en' ? 'en' : 'hi'];
if (voice_word('kind', $a['kind']) === '') json_out(['error' => 'kind'], 422);
if (voice_word('about', $a['about']) === '') $a['about'] = '';
if (mb_strlen($a['note']) < 5) json_out(['error' => 'note'], 422);
if ($a['phone'] === '' && str('phone', 30) !== '') json_out(['error' => 'phone'], 422);
if (str('consent') !== '1') json_out(['error' => 'consent'], 422);
if (!allow('voice|' . client(), 6, 3600) || !allow('voice-day', 100, 86400)) json_out(['error' => 'busy'], 429);
purge();
q('INSERT INTO feedback(created,kind,about,note,name,phone,lang) VALUES(?,?,?,?,?,?,?)', [date('Y-m-d H:i:s'), ...array_values($a)]);
json_then(['ok' => true]);
// What was written stays in the panel; the e-mail only says that something came
mail_hospital('वेबसाइट से नई ' . ($a['kind'] === 'bad' ? 'शिकायत' : 'राय'), 'वेबसाइट से नया संदेश आया है: ' . voice_word('kind', $a['kind']) . "\n\nमालिक वाले लॉगिन से पढ़ें:\nhttps://noblecarehospital.com/admin/?p=feedback\n");
