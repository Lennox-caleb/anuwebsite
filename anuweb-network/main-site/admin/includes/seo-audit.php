<?php
/**
 * ANU SEO audit engine (v73).
 *   php seo-audit.php http://localhost:8000/anuweb-network/main-site/  [max-pages]  [output-folder]
 * Writes into the output folder: report.json, seo-report.csv, history.json (trend) and report.prev.json (last run, for comparison).
 */
if (PHP_SAPI !== 'cli') exit("Run from the command line.\n");
$start = $argv[1] ?? ''; $max = (int)($argv[2] ?? 300) ?: 300; $outDir = rtrim($argv[3] ?? getcwd(), '/');
if (!preg_match('~^https?://~', $start)) exit("Usage: php seo-audit.php http://host/path/ [max-pages] [output-folder]\n");
if (!is_dir($outDir)) @mkdir($outDir, 0775, true);
$p = parse_url($start); $origin = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
$basePath = rtrim($p['path'] ?? '/', '/') . '/';

/** What each problem means, who fixes it, and how much it matters (weight = how much it lowers a page's score). */
$RULES = [
 'HTTP error'            => [10,'Developer','High','The page does not load. Fix it, or remove/redirect the links that lead to it.'],
 'no title'              => [10,'Content team','High','Add a page title (30-62 characters) that says what the page is.'],
 'title short'           => [3,'Content team','Medium','Lengthen the title to 30-62 characters with the main topic and "Africa Nazarene University".'],
 'title long'            => [3,'Content team','Low','Shorten the title to about 62 characters; Google cuts off anything longer.'],
 'no meta description'   => [8,'Content team','High','Write a 70-158 character summary. A draft is provided below.'],
 'description short'     => [4,'Content team','Medium','Expand the description to 70-158 characters. A draft is provided below.'],
 'description long'      => [2,'Content team','Low','Trim the description to under 158 characters.'],
 'no canonical'          => [3,'Developer','Medium','Add a canonical link so search engines know the main address of the page.'],
 'no h1'                 => [5,'Developer','Medium','Give the page one main heading (H1).'],
 'multiple h1'           => [2,'Developer','Low','Keep a single H1 per page; make the other headings H2/H3.'],
 'images without alt'    => [3,'Content team','Medium','Describe each image in the Alt text field when uploading (who/what is in the picture).'],
 'no og:title'           => [2,'Developer','Low','Add sharing tags so links look good on WhatsApp and Facebook.'],
 'no og:image'           => [2,'Developer','Low','Add a sharing picture so links show an image when shared.'],
 'no viewport'           => [6,'Developer','High','Add the mobile viewport tag; without it the page is poor on phones.'],
 'thin content'          => [6,'Content team','High','Add useful text (aim for 300+ words): who the page is for, key facts, requirements, contacts, FAQs.'],
 'slow'                  => [4,'Developer','Medium','Page takes over 2 seconds to load. Compress images and reduce heavy scripts.'],
 'duplicate title'       => [6,'Content team','High','Another page has the same title. Give each page its own title.'],
 'duplicate description' => [5,'Content team','Medium','Another page has the same description. Write a unique one.'],
 'noindex'               => [0,'Developer','Info','This page asks search engines to ignore it. Fine for admin/thank-you pages; check it is intended.'],
];
$STOP = array_flip(explode(' ', 'the and for with that this from are was were will your you our their has have had not but can all any more than also may who whom its into out about them they these those such been being which what when where while how why per via use used using one two new its his her she him ours yours africa nazarene university nairobi kenya anu page home read learn click here please email phone contact'));

function fetch(string $u): array {
    $c = curl_init($u);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER=>1, CURLOPT_FOLLOWLOCATION=>1, CURLOPT_MAXREDIRS=>5, CURLOPT_TIMEOUT=>20,
        CURLOPT_USERAGENT=>'ANU-SEO-Audit/2.0', CURLOPT_SSL_VERIFYPEER=>0]);
    $body = curl_exec($c);
    $r = ['code'=>curl_getinfo($c, CURLINFO_RESPONSE_CODE), 'ct'=>curl_getinfo($c, CURLINFO_CONTENT_TYPE) ?: '', 'body'=>is_string($body)?$body:'', 'time'=>curl_getinfo($c, CURLINFO_TOTAL_TIME), 'final'=>curl_getinfo($c, CURLINFO_EFFECTIVE_URL)];
    curl_close($c); return $r;
}
function norm(string $href, string $cur, string $origin): ?string {
    $href = trim(html_entity_decode($href));
    if ($href === '' || preg_match('~^(#|mailto:|tel:|javascript:|data:|sms:|whatsapp:)~i', $href)) return null;
    if (preg_match('~^//~', $href)) $href = 'http:' . $href;
    if ($href[0] === '?') $href = preg_replace('~\?.*$~', '', $cur) . $href;
    if (!preg_match('~^https?://~i', $href)) {
        $cp = parse_url($cur);
        $base = $cp['scheme'] . '://' . $cp['host'] . (isset($cp['port']) ? ':' . $cp['port'] : '');
        if ($href[0] === '/') $href = $base . $href;
        else { $dir = preg_replace('~/[^/]*$~', '/', $cp['path'] ?? '/'); $href = $base . $dir . $href; }
    }
    $href = preg_replace('~#.*$~', '', $href);
    if (strpos($href, $origin) !== 0) return null;
    return preg_replace('~/\./~', '/', $href);
}
$pathOf = fn($u) => preg_replace('~^https?://[^/]+~', '', $u) ?: '/';

$queue = [[$start, '']]; $seen = [$start => 1]; $pages = []; $byUrl = []; $inl = []; $broken = [];
while ($queue && count($pages) < $max) {
    [$u, $from] = array_shift($queue);
    $r = fetch($u);
    $fin = rtrim(preg_replace('~#.*$~', '', $r['final'] ?: $u), '/'); $key = $fin === '' ? $u : $fin;
    if (isset($byUrl[$key])) { $byUrl[$u] = $byUrl[$key]; continue; }   // same page reached by a second address: audit it once
    $row = ['url'=>$r['final'] ?: $u, 'code'=>$r['code'], 'time'=>round($r['time'], 2), 'issues'=>[], 'words'=>0, 'h1'=>0, 'images'=>0, 'noalt'=>0, 'noalt_src'=>[], 'title'=>'', 'desc'=>'', 'canon'=>'', 'draft'=>'', 'kw'=>[]];
    $idx = count($pages); $byUrl[$key] = $idx; $byUrl[$u] = $idx;
    if ($r['code'] !== 200) { $row['issues'][] = ['HTTP error', (string)$r['code']]; $row['from'] = $from; $pages[] = $row; if ($from) $broken[] = ['url'=>$u, 'code'=>$r['code'], 'from'=>$from]; continue; }
    if (stripos($r['ct'], 'html') === false) { array_pop($pages); unset($byUrl[$key], $byUrl[$u]); continue; }
    libxml_use_internal_errors(true);
    $d = new DOMDocument(); $d->loadHTML('<?xml encoding="utf-8"?>' . $r['body']);
    $x = new DOMXPath($d);
    $title = trim($x->evaluate('string(//title)'));
    $desc = trim($x->evaluate('string(//meta[@name="description"]/@content)'));
    $canon = trim($x->evaluate('string(//link[@rel="canonical"]/@href)'));
    $robots = strtolower($x->evaluate('string(//meta[@name="robots"]/@content)'));
    $row['h1'] = $x->query('//h1')->length;
    foreach ($x->query('//img') as $i) { $row['images']++; $alt = $i->getAttribute('alt');
        if (!$i->hasAttribute('alt')) { $row['noalt']++; if (count($row['noalt_src']) < 5) $row['noalt_src'][] = $i->getAttribute('src'); } }
    $ogT = $x->evaluate('string(//meta[@property="og:title"]/@content)'); $ogI = $x->evaluate('string(//meta[@property="og:image"]/@content)');
    $vp = $x->evaluate('string(//meta[@name="viewport"]/@content)');
    // draft description: first real paragraph
    foreach ($x->query('//main//p|//p') as $para) { $t = trim(preg_replace('/\s+/', ' ', $para->textContent)); if (mb_strlen($t) >= 60 && strpos($t, '©') === false && stripos($t, 'cookie') === false) { $row['draft'] = $t; break; } }
    foreach ($x->query('//script|//style|//noscript|//nav|//footer') as $n) if ($n->parentNode) $n->parentNode->removeChild($n);
    $text = preg_replace('/\s+/', ' ', $d->textContent);
    $row['words'] = str_word_count(strip_tags($text));
    $words = array_count_values(array_filter(array_map(fn($w) => mb_strtolower(trim($w, "'-")), str_word_count(mb_strtolower($text), 1)), fn($w) => mb_strlen($w) > 3 && !isset($STOP[$w])));
    arsort($words); $row['kw'] = array_slice(array_keys(array_filter($words, fn($n) => $n >= 3)), 0, 5);
    $t = mb_strlen($title); $dl = mb_strlen($desc);
    if ($title === '') $row['issues'][] = ['no title', '']; elseif ($t < 20) $row['issues'][] = ['title short', "$t"]; elseif ($t > 65) $row['issues'][] = ['title long', "$t"];
    if ($desc === '') $row['issues'][] = ['no meta description', '']; elseif ($dl < 70) $row['issues'][] = ['description short', "$dl"]; elseif ($dl > 165) $row['issues'][] = ['description long', "$dl"];
    if ($canon === '') $row['issues'][] = ['no canonical', ''];
    if ($row['h1'] === 0) $row['issues'][] = ['no h1', '']; elseif ($row['h1'] > 1) $row['issues'][] = ['multiple h1', (string)$row['h1']];
    if ($row['noalt']) $row['issues'][] = ['images without alt', (string)$row['noalt']];
    if ($ogT === '') $row['issues'][] = ['no og:title', '']; if ($ogI === '') $row['issues'][] = ['no og:image', ''];
    if ($vp === '') $row['issues'][] = ['no viewport', ''];
    if (strpos($robots, 'noindex') !== false) $row['issues'][] = ['noindex', ''];
    // pages that are naturally short (forms, listings, single announcements, messages) get a lower bar
    $thinMin = preg_match('~/(schools|core-values|news-single)(\.php)?([?/]|$)|-site/?$~', $pathOf($u) . ' ' . $pathOf($r['final'])) ? 60 : (preg_match('~/(contact|admissions-enquiries|photo-gallery|graduation-list|aspire-magazine|anu-voice|registrar-message|leadership-message|news-single|schools/[a-z]+|tenders|resources|events)(\.php)?([?/]|$)~', $pathOf($u) . ' ' . $pathOf($r['final'])) ? 80 : 150);
    if ($row['words'] < $thinMin) $row['issues'][] = ['thin content', $row['words'] . ' words (aim for ' . max(150, $thinMin) . '+)'];
    if ($r['time'] > 2.0) $row['issues'][] = ['slow', round($r['time'], 1) . 's'];
    $row['title'] = $title; $row['desc'] = $desc; $row['canon'] = $canon;
    $pages[] = $row;
    foreach ($x->query('//a[@href]') as $a) {
        $n = norm($a->getAttribute('href'), $u, $origin);
        if (!$n || strpos($n, $origin . $basePath) !== 0) continue;
        $nk = rtrim($n, '/'); $inl[$nk] = ($inl[$nk] ?? 0) + 1;
        if (!isset($seen[$n]) && !preg_match('~\.(pdf|jpe?g|png|gif|webp|svg|zip|docx?|xlsx?|pptx?|mp4|css|js)(\?|$)~i', $n) && !preg_match('~/(admin|logout|login)(/|\?|$)~', $n)) { $seen[$n] = 1; $queue[] = [$n, $u]; }
    }
}
// duplicates among pages that are their own canonical address
$tt = $dd = [];
$self = fn($pg) => $pg['canon'] === '' || rtrim($pathOf($pg['canon']), '/') === rtrim($pathOf($pg['url']), '/');
foreach ($pages as $i => $pg) { if (!$self($pg)) continue; if ($pg['title'] !== '') $tt[$pg['title']][] = $i; if ($pg['desc'] !== '') $dd[$pg['desc']][] = $i; }
foreach ($tt as $ix) if (count($ix) > 1) foreach ($ix as $i) $pages[$i]['issues'][] = ['duplicate title', count($ix) . ' pages'];
foreach ($dd as $ix) if (count($ix) > 1) foreach ($ix as $i) $pages[$i]['issues'][] = ['duplicate description', count($ix) . ' pages'];

// scoring and priorities
$issueStats = []; $kwSite = []; $out = []; $sum = 0;
foreach ($pages as $pg) {
    $w = 0; $labels = [];
    foreach ($pg['issues'] as [$k, $detail]) {
        $rule = $RULES[$k] ?? [2,'Developer','Low','']; $w += $rule[0];
        $labels[] = $k . ($detail !== '' ? " ($detail)" : '');
        $issueStats[$k]['pages'] = ($issueStats[$k]['pages'] ?? 0) + 1;
    }
    $in = $inl[rtrim($pg['url'], '/')] ?? 0; $depth = substr_count(trim($pathOf($pg['url']), '/'), '/');
    $health = max(0, 100 - 3 * $w); $sum += $health;
    $prio = (int)round($w * (1 + log(1 + $in) / 2) * ($depth <= 1 ? 1.5 : 1));
    foreach ($pg['kw'] as $k) $kwSite[$k] = ($kwSite[$k] ?? 0) + 1;
    $draft = '';
    if ($pg['draft'] !== '' && array_intersect(array_column($pg['issues'], 0), ['no meta description', 'description short'])) {
        $draft = trim($pg['draft']); if (mb_strlen($draft) > 155) { $draft = mb_substr($draft, 0, 155); $draft = preg_replace('/\s+\S*$/u', '', $draft) . '…'; }
    }
    $out[] = ['url'=>$pg['url'], 'path'=>$pathOf($pg['url']), 'code'=>$pg['code'], 'title'=>$pg['title'], 'desc'=>$pg['desc'], 'words'=>$pg['words'], 'h1'=>$pg['h1'],
        'images'=>$pg['images'], 'noalt'=>$pg['noalt'], 'noalt_src'=>$pg['noalt_src'], 'inlinks'=>$in, 'load'=>$pg['time'], 'issues'=>$labels, 'keys'=>array_column($pg['issues'], 0),
        'health'=>$health, 'priority'=>$prio, 'draft'=>$draft, 'kw'=>$pg['kw'], 'from'=>$pg['from'] ?? ''];
}
foreach ($issueStats as $k => &$s) { $r = $RULES[$k] ?? [2,'Developer','Low','']; $s += ['weight'=>$r[0], 'owner'=>$r[1], 'impact'=>$r[2], 'fix'=>$r[3]]; } unset($s);
arsort($kwSite);
$n = count($out); $bad = count(array_filter($out, fn($o) => array_diff($o['keys'], ['noindex'])));
$report = ['generated'=>time(), 'start'=>$start, 'summary'=>['pages'=>$n, 'with_issues'=>$bad, 'score'=>$n ? (int)round($sum / $n) : 0,
    'avg_load'=>$n ? round(array_sum(array_column($out, 'load')) / $n, 2) : 0, 'words'=>array_sum(array_column($out, 'words')), 'images'=>array_sum(array_column($out, 'images')), 'noalt'=>array_sum(array_column($out, 'noalt'))],
    'issues'=>$issueStats, 'pages'=>$out, 'keywords'=>array_slice($kwSite, 0, 25, true), 'broken'=>$broken];

// keep the previous run for comparison, save this run, extend the history
if (is_file("$outDir/report.json")) @copy("$outDir/report.json", "$outDir/report.prev.json");
file_put_contents("$outDir/report.json", json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
$hist = is_file("$outDir/history.json") ? (json_decode((string)file_get_contents("$outDir/history.json"), true) ?: []) : [];
$hist[] = ['t'=>time(), 'score'=>$report['summary']['score'], 'pages'=>$n, 'with_issues'=>$bad, 'issues'=>array_map(fn($s) => $s['pages'], $issueStats)];
file_put_contents("$outDir/history.json", json_encode(array_slice($hist, -40)));
$f = fopen("$outDir/seo-report.csv", 'w');
fputcsv($f, ['url','status','title','description','issues','words','h1','images','images_no_alt','links_to_page','load_seconds','priority','suggested_description'], ',', '"', '');
foreach ($out as $o) fputcsv($f, [$o['url'], $o['code'], $o['title'], $o['desc'], implode('; ', $o['issues']), $o['words'], $o['h1'], $o['images'], $o['noalt'], $o['inlinks'], $o['load'], $o['priority'], $o['draft']], ',', '"', '');
fclose($f);

echo "\nSEO AUDIT  $start\nHealth score: {$report['summary']['score']}/100   Pages checked: $n   Pages with issues: $bad\n\nISSUES (pages affected / who fixes it)\n";
uasort($issueStats, fn($a, $b) => $b['pages'] <=> $a['pages']);
foreach ($issueStats as $k => $s) printf("  %-24s %3d   %s\n", $k, $s['pages'], $s['owner']);
echo "\nFIX FIRST (highest priority)\n";
$top = $out; usort($top, fn($a, $b) => $b['priority'] <=> $a['priority']);
foreach (array_slice($top, 0, 15) as $o) if ($o['priority'] > 0) echo "  [{$o['priority']}] {$o['path']}\n      - " . implode("\n      - ", $o['issues']) . "\n";
echo "\nReport saved in $outDir (report.json, seo-report.csv)\n";
