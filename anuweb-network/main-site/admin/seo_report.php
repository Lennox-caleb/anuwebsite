<?php
require_once __DIR__ . '/includes/auth.php';
require_role(['marketing','super_admin']);

$root = __DIR__ . '/seo-data';
if (!is_dir($root)) @mkdir($root, 0775, true);
$net = dirname(__DIR__, 2);                                   // .../anuweb-network
$sites = ['main-site' => 'Main site'];
foreach (glob($net . '/*-site', GLOB_ONLYDIR) ?: [] as $d) { $k = basename($d); if ($k !== 'main-site') $sites[$k] = ucwords(str_replace(['-site', '-'], ['', ' '], $k)); }
$site = $_GET['site'] ?? $_POST['site'] ?? 'main-site';
if ($site !== 'all' && !isset($sites[$site])) $site = 'main-site';
$dir  = $root . '/' . ($site === 'all' ? 'main-site' : $site);
$lock = $root . '/running.lock'; $log = $root . '/audit.log';

// ---- download CSV
if (isset($_GET['download']) && is_file($dir . '/seo-report.csv')) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="anu-seo-' . $site . '-' . date('Y-m-d', filemtime($dir . '/seo-report.csv')) . '.csv"');
    readfile($dir . '/seo-report.csv'); exit;
}

// ---- run audit (background)
$msg = '';
$running = is_file($lock) && (time() - filemtime($lock) < 1800);
if (is_file($lock) && !$running) @unlink($lock);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'run' && csrf_check() && !$running) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $origin = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    $netUrl = dirname(BASE_URL);
    $php = (defined('PHP_BINARY') && PHP_BINARY && stripos(PHP_BINARY, 'apache') === false && is_executable(PHP_BINARY)) ? PHP_BINARY : '/usr/bin/php';
    $targets = $site === 'all' ? array_keys($sites) : [$site];
    $cmds = [];
    foreach ($targets as $t) {
        $o = $root . '/' . $t; if (!is_dir($o)) @mkdir($o, 0775, true);
        $cmds[] = escapeshellarg($php) . ' ' . escapeshellarg(__DIR__ . '/includes/seo-audit.php') . ' ' . escapeshellarg($origin . $netUrl . '/' . $t . '/') . ' 400 ' . escapeshellarg($o);
    }
    if (function_exists('exec')) {
        @touch($lock);
        @exec('(' . implode(' ; ', $cmds) . ' > ' . escapeshellarg($log) . ' 2>&1 ; rm -f ' . escapeshellarg($lock) . ') > /dev/null 2>&1 &');
        $running = true; $msg = 'Audit started. It takes a few minutes' . (count($targets) > 1 ? ' per site' : '') . '; this page refreshes by itself.';
    } else $msg = 'This server does not allow the page to start the audit. Run it from PuTTY instead.';
}

function seo_load(string $f): ?array { return is_file($f) ? (json_decode((string)file_get_contents($f), true) ?: null) : null; }
function seo_ago(int $t): string { return date('d M Y, H:i', $t); }
$owners = ['Content team'=>'success', 'Developer'=>'primary', 'Marketing'=>'info'];
$impactCls = ['High'=>'danger', 'Medium'=>'warning', 'Low'=>'secondary', 'Info'=>'light'];

$pageTitle = 'SEO Report';
require __DIR__ . '/includes/admin_header.php';
if ($running) echo '<meta http-equiv="refresh" content="20">';
$self = '?site=' . urlencode($site);
?>
<style>
 .seo-tabs a{display:inline-block;padding:.3rem .75rem;border-radius:2rem;font-size:.85rem;text-decoration:none;color:#333;background:#f1efe9;margin:0 .25rem .4rem 0}
 .seo-tabs a.on{background:#16140F;color:#FAC823}
 .seo-kpi .v{font-size:1.9rem;font-weight:700;line-height:1.1} .seo-kpi .l{font-size:.78rem;color:#777}
 .seo-h{font-size:1.05rem;font-weight:700;margin:1.6rem 0 .6rem}
 .seo-sub{font-size:.8rem;color:#777;margin:-.4rem 0 .8rem}
 .seo-draft{font-size:.8rem;background:#faf8f2;border:1px dashed #d9d3c4;border-radius:.4rem;padding:.4rem .6rem;margin-top:.35rem}
</style>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
  <div class="seo-tabs">
    <a href="?site=all" class="<?= $site === 'all' ? 'on' : '' ?>">All sites</a>
    <?php foreach ($sites as $k => $label): ?><a href="?site=<?= h($k) ?>" class="<?= $site === $k ? 'on' : '' ?>"><?= h($label) ?></a><?php endforeach; ?>
  </div>
  <div class="d-flex gap-2">
    <?php if ($site !== 'all' && is_file($dir . '/seo-report.csv')): ?><a class="btn btn-outline-anu" href="?download=1&site=<?= h($site) ?>"><i class="bi bi-download me-1"></i>CSV</a><?php endif; ?>
    <form method="post" class="m-0"><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="run"><input type="hidden" name="site" value="<?= h($site) ?>">
      <button class="btn btn-apply" <?= $running ? 'disabled' : '' ?>><i class="bi bi-arrow-repeat me-1"></i><?= $running ? 'Audit running&hellip;' : ($site === 'all' ? 'Audit all sites' : 'Run audit now') ?></button>
    </form>
  </div>
</div>
<?php if ($msg): ?><div class="alert alert-info py-2"><?= h($msg) ?></div><?php endif; ?>

<?php
// ================= ALL SITES OVERVIEW =================
if ($site === 'all'):
  $tot = ['p'=>0,'i'=>0]; $rowsO = [];
  foreach ($sites as $k => $label) { $r = seo_load($root . '/' . $k . '/report.json'); $rowsO[$k] = $r; if ($r) { $tot['p'] += $r['summary']['pages']; $tot['i'] += $r['summary']['with_issues']; } }
  $done = array_filter($rowsO); $avg = $done ? (int)round(array_sum(array_map(fn($r) => $r['summary']['score'], $done)) / count($done)) : 0;
?>
<div class="row g-3 mb-3 seo-kpi">
  <div class="col-6 col-lg-3"><div class="card-anu"><div class="body"><div class="l">Average health score</div><div class="v"><?= $done ? $avg : '–' ?><small class="fs-6 text-muted">/100</small></div></div></div></div>
  <div class="col-6 col-lg-3"><div class="card-anu"><div class="body"><div class="l">Sites audited</div><div class="v"><?= count($done) ?> <small class="fs-6 text-muted">of <?= count($sites) ?></small></div></div></div></div>
  <div class="col-6 col-lg-3"><div class="card-anu"><div class="body"><div class="l">Pages checked</div><div class="v"><?= $tot['p'] ?></div></div></div></div>
  <div class="col-6 col-lg-3"><div class="card-anu"><div class="body"><div class="l">Pages needing work</div><div class="v"><?= $tot['i'] ?></div></div></div></div>
</div>
<div class="seo-h">Which site needs attention first?</div>
<div class="card-anu"><div class="body p-0"><table class="table table-anu mb-0">
  <thead><tr><th>Site</th><th>Health</th><th>Pages</th><th>Need work</th><th>Biggest problem</th><th>Last audit</th></tr></thead><tbody>
  <?php
  uasort($sites, fn($a, $b) => 0);
  $order = array_keys($sites); usort($order, fn($a, $b) => ($rowsO[$a]['summary']['score'] ?? 101) <=> ($rowsO[$b]['summary']['score'] ?? 101));
  foreach ($order as $k): $r = $rowsO[$k]; ?>
    <tr>
      <td><a href="?site=<?= h($k) ?>"><?= h($sites[$k]) ?></a></td>
      <?php if ($r): $top = $r['issues']; uasort($top, fn($a, $b) => ($b['pages'] * $b['weight']) <=> ($a['pages'] * $a['weight'])); $tk = key($top); ?>
        <td><span class="badge text-bg-<?= $r['summary']['score'] >= 80 ? 'success' : ($r['summary']['score'] >= 60 ? 'warning' : 'danger') ?>"><?= (int)$r['summary']['score'] ?></span></td>
        <td><?= (int)$r['summary']['pages'] ?></td><td><?= (int)$r['summary']['with_issues'] ?></td>
        <td class="small"><?= $tk ? h($tk) . ' (' . (int)$top[$tk]['pages'] . ' pages)' : '—' ?></td>
        <td class="small text-muted"><?= seo_ago((int)$r['generated']) ?></td>
      <?php else: ?><td colspan="5" class="text-muted small">Not audited yet</td><?php endif; ?>
    </tr>
  <?php endforeach; ?></tbody></table></div></div>
<p class="seo-sub mt-2">Lowest score first, so the top row is where effort pays off most. Click a site for its action plan.</p>
<?php require __DIR__ . '/includes/admin_footer.php'; return; endif;

// ================= SINGLE SITE =================
$R = seo_load($dir . '/report.json'); $P = seo_load($dir . '/report.prev.json'); $H = seo_load($dir . '/history.json') ?: [];
if (!$R): ?>
<div class="card-anu"><div class="body text-center py-5">
  <p class="mb-1 fw-semibold">No SEO data for <?= h($sites[$site]) ?> yet</p>
  <p class="text-muted small mb-0">Click <strong>Run audit now</strong>. It reads every page the way Google does and tells you what to fix, who should fix it, and in what order.</p>
</div></div>
<?php require __DIR__ . '/includes/admin_footer.php'; return; endif;

$S = $R['summary']; $pagesL = $R['pages'];
$prevScore = $P['summary']['score'] ?? null; $delta = $prevScore === null ? null : $S['score'] - $prevScore;
// what changed since the previous audit
$fixed = $new = 0;
if ($P) {
    $was = []; foreach ($P['pages'] as $pg) foreach ($pg['keys'] as $k) $was[$pg['path'] . '|' . $k] = 1;
    $now = []; foreach ($pagesL as $pg) foreach ($pg['keys'] as $k) $now[$pg['path'] . '|' . $k] = 1;
    $fixed = count(array_diff_key($was, $now)); $new = count(array_diff_key($now, $was));
}
// action plan
$plan = $R['issues']; uasort($plan, fn($a, $b) => ($b['pages'] * $b['weight']) <=> ($a['pages'] * $a['weight']));
$plan = array_filter($plan, fn($p) => $p['weight'] > 0);
$byOwner = [];
foreach ($plan as $k => $p) $byOwner[$p['owner']] = ($byOwner[$p['owner']] ?? 0) + $p['pages'];
$filter = $_GET['filter'] ?? ''; $ownerF = $_GET['owner'] ?? '';
$top = array_values(array_filter($pagesL, fn($p) => $p['priority'] > 0)); usort($top, fn($a, $b) => $b['priority'] <=> $a['priority']);
?>
<p class="text-muted small mb-3"><?= h($sites[$site]) ?> &middot; last audit <?= seo_ago((int)$R['generated']) ?><?= $running ? ' &middot; <strong>a new audit is running&hellip;</strong>' : '' ?></p>

<div class="row g-3 mb-2 seo-kpi">
  <div class="col-6 col-lg-3"><div class="card-anu"><div class="body"><div class="l">SEO health</div>
    <div class="v"><?= (int)$S['score'] ?><small class="fs-6 text-muted">/100</small>
    <?php if ($delta !== null && $delta != 0): ?><small class="fs-6 <?= $delta > 0 ? 'text-success' : 'text-danger' ?>"><?= $delta > 0 ? '▲' : '▼' ?> <?= abs($delta) ?></small><?php endif; ?></div>
    <div class="l"><?= $delta === null ? 'first audit' : 'vs previous audit' ?></div></div></div></div>
  <div class="col-6 col-lg-3"><div class="card-anu"><div class="body"><div class="l">Pages needing work</div><div class="v"><?= (int)$S['with_issues'] ?> <small class="fs-6 text-muted">of <?= (int)$S['pages'] ?></small></div></div></div></div>
  <div class="col-6 col-lg-3"><div class="card-anu"><div class="body"><div class="l">Images without alt text</div><div class="v"><?= (int)$S['noalt'] ?> <small class="fs-6 text-muted">of <?= (int)$S['images'] ?></small></div></div></div></div>
  <div class="col-6 col-lg-3"><div class="card-anu"><div class="body"><div class="l">Average load time</div><div class="v"><?= h((string)$S['avg_load']) ?><small class="fs-6 text-muted"> s</small></div><div class="l"><?= $S['avg_load'] <= 1 ? 'fast' : ($S['avg_load'] <= 2 ? 'acceptable' : 'too slow') ?></div></div></div></div>
</div>
<?php if ($P): ?><p class="seo-sub">Since the previous audit: <strong class="text-success"><?= $fixed ?> problem<?= $fixed == 1 ? '' : 's' ?> fixed</strong>, <strong class="<?= $new ? 'text-danger' : '' ?>"><?= $new ?> new</strong>.</p><?php endif; ?>

<?php if (count($H) > 1): $pts = array_slice($H, -20); $w = 600; $hgt = 90; $n = count($pts); $path = [];
  foreach ($pts as $i => $pt) $path[] = round($i * ($w / max(1, $n - 1)), 1) . ',' . round($hgt - ($pt['score'] / 100) * $hgt, 1); ?>
<div class="card-anu mb-2"><div class="body"><div class="l small text-muted mb-1">Health score over time (<?= $n ?> audits)</div>
  <svg viewBox="-6 -6 <?= $w + 12 ?> <?= $hgt + 12 ?>" width="100%" height="90" role="img" aria-label="Score trend"><polyline fill="none" stroke="#FAC823" stroke-width="3" points="<?= implode(' ', $path) ?>"/>
  <?php foreach ($path as $pp): [$cx, $cy] = explode(',', $pp); ?><circle cx="<?= $cx ?>" cy="<?= $cy ?>" r="3.5" fill="#16140F"/><?php endforeach; ?></svg></div></div>
<?php endif; ?>

<div class="seo-h">1. Decisions: what to do next</div>
<p class="seo-sub">Ranked by how much each problem hurts search visibility across the site. Share the list with the owner named.</p>
<?php if ($byOwner): ?><div class="mb-2"><?php foreach ($byOwner as $o => $c): ?><span class="badge text-bg-<?= $owners[$o] ?? 'secondary' ?> me-1"><?= h($o) ?>: <?= $c ?> fixes</span><?php endforeach; ?></div><?php endif; ?>
<div class="card-anu"><div class="body p-0"><table class="table table-anu mb-0">
  <thead><tr><th style="width:34%">Problem</th><th>What to do</th><th>Owner</th><th>Impact</th><th class="text-end">Pages</th></tr></thead><tbody>
  <?php foreach ($plan as $k => $p): ?>
    <tr><td class="fw-semibold"><a href="<?= $self ?>&filter=<?= urlencode($k) ?>#pages"><?= h(ucfirst($k)) ?></a></td><td class="small"><?= h($p['fix']) ?></td>
      <td><span class="badge text-bg-<?= $owners[$p['owner']] ?? 'secondary' ?>"><?= h($p['owner']) ?></span></td>
      <td><span class="badge text-bg-<?= $impactCls[$p['impact']] ?? 'secondary' ?>"><?= h($p['impact']) ?></span></td><td class="text-end"><?= (int)$p['pages'] ?></td></tr>
  <?php endforeach; if (!$plan): ?><tr><td colspan="5" class="text-center text-muted py-4">Nothing to fix. 🎉</td></tr><?php endif; ?></tbody></table></div></div>

<div class="seo-h">2. Fix these pages first</div>
<p class="seo-sub">Priority combines how many problems a page has with how important it is (how many pages link to it, and how close it is to the home page).</p>
<div class="card-anu"><div class="body p-0"><table class="table table-anu mb-0">
  <thead><tr><th>Page</th><th>Problems</th><th class="text-end">Priority</th></tr></thead><tbody>
  <?php foreach (array_slice($top, 0, 15) as $pg): ?>
    <tr><td class="small"><a href="<?= h($pg['url']) ?>" target="_blank" rel="noopener"><?= h($pg['path']) ?></a><div class="text-muted"><?= h($pg['title']) ?></div>
      <?php if ($pg['draft'] !== ''): ?><div class="seo-draft"><strong>Suggested description</strong> (<?= mb_strlen($pg['draft']) ?>): <span class="draft-text"><?= h($pg['draft']) ?></span>
        <button type="button" class="btn btn-sm btn-outline-secondary py-0 ms-1" onclick="navigator.clipboard.writeText(this.previousElementSibling.textContent);this.textContent='Copied'">Copy</button></div><?php endif; ?></td>
      <td><?php foreach ($pg['issues'] as $i): ?><span class="badge text-bg-warning me-1 mb-1"><?= h($i) ?></span><?php endforeach; ?></td>
      <td class="text-end fw-semibold"><?= (int)$pg['priority'] ?></td></tr>
  <?php endforeach; if (!$top): ?><tr><td colspan="3" class="text-center text-muted py-4">No priority pages.</td></tr><?php endif; ?></tbody></table></div></div>

<div class="seo-h" id="pages">3. All pages</div>
<div class="mb-2 small">
  Filter: <a href="<?= $self ?>#pages">everything</a>
  <?php foreach ($plan as $k => $p): ?> &middot; <a href="<?= $self ?>&filter=<?= urlencode($k) ?>#pages" <?= $filter === $k ? 'class="fw-bold"' : '' ?>><?= h($k) ?></a><?php endforeach; ?>
</div>
<div class="card-anu"><div class="body p-0"><table class="table table-anu mb-0">
  <thead><tr><th>Page</th><th>Words</th><th>Links in</th><th>Load</th><th>Problems</th></tr></thead><tbody>
  <?php $shown = 0; foreach ($pagesL as $pg): if ($filter !== '' ? !in_array($filter, $pg['keys'], true) : !array_diff($pg['keys'], ['noindex'])) continue; $shown++; if ($shown > 200) break; ?>
    <tr><td class="small"><a href="<?= h($pg['url']) ?>" target="_blank" rel="noopener"><?= h($pg['path']) ?></a><div class="text-muted"><?= h($pg['title']) ?> (<?= mb_strlen($pg['title']) ?>)</div></td>
      <td class="small"><?= (int)$pg['words'] ?></td><td class="small"><?= (int)$pg['inlinks'] ?></td><td class="small"><?= h((string)$pg['load']) ?>s</td>
      <td><?php foreach ($pg['issues'] as $i): ?><span class="badge text-bg-warning me-1 mb-1"><?= h($i) ?></span><?php endforeach; ?></td></tr>
  <?php endforeach; if (!$shown): ?><tr><td colspan="5" class="text-center text-muted py-4">No pages match.</td></tr><?php endif; ?></tbody></table></div></div>

<?php $alt = array_values(array_filter($pagesL, fn($p) => $p['noalt'] > 0)); usort($alt, fn($a, $b) => $b['noalt'] <=> $a['noalt']); if ($alt): ?>
<div class="seo-h">4. Images that need alt text</div>
<p class="seo-sub">Alt text helps Google Images, screen-reader users and ranking. Content team: edit the page or upload and fill the Alt field.</p>
<div class="card-anu"><div class="body p-0"><table class="table table-anu mb-0"><thead><tr><th>Page</th><th>Missing</th><th>Examples</th></tr></thead><tbody>
  <?php foreach (array_slice($alt, 0, 25) as $pg): ?><tr><td class="small"><a href="<?= h($pg['url']) ?>" target="_blank" rel="noopener"><?= h($pg['path']) ?></a></td><td><?= (int)$pg['noalt'] ?> of <?= (int)$pg['images'] ?></td>
    <td class="small text-muted"><?= h(implode(', ', array_map('basename', array_filter($pg['noalt_src'])))) ?></td></tr><?php endforeach; ?></tbody></table></div></div>
<?php endif; ?>

<?php $thin = array_values(array_filter($pagesL, fn($p) => in_array('thin content', $p['keys'], true))); usort($thin, fn($a, $b) => $b['inlinks'] <=> $a['inlinks']); if ($thin): ?>
<div class="seo-h">5. Content to write</div>
<p class="seo-sub">Pages with too little text to rank. Pages that many others link to are listed first &mdash; improving them gives the biggest return. Aim for 300+ words: who it is for, key facts, requirements, fees or dates, contacts and a few FAQs.</p>
<div class="card-anu"><div class="body p-0"><table class="table table-anu mb-0"><thead><tr><th>Page</th><th>Words now</th><th>Links in</th><th>Topics it already mentions</th></tr></thead><tbody>
  <?php foreach (array_slice($thin, 0, 20) as $pg): ?><tr><td class="small"><a href="<?= h($pg['url']) ?>" target="_blank" rel="noopener"><?= h($pg['path']) ?></a></td><td><?= (int)$pg['words'] ?></td><td><?= (int)$pg['inlinks'] ?></td><td class="small text-muted"><?= h(implode(', ', $pg['kw'])) ?></td></tr><?php endforeach; ?></tbody></table></div></div>
<?php endif; ?>

<?php if (!empty($R['keywords'])): ?>
<div class="seo-h">6. What this site talks about</div>
<p class="seo-sub">Words used most across pages. If a programme or service you want to be found for is missing here, add pages or text about it.</p>
<div><?php foreach ($R['keywords'] as $kw => $c): ?><span class="badge text-bg-light border me-1 mb-1"><?= h($kw) ?> <span class="text-muted">&times;<?= (int)$c ?> pages</span></span><?php endforeach; ?></div>
<?php endif; ?>

<?php if (!empty($R['broken'])): ?>
<div class="seo-h">7. Broken links</div>
<div class="card-anu"><div class="body p-0"><table class="table table-anu mb-0"><thead><tr><th>Broken address</th><th>Error</th><th>Link found on</th></tr></thead><tbody>
  <?php foreach ($R['broken'] as $b): ?><tr><td class="small"><?= h($b['url']) ?></td><td><?= (int)$b['code'] ?></td><td class="small"><a href="<?= h($b['from']) ?>" target="_blank" rel="noopener"><?= h(parse_url($b['from'], PHP_URL_PATH)) ?></a></td></tr><?php endforeach; ?></tbody></table></div></div>
<?php endif; ?>

<p class="text-muted small mt-4">Titles: about 30&ndash;62 characters. Descriptions: 70&ndash;158. Google search clicks, impressions and rankings appear in Google Search Console once the website is on its public domain; connect that next for the full picture.</p>
<?php require __DIR__ . '/includes/admin_footer.php'; ?>
