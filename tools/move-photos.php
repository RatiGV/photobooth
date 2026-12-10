<?php
// Moves the newest photos and GIFs of one event to another event, files included.
// Run on the server (command line only):
//   php tools/move-photos.php graduation-2026-n2 office 9 1
// arguments: old slug, new slug, number of photos, number of GIFs (newest first)
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../inc/bootstrap.php';
[$self, $from, $to, $nPhoto, $nGif] = array_pad($argv, 5, null);
$nPhoto = max(0, (int)($nPhoto ?? 0));
$nGif = max(0, (int)($nGif ?? 0));
$old = $from ? event_by_slug($from) : null;
$new = $to ? event_by_slug($to) : null;
if (!$old || !$new || $old['id'] === $new['id']) {
    fwrite(STDERR, "Usage: php tools/move-photos.php OLD-SLUG NEW-SLUG PHOTOS GIFS\nEvent not found or the same event.\n");
    exit(1);
}
$pick = function (string $kind, int $n) use ($old): array {
    if ($n < 1) {
        return [];
    }
    $st = db()->prepare('SELECT * FROM pb_photos WHERE event_id = ? AND kind = ? ORDER BY taken_at DESC, id DESC LIMIT ' . $n);
    $st->execute([$old['id'], $kind]);
    return $st->fetchAll();
};
$rows = array_merge($pick('photo', $nPhoto), $pick('boomerang', $nGif));
if (!$rows) {
    echo "Nothing to move.\n";
    exit;
}
$dir = 'photos/' . $new['slug'];
ensure_dir(PB_ROOT . '/' . $dir);
ensure_dir(PB_ROOT . '/' . $dir . '/thumbs');
// move a file into the new event's folder (same name), returns the new relative path
$move = function (?string $rel, string $sub) use ($dir): ?string {
    if (!$rel || str_contains($rel, '..')) {
        return $rel;
    }
    $dest = $dir . $sub . '/' . basename($rel);
    if ($dest === $rel) {
        return $rel;
    }
    if (is_file(PB_ROOT . '/' . $rel) && !rename(PB_ROOT . '/' . $rel, PB_ROOT . '/' . $dest)) {
        throw new RuntimeException('Could not move ' . $rel);
    }
    return $dest;
};
$up = db()->prepare('UPDATE pb_photos SET event_id = ?, file_path = ?, thumb_path = ? WHERE id = ?');
foreach ($rows as $r) {
    $file = $move($r['file_path'], '');
    $thumb = $r['thumb_path'] ? $move($r['thumb_path'], '/thumbs') : null;
    $up->execute([$new['id'], $file, $thumb, $r['id']]);
    echo ($r['kind'] === 'photo' ? 'photo ' : 'gif   ') . $r['code'] . '  ' . $r['taken_at'] . '  -> ' . $file . "\n";
}
echo count($rows) . ' moved from ' . $old['slug'] . ' to ' . $new['slug'] . ".\n";
