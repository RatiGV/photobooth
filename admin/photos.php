<?php
require __DIR__ . '/../inc/admin.php';
require_admin();
$ev = event_by_id((int)($_GET['id'] ?? 0));
if (!$ev) {
    http_response_code(404);
    exit('Event not found');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $ids = array_map('intval', (array)($_POST['ids'] ?? []));
    if ($ids) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = db()->prepare("SELECT id, file_path, thumb_path FROM pb_photos WHERE event_id = ? AND id IN ($in)");
        $st->execute([$ev['id'], ...$ids]);
        $rows = $st->fetchAll();
        foreach ($rows as $r) {
            delete_rel_file($r['file_path']);
            delete_rel_file($r['thumb_path']);
        }
        db()->prepare("DELETE FROM pb_photos WHERE event_id = ? AND id IN ($in)")->execute([$ev['id'], ...$ids]);
        flash(count($rows) . ' ფაილი წაიშალა');
    }
    // stay on the same page (or the last one if that page is now empty)
    $st = db()->prepare('SELECT COUNT(*) FROM pb_photos WHERE event_id = ?');
    $st->execute([$ev['id']]);
    $back = min(max(1, (int)($_POST['page'] ?? 1)), max(1, (int)ceil((int)$st->fetchColumn() / 48)));
    redirect(base_url('admin/photos.php?id=' . $ev['id'] . ($back > 1 ? '&page=' . $back : '')));
}
$page = max(1, (int)($_GET['page'] ?? 1));
$per = 48;
$st = db()->prepare('SELECT COUNT(*) FROM pb_photos WHERE event_id = ?');
$st->execute([$ev['id']]);
$total = (int)$st->fetchColumn();
$st = db()->prepare('SELECT * FROM pb_photos WHERE event_id = ? ORDER BY taken_at DESC, id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per));
$st->execute([$ev['id']]);
$photos = $st->fetchAll();
$filters = pb_filters();
admin_header('ფოტოები - ' . $ev['name']);
?>
<div class="head-row"><h1><?= e($ev['name']) ?>: ფოტოები (<?= $total ?>)</h1><a class="btn ghost" href="<?= e(base_url('admin/event.php?id=' . $ev['id'])) ?>">პარამეტრები</a></div>
<p class="muted">საქაღალდე სერვერზე: photos/<?= e($ev['slug']) ?>/</p>
<?php if (!$photos): ?>
<p class="card">ფოტოები ჯერ არ არის.</p>
<?php else: ?>
<form method="post" onsubmit="return confirm('მონიშნული ფაილები სამუდამოდ წაიშლება. გავაგრძელოთ?')">
  <?= csrf_field() ?>
  <input type="hidden" name="page" value="<?= (int)$page ?>">
  <div class="pgrid">
    <?php foreach ($photos as $p): ?>
    <label class="pcard">
      <img loading="lazy" src="<?= e(base_url($p['thumb_path'] ?: $p['file_path'])) ?>" alt="">
      <span class="meta"><input type="checkbox" name="ids[]" value="<?= (int)$p['id'] ?>"> <?= $p['kind'] === 'boomerang' ? '🔁' : '📸' ?> <?= e(date('d.m H:i', strtotime((string)$p['taken_at']))) ?></span>
      <span class="meta small">🖨 <?= (int)$p['printed_count'] ?> · ⬇ <?= (int)$p['downloads'] ?> · <?= e($filters[$p['filter']][0] ?? $p['filter']) ?></span>
      <a class="small" href="<?= e(guest_url($p['code'])) ?>" target="_blank"><?= e($p['code']) ?></a>
    </label>
    <?php endforeach; ?>
  </div>
  <div class="form-actions"><button class="btn danger" type="submit">მონიშნულის წაშლა</button></div>
</form>
<?php if ($total > $per): ?>
<div class="pager">
  <?php if ($page > 1): ?><a class="btn ghost small" href="?id=<?= (int)$ev['id'] ?>&amp;page=<?= $page - 1 ?>">← წინა</a><?php endif; ?>
  <span>გვერდი <?= $page ?> / <?= (int)ceil($total / $per) ?></span>
  <?php if ($page * $per < $total): ?><a class="btn ghost small" href="?id=<?= (int)$ev['id'] ?>&amp;page=<?= $page + 1 ?>">შემდეგი →</a><?php endif; ?>
</div>
<?php endif; ?>
<?php endif; ?>
<?php admin_footer();
