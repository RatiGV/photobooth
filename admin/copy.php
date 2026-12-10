<?php
// Copies an event with all settings, design images and templates. Taken photos and GIFs are not copied.
require __DIR__ . '/../inc/admin.php';
require_admin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(base_url('admin/'));
}
csrf_check();
$ev = event_by_id((int)($_POST['id'] ?? 0));
if (!$ev) {
    http_response_code(404);
    exit('Event not found');
}
$pdo = db();
// unique slug: name-copy, name-copy-2, ...
$base = substr($ev['slug'], 0, 55) . '-copy';
$slug = $base;
for ($i = 2; event_by_slug($slug); $i++) {
    $slug = $base . '-' . $i;
}
$row = $ev;
unset($row['id'], $row['created_at'], $row['updated_at']);
$row['name'] = mb_substr($ev['name'] . ' (ასლი)', 0, 255);
$row['slug'] = $slug;
$row['booth_token'] = bin2hex(random_bytes(16));
$row['is_active'] = 0;
$files = array_keys(asset_fields());
try {
    $pdo->beginTransaction();
    $cols = array_keys($row);
    $pdo->prepare('INSERT INTO pb_events (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')')->execute(array_values($row));
    $newId = (int)$pdo->lastInsertId();
    // copy image files into the new event's folder so both events can be changed separately
    $map = [];
    $dup = function (?string $rel) use ($newId, &$map): ?string {
        if (!$rel || str_contains($rel, '..') || !is_file(PB_ROOT . '/' . $rel)) {
            return null;
        }
        if (isset($map[$rel])) {
            return $map[$rel];
        }
        ensure_dir(PB_ROOT . '/uploads/' . $newId);
        $to = 'uploads/' . $newId . '/' . basename($rel);
        if (!copy(PB_ROOT . '/' . $rel, PB_ROOT . '/' . $to)) {
            throw new RuntimeException('ფაილის კოპირება ვერ მოხერხდა');
        }
        return $map[$rel] = $to;
    };
    $lib = event_asset_library($ev);
    $add = $pdo->prepare('INSERT INTO pb_event_assets (event_id, field, file_path, name) VALUES (?, ?, ?, ?)');
    foreach ($lib as $field => $rows) {
        foreach ($rows as $r) {
            if ($to = $dup($r['file_path'])) {
                $add->execute([$newId, $field, $to, $r['name']]);
            }
        }
    }
    foreach ($files as $col) {
        $pdo->prepare("UPDATE pb_events SET $col = ? WHERE id = ?")->execute([$dup($ev[$col] ?? null), $newId]);
    }
    $pdo->commit();
} catch (Throwable $t) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    flash('კოპირება ვერ მოხერხდა: ' . $t->getMessage());
    redirect(base_url('admin/'));
}
flash('ღონისძიება დაკოპირდა (გათიშულია). შეამოწმე სახელი და ბმული.');
redirect(base_url('admin/event.php?id=' . $newId));
