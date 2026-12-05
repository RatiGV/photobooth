<?php
// Booth settings panel: turn the settings (gear) PIN on or off. The PIN itself is set only in the admin.
require __DIR__ . '/../inc/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'method'], 405);
}
$ev = booth_event();
$on = (string)($_POST['enabled'] ?? '') === '1';
if ($on && !$ev['settings_pin_hash']) {
    json_out(['ok' => false, 'error' => 'no_pin'], 409);
}
db()->prepare('UPDATE pb_events SET settings_pin_enabled = ? WHERE id = ?')->execute([$on ? 1 : 0, $ev['id']]);
json_out(['ok' => true, 'enabled' => $on, 'settingsPin' => $on ? ['salt' => $ev['settings_pin_salt'], 'hash' => $ev['settings_pin_hash']] : null]);
