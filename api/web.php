<?php
// Builds a page of the website from its template in api/tpl/ and the owner's changes.
// Templates come from _build/build.mjs. A mark is U+E000 … U+E001 and holds one of:
//   path            a value, safe for HTML      each d docs[:dept]   loop, up to end
//   j|path J|path   …for JSON, JSON in HTML     if path[=value]      condition, up to end
//   u|path fill|path icon|path
declare(strict_types=1);

const NO_NAMES = ['नाम फ़ोन पर पूछें', 'please ask by phone'];

/** Everything a template can ask for. */
function web_vars(array $c): array {
    $by = array_column($c['departments'], null, 'slug');
    $docs = array_map(fn($d) => $d + ['x' => $by[$d['dept']]], $c['doctors']);
    $names = [];
    $say = fn(array $list, int $l) => $list ? implode(', ', array_map(fn($d) => $d['name'][$l], $list)) : NO_NAMES[$l];
    foreach ([0, 1] as $l) {
        foreach ($by as $s => $x) $names["docs:$s"][$l] = $say(array_values(array_filter($docs, fn($d) => $d['dept'] === $s)), $l);
        foreach (['care' => false, 'facility' => true] as $k => $f) $names["depts:$k"][$l] = $say(array_values(array_filter($c['departments'], fn($d) => $d['facility'] === $f)), $l);
    }
    return ['h' => $c['hospital'], 'dept' => $by, 'docs' => $docs, 'names' => $names, 'icons' => $c['icons']];
}
function web_get(array $v, string $path): mixed {
    foreach (explode('.', $path) as $k) { if (!is_array($v) || !array_key_exists($k, $v)) throw new RuntimeException("no value for $path"); $v = $v[$k]; }
    return $v;
}
function web_list(array $v, string $what): array {
    [$kind, $arg] = explode(':', $what, 2) + [1 => ''];
    if ($kind === 'docs') {
        if ($arg !== '' && $arg[0] === '@') $arg = web_get($v, substr($arg, 1));
        return $arg === '' ? $v['docs'] : array_values(array_filter($v['docs'], fn($d) => $d['dept'] === $arg));
    }
    if ($kind === 'depts') {
        $used = array_column($v['docs'], 'dept');
        return array_values(array_filter($v['dept'], fn($x) => match ($arg) { 'all' => true, 'clinical' => in_array($x['slug'], $used, true), 'care' => !$x['facility'], 'facility' => $x['facility'] }));
    }
    return web_get($v, $what);
}
function web_true(array $v, string $if): bool {
    if (str_starts_with($if, 'docs:')) return (bool)web_list($v, $if);
    [$path, $want] = explode('=', $if, 2) + [1 => null];
    $x = web_get($v, $path);
    if ($want === null) return !in_array($x, ['', false, null, []], true);
    return $x === ($want !== '' && $want[0] === '@' ? web_get($v, substr($want, 1)) : $want);
}
function web_value(array $v, string $mark): string {
    [$how, $path] = str_contains($mark, '|') ? explode('|', $mark, 2) : ['', $mark];
    $x = (string)web_get($v, $path);
    $html = fn(string $s) => strtr($s, ['&' => '&amp;', '<' => '&lt;', '>' => '&gt;', '"' => '&quot;']);
    $json = fn(string $s) => substr(json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), 1, -1);
    $h = $v['h'];
    return match ($how) {
        '' => $html($x),
        'j' => str_replace('<', '\u003c', $json($x)),
        'J' => $html($json($x)),
        'u' => rawurlencode($x),
        'icon' => $v['icons'][$x] ?? $v['icons']['steth'],
        'fill' => strtr($html($x), ['{tel}' => '<a href="tel:' . $html($h['tel']) . '" class="nb">' . $html($h['phone']) . '</a>', '{wa}' => '<a href="https://wa.me/' . $h['wan'] . '" class="nb">' . $html($h['wa']) . '</a>']),
    };
}
/** $p: text and marks in turn; $i: where we are. Skips quietly when $on is false. */
function web_run(array $p, int &$i, array $v, bool $on): string {
    $o = '';
    for (; $i < count($p); $i++) {
        if ($i % 2 === 0) { if ($on) $o .= $p[$i]; continue; }
        $m = $p[$i];
        if ($m === 'end') return $o;
        if (str_starts_with($m, 'if ')) { $i++; $o .= web_run($p, $i, $v, $on && web_true($v, substr($m, 3))); }
        elseif (str_starts_with($m, 'each ')) {
            [, $name, $what] = explode(' ', $m, 3);
            $from = ++$i; $list = $on ? web_list($v, $what) : [];
            if (!$list) web_run($p, $i, $v, false);
            foreach ($list as $one) { $i = $from; $o .= web_run($p, $i, [$name => $one] + $v, true); }
        } elseif ($on) $o .= web_value($v, $m);
    }
    return $o;
}
function web_fill(string $tpl, array $v): string {
    $p = preg_split('/\x{E000}([^\x{E001}]*)\x{E001}/u', $tpl, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (!$p) throw new RuntimeException('template');
    $i = 0; $o = web_run($p, $i, $v, true);
    if ($i !== count($p)) throw new RuntimeException('template ended early');
    return $o;
}

/** One page such as en/doctors/dr-x.html. Null when the website has no such page. */
function web_page(string $file, array $c): ?string {
    $dir = __DIR__ . '/tpl/'; $v = web_vars($c); $t = $file;
    if (preg_match('#^((?:en/)?)(doctors|departments)/([a-z0-9-]+)\.html$#', $file, $m)) {
        $one = $m[2] === 'doctors' ? array_values(array_filter($v['docs'], fn($d) => $d['slug'] === $m[3]))[0] ?? null : $v['dept'][$m[3]] ?? null;
        if (!$one) return null;
        $v[$m[2] === 'doctors' ? 'pd' : 'px'] = $one;
        if (!is_file($dir . $t)) $t = "$m[1]$m[2]/_.html";
    }
    if (str_contains($t, '..') || !is_file($dir . $t)) return null;
    return web_fill((string)file_get_contents($dir . $t), $v);
}
/** The list of pages for search engines. */
function web_sitemap(string $xml, array $c): string {
    $base = base_content(); $site = 'https://noblecarehospital.com/';
    foreach (['doctors' => 'doctors', 'departments' => 'departments'] as $k => $dir) {
        $was = array_column($base[$k], 'slug'); $now = array_column($c[$k], 'slug');
        foreach (['', 'en/'] as $l) {
            foreach (array_diff($was, $now) as $s) $xml = str_replace("  <url><loc>$site$l$dir/$s.html</loc></url>\n", '', $xml);
            foreach (array_diff($now, $was) as $s) $xml = str_replace('</urlset>', "  <url><loc>$site$l$dir/$s.html</loc></url>\n</urlset>", $xml);
        }
    }
    return $xml;
}
