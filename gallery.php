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
$allowed = empty($ev['gallery_password_enabled'] ?? 1) || !empty($_SESSION[$key]) || !empty($_SESSION['pb_admin']);
header('X-Robots-Tag: noindex');
$photos = [];
$page = max(1, (int)($_GET['page'] ?? 1));
$per = 60;
$total = 0;
// filter: photos or GIFs (two buttons above the grid)
$t = (string)($_GET['t'] ?? '');
$kind = $t === 'gif' ? 'boomerang' : ($t === 'photo' ? 'photo' : 'all');
$counts = ['photo' => 0, 'boomerang' => 0];
if ($allowed) {
    $st = db()->prepare('SELECT kind, COUNT(*) FROM pb_photos WHERE event_id = ? GROUP BY kind');
    $st->execute([$ev['id']]);
    foreach ($st->fetchAll(PDO::FETCH_NUM) as [$k, $n]) {
        $counts[$k] = (int)$n;
    }
    $total = $kind === 'all' ? $counts['photo'] + $counts['boomerang'] : $counts[$kind];
    $st = db()->prepare('SELECT code, kind, file_path, thumb_path FROM pb_photos WHERE event_id = ?' . ($kind === 'all' ? '' : ' AND kind = ?') . ' ORDER BY taken_at DESC, id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per));
    $st->execute($kind === 'all' ? [$ev['id']] : [$ev['id'], $kind]);
    $photos = $st->fetchAll();
}
$tq = $kind === 'boomerang' ? '&t=gif' : ($kind === 'photo' ? '&t=photo' : '');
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
  <p class="sub"><?= $counts['photo'] ?> ფოტო · <?= $counts['boomerang'] ?> GIF</p>
  <nav class="seg" aria-label="ფილტრი">
    <a class="seg-btn<?= $kind === 'all' ? ' on' : '' ?>" href="?e=<?= e(urlencode($slug)) ?>"<?= $kind === 'all' ? ' aria-current="page"' : '' ?>>ყველა <span><?= $counts['photo'] + $counts['boomerang'] ?></span></a>
    <a class="seg-btn<?= $kind === 'photo' ? ' on' : '' ?>" href="?e=<?= e(urlencode($slug)) ?>&amp;t=photo"<?= $kind === 'photo' ? ' aria-current="page"' : '' ?>>📸 ფოტოები <span><?= $counts['photo'] ?></span></a>
    <a class="seg-btn<?= $kind === 'boomerang' ? ' on' : '' ?>" href="?e=<?= e(urlencode($slug)) ?>&amp;t=gif"<?= $kind === 'boomerang' ? ' aria-current="page"' : '' ?>>🔁 GIF <span><?= $counts['boomerang'] ?></span></a>
  </nav>
  <?php if (!$photos): ?><p class="sub"><?= $kind === 'boomerang' ? 'GIF-ები ჯერ არ არის.' : ($kind === 'photo' ? 'ფოტოები ჯერ არ არის.' : 'ჯერ არაფერია.') ?></p><?php endif; ?>
  <div class="grid<?= $kind === 'boomerang' ? ' gifs' : '' ?>">
    <?php foreach ($photos as $p): ?>
    <a href="<?= e(guest_url($p['code']) . ($kind === 'all' ? '' : ($kind === 'boomerang' ? '?t=gif' : '?t=photo'))) ?>"><img loading="lazy" src="<?= e(base_url($p['thumb_path'] ?: $p['file_path'])) ?>" alt=""><?= $p['kind'] === 'boomerang' ? '<span class="gif-tag">GIF</span>' : '' ?></a>
    <?php endforeach; ?>
  </div>
  <?= pager_html($page, (int)ceil($total / $per), fn(int $n): string => '?e=' . urlencode($slug) . $tq . ($n > 1 ? '&page=' . $n : '')) ?>
</main>
<?php endif; ?>
</body>
</html>
