<?php
// Booth polls for a command from the admin (GET) and confirms it (POST ack)
require __DIR__ . '/../inc/bootstrap.php';
$ev = booth_event();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['ack'] ?? 0);
    db()->prepare('UPDATE pb_events SET remote_ack_id = GREATEST(remote_ack_id, ?), remote_ack_at = NOW() WHERE id = ?')->execute([$id, $ev['id']]);
    json_out(['ok' => true]);
}
// a command older than 10 minutes is ignored (checked by the database clock, same as remote_cmd_at)
$st = db()->prepare('SELECT remote_cmd_at > NOW() - INTERVAL 10 MINUTE, TIMESTAMPDIFF(SECOND, remote_cmd_at, NOW()) FROM pb_events WHERE id = ?');
$st->execute([$ev['id']]);
[$isFresh, $age] = $st->fetch(PDO::FETCH_NUM);
// not tied to the ack: every open booth device gets the command (each runs it once, see booth.js)
$fresh = $ev['remote_cmd'] && (int)$isFresh === 1;
// age = seconds since the command was sent (database clock), so a just-opened booth still runs a command sent after it opened
json_out(['ok' => true, 'cmd' => $fresh ? $ev['remote_cmd'] : null, 'id' => (int)$ev['remote_cmd_id'], 'age' => $age === null ? null : (int)$age]);
