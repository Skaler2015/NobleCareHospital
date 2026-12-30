<?php
// Builds a page of the website from its template in api/tpl/ and the owner's changes.
// Templates come from _build/build.mjs. A mark is U+E000 … U+E001 and holds one of:
//   path            a value, safe for HTML      each d docs[:dept]   loop, up to end
//   j|path J|path   …for JSON, JSON in HTML     if path[=value]      condition, up to end
//   u|path fill|path icon|path   …for a link, with phone and names filled in, a picture
//   rich|path plain|path         an article; an answer without links, for JSON
declare(strict_types=1);

const NO_NAMES = ['नाम फ़ोन पर पूछें', 'please ask by phone'];

/** Everything a template can ask for. */
function web_vars(array $c): array {
    $by = array_column($c['departments'], null, 'slug');
    $docs = array_map(fn($d) => $d + ['x' => $by[$d['dept']], 'y' => $by[$d['also']] ?? null], $c['doctors']);
    $names = [];
    $say = fn(array $list, int $l) => $list ? implode(', ', array_map(fn($d) => $d['name'][$l], $list)) : NO_NAMES[$l];
    foreach ([0, 1] as $l) {
        foreach ($by as $s => $x) $names["docs:$s"][$l] = $say(array_values(array_filter($docs, fn($d) => in_dept($d, $s))), $l);
        foreach (['care' => false, 'facility' => true] as $k => $f) $names["depts:$k"][$l] = $say(array_values(array_filter($c['departments'], fn($d) => $d['facility'] === $f)), $l);
    }
    $v = ['h' => $c['hospital'], 'dept' => $by, 'docs' => $docs, 'names' => $names, 'icons' => $c['icons'], 'schemes' => $c['schemes'], 'posts' => [], 'faqs' => [], 'qa' => []];
    foreach (array_merge(...array_values(SITE_PARTS_KEYS)) as $k) $v['show'][$k] = !in_array($k, $c['hide'], true);
    $on = tools_on(); $all = !empty($c['check']);
    foreach ($c['tools'] as $t) {
        $is = in_array($t['slug'], $on, true);
        $v['tool'][$t['slug']] = $is || $all; $v['wait'][$t['slug']] = !$is && $all;
        $v['toolset'][$t['group']] = ($v['toolset'][$t['group']] ?? false) || $is || $all;
    }
    $v['show']['pictures'] = $v['show']['gallery'] || $v['show']['reviews'];
    foreach ([0, 1] as $l) { // an article or a question written only in Hindi is left out of the English pages
        $v['posts'][$l] = array_values(array_filter($c['posts'], fn($b) => $b['title'][$l] !== ''));
        foreach ($c['faqs'] as $g) if ($g['items'] = array_values(array_filter($g['items'], fn($i) => $i['q'][$l] !== ''))) $v['faqs'][$l][] = $g;
        $v['qa'][$l] = array_merge(...array_column($v['faqs'][$l] ?? [], 'items'));
        foreach ($v['qa'][$l] as $n => &$i) $i['sep'] = $n < count($v['qa'][$l]) - 1 ? ',' : '';
        unset($i);
        $v['faqs'][$l] ??= [];
    }
    foreach ($v['posts'] as &$list) foreach ($list as &$b) $b += ['x' => $by[$b['dept']] ?? null];
    return $v;
}
function web_get(array $v, string $path): mixed {
    foreach (explode('.', $path) as $k) { if (!is_array($v) || !array_key_exists($k, $v)) throw new RuntimeException("no value for $path"); $v = $v[$k]; }
    return $v;
}
function web_list(array $v, string $what): array {
    [$kind, $arg] = explode(':', $what, 2) + [1 => ''];
    if ($kind === 'docs') {
        if ($arg !== '' && $arg[0] === '@') $arg = web_get($v, substr($arg, 1));
        return $arg === '' ? $v['docs'] : array_values(array_filter($v['docs'], fn($d) => in_dept($d, $arg)));
    }
    if ($kind === 'depts') {
        $used = array_merge(array_column($v['docs'], 'dept'), array_column($v['docs'], 'also'));
        return array_values(array_filter($v['dept'], fn($x) => match ($arg) { 'all' => true, 'clinical' => in_array($x['slug'], $used, true), 'care' => !$x['facility'], 'facility' => $x['facility'] }));
    }
    return $arg !== '' ? $v[$kind][(int)$arg] : web_get($v, $what);
}
function web_true(array $v, string $if): bool {
    if (str_starts_with($if, 'docs:')) return (bool)web_list($v, $if);
    [$path, $want] = explode('=', $if, 2) + [1 => null];
    $x = web_get($v, $path);
    if ($want === null) return !in_array($x, ['', false, null, []], true);
    return $x === ($want !== '' && $want[0] === '@' ? web_get($v, substr($want, 1)) : $want);
}
/** {tel}, {wa}, {mail}, {place}, {docs:cardiology} and so on inside a text, as links or as plain words. */
function web_words(array $v, int $l, bool $links): array {
    $h = $v['h']; $e = fn(string $s) => $links ? web_html($s) : $s; $o = [];
    foreach (['tel' => ['tel:' . $h['tel'], $h['phone']], 'wa' => ['https://wa.me/' . $h['wan'], $h['wa']], 'mail' => ['mailto:' . $h['email'], $h['email']]] as $k => [$to, $say])
        $o['{' . $k . '}'] = $links ? '<a href="' . $e($to) . '"' . ($k === 'mail' ? '' : ' class="nb"') . '>' . $e($say) . '</a>' : $say;
    $o['{place}'] = $e($h['place'][$l]);
    foreach ($v['names'] as $k => $n) $o['{' . $k . '}'] = $e($n[$l]);
    return $o;
}
function web_html(string $s): string { return strtr($s, ['&' => '&amp;', '<' => '&lt;', '>' => '&gt;', '"' => '&quot;']); }
/** A picture inside an article, from images/blog. */
function web_picture(string $file, string $alt, string $cap): string {
    $size = @getimagesize(dirname(__DIR__) . '/images/blog/' . $file);
    return $size ? '<figure><img src="/images/blog/' . $file . '" alt="' . web_html($alt) . '" width="' . $size[0] . '" height="' . $size[1] . '" loading="lazy">' . ($cap !== '' ? '<figcaption>' . web_html($cap) . '</figcaption>' : '') . '</figure>' : '';
}
/** An article typed in the panel: "# " starts a heading, "- " a list line, ![…](…) a picture, every other line is a paragraph. */
function web_rich(string $text, array $words): string {
    $o = []; $list = []; $w = fn(string $s) => strtr(web_html(trim($s)), $words);
    foreach (explode("\n", $text . "\n") as $line) {
        $line = trim($line);
        if (preg_match('/^[-•*]\s+(.+)$/u', $line, $m)) { $list[] = '<li>' . $w($m[1]) . '</li>'; continue; }
        if ($list) { $o[] = '<ul>' . implode('', $list) . '</ul>'; $list = []; }
        if ($line === '') continue;
        if (preg_match('/^!\[([^\]]*)\]\(([a-z0-9-]+\.(?:jpg|png))(?:\s+"(.*)")?\)$/u', $line, $m)) { $o[] = web_picture($m[2], $m[1], $m[3] ?? ''); continue; }
        $o[] = preg_match('/^#+\s*(.+)$/u', $line, $m) ? '<h2>' . $w($m[1]) . '</h2>' : '<p>' . $w($line) . '</p>';
    }
    return implode("\n", $o);
}
function web_value(array $v, string $mark): string {
    [$how, $path] = str_contains($mark, '|') ? explode('|', $mark, 2) : ['', $mark];
    $x = (string)web_get($v, $path);
    $html = web_html(...); $l = (int)substr($path, -1);
    $json = fn(string $s) => substr(json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), 1, -1);
    return match ($how) {
        '' => $html($x),
        'j' => str_replace('<', '\u003c', $json($x)),
        'J' => $html($json($x)),
        'u' => rawurlencode($x),
        'icon' => $v['icons'][$x] ?? $v['icons']['steth'],
        'fill' => strtr($html($x), web_words($v, $l, true)),
        'rich' => web_rich($x, web_words($v, $l, true)),
        'plain' => str_replace('<', '\u003c', $json(strtr($x, web_words($v, $l, false)))),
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

/** The part of the website a page belongs to, when the owner can hide that part. */
function web_part(string $file): string { return ['health-packages.html' => 'packages', 'blog.html' => 'blog', 'tools.html' => 'tools', 'notices.html' => 'notices', 'careers.html' => 'jobs', 'job-apply.html' => 'jobs', 'admission.html' => 'admission', 'feedback.html' => 'feedback', 'schemes.html' => 'schemes', 'faq.html' => 'faq', 'about.html' => 'about'][preg_replace(['#^en/#', '#^(blog|schemes|tools)/.*#'], ['', '$1.html'], $file)] ?? ''; }
/** Where an address leads that has no page any more: the list it was in, or the home page. */
function web_moved(string $file, array $c): string {
    if (!preg_match('#^((?:en/)?)(?:(doctors|departments|blog|schemes|tools)/)?[a-z0-9-]+\.html$#', $file, $m)) return '';
    $up = isset($m[2]) ? "$m[1]$m[2].html" : $file; $part = web_part($up);
    if ($part !== '' && in_array($part, $c['hide'], true)) return "/$m[1]";
    return isset($m[2]) ? "/$up" : '';
}
/** One page such as en/doctors/dr-x.html. Null when the website has no such page. */
function web_page(string $file, array $c): ?string {
    if (in_array(web_part($file), $c['hide'], true)) return null;
    $dir = __DIR__ . '/tpl/'; $v = web_vars($c); $t = $file;
    if (preg_match('#^((?:en/)?)(doctors|departments|blog|schemes)/([a-z0-9-]+)\.html$#', $file, $m)) {
        [$name, $list] = match ($m[2]) { 'doctors' => ['pd', $v['docs']], 'departments' => ['px', $v['dept']], 'blog' => ['pb', $v['posts'][$m[1] ? 1 : 0]], 'schemes' => ['ps', active_schemes($c)] };
        $one = array_column($list, null, 'slug')[$m[3]] ?? null;
        if (!$one) return null;
        $v[$name] = $one;
        if (!is_file($dir . $t)) $t = "$m[1]$m[2]/_.html";
    }
    if (preg_match('#^(?:en/)?tools/([a-z0-9-]+)\.html$#', $file, $m) && empty($v['tool'][$m[1]])) return null;
    if (str_contains($t, '..') || !is_file($dir . $t)) return null;
    return web_fill((string)file_get_contents($dir . $t), $v);
}
/** The list of pages for search engines. */
function web_sitemap(string $xml, array $c): string {
    $base = base_content(); $site = 'https://noblecarehospital.com/';
    foreach (['doctors' => 'doctors', 'departments' => 'departments', 'posts' => 'blog', 'schemes' => 'schemes'] as $k => $dir) {
        $was = $k === 'schemes' ? [] : array_column($base[$k], 'slug'); $list = $k === 'schemes' ? active_schemes($c) : $c[$k];
        if (in_array($dir, $c['hide'], true)) $list = [];
        foreach (['', 'en/'] as $l) {
            $now = array_column($k === 'posts' && $l ? array_filter($list, fn($b) => $b['en']) : $list, 'slug');
            foreach (array_diff($was, $now) as $s) $xml = str_replace("  <url><loc>$site$l$dir/$s.html</loc></url>\n", '', $xml);
            foreach (array_diff($now, $was) as $s) $xml = str_replace('</urlset>', "  <url><loc>$site$l$dir/$s.html</loc></url>\n</urlset>", $xml);
        }
    }
    $on = tools_on();
    foreach ($c['tools'] as $t) foreach (['', 'en/'] as $l) { // built with the ones that need no doctor
        $row = "  <url><loc>$site{$l}tools/$t[slug].html</loc></url>\n"; $is = in_array($t['slug'], $on, true);
        if ($is && !str_contains($xml, $row)) $xml = str_replace('</urlset>', $row . '</urlset>', $xml); elseif (!$is) $xml = str_replace($row, '', $xml);
    }
    foreach (preg_match_all('#  <url><loc>' . $site . '([^<]+)</loc></url>\n#', $xml, $m, PREG_SET_ORDER) ? $m : [] as [$row, $file]) if (in_array(web_part($file), $c['hide'], true)) $xml = str_replace($row, '', $xml);
    return $xml;
}
