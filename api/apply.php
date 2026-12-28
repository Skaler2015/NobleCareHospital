<?php
// A job application from the website. The CV is kept outside the website folder, for the owner only.
declare(strict_types=1);
require __DIR__ . '/lib.php';
need_post();
if (!db() || in_array('jobs', content()['hide'], true)) json_out(['error' => 'off'], 503);
if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) json_out(['error' => 'cv'], 413);
if (str('website') !== '') json_out(['ok' => true]); // hidden field: only bots fill it
$a = ['name' => str('name', 80), 'phone' => mobile(str('phone', 30)), 'qual' => str('qual', 120), 'exp' => str('exp', 2), 'place' => str('place', 80), 'note' => str('note', 600), 'lang' => str('lang', 2) === 'en' ? 'en' : 'hi'];
if (mb_strlen($a['name']) < 2) json_out(['error' => 'name'], 422);
if ($a['phone'] === '') json_out(['error' => 'phone'], 422);
if ($a['qual'] === '') json_out(['error' => 'qual'], 422);
if (job_word('have', $a['exp']) === '') json_out(['error' => 'exp'], 422);
if (str('consent') !== '1') json_out(['error' => 'consent'], 422);
$post = (int)str('post', 12); $job = '';
if ($post) {
    $job = (string)q("SELECT title_hi FROM items WHERE id=? AND type='job' AND (until='' OR until>=?)", [$post, date('Y-m-d')])->fetchColumn();
    if ($job === '') json_out(['error' => 'closed'], 409);
}
if (!allow('apply|' . client(), 8, 3600) || !allow('apply-day', 60, 86400)) json_out(['error' => 'busy'], 429);
if ((int)q('SELECT COUNT(*) FROM applicants WHERE phone=? AND created>=?', [$a['phone'], date('Y-m-d H:i:s', time() - 86400)])->fetchColumn() >= 3) json_out(['error' => 'busy'], 429);
$cv = '';
$f = $_FILES['cv'] ?? null;
if ($f && $f['error'] !== UPLOAD_ERR_NO_FILE) {
    if (!is_string($f['tmp_name']) || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 5 * 1048576 || ($cv = keep_cv($f['tmp_name'])) === '') json_out(['error' => 'cv'], 422);
}
purge();
q('INSERT INTO applicants(created,item,job,name,phone,qual,exp,place,note,lang,cv) VALUES(?,?,?,?,?,?,?,?,?,?,?)', [date('Y-m-d H:i:s'), $post, $job, $a['name'], $a['phone'], $a['qual'], $a['exp'], $a['place'], $a['note'], $a['lang'], $cv]);
json_then(['ok' => true]);
// No name or number goes by e-mail
mail_hospital('नौकरी का नया आवेदन', "वेबसाइट से नौकरी का नया आवेदन आया है।\n\nपद: " . ($job ?: 'कोई भी सही पद') . "\n\nपूरी जानकारी देखने के लिए:\nhttps://noblecarehospital.com/admin/?p=jobs\n");
