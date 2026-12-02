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
  <div class="actions">
    <a class="btn" href="<?= e(base_url('dl.php?c=' . $photo['code'])) ?>"><span class="ic">⬇</span> გადმოწერა</a>
    <button class="btn ghost" id="share" hidden><span class="ic">↗</span> გაზიარება</button>
  </div>
  <script>
  (function(){var b=document.getElementById('share');if(!navigator.share)return;b.hidden=false;b.onclick=function(){navigator.share({title:document.title,url:location.href}).catch(function(){})};})();
  </script>
<?php endif; ?>
</main>
</body>
</html>
