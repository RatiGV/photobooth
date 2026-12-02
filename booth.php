<?php
require __DIR__ . '/inc/bootstrap.php';
pb_session();
$slug = (string)($_GET['e'] ?? '');
$ev = $slug !== '' ? event_by_slug($slug) : null;
if (!$ev || !$ev['is_active']) {
    http_response_code(404);
    exit('ღონისძიება ვერ მოიძებნა ან გათიშულია.');
}
$pinError = '';
if (!booth_is_authorized($ev)) {
    if (!empty($_SESSION['pb_admin'])) {
        booth_authorize($ev);
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        if ($ev['booth_pin_hash'] && password_verify((string)($_POST['pin'] ?? ''), $ev['booth_pin_hash'])) {
            booth_authorize($ev);
            redirect(booth_url($ev));
        }
        usleep(1000000);
        $pinError = 'PIN არასწორია';
    }
}
if (!booth_is_authorized($ev)) {
    header('Cache-Control: no-store');
    ?><!DOCTYPE html>
<html lang="ka">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($ev['name']) ?> - Photo Booth</title>
<?= theme_head() ?><link rel="stylesheet" href="<?= e(file_url('assets/booth.css')) ?>">
</head>
<body>
<form class="pin-box" method="post">
  <span class="orb"></span>
  <h1><?= e($ev['name']) ?></h1>
  <p>შეიყვანე ბუთის PIN ამ მოწყობილობის გასააქტიურებლად</p>
  <?= csrf_field() ?>
  <input name="pin" type="password" inputmode="numeric" autocomplete="off" required autofocus aria-label="PIN">
  <?php if ($pinError): ?><p class="pin-err"><?= e($pinError) ?></p><?php endif; ?>
  <?php if (!$ev['booth_pin_hash']): ?><p class="pin-err">PIN ჯერ არ არის დაყენებული. დააყენე ადმინ პანელში ან გახსენი ბუთი ადმინად შესვლის შემდეგ.</p><?php endif; ?>
  <button class="big" type="submit">გააქტიურება</button>
</form>
</body>
</html>
<?php
    exit;
}
$filters = pb_filters();
$keys = event_filter_keys($ev);
$fl = [];
foreach ($keys as $k) {
    $fl[] = ['key' => $k, 'label' => $filters[$k][0], 'css' => $filters[$k][1]];
}
$default = in_array($ev['default_filter'], $keys, true) ? $ev['default_filter'] : $keys[0];
$conf = [
    'slug' => $ev['slug'],
    'eventName' => $ev['name'],
    'api' => base_url('api/'),
    'guestUrl' => guest_url(''),
    'sw' => base_url('sw.js'),
    'background' => file_url($ev['background_file']),
    'logo' => file_url($ev['logo_file']),
    'footerText' => (string)$ev['footer_text'],
    'footerColor' => $ev['footer_color'] ?: '#ffffff',
    'countdown' => max(1, (int)$ev['countdown_seconds']),
    'between' => (int)$ev['between_seconds'],
    'afterPrint' => max(1, (int)$ev['after_print_seconds']),
    'idle' => max(5, (int)$ev['idle_seconds']),
    'printCopies' => max(1, (int)$ev['print_copies']),
    'printMode' => $ev['print_mode'],
    'filters' => $fl,
    'defaultFilter' => $default,
    'boomerang' => (bool)$ev['boomerang_enabled'],
    'boomFrames' => max(8, min(30, (int)$ev['boomerang_frames'])),
    'mirrorOutput' => (bool)$ev['mirror_output'],
    'saveToDevice' => (bool)$ev['save_to_device'],
];
$startBg = file_url($ev['start_bg_file']);
header('Cache-Control: no-cache');
?><!DOCTYPE html>
<html lang="ka">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,user-scalable=no">
<meta name="robots" content="noindex">
<title><?= e($ev['name']) ?> - Photo Booth</title>
<?= theme_head() ?><link rel="stylesheet" href="<?= e(file_url('assets/booth.css')) ?>">
</head>
<body>
<div id="stage">
  <video id="v" autoplay playsinline muted></video>
  <div id="count" aria-live="assertive"></div>
  <div id="flash"></div>
  <div id="hint"></div>
</div>
<section id="start" class="screen"<?= $startBg ? ' style="--start-bg:url(\'' . e($startBg) . '\')"' : '' ?>>
  <div class="start-box">
    <div class="waves" aria-hidden="true">
      <svg class="w1" viewBox="0 0 2880 200" preserveAspectRatio="none"><path d="M0,110 Q360,40 720,110 T1440,110 T2160,110 T2880,110 V200 H0 Z"/></svg>
      <svg class="w2" viewBox="0 0 2880 200" preserveAspectRatio="none"><path d="M0,130 Q360,70 720,130 T1440,130 T2160,130 T2880,130 V200 H0 Z"/></svg>
      <svg class="w3" viewBox="0 0 2880 200" preserveAspectRatio="none"><path d="M0,150 Q360,100 720,150 T1440,150 T2160,150 T2880,150 V200 H0 Z"/></svg>
    </div>
    <h1><?= e($ev['start_text'] ?: $ev['name']) ?></h1>
    <div class="modes">
      <button id="goPhoto" class="big"><span class="ic">📸</span> ფოტო</button>
      <?php if ($ev['boomerang_enabled']): ?><button id="goBoom" class="big alt"><span class="ic">🔁</span> ბუმერანგი</button><?php endif; ?>
    </div>
    <div id="filters" class="chips" role="radiogroup" aria-label="ფილტრი"></div>
  </div>
</section>
<section id="busy" class="screen" hidden><div class="spinner"></div><p id="busyText">მზადდება...</p></section>
<section id="result" class="screen" hidden>
  <div class="result-wrap">
    <img id="out" alt="შენი ფოტო">
    <aside class="side">
      <div id="qrBox"><canvas id="qr" width="260" height="260"></canvas><p>დაასკანერე და გადმოწერე ფოტო</p><p id="qrNote" class="note" hidden>ფოტო ბმულზე გამოჩნდება ინტერნეტის აღდგენისთანავე</p></div>
      <button id="print" class="big"><span class="ic">🖨</span> ბეჭდვა</button>
      <button id="again" class="big ghost"><span class="ic">↺</span> თავიდან</button>
      <p id="resultMsg" class="msg" aria-live="polite"></p>
    </aside>
  </div>
</section>
<button id="gear" class="ghost small" aria-label="პარამეტრები">⚙</button>
<div id="status" title="ატვირთვის რიგი"></div>
<div id="settings" hidden>
  <h2>ბუთის პარამეტრები</h2>
  <label for="cam">კამერა</label>
  <select id="cam"></select>
  <p class="note">დანარჩენი პარამეტრები იმართება ადმინ პანელიდან.</p>
  <div class="row"><button id="fs" class="ghost">სრული ეკრანი</button><button id="flushNow" class="ghost">რიგის ატვირთვა</button><button id="closeSet">დახურვა</button></div>
</div>
<div id="printArea"></div>
<script>window.PB=<?= json_encode($conf, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>;</script>
<script src="<?= e(file_url('assets/vendor/qrcode.js')) ?>"></script>
<script src="<?= e(file_url('assets/gifenc.js')) ?>"></script>
<script src="<?= e(file_url('assets/booth.js')) ?>"></script>
</body>
</html>
