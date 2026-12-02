<?php
require __DIR__ . '/inc/bootstrap.php';
$code = (string)($_GET['c'] ?? '');
$photo = valid_code($code) ? photo_by_code($code) : null;
$abs = $photo ? PB_ROOT . '/' . $photo['file_path'] : '';
if (!$photo || !is_file($abs)) {
    http_response_code(404);
    exit('Not found');
}
db()->prepare('UPDATE pb_photos SET downloads = downloads + 1 WHERE id = ?')->execute([$photo['id']]);
$ext = $photo['kind'] === 'boomerang' ? 'gif' : 'jpg';
header('Content-Type: ' . ($ext === 'gif' ? 'image/gif' : 'image/jpeg'));
header('Content-Length: ' . filesize($abs));
header('Content-Disposition: attachment; filename="smart-academy-' . $photo['event_slug'] . '-' . $photo['code'] . '.' . $ext . '"');
header('X-Robots-Tag: noindex');
readfile($abs);
