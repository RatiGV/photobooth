<?php
// Design template for the print background: 9x13 cm (89x127 mm) at 300 DPI with the two photo areas marked.
require __DIR__ . '/../inc/admin.php';
require_admin();
// Must match assets/booth.js: W, H, M, TOP, GAP and the 3:2 photo slots
$W = 1051;
$H = 1500;
$M = 50;
$SW = $W - 2 * $M;
$SH = (int)round($SW * 2 / 3);
$TOP = 60;
$GAP = 30;
// Photo size from the event (percent), same formula as booth.js: shrink around the original centres
$ev = isset($_GET['id']) ? event_by_id((int)$_GET['id']) : null;
$scale = max(30, min(100, (int)($ev['photo_scale'] ?? 100))) / 100;
$PW = (int)(round($SW * $scale / 2) * 2);
$PH = (int)round($PW * 2 / 3);
$slots = [];
foreach ([$TOP + $SH / 2, $TOP + $SH + $GAP + $SH / 2] as $cy) {
    $slots[] = [(int)round($W / 2 - $PW / 2), (int)round($cy - $PH / 2)];
}
$im = imagecreatetruecolor($W, $H);
$bg = imagecolorallocate($im, 236, 236, 240);
$grid = imagecolorallocate($im, 222, 222, 228);
$slot = imagecolorallocate($im, 120, 124, 140);
$frame = imagecolorallocate($im, 255, 255, 255);
$ink = imagecolorallocate($im, 255, 255, 255);
$dark = imagecolorallocate($im, 70, 70, 84);
$red = imagecolorallocate($im, 230, 70, 90);
imagefill($im, 0, 0, $bg);
for ($x = 0; $x < $W; $x += 50) {
    imageline($im, $x, 0, $x, $H, $grid);
}
for ($y = 0; $y < $H; $y += 50) {
    imageline($im, 0, $y, $W, $y, $grid);
}
foreach ($slots as $i => [$sx, $sy]) {
    imagefilledrectangle($im, $sx - 8, $sy - 8, $sx + $PW + 7, $sy + $PH + 7, $frame);
    imagefilledrectangle($im, $sx, $sy, $sx + $PW - 1, $sy + $PH - 1, $slot);
    $label = 'PHOTO ' . ($i + 1) . ':  x=' . $sx . '  y=' . $sy . '  ' . $PW . ' x ' . $PH . ' px  (' . (int)round($scale * 100) . '%)';
    imagestring($im, 5, $sx + 24, $sy + 20, $label, $ink);
    imagestring($im, 3, $sx + 24, $sy + 44, 'white frame (optional): 8 px around', $ink);
}
$fy = $TOP + 2 * $SH + $GAP + 16;
imagestring($im, 5, $M, $fy + 20, 'FREE AREA: y=' . $fy . '..' . $H . '  (bottom text / logo if set in admin)', $dark);
imagestring($im, 5, $M, 12, 'PRINT BACKGROUND TEMPLATE  1051 x 1500 px  (89 x 127 mm, 300 DPI)', $dark);
imagestring($im, 3, $M, 32, 'Borderless print trims a few mm on every edge: keep text and logos 40 px from the edges.', $red);
imagerectangle($im, 40, 40, $W - 41, $H - 41, $red);
header('Content-Type: image/png');
header('Content-Disposition: attachment; filename="photobooth-background-template-1051x1500.png"');
imagepng($im);
imagedestroy($im);
