<?php
// Deletes a photo/GIF from the booth, only offered on the result screen right after taking it.
require __DIR__ . '/../inc/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'method'], 405);
}
$ev = booth_event();
$code = (string)($_POST['code'] ?? '');
if (!valid_code($code)) {
    json_out(['ok' => false, 'error' => 'bad_request'], 400);
}
$p = photo_by_code($code);
if (!$p) {
    json_out(['ok' => true, 'missing' => true]);
}
if ((int)$p['event_id'] !== (int)$ev['id']) {
    json_out(['ok' => false, 'error' => 'not_found'], 409);
}
foreach ([$p['file_path'], $p['thumb_path']] as $rel) {
    if ($rel && !str_contains($rel, '..') && is_file(PB_ROOT . '/' . $rel)) {
        @unlink(PB_ROOT . '/' . $rel);
    }
}
db()->prepare('DELETE FROM pb_photos WHERE id = ?')->execute([$p['id']]);
json_out(['ok' => true]);
