<?php
/** Sitemap for this unit site: lists its public pages. Works on any domain or folder (built from the current request). */
header('Content-Type: application/xml; charset=utf-8');
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
if (!preg_match('/^[A-Za-z0-9.\-]+(:\d{1,5})?$/', $host)) { http_response_code(400); exit; }
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$dir  = rtrim(str_replace('\\', '/', dirname(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH))), '/');
$base = ($https ? 'https://' : 'http://') . $host . $dir;
$skip = ['sitemap','404','message','subscribe','search-ajax','dbtest','setup','login','logout','thank-you','coming-soon'];
$urls = [$base . '/'];
foreach (glob(__DIR__ . '/*.php') as $f) {
    $n = basename($f, '.php');
    if ($n === 'index' || in_array($n, $skip, true) || $n[0] === '_') continue;
    $urls[] = $base . '/' . rawurlencode($n);
}
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $u) echo '  <url><loc>' . htmlspecialchars($u, ENT_XML1) . "</loc></url>\n";
echo '</urlset>';
