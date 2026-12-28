<?php
// Everything staff have entered in the panel that visitors may see.
declare(strict_types=1);
require __DIR__ . '/lib.php';
if (!db()) json_out(['live' => false], 200, 'public, max-age=60');
$today = date('Y-m-d');
// Every doctor is listed, so a leave shows even when nothing else has been filled in for them
$look = previewing(); $now = $look ? draft_content() : content();
$docs = [];
foreach ($now['doctors'] as $d) $docs[$d['slug']] = ['degree' => '', 'reg' => '', 'exp' => ['', ''], 'photo' => '', 'week' => [], 'leaves' => []];
foreach (q('SELECT * FROM doctors') as $d) if (isset($docs[$d['slug']])) $docs[$d['slug']] = ['degree' => $d['degree'], 'reg' => $d['reg'], 'exp' => [$d['exp_hi'], $d['exp_en'] ?: $d['exp_hi']], 'photo' => $d['photo'], 'week' => [], 'leaves' => []];
foreach (q('SELECT * FROM shifts ORDER BY dow, s') as $s) if (isset($docs[$s['slug']])) $docs[$s['slug']]['week'][$s['dow']][] = [$s['s'], $s['e']];
foreach (q('SELECT * FROM leaves WHERE d2>=? AND d1<=? ORDER BY d1, d2', [$today, date('Y-m-d', strtotime('+60 days'))]) as $l) {
    if (!isset($docs[$l['slug']])) continue;
    $list = &$docs[$l['slug']]['leaves']; $n = count($list) - 1;
    // Back-to-back leaves read as one
    if ($n >= 0 && $l['d1'] <= date('Y-m-d', strtotime($list[$n][1] . ' +1 day'))) $list[$n][1] = max($list[$n][1], $l['d2']);
    else $list[] = [$l['d1'], $l['d2']];
    unset($list);
}
foreach ($docs as &$d) $d['week'] = (object)$d['week'];
unset($d);
$items = [];
foreach (q("SELECT * FROM items WHERE until='' OR until>=? ORDER BY id DESC", [$today]) as $i)
{
    $more = [];
    if ($i['type'] === 'job') {
        if (in_array('jobs', $now['hide'], true)) continue;
        $m = json_decode($i['more'], true) ?: []; $w = fn(string $l, string $k) => ($m[$k] ?? '') === '' ? ['', ''] : [job_word($l, $m[$k]), job_word($l, $m[$k], 1)];
        $more = ['id' => (int)$i['id'], 'last' => $i['until'], 'posts' => $m['posts'] ?? '', 'qual' => [$m['qual_hi'] ?? '', ($m['qual_en'] ?? '') ?: ($m['qual_hi'] ?? '')], 'kind' => $w('kind', 'kind'), 'need' => $w('need', 'need')];
    }
    $items[] = $more + ['type' => $i['type'], 'title' => [$i['title_hi'], $i['title_en'] ?: $i['title_hi']], 'body' => [$i['body_hi'], $i['body_en'] ?: $i['body_hi']], 'extra' => $i['extra']];
}
$photos = ['hero' => '', 'gallery' => []];
foreach (q('SELECT * FROM photos ORDER BY id') as $p) {
    if ($p['kind'] === 'hero') $photos['hero'] = $p['file'];
    else $photos['gallery'][] = ['file' => $p['file'], 'cap' => [$p['cap_hi'], $p['cap_en'] ?: $p['cap_hi']]];
}
$pair = fn(string $k) => [setting($k . '_hi'), setting($k . '_en') ?: setting($k . '_hi')];
json_out(['live' => true, 'today' => $today, 'booking' => booking_on(), 'autoOk' => auto_ok(), 'opd' => $pair('opd'), 'message' => $pair('message'), 'messageBy' => $pair('message_by'), 'visit' => $pair('visit'), 'stay' => $pair('stay'),
    'established' => setting('established'), 'beds' => setting('beds'), 'surgeries' => setting('surgeries'), 'rating' => setting('rating'), 'ratingCount' => setting('rating_count'), 'reviewUrl' => setting('review_url'),
    'payUrl' => setting('pay_url'), 'video' => setting('video') === '1',
    'schemes' => array_map(fn($s) => ['slug' => $s['slug'], 'name' => $s['name'], 'full' => $s['full'], 'who' => $s['who'], 'docs' => $s['docs']], active_schemes($now)),
    'doctors' => (object)$docs, 'items' => $items, 'photos' => $photos], 200, $look ? 'no-store' : 'public, max-age=60');
