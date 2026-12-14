<?php
require __DIR__ . '/../inc/admin.php';
require_admin();
$id = (int)($_GET['id'] ?? 0);
$ev = $id ? event_by_id($id) : null;
if ($id && !$ev) {
    http_response_code(404);
    exit('Event not found');
}
$filters = pb_filters();
$defaults = ['name' => '', 'slug' => '', 'start_text' => 'დააჭირე ღილაკს და გაიღიმე!', 'start_text_en' => 'Press a button and smile!', 'footer_text' => 'Graduation 2026', 'footer_color' => '#ffffff', 'countdown_seconds' => 3, 'between_seconds' => 2, 'after_print_seconds' => 5, 'idle_seconds' => 30, 'print_copies' => 1, 'print_mode' => 'browser', 'epson_email' => '', 'agent_url' => 'http://localhost:9180', 'agent_token' => '', 'print_quality' => 'high', 'filters' => implode(',', array_keys($filters)), 'default_filter' => 'none', 'brightness' => 20, 'gif_brightness' => 20, 'boomerang_enabled' => 1, 'boomerang_frames' => 16, 'mirror_output' => 0, 'mirror_preview' => 1, 'preview_custom' => 0, 'preview_x' => 0, 'preview_y' => 0, 'preview_w' => 100, 'photo_frame' => 1, 'photo_scale' => 100, 'save_to_device' => 1, 'is_active' => 1, 'background_file' => null, 'logo_file' => null, 'start_bg_file' => null, 'start_bg_fit' => 'contain', 'overlay_file' => null, 'photo_count' => 2, 'single_background_file' => null, 'single_overlay_file' => null, 'single_slot_x' => 350, 'single_slot_y' => 330, 'single_slot_w' => 460, 'single_slot_h' => 850, 'gif_slot_x' => 350, 'gif_slot_y' => 330, 'gif_slot_w' => 460, 'gif_slot_h' => 818, 'gif_overlay_file' => null, 'gallery_password_hash' => null, 'gallery_password_enabled' => 1, 'booth_pin_hash' => null, 'settings_pin_enabled' => 0, 'settings_pin_hash' => null];
$data = $ev ?: $defaults;
$error = '';
$clamp = fn($v, int $min, int $max): int => max($min, min($max, (int)$v));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? 'save');
    if ($ev && $action === 'regen_token') {
        db()->prepare('UPDATE pb_events SET booth_token = ? WHERE id = ?')->execute([bin2hex(random_bytes(16)), $ev['id']]);
        flash('ყველა ბუთის მოწყობილობა გამოვიდა. ბუთზე PIN ხელახლა უნდა შეიყვანო.');
        redirect(base_url('admin/event.php?id=' . $ev['id']));
    }
    $in = [
        'name' => trim((string)($_POST['name'] ?? '')),
        'slug' => strtolower(trim((string)($_POST['slug'] ?? ''))),
        'start_text' => trim((string)($_POST['start_text'] ?? '')),
        'start_text_en' => trim((string)($_POST['start_text_en'] ?? '')) ?: null,
        'footer_text' => trim((string)($_POST['footer_text'] ?? '')),
        'footer_color' => preg_match('/^#[0-9a-fA-F]{6}$/', (string)($_POST['footer_color'] ?? '')) ? $_POST['footer_color'] : '#ffffff',
        'countdown_seconds' => $clamp($_POST['countdown_seconds'] ?? 3, 1, 10),
        'between_seconds' => $clamp($_POST['between_seconds'] ?? 2, 0, 10),
        'after_print_seconds' => $clamp($_POST['after_print_seconds'] ?? 5, 1, 60),
        'idle_seconds' => $clamp($_POST['idle_seconds'] ?? 30, 5, 255),
        'print_copies' => $clamp($_POST['print_copies'] ?? 1, 1, 5),
        'print_mode' => in_array($_POST['print_mode'] ?? '', ['epson_email', 'local_agent'], true) ? $_POST['print_mode'] : 'browser',
        'epson_email' => trim((string)($_POST['epson_email'] ?? '')),
        'agent_url' => rtrim(trim((string)($_POST['agent_url'] ?? '')), '/') ?: 'http://localhost:9180',
        'agent_token' => trim((string)($_POST['agent_token'] ?? '')),
        'print_quality' => in_array($_POST['print_quality'] ?? '', ['high', 'normal', 'draft'], true) ? $_POST['print_quality'] : 'high',
        'filters' => implode(',', array_values(array_intersect(array_keys($filters), (array)($_POST['filters'] ?? [])))) ?: 'none',
        'default_filter' => (string)($_POST['default_filter'] ?? 'none'),
        'brightness' => $clamp($_POST['brightness'] ?? 20, -50, 100),
        'gif_brightness' => $clamp($_POST['gif_brightness'] ?? 20, -50, 100),
        'boomerang_enabled' => isset($_POST['boomerang_enabled']) ? 1 : 0,
        'boomerang_frames' => $clamp($_POST['boomerang_frames'] ?? 16, 8, 30),
        'mirror_output' => isset($_POST['mirror_output']) ? 1 : 0,
        'mirror_preview' => isset($_POST['mirror_preview']) ? 1 : 0,
        'gallery_password_enabled' => isset($_POST['gallery_password_enabled']) ? 1 : 0,
        // camera preview on the start screen: X/Y = % of the screen, width = % of the screen width
        'start_bg_fit' => ($_POST['start_bg_fit'] ?? '') === 'cover' ? 'cover' : 'contain',
        'preview_custom' => isset($_POST['preview_custom']) ? 1 : 0,
        'preview_x' => round(max(-100, min(100, (float)str_replace(',', '.', (string)($_POST['preview_x'] ?? 0)))), 1),
        'preview_y' => round(max(-100, min(100, (float)str_replace(',', '.', (string)($_POST['preview_y'] ?? 0)))), 1),
        'preview_w' => round(max(10, min(300, (float)str_replace(',', '.', (string)($_POST['preview_w'] ?? 100)))), 1),
        'photo_frame' => isset($_POST['photo_frame']) ? 1 : 0,
        'photo_scale' => $clamp($_POST['photo_scale'] ?? 100, 30, 100),
        'photo_count' => (int)($_POST['photo_count'] ?? 2) === 1 ? 1 : 2,
        'single_slot_x' => $clamp($_POST['single_slot_x'] ?? 350, 0, 1000),
        'single_slot_y' => $clamp($_POST['single_slot_y'] ?? 330, 0, 1450),
        // width is entered in percent of the sheet width (1051 px) and stored in px
        'single_slot_w' => $clamp(round((float)str_replace(',', '.', (string)($_POST['single_slot_w_pct'] ?? 43.8)) / 100 * 1051), 50, 1051),
    ];
    // 1-photo area height follows the width with the camera's 16:9 shape (photo is turned 90°, so height = width x 16/9)
    $in['single_slot_h'] = min(1500, (int)round($in['single_slot_w'] * 16 / 9));
    // boomerang GIF: own photo position/size on the same 1-photo design
    $in['gif_slot_x'] = $clamp($_POST['gif_slot_x'] ?? 350, 0, 1000);
    $in['gif_slot_y'] = $clamp($_POST['gif_slot_y'] ?? 330, 0, 1450);
    $in['gif_slot_w'] = $clamp(round((float)str_replace(',', '.', (string)($_POST['gif_slot_w_pct'] ?? 43.8)) / 100 * 1051), 50, 1051);
    $in['gif_slot_h'] = min(1500, (int)round($in['gif_slot_w'] * 16 / 9));
    $in += [
        'save_to_device' => isset($_POST['save_to_device']) ? 1 : 0,
        'is_active' => isset($_POST['is_active']) ? 1 : 0,
        'settings_pin_enabled' => isset($_POST['settings_pin_enabled']) ? 1 : 0,
    ];
    if (!in_array($in['default_filter'], explode(',', $in['filters']), true)) {
        $in['default_filter'] = explode(',', $in['filters'])[0];
    }
    if ($in['print_mode'] === 'local_agent' && $in['agent_token'] === '') {
        $in['agent_token'] = bin2hex(random_bytes(16));
    }
    $data = array_merge($data, $in);
    $galleryPass = (string)($_POST['gallery_password'] ?? '');
    $boothPin = trim((string)($_POST['booth_pin'] ?? ''));
    $settingsPin = trim((string)($_POST['settings_pin'] ?? ''));
    $dupe = db()->prepare('SELECT id FROM pb_events WHERE slug = ? AND id <> ?');
    $dupe->execute([$in['slug'], $ev['id'] ?? 0]);
    if ($in['name'] === '') {
        $error = 'შეიყვანე ღონისძიების სახელი';
    } elseif (!preg_match('/^[a-z0-9][a-z0-9-]{1,62}$/', $in['slug'])) {
        $error = 'Slug: მხოლოდ ლათინური პატარა ასოები, ციფრები და "-", 2-63 სიმბოლო';
    } elseif ($dupe->fetchColumn()) {
        $error = 'ეს slug უკვე გამოყენებულია';
    } elseif ($in['print_mode'] === 'local_agent' && !preg_match('#^http://(localhost|127\.0\.0\.1)(:\d{2,5})?$#', $in['agent_url'])) {
        $error = 'ბეჭდვის დამხმარის მისამართი უნდა იყოს მაგ. http://localhost:9180';
    } elseif ($in['agent_token'] !== '' && !preg_match('/^[A-Za-z0-9]{16,64}$/', $in['agent_token'])) {
        $error = 'დამხმარის ტოკენი: 16-64 ლათინური ასო ან ციფრი';
    } elseif ($in['print_mode'] === 'epson_email' && !filter_var($in['epson_email'], FILTER_VALIDATE_EMAIL)) {
        $error = 'Epson Connect რეჟიმისთვის შეიყვანე პრინტერის ელფოსტა';
    } elseif ($galleryPass !== '' && mb_strlen($galleryPass) < 4) {
        $error = 'გალერეის პაროლი მინიმუმ 4 სიმბოლო';
    } elseif (!$ev && $galleryPass === '') {
        $error = 'მიუთითე გალერეის პაროლი';
    } elseif ($boothPin !== '' && !preg_match('/^\d{4,8}$/', $boothPin)) {
        $error = 'ბუთის PIN: 4-8 ციფრი';
    } elseif (!$ev && $boothPin === '') {
        $error = 'მიუთითე ბუთის PIN';
    } elseif ($settingsPin !== '' && !preg_match('/^\d{4,8}$/', $settingsPin)) {
        $error = 'პარამეტრების PIN: 4-8 ციფრი';
    } elseif ($in['settings_pin_enabled'] && $settingsPin === '' && empty($ev['settings_pin_hash'])) {
        $error = 'პარამეტრების PIN-ის ჩასართავად ჯერ მიუთითე PIN';
    }
    if ($error === '') {
        try {
            $pdo = db();
            $pdo->beginTransaction();
            $cols = array_keys($in);
            if ($ev) {
                $sql = 'UPDATE pb_events SET ' . implode(', ', array_map(fn($c) => "$c = ?", $cols)) . ' WHERE id = ?';
                $pdo->prepare($sql)->execute([...array_values($in), $ev['id']]);
                $eventId = (int)$ev['id'];
            } else {
                $cols[] = 'booth_token';
                $vals = [...array_values($in), bin2hex(random_bytes(16))];
                $sql = 'INSERT INTO pb_events (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')';
                $pdo->prepare($sql)->execute($vals);
                $eventId = (int)$pdo->lastInsertId();
            }
            if ($galleryPass !== '') {
                $pdo->prepare('UPDATE pb_events SET gallery_password_hash = ? WHERE id = ?')->execute([password_hash($galleryPass, PASSWORD_DEFAULT), $eventId]);
            }
            if ($boothPin !== '') {
                $pdo->prepare('UPDATE pb_events SET booth_pin_hash = ? WHERE id = ?')->execute([password_hash($boothPin, PASSWORD_DEFAULT), $eventId]);
            }
            if ($settingsPin !== '') {
                $salt = bin2hex(random_bytes(16));
                $pdo->prepare('UPDATE pb_events SET settings_pin_salt = ?, settings_pin_hash = ? WHERE id = ?')->execute([$salt, hash('sha256', $salt . $settingsPin), $eventId]);
            }
            $old = $ev ?: [];
            $tplPick = (array)($_POST['tpl'] ?? []);
            $libAdd = $pdo->prepare('INSERT INTO pb_event_assets (event_id, field, file_path, name) VALUES (?, ?, ?, ?)');
            $libDel = $pdo->prepare('DELETE FROM pb_event_assets WHERE event_id = ? AND field = ? AND file_path = ?');
            foreach (asset_fields() as $col => $name) {
                $active = $old[$col] ?? null;
                $new = save_event_asset($col, $eventId, $name);
                if ($new !== null || isset($_POST['remove_' . $col])) {
                    // upload replaces the active image (as before); "remove" deletes it
                    if ($active) {
                        delete_rel_file($active);
                        $libDel->execute([$eventId, $col, $active]);
                    }
                    $active = null;
                    if ($new !== null) {
                        $libAdd->execute([$eventId, $col, $new[0], asset_label($new[1])]);
                        $active = $new[0];
                    }
                } elseif (isset($tplPick[$col])) {
                    // dropdown: another saved template becomes active, or none
                    $pick = (string)$tplPick[$col];
                    if ($pick === 'none') {
                        $active = null;
                    } elseif (ctype_digit($pick)) {
                        $st = $pdo->prepare('SELECT file_path FROM pb_event_assets WHERE id = ? AND event_id = ? AND field = ?');
                        $st->execute([(int)$pick, $eventId, $col]);
                        $active = $st->fetchColumn() ?: $active;
                    }
                }
                // "add image": more templates in the list, the active one stays
                foreach (save_event_asset_multi('add_' . $col, $eventId, $name, $col) as [$rel, $orig]) {
                    $libAdd->execute([$eventId, $col, $rel, asset_label($orig)]);
                }
                if ($active !== ($old[$col] ?? null)) {
                    $pdo->prepare("UPDATE pb_events SET $col = ? WHERE id = ?")->execute([$active, $eventId]);
                }
            }
            $pdo->commit();
            flash('შენახულია');
            redirect(base_url('admin/event.php?id=' . $eventId));
        } catch (Throwable $t) {
            if (db()->inTransaction()) {
                db()->rollBack();
            }
            $error = $t instanceof RuntimeException ? $t->getMessage() : 'შეცდომა: ' . $t->getMessage();
        }
    }
}
$enabled = explode(',', (string)$data['filters']);
$lib = event_asset_library($ev ? array_merge($ev, array_intersect_key($data, asset_fields())) : null);
$picker = fn(string $col, string $accept): string => asset_picker($col, $data[$col] ?? null, $lib[$col] ?? [], $accept);
$chk = fn($v) => $v ? ' checked' : '';
admin_header($ev ? $ev['name'] : 'ახალი ღონისძიება');
?>
<div class="head-row"><h1><?= $ev ? e($ev['name']) : 'ახალი ღონისძიება' ?></h1><?php if ($ev): ?><a class="btn ghost" href="<?= e(base_url('admin/photos.php?id=' . $ev['id'])) ?>">ფოტოები</a><?php endif; ?></div>
<?php if ($error): ?><p class="err card"><?= e($error) ?></p><?php endif; ?>
<?php if ($ev): ?>
<section class="card">
  <h2>ბმულები</h2>
  <label>ბუთი (გახსენი Pixel Slate-ზე, პირველად მოითხოვს PIN-ს)</label>
  <div class="copy-row"><input readonly value="<?= e(booth_link($ev)) ?>"><button class="btn small" type="button" data-copy="<?= e(booth_link($ev)) ?>">კოპირება</button><a class="btn small ghost" href="<?= e(booth_link($ev)) ?>" target="_blank">გახსნა</a></div>
  <label>გალერეა (პაროლით)</label>
  <div class="copy-row"><input readonly value="<?= e(gallery_url($ev)) ?>"><button class="btn small" type="button" data-copy="<?= e(gallery_url($ev)) ?>">კოპირება</button><a class="btn small ghost" href="<?= e(gallery_url($ev)) ?>" target="_blank">გახსნა</a></div>
  <label id="remote">ბუთის ეკრანის მართვა (დისტანციურად)</label>
  <div class="copy-row">
    <?php foreach (['reload' => '⟳ განახლება', 'reload_fs' => '⟳ განახლება + ⛶ სრული ეკრანი', 'fs' => '⛶ სრული ეკრანი'] as $c => $l): ?>
    <form method="post" action="<?= e(base_url('admin/remote.php')) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$ev['id'] ?>"><input type="hidden" name="cmd" value="<?= $c ?>"><button class="btn small ghost" type="submit"><?= $l ?></button></form>
    <?php endforeach; ?>
  </div>
  <small><?php if ((int)$ev['remote_cmd_id'] > 0): ?>ბოლო ბრძანება: <?= e(substr((string)$ev['remote_cmd_at'], 8, 2) . '.' . substr((string)$ev['remote_cmd_at'], 5, 2) . ' ' . substr((string)$ev['remote_cmd_at'], 11, 5)) ?> · <?= (int)$ev['remote_ack_id'] >= (int)$ev['remote_cmd_id'] ? '✅ ბუთმა შეასრულა (ბოლო მოწყობილობა) ' . e(substr((string)$ev['remote_ack_at'], 11, 8)) : '⏳ ელოდება ბუთს' ?>. <?php endif; ?>ბუთი ამოწმებს 10 წამში ერთხელ და ასრულებს მხოლოდ საწყის ეკრანზე. სრულ ეკრანზე გადასვლას ბრაუზერი მხოლოდ შეხებით უშვებს: ბუთზე გამოჩნდება „შეეხე ეკრანს", და პირველი შეხება ჩართავს სრულ ეკრანს.</small>
  <form method="post" onsubmit="return confirm('ყველა ბუთის მოწყობილობა გამოვა და PIN ხელახლა დასჭირდება. გავაგრძელოთ?')"><?= csrf_field() ?><input type="hidden" name="action" value="regen_token"><button class="btn small ghost" type="submit">ბუთის მოწყობილობების გამოსვლა</button></form>
</section>
<?php endif; ?>
<form method="post" enctype="multipart/form-data" class="form">
  <?= csrf_field() ?>
  <section class="card">
    <h2>ძირითადი</h2>
    <div class="grid2">
      <div><label for="name">ღონისძიების სახელი</label><input id="name" name="name" value="<?= e($data['name']) ?>" required></div>
      <div><label for="slug">Slug (ბმულში და საქაღალდის სახელად)</label><input id="slug" name="slug" value="<?= e($data['slug']) ?>" pattern="[a-z0-9][a-z0-9\-]{1,62}" required placeholder="graduation-2026"><small>ფოტოები ინახება: photos/<?= e($data['slug'] ?: 'slug') ?>/</small></div>
      <div><label for="start_text">საწყისი ეკრანის ტექსტი</label><input id="start_text" name="start_text" value="<?= e($data['start_text']) ?>"></div>
      <div><label for="start_text_en">საწყისი ტექსტი ინგლისურად (ENG ღილაკისთვის)</label><input id="start_text_en" name="start_text_en" value="<?= e((string)($data['start_text_en'] ?? '')) ?>" placeholder="Press a button and smile!"></div>
      <div><label for="gallery_password">გალერეის პაროლი</label><input id="gallery_password" name="gallery_password" type="text" autocomplete="off" placeholder="<?= $ev && $ev['gallery_password_hash'] ? 'დაყენებულია, ცარიელი = არ შეიცვლება' : 'მინიმუმ 4 სიმბოლო' ?>"><label class="check"><input type="checkbox" name="gallery_password_enabled"<?= $chk($data['gallery_password_enabled'] ?? 1) ?>> გალერეა პაროლით (გამორთულზე გალერეა ყველასთვის ღიაა ბმულით)</label></div>
      <div><label for="booth_pin">ბუთის PIN (4-8 ციფრი, ერთხელ შეიყვანება ბუთის მოწყობილობაზე)</label><input id="booth_pin" name="booth_pin" type="text" inputmode="numeric" pattern="\d{4,8}" autocomplete="off" placeholder="<?= $ev && $ev['booth_pin_hash'] ? 'დაყენებულია, ცარიელი = არ შეიცვლება' : 'მაგ. 2026' ?>"></div>
    </div>
    <label class="check"><input type="checkbox" name="is_active"<?= $chk($data['is_active']) ?>> აქტიური (გათიშულ ღონისძიებაზე ბუთი არ იხსნება)</label>
  </section>
  <section class="card">
    <h2>ფოტოების რაოდენობა</h2>
    <label for="photo_count">რამდენი ფოტო იღება და იბეჭდება ერთ ფურცელზე</label>
    <select id="photo_count" name="photo_count">
      <option value="2"<?= (int)$data['photo_count'] !== 1 ? ' selected' : '' ?>>2 ფოტო (ქვემოთ: ბეჭდვის დიზაინი: 2 ფოტო)</option>
      <option value="1"<?= (int)$data['photo_count'] === 1 ? ' selected' : '' ?>>1 ფოტო, 90°-ით მობრუნებული (ქვემოთ: ბეჭდვის დიზაინი: 1 ფოტო)</option>
    </select>
  </section>
  <section class="card">
    <h2>ბეჭდვის დიზაინი: 2 ფოტო (9×13, 89×127 მმ)</h2>
    <div class="design-cols">
      <div class="col-left">
          <label for="background_file">ფონი (Graduation ვიზუალი), იდეალური ზომა 1051×1500 px</label>
          <?php if ($data['background_file']): ?><img class="preview" src="<?= e(file_url($data['background_file'])) ?>" alt=""><label class="check"><input type="checkbox" name="remove_background_file"> წაშლა</label><?php endif; ?>
          <input id="background_file" name="background_file" type="file" accept="image/jpeg,image/png,image/webp">
          <?= $picker('background_file', 'image/jpeg,image/png,image/webp') ?>
          <small>ფოტოები დაიდება ამ ფონზე. <a href="<?= e(base_url('admin/template.php' . ($ev ? '?id=' . $ev['id'] : ''))) ?>">⬇ ჩამოტვირთე შაბლონი</a> (1051×1500, ფოტოების ზუსტი ადგილებით) და ფონი ამის მიხედვით დააპროექტე.</small>
          <label class="check"><input type="checkbox" name="photo_frame"<?= $chk($data['photo_frame'] ?? 1) ?>> თეთრი ჩარჩო ფოტოების გარშემო</label>
          <label for="photo_scale">ფოტოების ზომა (%): 100 = სრული ზომა, ნაკლები = პატარა, ადგილზე დარჩება</label>
          <input id="photo_scale" name="photo_scale" type="number" min="30" max="100" step="5" value="<?= (int)($data['photo_scale'] ?? 100) ?>">
        <div class="mt"><label for="footer_color">წარწერის ფერი</label><input id="footer_color" name="footer_color" type="color" value="<?= e($data['footer_color']) ?>"></div>
        <div>
          <label for="logo_file">ლოგო (PNG, გამჭვირვალე ფონით)</label>
          <?php if ($data['logo_file']): ?><img class="preview logo" src="<?= e(file_url($data['logo_file'])) ?>" alt=""><label class="check"><input type="checkbox" name="remove_logo_file"> წაშლა</label><?php endif; ?>
          <input id="logo_file" name="logo_file" type="file" accept="image/png,image/webp,image/jpeg">
          <?= $picker('logo_file', 'image/png,image/webp,image/jpeg') ?>
        </div>
        <div><label for="footer_text">ქვედა წარწერა</label><input id="footer_text" name="footer_text" value="<?= e($data['footer_text']) ?>"></div>
      </div>
      <div class="col-right">
        <div class="big-preview">
          <label for="overlay_file">ზედა ფენა (overlay): PNG გამჭვირვალე ადგილებით, 1051×1500 px</label>
          <?php if (!empty($data['overlay_file'])): ?><img class="preview big" src="<?= e(file_url($data['overlay_file'])) ?>" alt=""><label class="check"><input type="checkbox" name="remove_overlay_file"> წაშლა</label><?php endif; ?>
          <input id="overlay_file" name="overlay_file" data-big="1" type="file" accept="image/png,image/webp">
          <?= $picker('overlay_file', 'image/png,image/webp') ?>
          <small>იდება მთელ სურათზე, ფოტოების ზემოთ (ჩარჩოები, სტიკერები, დეკორაცია). ფოტოების ადგილას დატოვე გამჭვირვალე.</small>
        </div>
      </div>
    </div>
  </section>
  <section class="card">
    <h2>ბეჭდვის დიზაინი: 1 ფოტო (9×13, 89×127 მმ)</h2>
    <p class="muted">ფურცელი ვერტიკალურია (1051×1500 px). ფოტო იდება 90°-ით საათის ისრის მიმართულებით მობრუნებული, overlay-ს გამჭვირვალე „ფანჯრის" ქვეშ. ეკრანზე, გადმოწერისას და QR-ით ფოტო ჩანს ჰორიზონტალურად.</p>
    <div class="grid2">
      <div>
        <label for="single_background_file">ფონი (სურვილისამებრ, ვერტიკალური 1051×1500)</label>
        <?php if (!empty($data['single_background_file'])): ?><img class="preview" src="<?= e(file_url($data['single_background_file'])) ?>" alt=""><label class="check"><input type="checkbox" name="remove_single_background_file"> წაშლა</label><?php endif; ?>
        <input id="single_background_file" name="single_background_file" type="file" accept="image/jpeg,image/png,image/webp">
        <?= $picker('single_background_file', 'image/jpeg,image/png,image/webp') ?>
        <label for="single_overlay_file">ზედა ფენა (overlay): ვერტიკალური PNG 1051×1500, ფანჯარა გამჭვირვალე</label>
        <?php if (!empty($data['single_overlay_file'])): ?><img class="preview" src="<?= e(file_url($data['single_overlay_file'])) ?>" alt=""><label class="check"><input type="checkbox" name="remove_single_overlay_file"> წაშლა</label><?php endif; ?>
        <input id="single_overlay_file" name="single_overlay_file" type="file" accept="image/png,image/webp">
        <?= $picker('single_overlay_file', 'image/png,image/webp') ?>
        <label>ფოტოს ადგილი ვერტიკალურ ფურცელზე (px)</label>
        <div class="grid4 slot-fields">
          <div><label for="single_slot_x">X (მარცხნიდან)</label><input id="single_slot_x" name="single_slot_x" type="number" min="0" max="1000" value="<?= (int)$data['single_slot_x'] ?>"></div>
          <div><label for="single_slot_y">Y (ზემოდან)</label><input id="single_slot_y" name="single_slot_y" type="number" min="0" max="1450" value="<?= (int)$data['single_slot_y'] ?>"></div>
          <div><label for="single_slot_w">სიგანე (%)</label><input id="single_slot_w" name="single_slot_w_pct" type="number" min="5" max="100" step="0.1" value="<?= round((int)$data['single_slot_w'] / 1051 * 100, 1) ?>"></div>
          <div><label>სიმაღლე</label><p id="single_slot_h_info" class="muted">ავტომატურად: სიგანე × 16/9</p></div>
        </div>
        <small>სიგანე = % ფურცლის სიგანიდან (1051 px). სიმაღლე ავტომატურად ერგება კამერის პროპორციას, ამიტომ ფოტო მთლიანად ჩანს. წითელი ჩარჩო გადახედვაში = ფოტოს ადგილი. ცოტა დიდი აიღე ფანჯარაზე, overlay კიდეებს დაფარავს.</small>
      </div>
      <div>
        <label>გადახედვა (ჰორიზონტალური, როგორც ეკრანზე ჩანს)</label>
        <canvas id="singlePreview" width="480" height="336" class="single-preview" data-bg="<?= e(file_url($data['single_background_file'] ?? null) ?? '') ?>" data-overlay="<?= e(file_url($data['single_overlay_file'] ?? null) ?? '') ?>"></canvas>
      </div>
    </div>
    <script>
    // live landscape preview of a photo area (p = 'single' or 'gif') on the 1-photo design
    function pbSlotPreview(p, canvasId, overlayInput) {
      var cv = document.getElementById(canvasId), x = cv.getContext('2d'), k = cv.height / 1051, imgs = { bg: null, overlay: null };
      function load(key, src) { if (!src) { imgs[key] = null; draw(); return; } var i = new Image(); i.onload = function () { imgs[key] = i; draw(); }; i.src = src; }
      function cover(img) { var s = Math.max(1051 / img.width, 1500 / img.height), w = img.width * s, h = img.height * s; x.drawImage(img, (1051 - w) / 2 * k, (1500 - h) / 2 * k, w * k, h * k); }
      function val(id) { return +document.getElementById(id).value || 0; }
      function draw() {
        x.setTransform(1, 0, 0, 1, 0, 0); x.fillStyle = '#fff'; x.fillRect(0, 0, cv.width, cv.height);
        x.translate(0, cv.height); x.rotate(-Math.PI / 2); // portrait sheet turned 90° counter-clockwise = landscape view
        if (imgs.bg) cover(imgs.bg);
        var sx = val(p + '_slot_x') * k, sy = val(p + '_slot_y') * k, swp = Math.round(val(p + '_slot_w') / 100 * 1051), shp = Math.min(1500, Math.round(swp * 16 / 9)), sw = swp * k, sh = shp * k;
        document.getElementById(p + '_slot_h_info').textContent = 'ავტომატურად: ' + shp + ' px (' + (shp / 15).toFixed(1) + '%), კამერის პროპორციით';
        x.fillStyle = '#8f98ad'; x.fillRect(sx, sy, sw, sh);
        x.save(); x.translate(sx + sw / 2, sy + sh / 2); x.rotate(Math.PI / 2); x.fillStyle = '#fff'; x.font = '600 16px sans-serif'; x.textAlign = 'center'; x.textBaseline = 'middle'; x.fillText('ფოტო ↑', 0, 0); x.restore();
        if (imgs.overlay) cover(imgs.overlay);
        x.setLineDash([6, 4]); x.strokeStyle = '#e0475b'; x.lineWidth = 2; x.strokeRect(sx, sy, sw, sh); x.setLineDash([]);
      }
      [p + '_slot_x', p + '_slot_y', p + '_slot_w'].forEach(function (id) { document.getElementById(id).addEventListener('input', draw); });
      [['single_background_file', 'bg'], [overlayInput || 'single_overlay_file', 'overlay']].forEach(function (p) {
        document.getElementById(p[0]).addEventListener('pb:asset', function (e) { load(p[1], e.detail); });
        document.getElementById(p[0]).addEventListener('change', function (e) { var f = e.target.files[0]; if (!f) return; var r = new FileReader(); r.onload = function () { load(p[1], r.result); }; r.readAsDataURL(f); });
      });
      load('bg', cv.dataset.bg); load('overlay', cv.dataset.overlay); draw();
    }
    pbSlotPreview('single', 'singlePreview');
    </script>
  </section>
  <section class="card">
    <h2>კამერის გადახედვა საწყის ეკრანზე</h2>
    <p class="muted">რა ზომით და სად ჩანს კამერა საწყის ეკრანზე და ათვლის დროს. საწყისი ეკრანის ფონი (თუ ატვირთულია) კამერის თავზე დევს, ამიტომ კამერა შეგიძლია მის გამჭვირვალე „ფანჯარაში" მოათავსო. ფოტოზე და ბეჭდვაზე არ მოქმედებს.</p>
    <div class="grid2">
      <div>
        <label for="start_bg_file">საწყისი ეკრანის ფონი (სურვილისამებრ, PNG ან JPG; კამერის ადგილას გამჭვირვალე)</label>
        <?php if ($data['start_bg_file']): ?><img class="preview" src="<?= e(file_url($data['start_bg_file'])) ?>" alt=""><label class="check"><input type="checkbox" name="remove_start_bg_file"> წაშლა</label><?php endif; ?>
        <input id="start_bg_file" name="start_bg_file" type="file" accept="image/jpeg,image/png,image/webp">
        <?= $picker('start_bg_file', 'image/jpeg,image/png,image/webp') ?>
        <small>ცარიელზე საწყის ეკრანზე ჩანს მხოლოდ კამერის ცოცხალი გამოსახულება.</small>
        <label for="start_bg_fit">ფონის ჩვენება</label>
        <select id="start_bg_fit" name="start_bg_fit">
          <option value="contain"<?= ($data['start_bg_fit'] ?? 'contain') === 'contain' ? ' selected' : '' ?>>მთლიანად ჩანს (კიდეები ივსება ფონის ფერით)</option>
          <option value="cover"<?= ($data['start_bg_fit'] ?? 'contain') === 'cover' ? ' selected' : '' ?>>ავსებს ეკრანს (კიდეები შეიძლება მოიჭრას)</option>
        </select>
        <label class="check"><input type="checkbox" id="preview_custom" name="preview_custom"<?= $chk($data['preview_custom'] ?? 0) ?>> ზომა და ადგილი ხელით (გამორთულზე კამერა მთელ ეკრანს ავსებს)</label>
        <div class="grid4 slot-fields">
          <div><label for="preview_x">X (მარცხნიდან, %)</label><input id="preview_x" name="preview_x" type="number" min="-100" max="100" step="0.5" value="<?= e((string)(float)($data['preview_x'] ?? 0)) ?>"></div>
          <div><label for="preview_y">Y (ზემოდან, %)</label><input id="preview_y" name="preview_y" type="number" min="-100" max="100" step="0.5" value="<?= e((string)(float)($data['preview_y'] ?? 0)) ?>"></div>
          <div><label for="preview_w">სიგანე (%)</label><input id="preview_w" name="preview_w" type="number" min="10" max="300" step="0.5" value="<?= e((string)(float)($data['preview_w'] ?? 100)) ?>"></div>
          <div><label>სიმაღლე</label><p id="preview_h_info" class="muted">ავტომატურად: სიგანე × 9/16</p></div>
        </div>
        <small>X და Y = % ეკრანის სიგანიდან/სიმაღლიდან (ზედა მარცხენა კუთხე). სიგანე = % ეკრანის სიგანიდან, 100-ზე მეტი = გადიდებული (zoom). სიმაღლე ავტომატურად ერგება კამერის 16:9 პროპორციას. იგივეს შეცვლა შეიძლება ბუთზეც: ⚙ პარამეტრები → კამერის გადახედვა.</small>
      </div>
      <div>
        <label id="livePreviewLabel">გადახედვა (Pixel Slate ეკრანი, ჰორიზონტალური 3:2)</label>
        <canvas id="livePreview" width="960" height="640" class="single-preview" data-bg="<?= e(file_url($data['start_bg_file'] ?? null) ?? '') ?>"></canvas>
      </div>
    </div>
    <script>
    (function () {
      var cv = document.getElementById('livePreview'), x = cv.getContext('2d'), bg = null, W = cv.width, H = cv.height;
      // "fill the screen" is previewed on the Pixel Slate standing vertically (2:3), "whole image" horizontally (3:2)
      function shape() {
        var portrait = document.getElementById('start_bg_fit').value === 'cover';
        W = portrait ? 640 : 960; H = portrait ? 960 : 640; // drawn at double size for a sharp, bigger preview
        if (cv.width !== W || cv.height !== H) { cv.width = W; cv.height = H; }
        cv.style.maxWidth = 'none'; cv.style.width = portrait ? 'min(100%, 560px)' : '100%';
        document.getElementById('livePreviewLabel').textContent = 'გადახედვა (Pixel Slate ეკრანი, ' + (portrait ? 'ვერტიკალური 2:3' : 'ჰორიზონტალური 3:2') + ')';
      }
      function val(id) { return parseFloat(String(document.getElementById(id).value).replace(',', '.')) || 0; }
      var edge = '#fff';
      // colour of the image's top-left pixel fills the empty edges when the whole image is shown (same as on the booth)
      function edgeColor(img) { try { var c = document.createElement('canvas'); c.width = c.height = 1; var g = c.getContext('2d'); g.drawImage(img, 0, 0, 1, 1, 0, 0, 1, 1); var d = g.getImageData(0, 0, 1, 1).data; return d[3] < 20 ? '#fff' : 'rgb(' + d[0] + ',' + d[1] + ',' + d[2] + ')'; } catch (e) { return '#fff'; } }
      function load(src) { if (!src) { bg = null; draw(); return; } var i = new Image(); i.onload = function () { bg = i; edge = edgeColor(i); draw(); }; i.src = src; }
      function draw() {
        shape();
        x.fillStyle = '#f3eff6'; x.fillRect(0, 0, W, H);
        var on = document.getElementById('preview_custom').checked, bx, by, bw, bh;
        if (on) { bw = val('preview_w') / 100 * W; bh = bw * 9 / 16; bx = val('preview_x') / 100 * W; by = val('preview_y') / 100 * H; }
        else { bw = Math.max(W, H * 16 / 9); bh = bw * 9 / 16; bx = (W - bw) / 2; by = (H - bh) / 2; }
        document.getElementById('preview_h_info').textContent = 'ავტომატურად: ' + (bh / H * 100).toFixed(1) + '% ეკრანის სიმაღლიდან';
        ['preview_x', 'preview_y', 'preview_w'].forEach(function (id) { document.getElementById(id).disabled = !on; });
        x.fillStyle = '#8f98ad'; x.fillRect(bx, by, bw, bh);
        x.fillStyle = '#fff'; x.font = '600 30px sans-serif'; x.textAlign = 'center'; x.textBaseline = 'middle'; x.fillText('კამერა', bx + bw / 2, by + bh / 2);
        if (bg) {
          var fit = document.getElementById('start_bg_fit').value, s = (fit === 'cover' ? Math.max : Math.min)(W / bg.width, H / bg.height), w = bg.width * s, h = bg.height * s, bx0 = (W - w) / 2, by0 = (H - h) / 2;
          if (fit !== 'cover') { x.fillStyle = edge; x.fillRect(0, 0, W, by0 + 1); x.fillRect(0, by0 + h - 1, W, H); x.fillRect(0, 0, bx0 + 1, H); x.fillRect(bx0 + w - 1, 0, W, H); }
          x.drawImage(bg, bx0, by0, w, h);
        }
        x.setLineDash([12, 8]); x.strokeStyle = '#e0475b'; x.lineWidth = 4; x.strokeRect(bx, by, bw, bh); x.setLineDash([]);
      }
      ['preview_x', 'preview_y', 'preview_w', 'preview_custom', 'start_bg_fit'].forEach(function (id) { var el = document.getElementById(id); el.addEventListener('input', draw); el.addEventListener('change', draw); });
      document.getElementById('start_bg_file').addEventListener('pb:asset', function (e) { load(e.detail); });
      document.getElementById('start_bg_file').addEventListener('change', function (e) { var f = e.target.files[0]; if (!f) return; var r = new FileReader(); r.onload = function () { load(r.result); }; r.readAsDataURL(f); });
      load(cv.dataset.bg); draw();
    })();
    </script>
  </section>
  <section class="card">
    <h2>ბუმერანგი (GIF)</h2>
    <label class="check"><input type="checkbox" name="boomerang_enabled"<?= $chk($data['boomerang_enabled']) ?>> ჩართული</label>
    <label for="boomerang_frames">კადრების რაოდენობა (8-30, მეტი = გრძელი და მძიმე GIF)</label>
    <input id="boomerang_frames" name="boomerang_frames" type="number" min="8" max="30" value="<?= (int)$data['boomerang_frames'] ?>">
    <div class="grid2">
      <div>
        <label for="gif_overlay_file">GIF-ის ზედა ფენა (overlay): ვერტიკალური 1051×1500, ფანჯარა გამჭვირვალე. შეიძლება ანიმირებული PNG ან GIF</label>
        <?php if (!empty($data['gif_overlay_file'])): ?><img class="preview" src="<?= e(file_url($data['gif_overlay_file'])) ?>" alt=""><label class="check"><input type="checkbox" name="remove_gif_overlay_file"> წაშლა</label><?php endif; ?>
        <input id="gif_overlay_file" name="gif_overlay_file" type="file" accept="image/png,image/gif,image/webp">
        <?= $picker('gif_overlay_file', 'image/png,image/gif,image/webp') ?>
        <small>ცარიელზე GIF იყენებს „ბეჭდვის დიზაინი: 1 ფოტო"-ს overlay-ს. ანიმირებული ფაილის კადრები GIF-ში ითამაშებს.</small>
        <label>ფოტოს ადგილი GIF-ში (ფონი იგივეა, რაც „ბეჭდვის დიზაინი: 1 ფოტო"-ში)</label>
        <div class="grid4 slot-fields">
          <div><label for="gif_slot_x">X (მარცხნიდან)</label><input id="gif_slot_x" name="gif_slot_x" type="number" min="0" max="1000" value="<?= (int)$data['gif_slot_x'] ?>"></div>
          <div><label for="gif_slot_y">Y (ზემოდან)</label><input id="gif_slot_y" name="gif_slot_y" type="number" min="0" max="1450" value="<?= (int)$data['gif_slot_y'] ?>"></div>
          <div><label for="gif_slot_w">სიგანე (%)</label><input id="gif_slot_w" name="gif_slot_w_pct" type="number" min="5" max="100" step="0.1" value="<?= round((int)$data['gif_slot_w'] / 1051 * 100, 1) ?>"></div>
          <div><label>სიმაღლე</label><p id="gif_slot_h_info" class="muted">ავტომატურად: სიგანე × 16/9</p></div>
        </div>
        <small>X და Y ვერტიკალური ფურცლის პიქსელებშია (1051×1500), როგორც 1 ფოტოს დიზაინში. მეტი სიგანე = უფრო დიდი (გადიდებული) ფოტო GIF-ში. GIF-ს ეს ჩარჩო ედება მხოლოდ მაშინ, როცა 1 ფოტოს დიზაინში ფონი ან overlay ატვირთულია.</small>
      </div>
      <div>
        <label>GIF-ის გადახედვა</label>
        <canvas id="gifPreview" width="480" height="336" class="single-preview" data-bg="<?= e(file_url($data['single_background_file'] ?? null) ?? '') ?>" data-overlay="<?= e(file_url(($data['gif_overlay_file'] ?? null) ?: ($data['single_overlay_file'] ?? null)) ?? '') ?>"></canvas>
      </div>
    </div>
    <script>pbSlotPreview('gif', 'gifPreview', 'gif_overlay_file');</script>
  </section>
  <section class="card">
    <h2>დრო და ათვლა (წამებში)</h2>
    <div class="grid4">
      <div><label for="countdown_seconds">ათვლა ფოტომდე</label><input id="countdown_seconds" name="countdown_seconds" type="number" min="1" max="10" value="<?= (int)$data['countdown_seconds'] ?>"></div>
      <div><label for="between_seconds">პაუზა ფოტოებს შორის</label><input id="between_seconds" name="between_seconds" type="number" min="0" max="10" value="<?= (int)$data['between_seconds'] ?>"></div>
      <div><label for="after_print_seconds">დაბრუნება ბეჭდვის შემდეგ</label><input id="after_print_seconds" name="after_print_seconds" type="number" min="1" max="60" value="<?= (int)$data['after_print_seconds'] ?>"></div>
      <div><label for="idle_seconds">დაბრუნება უმოქმედობისას</label><input id="idle_seconds" name="idle_seconds" type="number" min="5" max="255" value="<?= (int)$data['idle_seconds'] ?>"></div>
    </div>
  </section>
  <section class="card">
    <h2>ფილტრები</h2>
    <div class="checks">
      <?php foreach ($filters as $k => [$label]): ?><label class="check"><input type="checkbox" name="filters[]" value="<?= e($k) ?>"<?= $chk(in_array($k, $enabled, true)) ?>> <?= e($label) ?></label><?php endforeach; ?>
    </div>
    <div class="grid2">
      <div><label for="brightness">ფოტოს სიკაშკაშე (%)</label><input id="brightness" name="brightness" type="number" min="-50" max="100" step="5" value="<?= (int)$data['brightness'] ?>"></div>
      <div><label for="gif_brightness">ბუმერანგის (GIF) სიკაშკაშე (%)</label><input id="gif_brightness" name="gif_brightness" type="number" min="-50" max="100" step="5" value="<?= (int)$data['gif_brightness'] ?>"></div>
    </div>
    <small>0 = ორიგინალი, 20 = +20% უფრო ნათელი, უარყოფითი = უფრო მუქი. ეხება ფოტოს/ბეჭდვას ან ბუმერანგს და ეკრანზე გამოსახულებას ათვლის დროს, ყველა ფილტრთან ერთად.</small>
    <label for="default_filter">ნაგულისხმევი ფილტრი</label>
    <select id="default_filter" name="default_filter"><?php foreach ($filters as $k => [$label]): ?><option value="<?= e($k) ?>"<?= $data['default_filter'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
  </section>
  <section class="card">
    <h2>ბეჭდვა და შენახვა</h2>
    <div class="grid2">
      <div><label for="print_copies">ასლების რაოდენობა</label><input id="print_copies" name="print_copies" type="number" min="1" max="5" value="<?= (int)$data['print_copies'] ?>"></div>
      <div>
        <label for="print_mode">ბეჭდვის რეჟიმი</label>
        <select id="print_mode" name="print_mode">
          <option value="browser"<?= $data['print_mode'] === 'browser' ? ' selected' : '' ?>>ბრაუზერიდან (Windows kiosk-printing; ChromeOS-ზე დიალოგი ჩანს)</option>
          <option value="epson_email"<?= $data['print_mode'] === 'epson_email' ? ' selected' : '' ?>>Epson Connect Email Print (დიალოგის გარეშე, საჭიროა ინტერნეტი)</option>
          <option value="local_agent"<?= $data['print_mode'] === 'local_agent' ? ' selected' : '' ?>>USB პრინტერი ბეჭდვის დამხმარით (დიალოგის გარეშე, ოფლაინაც)</option>
        </select>
      </div>
      <div><label for="epson_email">Epson პრინტერის ელფოსტა (xxx@print.epsonconnect.com)</label><input id="epson_email" name="epson_email" type="email" value="<?= e($data['epson_email']) ?>"></div>
      <div>
        <label for="print_quality">ბეჭდვის ხარისხი (USB დამხმარე)</label>
        <select id="print_quality" name="print_quality">
          <option value="high"<?= $data['print_quality'] === 'high' ? ' selected' : '' ?>>მაღალი (საუკეთესო, ყველაზე ნელი)</option>
          <option value="normal"<?= $data['print_quality'] === 'normal' ? ' selected' : '' ?>>ნორმალური (უფრო სწრაფი)</option>
          <option value="draft"<?= $data['print_quality'] === 'draft' ? ' selected' : '' ?>>სწრაფი (ყველაზე სწრაფი, დაბალი ხარისხი)</option>
        </select>
      </div>
      <div><label for="agent_url">ბეჭდვის დამხმარის მისამართი</label><input id="agent_url" name="agent_url" value="<?= e($data['agent_url'] ?: 'http://localhost:9180') ?>"></div>
      <div><label for="agent_token">დამხმარის ტოკენი (ცარიელი = ავტომატურად შეიქმნება)</label><div class="copy-row"><input id="agent_token" name="agent_token" value="<?= e($data['agent_token']) ?>" autocomplete="off" spellcheck="false"><?php if ($data['agent_token']): ?><button class="btn small" type="button" data-copy="<?= e($data['agent_token']) ?>">კოპირება</button><?php endif; ?></div></div>
    </div>
    <?php if ($data['print_mode'] === 'local_agent' && $data['agent_token']): $origin = preg_replace('#^(https?://[^/]+).*$#', '$1', base_url()); $cmd = 'curl -fsSL ' . base_url('tools/print-agent/pb_print_agent.py') . ' -o pb_print_agent.py && python3 pb_print_agent.py --install --printer EpsonL386 --token ' . $data['agent_token'] . ' --origin ' . $origin . ' --booth-url ' . booth_url($data); ?>
    <label>დამხმარის დაყენების ბრძანება (Linux Terminal-ში, ბუთის მოწყობილობაზე)</label>
    <div class="copy-row"><input readonly value="<?= e($cmd) ?>"><button class="btn small" type="button" data-copy="<?= e($cmd) ?>">კოპირება</button></div>
    <?php endif; ?>
    <small>USB რეჟიმისთვის ბუთის მოწყობილობაზე უნდა იყოს დაყენებული ბეჭდვის დამხმარე: ინსტრუქცია <a href="<?= e(base_url('tools/print-agent/index.html')) ?>" target="_blank">tools/print-agent</a>. იგივე ტოკენი ჩაწერე დამხმარის დაყენებისას.</small>
    <label class="check"><input type="checkbox" name="save_to_device"<?= $chk($data['save_to_device']) ?>> ფოტოს შენახვა ბუთის მოწყობილობაზეც (Downloads)</label>
    <label class="check"><input type="checkbox" name="mirror_preview"<?= $chk($data['mirror_preview'] ?? 1) ?>> ეკრანზე სარკისებური (სტუმარი თავს ხედავს როგორც სარკეში)</label>
    <label class="check"><input type="checkbox" name="mirror_output"<?= $chk($data['mirror_output']) ?>> საბოლოო ფოტო სარკისებური (ფოტო, ბეჭდვა და GIF; გამორთულზე წარწერები სწორად იკითხება)</label>
  </section>
  <section class="card">
    <h2>ბუთის პარამეტრების PIN (⚙ ღილაკი ბუთზე)</h2>
    <label class="check"><input type="checkbox" name="settings_pin_enabled"<?= $chk($data['settings_pin_enabled']) ?>> ჩართული: ⚙ პარამეტრები იხსნება მხოლოდ PIN-ით</label>
    <div class="grid2">
      <div><label for="settings_pin">ახალი PIN (4-8 ციფრი)</label><input id="settings_pin" name="settings_pin" type="text" inputmode="numeric" pattern="\d{4,8}" autocomplete="off" placeholder="<?= !empty($data['settings_pin_hash']) ? 'დაყენებულია, ცარიელი = არ შეიცვლება' : 'მაგ. 1234' ?>"></div>
      <div><label>სტატუსი</label><p class="tag<?= !empty($data['settings_pin_hash']) && $data['settings_pin_enabled'] ? ' on' : '' ?>"><?= empty($data['settings_pin_hash']) ? 'PIN არ არის დაყენებული' : ($data['settings_pin_enabled'] ? 'PIN დაყენებულია და ჩართულია' : 'PIN დაყენებულია, გათიშულია') ?></p></div>
    </div>
    <small>ცვლილება ბუთზე აისახება გვერდის განახლების შემდეგ.</small>
  </section>
  <div class="form-actions float-actions"><button class="btn" type="submit">შენახვა</button><a class="btn ghost" href="<?= e(base_url('admin/')) ?>">გაუქმება</a></div>
</form>
<?php admin_footer();
