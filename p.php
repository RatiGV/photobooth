<?php
require __DIR__ . '/inc/bootstrap.php';
$code = (string)($_GET['c'] ?? '');
$photo = valid_code($code) ? photo_by_code($code) : null;
header('X-Robots-Tag: noindex');
?><!DOCTYPE html>
<html lang="ka">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<title><?= $photo ? e($photo['event_name']) : 'ფოტო' ?> - Smart Academy Photo Booth</title>
<?= theme_head() ?><link rel="stylesheet" href="<?= e(file_url('assets/public.css')) ?>">
</head>
<body>
<main class="wrap center">
<?php if (!$photo): ?>
  <div class="brandline"><span class="orb"></span><h1>ფოტო ჯერ არ არის მზად</h1></div>
  <p class="sub">თუ ახლახან გადაიღე, ფოტო რამდენიმე წუთში გამოჩნდება. სცადე გვერდის განახლება.</p>
  <button class="btn" onclick="location.reload()">განახლება</button>
<?php else: ?>
  <div class="brandline"><span class="orb"></span><h1><?= e($photo['event_name']) ?></h1></div>
  <p class="sub">Smart Academy Photo Booth</p>
  <img class="photo" src="<?= e(base_url($photo['file_path'])) ?>" alt="ფოტო">
  <?php $isGif = $photo['kind'] === 'boomerang'; $page = guest_url($photo['code']); ?>
  <div class="actions">
    <a class="btn" href="<?= e(base_url('dl.php?c=' . $photo['code'])) ?>"><span class="ic">⬇</span> გადმოწერა</a>
    <button class="btn ghost" id="share" type="button" hidden><span class="ic">↗</span> გაზიარება</button>
    <?php if (!$isGif): ?><button class="btn ghost" id="story" type="button"><span class="ic">📱</span> Story-სთვის (9:16)</button><?php endif; ?>
  </div>
  <div class="actions share-row">
    <a class="btn ghost small" href="https://wa.me/?text=<?= e(rawurlencode($photo['event_name'] . ' ' . $page)) ?>" target="_blank" rel="noopener">WhatsApp</a>
    <a class="btn ghost small" id="messenger" href="https://www.facebook.com/sharer/sharer.php?u=<?= e(rawurlencode($page)) ?>" target="_blank" rel="noopener">Messenger / Facebook</a>
    <button class="btn ghost small" id="copyLink" type="button">ბმულის კოპირება</button>
  </div>
  <p id="shareMsg" class="sub" aria-live="polite"></p>
  <script>
  (function () {
    var img = document.querySelector('img.photo'), msg = document.getElementById('shareMsg'), page = <?= json_encode($page, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>, title = document.title;
    var name = <?= json_encode($photo['code'] . ($isGif ? '.gif' : '.jpg')) ?>, mobile = /Android|iPhone|iPad|iPod/i.test(navigator.userAgent);
    function fileOf(url, fname, type) { return fetch(url).then(function (r) { return r.blob(); }).then(function (b) { return new File([b], fname, { type: type || b.type }); }); }
    function saveBlob(b, fname) { var a = document.createElement('a'); a.href = URL.createObjectURL(b); a.download = fname; document.body.appendChild(a); a.click(); a.remove(); setTimeout(function () { URL.revokeObjectURL(a.href); }, 10000); }
    // share the picture itself (phones show Instagram, WhatsApp, ...), else the link
    var share = document.getElementById('share');
    if (navigator.share) {
      share.hidden = false;
      share.onclick = function () {
        fileOf(img.src, name).then(function (f) {
          if (navigator.canShare && navigator.canShare({ files: [f] })) return navigator.share({ files: [f], title: title });
          return navigator.share({ title: title, url: page });
        }).catch(function () {});
      };
    }
    // Messenger app on phones
    if (mobile) document.getElementById('messenger').href = 'fb-messenger://share/?link=' + encodeURIComponent(page);
    document.getElementById('copyLink').onclick = function () {
      (navigator.clipboard ? navigator.clipboard.writeText(page) : Promise.reject()).then(function () { msg.textContent = 'ბმული დაკოპირდა ✓'; }, function () { prompt('დააკოპირე:', page); });
    };
    // Instagram / Facebook story: 1080x1920 picture, the photo in the middle on a soft blurred copy of itself
    var story = document.getElementById('story');
    if (story) story.onclick = function () {
      msg.textContent = 'მზადდება...';
      var im = new Image(); im.crossOrigin = 'anonymous';
      im.onload = function () {
        var W = 1080, H = 1920, c = document.createElement('canvas'); c.width = W; c.height = H;
        var x = c.getContext('2d'), s = Math.max(W / im.width, H / im.height);
        x.filter = 'blur(40px) brightness(1.05) saturate(1.2)';
        x.drawImage(im, (W - im.width * s) / 2, (H - im.height * s) / 2, im.width * s, im.height * s);
        x.filter = 'none'; x.fillStyle = 'rgba(255,255,255,.25)'; x.fillRect(0, 0, W, H);
        var k = Math.min((W - 120) / im.width, (H - 360) / im.height), w = im.width * k, h = im.height * k, px = (W - w) / 2, py = (H - h) / 2;
        x.save(); x.shadowColor = 'rgba(60,30,80,.35)'; x.shadowBlur = 50; x.shadowOffsetY = 18; x.fillStyle = '#fff'; x.fillRect(px - 14, py - 14, w + 28, h + 28); x.restore();
        x.drawImage(im, px, py, w, h);
        c.toBlob(function (b) {
          var f = new File([b], 'story-' + name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' });
          msg.textContent = '';
          if (navigator.canShare && navigator.canShare({ files: [f] })) navigator.share({ files: [f], title: title }).catch(function () {});
          else { saveBlob(b, f.name); msg.textContent = 'შენახულია, ატვირთე Story-ში.'; }
        }, 'image/jpeg', 0.92);
      };
      im.onerror = function () { msg.textContent = 'ვერ მომზადდა, სცადე თავიდან.'; };
      im.src = img.src;
    };
  })();
  </script>
<?php endif; ?>
</main>
</body>
</html>
