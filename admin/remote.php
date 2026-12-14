<?php
// Admin -> booth screen: ask the booth to refresh, refresh + full screen, or go full screen
require __DIR__ . '/../inc/admin.php';
require_admin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(base_url('admin/'));
}
csrf_check();
$ev = event_by_id((int)($_POST['id'] ?? 0));
$cmd = (string)($_POST['cmd'] ?? '');
$labels = ['reload' => 'განახლება', 'reload_fs' => 'განახლება და სრული ეკრანი', 'fs' => 'სრული ეკრანი'];
if (!$ev || !isset($labels[$cmd])) {
    http_response_code(400);
    exit('Bad request');
}
db()->prepare('UPDATE pb_events SET remote_cmd = ?, remote_cmd_id = remote_cmd_id + 1, remote_cmd_at = NOW() WHERE id = ?')->execute([$cmd, $ev['id']]);
flash('ბუთს გაეგზავნა: ' . $labels[$cmd] . '. ბუთი შეასრულებს 10 წამში, როცა საწყის ეკრანზეა.');
redirect(base_url('admin/event.php?id=' . $ev['id']) . '#remote');
