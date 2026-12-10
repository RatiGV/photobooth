<?php
declare(strict_types=1);
define('PB_ROOT', dirname(__DIR__));
if (!is_file(PB_ROOT . '/config.php')) {
    http_response_code(500);
    exit('config.php not found. Copy config.sample.php to config.php and fill it in.');
}
$GLOBALS['PB_CFG'] = require PB_ROOT . '/config.php';
date_default_timezone_set($GLOBALS['PB_CFG']['timezone'] ?? 'Asia/Tbilisi');
const PB_CODE_ALPHABET = '23456789abcdefghjkmnpqrstuvwxyz';
function cfg(string $key, $default = null)
{
    return $GLOBALS['PB_CFG'][$key] ?? $default;
}
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . cfg('db_host') . ';dbname=' . cfg('db_name') . ';charset=utf8mb4';
        $pdo = new PDO($dsn, (string)cfg('db_user'), (string)cfg('db_pass'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}
function base_url(string $path = ''): string
{
    return rtrim((string)cfg('base_url'), '/') . '/' . ltrim($path, '/');
}
function e($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}
function pb_session(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_name('pbsess');
        session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'path' => '/']);
        session_start();
    }
}
function csrf_token(): string
{
    pb_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}
function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}
function csrf_check(): void
{
    pb_session();
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Invalid form token, go back and reload the page.');
    }
}
function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}
function json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function setting_get(string $name, ?string $default = null): ?string
{
    $st = db()->prepare('SELECT value FROM pb_settings WHERE name = ?');
    $st->execute([$name]);
    $v = $st->fetchColumn();
    return $v === false ? $default : (string)$v;
}
function setting_set(string $name, string $value): void
{
    $st = db()->prepare('INSERT INTO pb_settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)');
    $st->execute([$name, $value]);
}
function event_by_slug(string $slug): ?array
{
    $st = db()->prepare('SELECT * FROM pb_events WHERE slug = ?');
    $st->execute([$slug]);
    $r = $st->fetch();
    return $r ?: null;
}
function event_by_id(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM pb_events WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    return $r ?: null;
}
function photo_by_code(string $code): ?array
{
    $st = db()->prepare('SELECT p.*, e.name AS event_name, e.slug AS event_slug FROM pb_photos p JOIN pb_events e ON e.id = p.event_id WHERE p.code = ?');
    $st->execute([$code]);
    $r = $st->fetch();
    return $r ?: null;
}
function valid_code(string $code): bool
{
    return (bool)preg_match('/^[' . PB_CODE_ALPHABET . ']{10}$/', $code);
}
// Short URLs need the rewrite rules from .htaccess (or nginx); set 'pretty_urls' => false in config.php without them.
function booth_url(array $ev): string
{
    return cfg('pretty_urls', true) ? base_url('booth/' . $ev['slug']) : base_url('booth.php?e=' . urlencode($ev['slug']));
}
function gallery_url(array $ev): string
{
    return cfg('pretty_urls', true) ? base_url('gallery/' . $ev['slug']) : base_url('gallery.php?e=' . urlencode($ev['slug']));
}
function guest_url(string $code): string
{
    return cfg('pretty_urls', true) ? base_url('p/' . $code) : base_url('p.php?c=' . $code);
}
function app_path(): string
{
    return rtrim((string)(parse_url(base_url(), PHP_URL_PATH) ?: '/'), '/') . '/';
}
// A booth device is authorized by a long-lived cookie holding the event's booth token (set after the PIN).
function booth_cookie_name(array $ev): string
{
    return 'pb_booth_' . $ev['id'];
}
function booth_is_authorized(array $ev): bool
{
    $t = (string)($_COOKIE[booth_cookie_name($ev)] ?? '');
    return $t !== '' && hash_equals($ev['booth_token'], $t);
}
function booth_authorize(array $ev): void
{
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    setcookie(booth_cookie_name($ev), $ev['booth_token'], ['expires' => time() + 2 * 365 * 86400, 'path' => app_path(), 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    $_COOKIE[booth_cookie_name($ev)] = $ev['booth_token'];
}
function booth_event(): array
{
    $slug = (string)($_REQUEST['e'] ?? '');
    $ev = $slug !== '' ? event_by_slug($slug) : null;
    if (!$ev || !$ev['is_active'] || !booth_is_authorized($ev)) {
        if (str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')) {
            json_out(['ok' => false, 'error' => 'forbidden'], 403);
        }
        http_response_code(403);
        exit('Booth link is invalid or the event is disabled.');
    }
    return $ev;
}
// key => [label, CSS/canvas filter]
function pb_filters(): array
{
    return [
        'none' => ['ორიგინალი', 'none'],
        'bw' => ['შავ-თეთრი', 'grayscale(1) contrast(1.15)'],
        'vintage' => ['ვინტაჟი', 'sepia(0.45) contrast(1.05) saturate(0.85) brightness(1.05)'],
        'warm' => ['თბილი', 'sepia(0.2) saturate(1.3) hue-rotate(-8deg) brightness(1.03)'],
        'cool' => ['ცივი', 'saturate(1.1) hue-rotate(12deg) brightness(1.03)'],
        'vivid' => ['მკვეთრი', 'saturate(1.5) contrast(1.1)'],
        'soft' => ['რბილი', 'brightness(1.08) contrast(0.9) saturate(0.9)'],
        // face effects drawn by assets/fx.js (face tracking), not CSS filters
        'cyborg' => ['კიბორგი', 'none'],
        'rainbow' => ['ცისარტყელა', 'none'],
        'bigmouth' => ['დიდი ღიმილი', 'none'],
        'neon' => ['კიბერპანკი', 'none'],
        'cartoon' => ['მულტფილმი', 'none'],
    ];
}
function event_filter_keys(array $ev): array
{
    $all = pb_filters();
    $keys = array_values(array_filter(array_map('trim', explode(',', (string)$ev['filters'])), fn($k) => isset($all[$k])));
    return $keys ?: ['none'];
}
// Font + shared design tokens, printed inside every page <head> before the page stylesheet.
function theme_head(): string
{
    return '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' . "\n" . '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Noto+Sans+Georgian:wght@300;400;500;600&amp;family=Poppins:wght@300;400;500;600&amp;display=swap">' . "\n" . '<link rel="stylesheet" href="' . e(file_url('assets/theme.css')) . '">' . "\n";
}
// True if $ip is in the country list (inc/geo_ranges.php, from RIPE NCC), a local/private address, or allowed in config.php.
function ip_allowed_for_admin(string $ip): bool
{
    if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP)) {
        return false;
    }
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return true;
    }
    foreach ((array)cfg('admin_allow_ips', []) as $rule) {
        $rule = trim((string)$rule);
        if ($rule === $ip) {
            return true;
        }
        if (str_contains($rule, '/') && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            [$net, $bits] = explode('/', $rule, 2);
            $mask = (int)$bits === 0 ? 0 : (-1 << (32 - (int)$bits)) & 0xFFFFFFFF;
            if (ip2long($net) !== false && (ip2long($ip) & $mask) === (ip2long($net) & $mask)) {
                return true;
            }
        }
    }
    $file = PB_ROOT . '/inc/geo_ranges.php';
    if (!is_file($file)) {
        return true;
    }
    $geo = require $file;
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        [$list, $key] = [$geo['v4'], ip2long($ip)];
        $cmp = fn($a, $b) => $a <=> $b;
    } else {
        [$list, $key] = [$geo['v6'], bin2hex(inet_pton($ip))];
        $cmp = fn($a, $b) => strcmp($a, $b);
    }
    $lo = 0;
    $hi = count($list) - 1;
    while ($lo <= $hi) {
        $mid = intdiv($lo + $hi, 2);
        if ($cmp($key, $list[$mid][0]) < 0) {
            $hi = $mid - 1;
        } elseif ($cmp($key, $list[$mid][1]) > 0) {
            $lo = $mid + 1;
        } else {
            return true;
        }
    }
    return false;
}
function file_url(?string $rel): ?string
{
    if (!$rel) {
        return null;
    }
    $abs = PB_ROOT . '/' . $rel;
    return base_url($rel) . (is_file($abs) ? '?v=' . filemtime($abs) : '');
}
function ensure_dir(string $absDir): void
{
    if (!is_dir($absDir) && !mkdir($absDir, 0775, true) && !is_dir($absDir)) {
        throw new RuntimeException('Cannot create folder ' . $absDir);
    }
}
function make_thumb(string $srcAbs, string $dstAbs, int $maxW = 420): bool
{
    if (!function_exists('imagecreatefromjpeg')) {
        return false;
    }
    $src = @imagecreatefromjpeg($srcAbs);
    if (!$src) {
        return false;
    }
    $w = imagesx($src);
    $h = imagesy($src);
    $nw = min($maxW, $w);
    $nh = (int)round($h * $nw / $w);
    $dst = imagecreatetruecolor($nw, $nh);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $ok = imagejpeg($dst, $dstAbs, 82);
    imagedestroy($src);
    imagedestroy($dst);
    return $ok;
}
// Page numbers with links: at most 10 numbers, first and last always shown, "..." for gaps.
// $url gets a page number and returns its link.
function pager_html(int $page, int $pages, callable $url): string
{
    if ($pages < 2) {
        return '';
    }
    $page = max(1, min($pages, $page));
    if ($pages <= 10) {
        $nums = range(1, $pages);
    } elseif ($page <= 6) {
        $nums = [...range(1, 8), $pages];
    } elseif ($page >= $pages - 5) {
        $nums = [1, ...range($pages - 7, $pages)];
    } else {
        $nums = [1, ...range($page - 3, $page + 3), $pages];
    }
    $out = '<nav class="pager" aria-label="გვერდები">';
    if ($page > 1) {
        $out .= '<a class="btn ghost small pg-nav" href="' . e($url($page - 1)) . '">← წინა</a>';
    }
    $prev = 0;
    foreach ($nums as $n) {
        if ($n - $prev > 1) {
            $out .= '<span class="pg-gap">…</span>';
        }
        $out .= $n === $page ? '<span class="pg-num pg-cur" aria-current="page">' . $n . '</span>' : '<a class="pg-num" href="' . e($url($n)) . '">' . $n . '</a>';
        $prev = $n;
    }
    if ($page < $pages) {
        $out .= '<a class="btn ghost small pg-nav" href="' . e($url($page + 1)) . '">შემდეგი →</a>';
    }
    return $out . '</nav>';
}
// Moves photos/GIFs (pb_photos rows) to another event, files and thumbnails included. Returns the number moved.
function move_photos(array $rows, array $to): int
{
    $dir = 'photos/' . $to['slug'];
    ensure_dir(PB_ROOT . '/' . $dir . '/thumbs');
    $move = function (?string $rel, string $sub) use ($dir): ?string {
        if (!$rel || str_contains($rel, '..')) {
            return $rel;
        }
        $dest = $dir . $sub . '/' . basename($rel);
        if ($dest !== $rel && is_file(PB_ROOT . '/' . $rel) && !rename(PB_ROOT . '/' . $rel, PB_ROOT . '/' . $dest)) {
            throw new RuntimeException('ფაილის გადატანა ვერ მოხერხდა: ' . $rel);
        }
        return $dest;
    };
    $up = db()->prepare('UPDATE pb_photos SET event_id = ?, file_path = ?, thumb_path = ? WHERE id = ?');
    $n = 0;
    foreach ($rows as $r) {
        $file = $move($r['file_path'], '');
        $thumb = $r['thumb_path'] ? $move($r['thumb_path'], '/thumbs') : null;
        $up->execute([$to['id'], $file, $thumb, $r['id']]);
        db()->prepare("DELETE FROM pb_print_jobs WHERE photo_id = ? AND status IN ('pending','printing')")->execute([$r['id']]);
        $n++;
    }
    return $n;
}
