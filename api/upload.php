<?php
require __DIR__ . '/../inc/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'method'], 405);
}
$ev = booth_event();
$code = (string)($_POST['code'] ?? '');
$kind = (string)($_POST['kind'] ?? 'photo');
$filter = (string)($_POST['filter'] ?? 'none');
$takenMs = (int)($_POST['taken_at'] ?? 0);
if (!valid_code($code) || !in_array($kind, ['photo', 'boomerang'], true)) {
    json_out(['ok' => false, 'error' => 'bad_request'], 400);
}
if (!isset(pb_filters()[$filter])) {
    $filter = 'none';
}
// Offline queue may resend the same photo: answer OK if it is already stored.
$existing = photo_by_code($code);
if ($existing) {
    if ((int)$existing['event_id'] !== (int)$ev['id']) {
        json_out(['ok' => false, 'error' => 'code_taken'], 409);
    }
    json_out(['ok' => true, 'code' => $code, 'duplicate' => true]);
}
$f = $_FILES['file'] ?? null;
if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
    json_out(['ok' => false, 'error' => 'no_file'], 400);
}
if ($f['size'] > (int)cfg('max_upload_mb', 20) * 1024 * 1024) {
    json_out(['ok' => false, 'error' => 'too_large'], 413);
}
$info = @getimagesize($f['tmp_name']);
$expected = $kind === 'photo' ? IMAGETYPE_JPEG : IMAGETYPE_GIF;
if (!$info || $info[2] !== $expected) {
    json_out(['ok' => false, 'error' => 'bad_type'], 415);
}
$ext = $kind === 'photo' ? 'jpg' : 'gif';
$relDir = 'photos/' . $ev['slug'];
$absDir = PB_ROOT . '/' . $relDir;
ensure_dir($absDir);
$rel = $relDir . '/' . $code . '.' . $ext;
if (!move_uploaded_file($f['tmp_name'], PB_ROOT . '/' . $rel)) {
    json_out(['ok' => false, 'error' => 'save_failed'], 500);
}
$thumbRel = null;
if ($kind === 'photo') {
    ensure_dir($absDir . '/thumbs');
    $t = $relDir . '/thumbs/' . $code . '.jpg';
    if (make_thumb(PB_ROOT . '/' . $rel, PB_ROOT . '/' . $t)) {
        $thumbRel = $t;
    }
}
$takenAt = $takenMs > 0 ? date('Y-m-d H:i:s', intdiv($takenMs, 1000)) : date('Y-m-d H:i:s');
$st = db()->prepare('INSERT INTO pb_photos (event_id, code, kind, file_path, thumb_path, filter, taken_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
$st->execute([$ev['id'], $code, $kind, $rel, $thumbRel, $filter, $takenAt]);
json_out(['ok' => true, 'code' => $code, 'url' => base_url('p.php?c=' . $code)]);
