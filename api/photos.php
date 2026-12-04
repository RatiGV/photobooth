<?php
// Booth gallery: latest photos/GIFs of the event (booth device only).
require __DIR__ . '/../inc/bootstrap.php';
$ev = booth_event();
$st = db()->prepare('SELECT code, kind, file_path, thumb_path, taken_at FROM pb_photos WHERE event_id = ? ORDER BY taken_at DESC, id DESC LIMIT 100');
$st->execute([$ev['id']]);
$out = [];
foreach ($st->fetchAll() as $p) {
    $out[] = ['code' => $p['code'], 'kind' => $p['kind'], 'url' => base_url($p['file_path']), 'thumb' => base_url($p['thumb_path'] ?: $p['file_path']), 'taken' => $p['taken_at'] ? strtotime((string)$p['taken_at']) * 1000 : 0];
}
json_out(['ok' => true, 'photos' => $out]);
