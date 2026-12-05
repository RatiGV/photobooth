<?php
require __DIR__ . '/bootstrap.php';
// Admin panel only from Georgia (config.php: 'admin_geo_lock' => false to turn off, 'admin_allow_ips' for exceptions)
if (cfg('admin_geo_lock', true) && !ip_allowed_for_admin((string)($_SERVER['REMOTE_ADDR'] ?? ''))) {
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex');
    exit('<!DOCTYPE html><html lang="ka"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>403</title><body style="font-family:system-ui,sans-serif;max-width:520px;margin:15vh auto;padding:0 16px;color:#2a2a33"><h1 style="font-size:22px">წვდომა შეზღუდულია</h1><p>ადმინ პანელი ხელმისაწვდომია მხოლოდ საქართველოდან.</p><p style="color:#80808c;font-size:14px">თქვენი IP: ' . e($_SERVER['REMOTE_ADDR'] ?? '') . '</p></body></html>');
}
pb_session();
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');
function require_admin(): void
{
    if (empty($_SESSION['pb_admin'])) {
        redirect(base_url('admin/login.php'));
    }
}
function flash(?string $msg = null): ?string
{
    if ($msg !== null) {
        $_SESSION['flash'] = $msg;
        return null;
    }
    $m = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $m;
}
function admin_header(string $title): void
{
    $msg = flash();
    $cur = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $act = fn(array $pages): string => in_array($cur, $pages, true) ? ' class="active"' : '';
    ?><!DOCTYPE html>
<html lang="ka">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($title) ?> - Photo Booth Admin</title>
<?= theme_head() ?><link rel="stylesheet" href="<?= e(file_url('assets/admin.css')) ?>">
</head>
<body>
<header class="top">
  <a class="brand" href="<?= e(base_url('admin/')) ?>"><span class="orb"></span>Photo Booth</a>
  <?php if (!empty($_SESSION['pb_admin'])): ?>
  <nav>
    <a href="<?= e(base_url('admin/')) ?>"<?= $act(['index.php', 'photos.php']) ?: (!empty($_GET['id']) ? $act(['event.php']) : '') ?>><span class="ic">▦</span>ღონისძიებები</a>
    <a href="<?= e(base_url('admin/event.php')) ?>"<?= empty($_GET['id']) ? $act(['event.php']) : '' ?>><span class="ic">＋</span>ღონისძიება</a>
    <a href="<?= e(base_url('admin/password.php')) ?>"<?= $act(['password.php']) ?>><span class="ic">⚿</span>პაროლი</a>
    <form method="post" action="<?= e(base_url('admin/logout.php')) ?>"><?= csrf_field() ?><button class="link">გასვლა</button></form>
  </nav>
  <?php endif; ?>
</header>
<main class="wrap">
<?php if ($msg): ?><div class="flash"><?= e($msg) ?></div><?php endif; ?>
<?php
}
function admin_footer(): void
{
    echo "</main>\n<script src=\"" . e(file_url('assets/admin.js')) . "\"></script>\n</body>\n</html>";
}
// Saves an uploaded image for an event, returns the relative path or null if nothing uploaded.
function save_event_asset(string $field, int $eventId, string $name): ?string
{
    $f = $_FILES[$field] ?? null;
    if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        throw new RuntimeException('ფაილის ატვირთვა ვერ მოხერხდა (' . $field . ')');
    }
    $info = @getimagesize($f['tmp_name']);
    $map = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'];
    if (!$info || !isset($map[$info[2]])) {
        throw new RuntimeException('დასაშვებია მხოლოდ JPG, PNG, WEBP ან GIF (' . $field . ')');
    }
    $relDir = 'uploads/' . $eventId;
    ensure_dir(PB_ROOT . '/' . $relDir);
    $rel = $relDir . '/' . $name . '-' . time() . '.' . $map[$info[2]];
    if (!move_uploaded_file($f['tmp_name'], PB_ROOT . '/' . $rel)) {
        throw new RuntimeException('ფაილის შენახვა ვერ მოხერხდა');
    }
    return $rel;
}
function delete_rel_file(?string $rel): void
{
    if ($rel && !str_contains($rel, '..') && is_file(PB_ROOT . '/' . $rel)) {
        @unlink(PB_ROOT . '/' . $rel);
    }
}
function booth_link(array $ev): string
{
    return booth_url($ev);
}
