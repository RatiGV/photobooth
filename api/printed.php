<?php
require __DIR__ . '/../inc/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'method'], 405);
}
$ev = booth_event();
$code = (string)($_POST['code'] ?? '');
$n = max(1, min(10, (int)($_POST['n'] ?? 1)));
if (!valid_code($code)) {
    json_out(['ok' => false, 'error' => 'bad_request'], 400);
}
$st = db()->prepare('UPDATE pb_photos SET printed_count = printed_count + ? WHERE code = ? AND event_id = ?');
$st->execute([$n, $code, $ev['id']]);
json_out(['ok' => true]);
