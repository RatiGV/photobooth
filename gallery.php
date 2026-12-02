<?php
require __DIR__ . '/inc/bootstrap.php';
pb_session();
$slug = (string)($_GET['e'] ?? '');
$ev = $slug !== '' ? event_by_slug($slug) : null;
if (!$ev) {
    http_response_code(404);
    exit('Gallery not found');
}
$key = 'gal_' . $ev['id'];
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $pass = (string)($_POST['password'] ?? '');
    if ($ev['gallery_password_hash'] && password_verify($pass, $ev['gallery_password_hash'])) {
        session_regenerate_id(true);
        $_SESSION[$key] = true;
        redirect(gallery_url($ev));
    }
    usleep(800000);
    $error = 'პაროლი არასწორია';
}
$allowed = !empty($_SESSION[$key]) || !empty($_SESSION['pb_admin']);
header('X-Robots-Tag: noindex');
$photos = [];
$page = max(1, (int)($_GET['page'] ?? 1));
$per = 60;
$total = 0;
if ($allowed) {
    $st = db()->prepare('SELECT COUNT(*) FROM pb_photos WHERE event_id = ?');
    $st->execute([$ev['id']]);
    $total = (int)$st->fetchColumn();
    $st = db()->prepare('SELECT code, kind, file_path, thumb_path FROM pb_photos WHERE event_id = ? ORDER BY taken_at DESC, id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per));
    $st->execute([$ev['id']]);
    $photos = $st->fetchAll();
}
?><!DOCTYPE html>
<html lang="ka">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($ev['name']) ?> - გალერეა</title>
<?= theme_head() ?><link rel="stylesheet" href="<?= e(file_url('assets/public.css')) ?>">
</head>
<body>
<?php if (!$allowed): ?>
<main class="wrap">
  <form class="card" method="post">
    <div class="brandline"><span class="orb"></span><h1><?= e($ev['name']) ?></h1></div>
    <p class="sub">გალერეა დაცულია პაროლით</p>
    <?= csrf_field() ?>
    <label for="password">პაროლი</label>
    <input id="password" name="password" type="password" required autofocus>
    <?php if ($error): ?><p class="err"><?= e($error) ?></p><?php endif; ?>
    <?php if (!$ev['gallery_password_hash']): ?><p class="err">გალერეის პაროლი ჯერ არ არის დაყენებული.</p><?php endif; ?>
    <button class="btn" type="submit">შესვლა</button>
  </form>
</main>
<?php else: ?>
<main class="wrap">
  <div class="brandline"><span class="orb"></span><h1><?= e($ev['name']) ?></h1></div>
  <p class="sub"><?= $total ?> ფოტო</p>
  <div class="grid">
    <?php foreach ($photos as $p): ?>
    <a href="<?= e(guest_url($p['code'])) ?>"><img loading="lazy" src="<?= e(base_url($p['thumb_path'] ?: $p['file_path'])) ?>" alt=""></a>
    <?php endforeach; ?>
  </div>
  <?php if ($total > $per): ?>
  <div class="pager">
    <?php if ($page > 1): ?><a class="btn ghost" href="?e=<?= e(urlencode($slug)) ?>&amp;page=<?= $page - 1 ?>">← წინა</a><?php endif; ?>
    <?php if ($page * $per < $total): ?><a class="btn ghost" href="?e=<?= e(urlencode($slug)) ?>&amp;page=<?= $page + 1 ?>">შემდეგი →</a><?php endif; ?>
  </div>
  <?php endif; ?>
</main>
<?php endif; ?>
</body>
</html>
