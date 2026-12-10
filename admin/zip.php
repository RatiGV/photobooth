<?php
// Download an event's photos/GIFs as one ZIP (all, only photos, only GIFs, or the ticked ones)
require __DIR__ . '/../inc/admin.php';
require_admin();
$ev = event_by_id((int)($_REQUEST['id'] ?? 0));
if (!$ev) {
    http_response_code(404);
    exit('Event not found');
}
if (!class_exists('ZipArchive')) {
    http_response_code(500);
    exit('PHP zip extension is not installed on the server');
}
$t = (string)($_REQUEST['t'] ?? 'all');
$ids = array_map('intval', (array)($_POST['ids'] ?? []));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
}
$sql = 'SELECT code, kind, file_path, taken_at FROM pb_photos WHERE event_id = ?';
$args = [$ev['id']];
if ($ids) {
    $sql .= ' AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
    $args = array_merge($args, $ids);
} elseif ($t === 'photo' || $t === 'gif') {
    $sql .= ' AND kind = ?';
    $args[] = $t === 'gif' ? 'boomerang' : 'photo';
}
$st = db()->prepare($sql . ' ORDER BY taken_at, id');
$st->execute($args);
$rows = $st->fetchAll();
if (!$rows) {
    flash('ჩამოსატვირთი ფაილი არ არის');
    redirect(base_url('admin/photos.php?id=' . $ev['id']));
}
@set_time_limit(0);
$tmp = tempnam(sys_get_temp_dir(), 'pbzip');
$zip = new ZipArchive();
if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
    http_response_code(500);
    exit('Could not create ZIP');
}
foreach ($rows as $r) {
    $abs = PB_ROOT . '/' . $r['file_path'];
    if (!str_contains($r['file_path'], '..') && is_file($abs)) {
        // name: date-time-code.ext, sorted by time; photos and GIFs in their own folders
        $name = ($r['kind'] === 'boomerang' ? 'gif/' : 'photos/') . date('Y-m-d_H-i-s', strtotime((string)$r['taken_at'])) . '-' . $r['code'] . '.' . pathinfo($abs, PATHINFO_EXTENSION);
        $zip->addFile($abs, $name);
        $zip->setCompressionName($name, ZipArchive::CM_STORE); // JPG/GIF are compressed already
    }
}
$zip->close();
$label = $ids ? 'selected' : ($t === 'gif' ? 'gif' : ($t === 'photo' ? 'photos' : 'all'));
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $ev['slug'] . '-' . $label . '-' . date('Y-m-d') . '.zip"');
header('Content-Length: ' . filesize($tmp));
header('Cache-Control: no-store');
readfile($tmp);
@unlink($tmp);
