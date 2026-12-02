<?php
/** SEO helpers for the main site: titles, descriptions, canonical URLs and a safe fallback <h1>. */
if (!function_exists('anu_seo_title')) {

function anu_seo_title(string $page): string
{
    $site = (string)setting('site_name');
    $page = trim($page);
    if ($page === '' || strcasecmp($page, $site) === 0) return $site . ' | Christian University, Nairobi';
    $full = $page . ' | ' . $site;
    if (mb_strlen($full) <= 62) return $full;
    if (mb_strlen($page) <= 62) return $page;
    $cut = mb_substr($page, 0, 59);
    $sp = mb_strrpos($cut, ' ');
    if ($sp !== false && $sp > 30) $cut = mb_substr($cut, 0, $sp);
    return rtrim($cut, " ,;:-|") . '…';
}

function anu_seo_page_descriptions(): array
{
    return [
        'contact.php'            => 'Contact Africa Nazarene University: phone numbers, email addresses and the campus location in Nairobi, Kenya.',
        'board-of-trustees.php'  => 'Meet the Board of Trustees of Africa Nazarene University, who provide governance and oversight for the university.',
        'university-council.php' => 'Members of the Africa Nazarene University Council, the governing body of the university.',
        'management.php'         => 'Meet the senior management team of Africa Nazarene University.',
        'mission-vision.php'     => 'The mission and vision of Africa Nazarene University, a Christian university in Nairobi, Kenya.',
        'core-values.php'        => 'The core values that guide teaching, research and community life at Africa Nazarene University.',
        'resources.php'          => 'Download forms, policies, handbooks and other resources from Africa Nazarene University.',
        'governance.php'         => 'How Africa Nazarene University is governed: its governing bodies and leadership.',
        'orientation.php'        => 'Orientation for new students at Africa Nazarene University: what to expect and how to get started.',
        'orientation-pack.php'   => 'Download the Africa Nazarene University orientation pack for new students.',
        'student-life.php'       => 'Student life at Africa Nazarene University: clubs, chaplaincy, sports, services and community on our Nairobi campus.',
        'alumni.php'             => 'Stay connected with Africa Nazarene University: alumni news, events and ways to get involved.',
        'research.php'           => 'Research and publications from Africa Nazarene University.',
        'dvc-messages.php'       => 'Messages from the Deputy Vice-Chancellors of Africa Nazarene University.',
        'vc-message.php'         => 'A message from the Vice-Chancellor of Africa Nazarene University.',
        'leadership-message.php' => 'A message from the leadership of Africa Nazarene University.',
        'registrar-message.php'  => 'A message from the Registrar of Africa Nazarene University.',
        'who-we-are.php'         => 'Who we are: the story, identity and Christian heritage of Africa Nazarene University.',
        'events.php'             => 'Upcoming and past events at Africa Nazarene University.',
        'chancellor.php'         => 'Message from the Chancellor of Africa Nazarene University.',
        'admissions-how-to-apply.php' => 'How to apply to Africa Nazarene University: application steps, requirements and where to get help.',
        'schools.php'            => 'The five schools of Africa Nazarene University: Business, Law, Science and Technology, Humanities and Social Sciences, and Religion and Christian Ministry.',
        'vacancies.php'          => 'Current job vacancies and career opportunities at Africa Nazarene University.',
        'news-events.php'        => 'News and upcoming events from Africa Nazarene University, all in one place.',
        'news.php'               => 'The latest news, announcements and stories from Africa Nazarene University.',
    ];
}

function anu_seo_desc(?string $given): string
{
    $map  = anu_seo_page_descriptions();
    $file = basename($_SERVER['PHP_SELF'] ?? '');
    $d = trim(preg_replace('/\s+/', ' ', strip_tags((string)$given)));
    if ($d === '' || mb_strlen($d) < 70) {
        if ($file === 'programs.php') {
            $lv = preg_replace('/[^A-Za-z]/', '', (string)($_GET['level'] ?? ''));
            $alt = $lv !== '' ? "Browse $lv programmes at Africa Nazarene University, Nairobi, Kenya."
                              : 'Browse undergraduate, masters, PhD, diploma and certificate programmes at Africa Nazarene University.';
        } else {
            $alt = $map[$file] ?? '';
        }
        if ($alt !== '' && ($d === '' || mb_strlen($alt) > mb_strlen($d))) $d = $alt;
        if ($d === '') $d = trim((string)setting('mission'));
    }
    // too short: add the university and place, then a closing line, until it is a useful length
    foreach ([' — Africa Nazarene University, Nairobi, Kenya.' => 'Nazarene', ' Based in Nairobi, Kenya.' => 'Nairobi', ' Learn more on the official ANU website.' => 'official ANU'] as $add => $has) {
        if (mb_strlen($d) >= 70) break;
        if (stripos($d, $has) === false) $d = rtrim($d, '. ') . (strpos($add, '—') !== false ? '' : '.') . $add;
    }
    if (mb_strlen($d) > 158) {
        $cut = mb_substr($d, 0, 155);
        $sp = mb_strrpos($cut, ' ');
        if ($sp !== false && $sp > 100) $cut = mb_substr($cut, 0, $sp);
        $d = rtrim($cut, " ,;:-") . '…';
    }
    return $d;
}

/** Keeps only the query parameters that make a page different (article, programme, person...). */
function anu_seo_canonical_query(): string
{
    $keep = ['category', 'id', 'level', 'slug', 'who'];
    $q = [];
    foreach ($keep as $k) {
        if (isset($_GET[$k]) && is_string($_GET[$k]) && $_GET[$k] !== '' && strlen($_GET[$k]) < 200) $q[$k] = $_GET[$k];
    }
    if (isset($_GET['page']) && ctype_digit((string)$_GET['page']) && (int)$_GET['page'] > 1) $q['page'] = (int)$_GET['page'];
    return $q ? '?' . http_build_query($q) : '';
}

/** If a page ends up with no <h1>, add a hidden one so search engines and screen readers get a main heading. */
function anu_seo_h1_start(): void
{
    static $on = false;
    if ($on) return;
    $on = true;
    ob_start(function ($html) {
        if (stripos($html, '<body') === false || stripos($html, '<h1') !== false) return $html;
        $title = trim((string)($GLOBALS['pageTitle'] ?? ''));
        $text  = $title !== '' ? $title : (string)setting('site_name');
        $h1 = '<h1 class="visually-hidden">' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</h1>';
        return preg_replace('/(<body\b[^>]*>)/i', '$1' . "\n" . $h1, $html, 1);
    });
}

}
