<?php
// One big picture (JPG) made from all photos of an event: a mosaic for a poster or social media
require __DIR__ . '/../inc/admin.php';
require_admin();
$ev = event_by_id((int)($_GET['id'] ?? 0));
if (!$ev) {
    http_response_code(404);
    exit('Event not found');
}
$shapes = ['landscape' => [3, 2], 'portrait' => [2, 3], 'square' => [1, 1], 'story' => [9, 16]];
$shape = isset($shapes[$_GET['shape'] ?? '']) ? $_GET['shape'] : 'landscape';
$long = in_array((int)($_GET['size'] ?? 0), [2400, 3600, 4800], true) ? (int)$_GET['size'] : 3600;
$withGif = !empty($_GET['gif']);
$gap = max(0, min(40, (int)($_GET['gap'] ?? 6)));
$st = db()->prepare('SELECT kind, file_path, thumb_path FROM pb_photos WHERE event_id = ?' . ($withGif ? '' : " AND kind = 'photo'") . ' ORDER BY taken_at, id');
$st->execute([$ev['id']]);
$rows = array_values(array_filter($st->fetchAll(), fn($r) => !str_contains($r['file_path'], '..') && is_file(PB_ROOT . '/' . $r['file_path'])));
$n = count($rows);
if (!$n) {
    flash('კოლაჟისთვის ფოტო არ არის');
    redirect(base_url('admin/photos.php?id=' . $ev['id']));
}
@set_time_limit(0);
@ini_set('memory_limit', '1024M');
[$aw, $ah] = $shapes[$shape];
$W = $aw >= $ah ? $long : (int)round($long * $aw / $ah);
$H = $aw >= $ah ? (int)round($long * $ah / $aw) : $long;
// tile shape: the most common photo shape of this event (portrait 2-photo print or landscape 1-photo)
$ratios = [];
foreach (array_slice($rows, 0, 40) as $r) {
    $i = @getimagesize(PB_ROOT . '/' . $r['file_path']);
    if ($i) {
        $ratios[] = $i[0] / max(1, $i[1]);
    }
}
sort($ratios);
$t = $ratios ? $ratios[intdiv(count($ratios), 2)] : 1;
// columns x rows so every photo fits and tiles keep about their shape; empty cells repeat photos from the start
$cols = max(1, (int)round(sqrt($n * ($W / $H) / $t)));
$rowsN = (int)ceil($n / $cols);
$tw = ($W - $gap * ($cols + 1)) / $cols;
$th = ($H - $gap * ($rowsN + 1)) / $rowsN;
$img = imagecreatetruecolor($W, $H);
imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
$load = function (string $abs) {
    $i = @getimagesize($abs);
    return match ($i[2] ?? 0) { IMAGETYPE_JPEG => @imagecreatefromjpeg($abs), IMAGETYPE_GIF => @imagecreatefromgif($abs), IMAGETYPE_PNG => @imagecreatefrompng($abs), IMAGETYPE_WEBP => @imagecreatefromwebp($abs), default => false };
};
for ($k = 0; $k < $cols * $rowsN; $k++) {
    $r = $rows[$k % $n];
    // small tiles use the thumbnail (faster), big ones the full photo
    $src = $r['thumb_path'] && $tw <= 400 && is_file(PB_ROOT . '/' . $r['thumb_path']) ? $r['thumb_path'] : $r['file_path'];
    $im = $load(PB_ROOT . '/' . $src);
    if (!$im) {
        continue;
    }
    $sw = imagesx($im);
    $sh = imagesy($im);
    $x = (int)round($gap + ($k % $cols) * ($tw + $gap));
    $y = (int)round($gap + intdiv($k, $cols) * ($th + $gap));
    $dw = (int)round($tw);
    $dh = (int)round($th);
    // cover: crop the photo to the tile shape from the middle
    $s = max($dw / $sw, $dh / $sh);
    $cw = (int)round($dw / $s);
    $ch = (int)round($dh / $s);
    imagecopyresampled($img, $im, $x, $y, (int)(($sw - $cw) / 2), (int)(($sh - $ch) / 2), $dw, $dh, $cw, $ch);
    imagedestroy($im);
}
header('Content-Type: image/jpeg');
header('Content-Disposition: ' . (!empty($_GET['view']) ? 'inline' : 'attachment') . '; filename="' . $ev['slug'] . '-collage-' . $shape . '-' . $W . 'x' . $H . '.jpg"');
header('Cache-Control: no-store');
imagejpeg($img, null, 90);
imagedestroy($img);
