<?php
require __DIR__ . '/bootstrap.php';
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
    ?><!DOCTYPE html>
<html lang="ka">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($title) ?> - Photo Booth Admin</title>
<link rel="stylesheet" href="<?= e(file_url('assets/admin.css')) ?>">
</head>
<body>
<header class="top">
  <a class="brand" href="<?= e(base_url('admin/')) ?>">📸 Photo Booth</a>
  <?php if (!empty($_SESSION['pb_admin'])): ?>
  <nav>
    <a href="<?= e(base_url('admin/')) ?>">ღონისძიებები</a>
    <a href="<?= e(base_url('admin/event.php')) ?>">+ ახალი</a>
    <a href="<?= e(base_url('admin/password.php')) ?>">პაროლი</a>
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
    $map = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($map[$info[2]])) {
        throw new RuntimeException('დასაშვებია მხოლოდ JPG, PNG ან WEBP (' . $field . ')');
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
    return base_url('booth.php?e=' . urlencode($ev['slug']) . '&t=' . $ev['booth_token']);
}
