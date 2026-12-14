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
    $action = (string)($_POST['action'] ?? 'delete');
    $ids = array_map('intval', (array)($_POST['ids'] ?? []));
    if ($action === 'cancel_job') {
        db()->prepare("DELETE FROM pb_print_jobs WHERE id = ? AND event_id = ? AND status = 'pending'")->execute([(int)($_POST['job'] ?? 0), $ev['id']]);
        flash('ბეჭდვა გაუქმდა');
    } elseif ($ids) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = db()->prepare("SELECT * FROM pb_photos WHERE event_id = ? AND id IN ($in) ORDER BY taken_at, id");
        $st->execute([$ev['id'], ...$ids]);
        $rows = $st->fetchAll();
        if ($action === 'move') {
            $to = event_by_id((int)($_POST['to_event'] ?? 0));
            if (!$to || (int)$to['id'] === (int)$ev['id']) {
                flash('აირჩიე სხვა ღონისძიება');
            } else {
                flash(move_photos($rows, $to) . ' ფაილი გადავიდა: ' . $to['name']);
            }
        } elseif ($action === 'reprint') {
            $copies = max(1, min(5, (int)($_POST['copies'] ?? 1)));
            $add = db()->prepare('INSERT INTO pb_print_jobs (event_id, photo_id, copies) VALUES (?, ?, ?)');
            $n = 0;
            foreach ($rows as $r) {
                if ($r['kind'] === 'photo') {
                    $add->execute([$ev['id'], $r['id'], $copies]);
                    $n++;
                }
            }
            flash($n ? $n . ' ფოტო ბეჭდვის რიგშია. ბუთი დაბეჭდავს, როცა თავისუფალი იქნება (საწყის ეკრანზე).' : 'GIF-ები არ იბეჭდება, მონიშნე ფოტოები');
        } else {
            foreach ($rows as $r) {
                delete_rel_file($r['file_path']);
                delete_rel_file($r['thumb_path']);
            }
            db()->prepare("DELETE FROM pb_photos WHERE event_id = ? AND id IN ($in)")->execute([$ev['id'], ...$ids]);
            flash(count($rows) . ' ფაილი წაიშალა');
        }
    } else {
        flash('არაფერია მონიშნული');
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
$others = db()->prepare('SELECT id, name FROM pb_events WHERE id <> ? ORDER BY id DESC');
$others->execute([$ev['id']]);
$others = $others->fetchAll();
$st = db()->prepare('SELECT j.*, p.code, p.thumb_path, p.file_path FROM pb_print_jobs j JOIN pb_photos p ON p.id = j.photo_id WHERE j.event_id = ? ORDER BY j.id DESC LIMIT 12');
$st->execute([$ev['id']]);
$jobs = $st->fetchAll();
$jobState = ['pending' => '⏳ რიგში', 'printing' => '🖨 იბეჭდება', 'done' => '✅ დაიბეჭდა', 'failed' => '❌ ვერ დაიბეჭდა'];
$kinds = db()->prepare('SELECT kind, COUNT(*) FROM pb_photos WHERE event_id = ? GROUP BY kind');
$kinds->execute([$ev['id']]);
$kinds = $kinds->fetchAll(PDO::FETCH_KEY_PAIR) + ['photo' => 0, 'boomerang' => 0];
admin_header('ფოტოები - ' . $ev['name']);
?>
<div class="head-row"><h1><?= e($ev['name']) ?>: ფოტოები (<?= $total ?>)</h1><a class="btn ghost" href="<?= e(base_url('admin/event.php?id=' . $ev['id'])) ?>">პარამეტრები</a></div>
<p class="muted">საქაღალდე სერვერზე: photos/<?= e($ev['slug']) ?>/</p>
<?php if ($total): ?>
<div class="zip-row">
  <span class="muted">⬇ ZIP-ით ჩამოტვირთვა:</span>
  <a class="btn small ghost" href="<?= e(base_url('admin/zip.php?id=' . $ev['id'])) ?>">ყველა (<?= $total ?>)</a>
  <a class="btn small ghost" href="<?= e(base_url('admin/zip.php?id=' . $ev['id'] . '&t=photo')) ?>">ფოტოები (<?= (int)$kinds['photo'] ?>)</a>
  <a class="btn small ghost" href="<?= e(base_url('admin/zip.php?id=' . $ev['id'] . '&t=gif')) ?>">GIF (<?= (int)$kinds['boomerang'] ?>)</a>
</div>
<?php endif; ?>
<?php if ($total): ?>
<details class="card collage">
  <summary><b>🧩 კოლაჟი ყველა ფოტოდან</b> <span class="muted">(ერთი დიდი JPG, პოსტერისთვის ან სოციალური ქსელისთვის)</span></summary>
  <form method="get" action="<?= e(base_url('admin/collage.php')) ?>" target="_blank" class="collage-form">
    <input type="hidden" name="id" value="<?= (int)$ev['id'] ?>">
    <label>ფორმა<select name="shape"><option value="landscape">ჰორიზონტალური 3:2</option><option value="portrait">ვერტიკალური 2:3 (პოსტერი)</option><option value="square">კვადრატი 1:1 (Instagram)</option><option value="story">Story 9:16</option></select></label>
    <label>ზომა (გრძელი მხარე)<select name="size"><option value="2400">2400 px (სოც. ქსელი)</option><option value="3600" selected>3600 px (A3-მდე ბეჭდვა)</option><option value="4800">4800 px (დიდი პოსტერი)</option></select></label>
    <label>დაშორება<select name="gap"><option value="0">არა</option><option value="6" selected>ვიწრო</option><option value="16">ფართო</option></select></label>
    <label class="check"><input type="checkbox" name="gif" value="1"> GIF-ების პირველი კადრიც</label>
    <div class="row"><button class="btn small" type="submit" name="view" value="1">👁 ნახვა</button><button class="btn small ghost" type="submit">⬇ ჩამოტვირთვა</button></div>
    <small>ყველა ფოტო ერთ სურათში, გადაღების რიგით. ცარიელი უჯრები ივსება პირველი ფოტოებით. ბევრ ფოტოზე რამდენიმე წამი სჭირდება.</small>
  </form>
</details>
<?php endif; ?>
<?php if ($jobs): ?>
<section class="card">
  <h2>ბეჭდვის რიგი (ადმინიდან)</h2>
  <div class="jobs">
    <?php foreach ($jobs as $j): ?>
    <div class="job">
      <img src="<?= e(base_url($j['thumb_path'] ?: $j['file_path'])) ?>" alt="">
      <span><b><?= e($jobState[$j['status']] ?? $j['status']) ?></b> · <?= (int)$j['copies'] ?> ასლი<br><small class="muted"><?= e($j['code']) ?> · <?= e(date('d.m H:i', strtotime((string)$j['created_at']))) ?><?= $j['detail'] ? ' · ' . e($j['detail']) : '' ?></small></span>
      <?php if ($j['status'] === 'pending'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="cancel_job"><input type="hidden" name="job" value="<?= (int)$j['id'] ?>"><button class="btn small ghost" type="submit">გაუქმება</button></form><?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>
  <small>ბუთი ამოწმებს რიგს ყოველ 15 წამში და ბეჭდავს, როცა საწყის ეკრანზეა.</small>
</section>
<?php endif; ?>
<?php if (!$photos): ?>
<p class="card">ფოტოები ჯერ არ არის.</p>
<?php else: ?>
<form method="post" id="photosForm">
  <?= csrf_field() ?>
  <input type="hidden" name="page" value="<?= (int)$page ?>">
  <div class="pgrid">
    <?php foreach ($photos as $p): ?>
    <label class="pcard">
      <img loading="lazy" src="<?= e(base_url($p['thumb_path'] ?: $p['file_path'])) ?>" alt="">
      <span class="meta"><input type="checkbox" name="ids[]" value="<?= (int)$p['id'] ?>"> <?= $p['kind'] === 'boomerang' ? '🔁' : '📸' ?> <?= e(date('d.m H:i', strtotime((string)$p['taken_at']))) ?></span>
      <span class="meta small<?= (int)$p['printed_count'] ? ' printed' : '' ?>">🖨 <?= (int)$p['printed_count'] ?> · ⬇ <?= (int)$p['downloads'] ?> · <?= e($filters[$p['filter']][0] ?? $p['filter']) ?></span>
      <a class="small" href="<?= e(guest_url($p['code'])) ?>" target="_blank"><?= e($p['code']) ?></a>
    </label>
    <?php endforeach; ?>
  </div>
  <div class="bulk">
    <span class="muted" id="selCount">მონიშნულია: 0</span>
    <button class="btn small ghost" type="button" id="selAll">ყველას მონიშვნა</button>
    <span class="bulk-group">
      <select name="copies" aria-label="ასლები"><?php for ($i = 1; $i <= 5; $i++): ?><option value="<?= $i ?>"><?= $i ?> ასლი</option><?php endfor; ?></select>
      <button class="btn small" type="submit" name="action" value="reprint" data-confirm="მონიშნული ფოტოები დაიბეჭდება ბუთზე. გავაგრძელოთ?">🖨 ხელახლა ბეჭდვა</button>
    </span>
    <?php if ($others): ?>
    <span class="bulk-group">
      <select name="to_event" aria-label="ღონისძიება"><?php foreach ($others as $o): ?><option value="<?= (int)$o['id'] ?>"><?= e($o['name']) ?></option><?php endforeach; ?></select>
      <button class="btn small ghost" type="submit" name="action" value="move" data-confirm="მონიშნული ფაილები გადავა არჩეულ ღონისძიებაში (ფაილებიც). გავაგრძელოთ?">➜ გადატანა</button>
    </span>
    <?php endif; ?>
    <button class="btn small ghost" type="submit" formaction="<?= e(base_url('admin/zip.php?id=' . $ev['id'])) ?>">⬇ მონიშნულის ZIP</button>
    <button class="btn small danger" type="submit" name="action" value="delete" data-confirm="მონიშნული ფაილები სამუდამოდ წაიშლება. გავაგრძელოთ?">მონიშნულის წაშლა</button>
  </div>
</form>
<?= pager_html($page, (int)ceil($total / $per), fn(int $n): string => '?id=' . (int)$ev['id'] . ($n > 1 ? '&page=' . $n : '')) ?>
<?php endif; ?>
<?php admin_footer();
