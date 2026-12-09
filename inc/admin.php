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
// Image fields of an event (column => file name prefix)
function asset_fields(): array
{
    return ['background_file' => 'background', 'logo_file' => 'logo', 'start_bg_file' => 'start', 'overlay_file' => 'overlay', 'single_background_file' => 'single-bg', 'single_overlay_file' => 'single-overlay', 'gif_overlay_file' => 'gif-overlay'];
}
// Stores one uploaded image ($_FILES entry) in uploads/<event>/, returns the relative path.
function store_upload(array $f, int $eventId, string $name, string $field): string
{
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
    $rel = $relDir . '/' . $name . '-' . time() . '-' . bin2hex(random_bytes(3)) . '.' . $map[$info[2]];
    if (!move_uploaded_file($f['tmp_name'], PB_ROOT . '/' . $rel)) {
        throw new RuntimeException('ფაილის შენახვა ვერ მოხერხდა');
    }
    return $rel;
}
// Saves an uploaded image for an event, returns [relative path, original name] or null if nothing uploaded.
function save_event_asset(string $field, int $eventId, string $name): ?array
{
    $f = $_FILES[$field] ?? null;
    if (!$f || is_array($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    return [store_upload($f, $eventId, $name, $field), (string)$f['name']];
}
// "Add image" uploads (several files at once): list of [relative path, original name]
function save_event_asset_multi(string $input, int $eventId, string $name, string $field): array
{
    $f = $_FILES[$input] ?? null;
    if (!$f || !is_array($f['error'])) {
        return [];
    }
    $out = [];
    foreach ($f['error'] as $i => $err) {
        if ($err === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $one = ['name' => $f['name'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $err];
        $out[] = [store_upload($one, $eventId, $name, $field), (string)$f['name'][$i]];
    }
    return $out;
}
function asset_label(string $name): string
{
    $n = trim(preg_replace('/[\x00-\x1f]/u', '', $name));
    return mb_substr($n !== '' ? $n : 'სურათი', 0, 120);
}
// Templates of an event grouped by field; the active image of every field is always part of its list.
function event_asset_library(?array $ev): array
{
    $lib = [];
    if (!$ev) {
        return $lib;
    }
    $st = db()->prepare('SELECT id, field, file_path, name, created_at FROM pb_event_assets WHERE event_id = ? ORDER BY id');
    $st->execute([$ev['id']]);
    foreach ($st->fetchAll() as $r) {
        $lib[$r['field']][] = $r;
    }
    foreach (array_keys(asset_fields()) as $col) {
        $active = $ev[$col] ?? null;
        if ($active && !in_array($active, array_column($lib[$col] ?? [], 'file_path'), true)) {
            db()->prepare('INSERT INTO pb_event_assets (event_id, field, file_path, name) VALUES (?, ?, ?, ?)')->execute([$ev['id'], $col, $active, 'მიმდინარე (' . basename($active) . ')']);
            $lib[$col][] = ['id' => (int)db()->lastInsertId(), 'field' => $col, 'file_path' => $active, 'name' => 'მიმდინარე (' . basename($active) . ')', 'created_at' => (string)db()->query('SELECT NOW()')->fetchColumn()];
        }
    }
    return $lib;
}
// Dropdown of saved templates (choose the active one) + "add image" button. Placed under the field's upload.
function asset_picker(string $col, ?string $active, array $rows, string $accept): string
{
    $o = '<div class="tpl-row">';
    $o .= '<select class="tpl-select" id="tpl_' . e($col) . '" name="tpl[' . e($col) . ']" data-for="' . e($col) . '" aria-label="შაბლონი">';
    $o .= '<option value="none" data-url=""' . (!$active ? ' selected' : '') . '>— არცერთი —</option>';
    foreach ($rows as $i => $r) {
        $o .= '<option value="' . (int)$r['id'] . '" data-url="' . e(file_url($r['file_path'])) . '"' . ($r['file_path'] === $active ? ' selected' : '') . '>' . e(($i + 1) . '. ' . asset_label($r['name']) . ' · ' . date('d.m H:i', strtotime((string)$r['created_at']))) . '</option>';
    }
    $o .= '</select>';
    $o .= '<label class="btn ghost small tpl-add">＋ სურათის დამატება<input type="file" name="add_' . e($col) . '[]" accept="' . e($accept) . '" multiple hidden></label>';
    $o .= '</div><small class="tpl-note" data-for="' . e($col) . '">' . (count($rows) > 1 ? count($rows) . ' შაბლონი · ' : '') . 'აირჩიე აქტიური შაბლონი სიიდან. „სურათის დამატება" ამატებს სიაში, აქტიურს არ ცვლის.</small>';
    return $o;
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
