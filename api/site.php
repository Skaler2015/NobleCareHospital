<?php
// Everything staff have entered in the panel that visitors may see.
declare(strict_types=1);
require __DIR__ . '/lib.php';
if (!db()) json_out(['live' => false], 200, 'public, max-age=60');
$today = date('Y-m-d');
$docs = [];
foreach (q('SELECT * FROM doctors') as $d) $docs[$d['slug']] = ['degree' => $d['degree'], 'reg' => $d['reg'], 'exp' => [$d['exp_hi'], $d['exp_en'] ?: $d['exp_hi']], 'photo' => $d['photo'], 'week' => [], 'leaves' => []];
foreach (q('SELECT * FROM shifts ORDER BY dow, s') as $s) if (isset($docs[$s['slug']])) $docs[$s['slug']]['week'][$s['dow']][] = [$s['s'], $s['e']];
foreach (q('SELECT * FROM leaves WHERE d2>=? AND d1<=? ORDER BY d1', [$today, date('Y-m-d', strtotime('+30 days'))]) as $l) if (isset($docs[$l['slug']])) $docs[$l['slug']]['leaves'][] = [$l['d1'], $l['d2']];
foreach ($docs as &$d) $d['week'] = (object)$d['week'];
unset($d);
$items = [];
foreach (q("SELECT * FROM items WHERE until='' OR until>=? ORDER BY id DESC", [$today]) as $i)
    $items[] = ['type' => $i['type'], 'title' => [$i['title_hi'], $i['title_en'] ?: $i['title_hi']], 'body' => [$i['body_hi'], $i['body_en'] ?: $i['body_hi']], 'extra' => $i['extra']];
$photos = ['hero' => '', 'gallery' => []];
foreach (q('SELECT * FROM photos ORDER BY id') as $p) {
    if ($p['kind'] === 'hero') $photos['hero'] = $p['file'];
    else $photos['gallery'][] = ['file' => $p['file'], 'cap' => [$p['cap_hi'], $p['cap_en'] ?: $p['cap_hi']]];
}
$codes = array_filter(explode(',', setting('schemes')));
$pair = fn(string $k) => [setting($k . '_hi'), setting($k . '_en') ?: setting($k . '_hi')];
json_out(['live' => true, 'booking' => booking_on(), 'opd' => $pair('opd'), 'message' => $pair('message'), 'messageBy' => $pair('message_by'),
    'established' => setting('established'), 'beds' => setting('beds'), 'surgeries' => setting('surgeries'), 'rating' => setting('rating'), 'ratingCount' => setting('rating_count'), 'reviewUrl' => setting('review_url'),
    'payUrl' => setting('pay_url'), 'video' => setting('video') === '1',
    'schemes' => array_values(array_filter(content()['schemes'], fn($s) => in_array($s['slug'], $codes, true))),
    'doctors' => (object)$docs, 'items' => $items, 'photos' => $photos], 200, 'public, max-age=60');
