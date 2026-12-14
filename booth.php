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
    'startText' => (string)($ev['start_text'] ?: $ev['name']),
    'startTextEn' => (string)(($ev['start_text_en'] ?? '') ?: 'Press a button and smile!'),
    'api' => base_url('api/'),
    'guestUrl' => guest_url(''),
    'sw' => base_url('sw.js'),
    'background' => file_url($ev['background_file']),
    'overlay' => file_url($ev['overlay_file'] ?? null),
    'photoCount' => (int)($ev['photo_count'] ?? 2) === 1 ? 1 : 2,
    'gifOverlay' => file_url($ev['gif_overlay_file'] ?? null),
    'gifSlot' => ['x' => (int)($ev['gif_slot_x'] ?? 350), 'y' => (int)($ev['gif_slot_y'] ?? 330), 'w' => max(50, (int)($ev['gif_slot_w'] ?? 460)), 'h' => max(50, (int)($ev['gif_slot_h'] ?? 818))],
    'single' => ['background' => file_url($ev['single_background_file'] ?? null), 'overlay' => file_url($ev['single_overlay_file'] ?? null), 'slot' => ['x' => (int)($ev['single_slot_x'] ?? 350), 'y' => (int)($ev['single_slot_y'] ?? 330), 'w' => max(50, (int)($ev['single_slot_w'] ?? 460)), 'h' => max(50, (int)($ev['single_slot_h'] ?? 850))]],
    'logo' => file_url($ev['logo_file']),
    'footerText' => (string)$ev['footer_text'],
    'footerColor' => $ev['footer_color'] ?: '#ffffff',
    'countdown' => max(1, (int)$ev['countdown_seconds']),
    'between' => (int)$ev['between_seconds'],
    'afterPrint' => max(1, (int)$ev['after_print_seconds']),
    'idle' => max(5, (int)$ev['idle_seconds']),
    'printCopies' => max(1, (int)$ev['print_copies']),
    'printMode' => $ev['print_mode'],
    'agentUrl' => $ev['print_mode'] === 'local_agent' ? ($ev['agent_url'] ?: 'http://localhost:9180') : null,
    'agentToken' => $ev['print_mode'] === 'local_agent' ? (string)$ev['agent_token'] : null,
    'printQuality' => $ev['print_quality'] ?? 'high',
    'filters' => $fl,
    'defaultFilter' => $default,
    'brightness' => 1 + max(-50, min(100, (int)$ev['brightness'])) / 100,
    'gifBrightness' => 1 + max(-50, min(100, (int)$ev['gif_brightness'])) / 100,
    'boomerang' => (bool)$ev['boomerang_enabled'],
    'boomFrames' => max(8, min(30, (int)$ev['boomerang_frames'])),
    'mirrorOutput' => (bool)$ev['mirror_output'],
    'mirrorPreview' => (bool)($ev['mirror_preview'] ?? 1),
    'preview' => ['on' => (bool)($ev['preview_custom'] ?? 0), 'x' => (float)($ev['preview_x'] ?? 0), 'y' => (float)($ev['preview_y'] ?? 0), 'w' => (float)($ev['preview_w'] ?? 100)],
    'saveToDevice' => (bool)$ev['save_to_device'],
    'photoFrame' => (bool)($ev['photo_frame'] ?? 1),
    'photoScale' => max(30, min(100, (int)($ev['photo_scale'] ?? 100))),
    'mpBase' => base_url('assets/vendor/mediapipe/'),
    'mpModel' => base_url('assets/models/face_landmarker.task'),
    'fxBase' => base_url('assets/fx/'),
    // Checked on the device (works offline); this page is only served to authorized booth devices.
    'settingsPin' => $ev['settings_pin_enabled'] && $ev['settings_pin_hash'] ? ['salt' => $ev['settings_pin_salt'], 'hash' => $ev['settings_pin_hash']] : null,
    'settingsPinSet' => (bool)$ev['settings_pin_hash'],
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
  <canvas id="cy" hidden></canvas>
  <?php if ($startBg): ?><div id="liveFrame" aria-hidden="true" class="fit-<?= ($ev['start_bg_fit'] ?? 'contain') === 'cover' ? 'cover' : 'contain' ?>" style="background-image:url('<?= e($startBg) ?>')" data-src="<?= e($startBg) ?>"></div><?php endif; ?>
  <div id="count" aria-live="assertive"></div>
  <div id="flash"></div>
  <div id="hint"></div>
</div>
<section id="start" class="screen">
  <div class="lang-switch" role="group" aria-label="ენა / Language"><button type="button" data-lang="ka" class="on">GEO</button><button type="button" data-lang="en">ENG</button></div>
  <div class="start-box">
    <div class="waves" aria-hidden="true">
      <svg width="0" height="0" style="position:absolute"><defs>
        <linearGradient id="wg1" gradientUnits="userSpaceOnUse" x1="0" y1="0" x2="2880" y2="0"><stop offset="0" stop-color="#f9a58c"/><stop offset=".17" stop-color="#f6a3c9"/><stop offset=".33" stop-color="#b9a5f2"/><stop offset=".5" stop-color="#f9a58c"/><stop offset=".67" stop-color="#f6a3c9"/><stop offset=".83" stop-color="#b9a5f2"/><stop offset="1" stop-color="#f9a58c"/></linearGradient>
        <linearGradient id="wg2" gradientUnits="userSpaceOnUse" x1="0" y1="0" x2="2880" y2="0"><stop offset="0" stop-color="#c3a8f5"/><stop offset=".17" stop-color="#ffc3a6"/><stop offset=".33" stop-color="#f4a0bd"/><stop offset=".5" stop-color="#c3a8f5"/><stop offset=".67" stop-color="#ffc3a6"/><stop offset=".83" stop-color="#f4a0bd"/><stop offset="1" stop-color="#c3a8f5"/></linearGradient>
        <linearGradient id="wg3" gradientUnits="userSpaceOnUse" x1="0" y1="0" x2="2880" y2="0"><stop offset="0" stop-color="#ffb8a0"/><stop offset=".17" stop-color="#d7a9f0"/><stop offset=".33" stop-color="#9fb7f5"/><stop offset=".5" stop-color="#ffb8a0"/><stop offset=".67" stop-color="#d7a9f0"/><stop offset=".83" stop-color="#9fb7f5"/><stop offset="1" stop-color="#ffb8a0"/></linearGradient>
      </defs></svg>
      <div class="wave b1"><svg class="w1" viewBox="0 0 2880 200" preserveAspectRatio="none"><path fill="url(#wg1)" d="M0,100 C240,40 480,40 720,100 S1200,160 1440,100 S1920,40 2160,100 S2640,160 2880,100 V200 H0 Z"/></svg></div>
      <div class="wave b2"><svg class="w2" viewBox="0 0 2880 200" preserveAspectRatio="none"><path fill="url(#wg2)" d="M0,125 C240,75 480,75 720,125 S1200,175 1440,125 S1920,75 2160,125 S2640,175 2880,125 V200 H0 Z"/></svg></div>
      <div class="wave b3"><svg class="w3" viewBox="0 0 2880 200" preserveAspectRatio="none"><path fill="url(#wg3)" d="M0,150 C240,110 480,110 720,150 S1200,190 1440,150 S1920,110 2160,150 S2640,190 2880,150 V200 H0 Z"/></svg></div>
    </div>
    <h1 id="startTitle"><?= e($ev['start_text'] ?: $ev['name']) ?></h1>
    <div class="modes">
      <button id="goPhoto" class="big"><span class="ic">📸</span> <span data-i18n>ფოტო</span></button>
      <?php if ($ev['boomerang_enabled']): ?><button id="goBoom" class="big alt"><span class="ic">🔁</span> GIF</button><?php endif; ?>
    </div>
    <div id="filters" class="chips" role="radiogroup" aria-label="ფილტრი"></div>
    <p id="fxNote" class="fx-note" aria-live="polite"></p>
  </div>
</section>
<section id="busy" class="screen" hidden><div class="spinner"></div><p id="busyText">მზადდება...</p></section>
<section id="result" class="screen" hidden>
  <div class="result-wrap">
    <img id="out" alt="შენი ფოტო">
    <aside class="side">
      <div id="phoneActions" class="phone-actions" hidden><button id="dlBtn" type="button"><span class="ic">⬇</span> <span data-i18n>გადმოწერა</span></button><button id="shareBtn" type="button" class="ghost"><span class="ic">↗</span> <span data-i18n>გაზიარება</span></button></div>
      <div id="qrBox"><canvas id="qr" width="260" height="260"></canvas><p data-i18n>დაასკანერე და გადმოწერე ფოტო</p><p id="qrNote" class="note" hidden data-i18n>ფოტო ბმულზე გამოჩნდება ინტერნეტის აღდგენისთანავე</p></div>
      <div id="copyPick" class="copy-pick" hidden><span data-i18n>ასლები</span><div class="stepper"><button id="copyMinus" type="button" class="ghost" aria-label="ნაკლები">−</button><b id="copyN" aria-live="polite">1</b><button id="copyPlus" type="button" class="ghost" aria-label="მეტი">+</button></div></div>
      <button id="print" class="big"><span class="ic">🖨</span> <span data-i18n>ბეჭდვა</span></button>
      <button id="again" class="big ghost"><span class="ic">↺</span> <span data-i18n>თავიდან</span></button>
      <button id="delBtn" class="ghost" type="button" hidden><span class="ic">🗑</span> <span data-i18n>წაშლა</span></button>
      <p id="resultMsg" class="msg" aria-live="polite"></p>
      <div id="backTimer" class="back-timer" hidden><p id="backText"></p><div class="back-bar"><span id="backBar"></span></div></div>
    </aside>
  </div>
</section>
<button id="gear" class="ghost small" aria-label="პარამეტრები">⚙</button>
<button id="galleryBtn" class="ghost small" aria-label="გალერეა">🖼</button>
<div id="galleryPanel" hidden>
  <div class="gal-head"><h2 data-i18n>გალერეა</h2><button id="galleryClose" class="ghost small" type="button" data-i18n>დახურვა</button></div>
  <p id="galleryNote" class="note"></p>
  <div id="galleryList" class="gal-list"></div>
</div>
<div id="status" title="ატვირთვის რიგი"></div>
<div id="settings" hidden>
  <h2>ბუთის პარამეტრები</h2>
  <label class="switch-row" for="pinToggle"><span>🔒 პარამეტრები PIN-ით</span><input id="pinToggle" type="checkbox" role="switch"><span class="switch" aria-hidden="true"></span></label>
  <p id="pinToggleNote" class="note" hidden></p>
  <label for="cam">კამერა</label>
  <select id="cam"></select>
  <details class="acc" id="pvAcc">
    <summary>📷 კამერის გადახედვა (ზომა და ადგილი)</summary>
    <div class="acc-body pv-body">
      <label class="switch-row" for="pvOn"><span>ზომა და ადგილი ხელით</span><input id="pvOn" type="checkbox" role="switch"><span class="switch" aria-hidden="true"></span></label>
      <label for="pvW">სიგანე (zoom): <b id="pvWv"></b></label><input id="pvW" type="range" min="10" max="300" step="0.5">
      <label for="pvX">X (მარცხნიდან): <b id="pvXv"></b></label><input id="pvX" type="range" min="-100" max="100" step="0.5">
      <label for="pvY">Y (ზემოდან): <b id="pvYv"></b></label><input id="pvY" type="range" min="-100" max="100" step="0.5">
      <div class="row"><button id="pvSave" type="button">შენახვა</button><button id="pvReset" type="button" class="ghost">გაუქმება</button></div>
      <p id="pvNote" class="note" aria-live="polite">ცვლილება ეკრანზე მაშინვე ჩანს. „შენახვა" ინახავს ადმინ პანელშიც.</p>
    </div>
  </details>
  <p class="note">დანარჩენი პარამეტრები იმართება ადმინ პანელიდან.</p>
  <p id="remoteStatus" class="note"></p>
  <p id="agentStatus" class="note" hidden></p>
  <div id="printerPick" hidden>
    <label for="printerSel">პრინტერი</label>
    <select id="printerSel"></select>
  </div>
  <div class="row"><button id="agentTest" class="ghost" hidden>🖨 პრინტერის შემოწმება</button></div>
  <?php if ($ev['print_mode'] === 'local_agent' && $ev['agent_token']): $agentCmd = 'curl -fsSL ' . base_url('tools/print-agent/pb_print_agent.py') . ' -o pb_print_agent.py && python3 pb_print_agent.py --install --printer EpsonL386 --token ' . $ev['agent_token'] . ' --origin ' . preg_replace('#^(https?://[^/]+).*$#', '$1', base_url()) . ' --booth-url ' . booth_url($ev); ?>
  <details class="acc">
    <summary>ბეჭდვის დამხმარის დაყენება / განახლება (Linux Terminal-ში)</summary>
    <div class="acc-body">
      <textarea id="agentCmd" class="cmd" readonly rows="8" aria-label="დაყენების ბრძანება"><?= e($agentCmd) ?></textarea>
      <div class="row"><button id="agentCmdCopy" class="ghost" type="button">კოპირება</button></div>
    </div>
  </details>
  <?php endif; ?>
  <div class="row"><button id="fs" class="ghost">⛶ სრული ეკრანი</button><button id="fsExit" class="ghost">✕ სრული ეკრანიდან გასვლა</button><button id="reloadPage" class="ghost" type="button">⟳ გვერდის განახლება</button><button id="flushNow" class="ghost">რიგის ატვირთვა</button><button id="closeSet">დახურვა</button></div>
</div>
<div id="pinPanel" hidden>
  <form id="pinForm" class="pin-box">
    <h1>პარამეტრები</h1>
    <p>შეიყვანე პარამეტრების PIN</p>
    <input id="setPin" type="password" inputmode="numeric" autocomplete="off" maxlength="8" aria-label="PIN">
    <p id="setPinErr" class="pin-err" hidden></p>
    <div class="row"><button type="button" id="pinCancel" class="ghost">გაუქმება</button><button type="submit">გახსნა</button></div>
  </form>
</div>
<div id="delPanel" hidden>
  <div class="pin-box del-box" role="dialog" aria-modal="true" aria-labelledby="delTitle">
    <button id="delX" class="ghost small del-x" type="button" aria-label="დახურვა">✕</button>
    <h1 id="delTitle" data-i18n>წავშალოთ?</h1>
    <p data-i18n>ფოტო სამუდამოდ წაიშლება და QR ბმულიც აღარ იმუშავებს.</p>
    <div class="row"><button id="delCancel" type="button" class="ghost" data-i18n>დახურვა</button><button id="delOk" type="button" class="danger" data-i18n>წაშლა</button></div>
  </div>
</div>
<div id="printArea"></div>
<script>window.PB=<?= json_encode($conf, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>;</script>
<script src="<?= e(file_url('assets/vendor/qrcode.js')) ?>"></script>
<script src="<?= e(file_url('assets/gifenc.js')) ?>"></script>
<?php if (array_intersect(['cyborg', 'rainbow', 'bigmouth', 'neon', 'cartoon'], $keys)): ?><script src="<?= e(file_url('assets/fx.js')) ?>"></script><?php endif; ?>
<script src="<?= e(file_url('assets/booth.js')) ?>"></script>
</body>
</html>
