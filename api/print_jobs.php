<?php
// Reprints requested in the admin. GET: next waiting job for this booth's event. POST: report the result.
require __DIR__ . '/../inc/bootstrap.php';
$ev = booth_event();
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // a job stuck in "printing" for 3 minutes (booth reloaded mid-print) is offered again
    db()->prepare("UPDATE pb_print_jobs SET status = 'pending' WHERE event_id = ? AND status = 'printing' AND updated_at < NOW() - INTERVAL 3 MINUTE")->execute([$ev['id']]);
    $st = db()->prepare("SELECT j.id, j.copies, p.code, p.kind, p.file_path FROM pb_print_jobs j JOIN pb_photos p ON p.id = j.photo_id WHERE j.event_id = ? AND j.status = 'pending' ORDER BY j.id LIMIT 1");
    $st->execute([$ev['id']]);
    $j = $st->fetch();
    if (!$j) {
        json_out(['ok' => true, 'job' => null]);
    }
    db()->prepare("UPDATE pb_print_jobs SET status = 'printing' WHERE id = ?")->execute([$j['id']]);
    json_out(['ok' => true, 'job' => ['id' => (int)$j['id'], 'copies' => (int)$j['copies'], 'code' => $j['code'], 'url' => base_url($j['file_path'])]]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'method'], 405);
}
$id = (int)($_POST['id'] ?? 0);
$ok = (string)($_POST['ok'] ?? '') === '1';
$st = db()->prepare('SELECT * FROM pb_print_jobs WHERE id = ? AND event_id = ?');
$st->execute([$id, $ev['id']]);
$j = $st->fetch();
if (!$j) {
    json_out(['ok' => false, 'error' => 'not_found'], 404);
}
db()->prepare('UPDATE pb_print_jobs SET status = ?, detail = ? WHERE id = ?')->execute([$ok ? 'done' : 'failed', mb_substr((string)($_POST['detail'] ?? ''), 0, 255), $id]);
if ($ok && (string)($_POST['counted'] ?? '') !== '1') {
    db()->prepare('UPDATE pb_photos SET printed_count = printed_count + ? WHERE id = ?')->execute([$j['copies'], $j['photo_id']]);
}
json_out(['ok' => true]);
