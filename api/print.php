<?php
// Server side printing through Epson Connect "Email Print": no print dialog on any device.
require __DIR__ . '/../inc/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'method'], 405);
}
$ev = booth_event();
if ($ev['print_mode'] !== 'epson_email' || !filter_var((string)$ev['epson_email'], FILTER_VALIDATE_EMAIL)) {
    json_out(['ok' => false, 'error' => 'not_configured'], 400);
}
$code = (string)($_POST['code'] ?? '');
$photo = valid_code($code) ? photo_by_code($code) : null;
if (!$photo || (int)$photo['event_id'] !== (int)$ev['id'] || $photo['kind'] !== 'photo') {
    json_out(['ok' => false, 'error' => 'not_found'], 404);
}
$data = @file_get_contents(PB_ROOT . '/' . $photo['file_path']);
if ($data === false) {
    json_out(['ok' => false, 'error' => 'file_missing'], 404);
}
$copies = max(1, min(5, (int)($_POST['copies'] ?? $ev['print_copies'])));
$b = 'pb' . bin2hex(random_bytes(8));
$headers = 'From: ' . cfg('mail_from') . "\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"$b\"";
$body = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\nPhoto booth print $code\r\n";
$att = chunk_split(base64_encode($data));
for ($i = 1; $i <= $copies; $i++) {
    $name = $code . '-' . $i . '.jpg';
    $body .= "--$b\r\nContent-Type: image/jpeg; name=\"$name\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"$name\"\r\n\r\n" . $att . "\r\n";
}
$body .= "--$b--\r\n";
if (!mail((string)$ev['epson_email'], 'Photo booth ' . $code, $body, $headers)) {
    json_out(['ok' => false, 'error' => 'mail_failed'], 502);
}
$st = db()->prepare('UPDATE pb_photos SET printed_count = printed_count + ? WHERE id = ?');
$st->execute([$copies, $photo['id']]);
json_out(['ok' => true, 'copies' => $copies]);
