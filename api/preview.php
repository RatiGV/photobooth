<?php
// Booth settings panel: camera preview size and position on the start screen (same values as in the admin).
require __DIR__ . '/../inc/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'method'], 405);
}
$ev = booth_event();
$num = fn(string $k, float $def, float $min, float $max): float => round(max($min, min($max, (float)str_replace(',', '.', (string)($_POST[$k] ?? $def)))), 1);
$p = ['on' => (string)($_POST['on'] ?? '') === '1', 'x' => $num('x', 0, -100, 100), 'y' => $num('y', 0, -100, 100), 'w' => $num('w', 100, 10, 300)];
db()->prepare('UPDATE pb_events SET preview_custom = ?, preview_x = ?, preview_y = ?, preview_w = ? WHERE id = ?')->execute([$p['on'] ? 1 : 0, $p['x'], $p['y'], $p['w'], $ev['id']]);
json_out(['ok' => true, 'preview' => $p]);
