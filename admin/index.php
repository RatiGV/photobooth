<?php
require __DIR__ . '/../inc/admin.php';
require_admin();
$events = db()->query('SELECT e.*, COUNT(p.id) AS photos, COALESCE(SUM(p.kind = \'boomerang\'), 0) AS boomerangs, COALESCE(SUM(p.printed_count), 0) AS prints, COALESCE(SUM(p.downloads), 0) AS downloads FROM pb_events e LEFT JOIN pb_photos p ON p.event_id = e.id GROUP BY e.id ORDER BY e.created_at DESC')->fetchAll();
$tot = ['photos' => 0, 'boomerangs' => 0, 'prints' => 0, 'downloads' => 0];
foreach ($events as $ev) {
    foreach ($tot as $k => $_) {
        $tot[$k] += (int)$ev[$k];
    }
}
admin_header('ღონისძიებები');
?>
<div class="head-row"><h1>ღონისძიებები</h1><a class="btn" href="<?= e(base_url('admin/event.php')) ?>">+ ახალი ღონისძიება</a></div>
<div class="stats">
  <div><b><?= $tot['photos'] - $tot['boomerangs'] ?></b><span>ფოტო</span></div>
  <div><b><?= $tot['boomerangs'] ?></b><span>ბუმერანგი</span></div>
  <div><b><?= $tot['prints'] ?></b><span>დაბეჭდილი</span></div>
  <div><b><?= $tot['downloads'] ?></b><span>გადმოწერა</span></div>
</div>
<?php if (!$events): ?>
<p class="card">ჯერ არცერთი ღონისძიება არ არის. შექმენი პირველი.</p>
<?php else: ?>
<div class="table-wrap">
<table>
  <thead><tr><th>სახელი</th><th>სტატუსი</th><th>ფოტო</th><th>ბუმერანგი</th><th>ბეჭდვა</th><th>გადმოწერა</th><th>ბმულები</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($events as $ev): ?>
  <tr>
    <td><b><?= e($ev['name']) ?></b><br><small><?= e($ev['slug']) ?></small></td>
    <td><?= $ev['is_active'] ? '<span class="tag on">აქტიური</span>' : '<span class="tag">გათიშული</span>' ?></td>
    <td><?= (int)$ev['photos'] - (int)$ev['boomerangs'] ?></td>
    <td><?= (int)$ev['boomerangs'] ?></td>
    <td><?= (int)$ev['prints'] ?></td>
    <td><?= (int)$ev['downloads'] ?></td>
    <td class="links">
      <button class="btn small ghost" data-copy="<?= e(booth_link($ev)) ?>">ბუთის ბმული</button>
      <a class="btn small ghost" href="<?= e(gallery_url($ev)) ?>" target="_blank">გალერეა</a>
    </td>
    <td class="links">
      <a class="btn small" href="<?= e(base_url('admin/event.php?id=' . $ev['id'])) ?>">რედაქტირება</a>
      <a class="btn small ghost" href="<?= e(base_url('admin/photos.php?id=' . $ev['id'])) ?>">ფოტოები</a>
      <form method="post" action="<?= e(base_url('admin/copy.php')) ?>" class="inline" onsubmit="return confirm('დავაკოპიროთ ღონისძიება? (ფოტოები და GIF-ები არ კოპირდება)')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$ev['id'] ?>"><button class="btn small ghost" type="submit">კოპირება</button></form>
    </td>
  </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
<?php admin_footer();
