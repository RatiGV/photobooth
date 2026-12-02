<?php
require __DIR__ . '/../inc/admin.php';
require_admin();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $cur = (string)($_POST['current'] ?? '');
    $new = (string)($_POST['new'] ?? '');
    $rep = (string)($_POST['repeat'] ?? '');
    if (!password_verify($cur, (string)setting_get('admin_password_hash'))) {
        $error = 'მიმდინარე პაროლი არასწორია';
    } elseif (mb_strlen($new) < 8) {
        $error = 'ახალი პაროლი მინიმუმ 8 სიმბოლო უნდა იყოს';
    } elseif ($new !== $rep) {
        $error = 'პაროლები არ ემთხვევა';
    } else {
        setting_set('admin_password_hash', password_hash($new, PASSWORD_DEFAULT));
        flash('პაროლი შეიცვალა');
        redirect(base_url('admin/'));
    }
}
admin_header('პაროლის შეცვლა');
?>
<form class="card narrow" method="post">
  <h1>ადმინის პაროლი</h1>
  <?= csrf_field() ?>
  <label for="current">მიმდინარე პაროლი</label>
  <input id="current" name="current" type="password" required>
  <label for="new">ახალი პაროლი</label>
  <input id="new" name="new" type="password" minlength="8" required>
  <label for="repeat">გაიმეორე</label>
  <input id="repeat" name="repeat" type="password" minlength="8" required>
  <?php if ($error): ?><p class="err"><?= e($error) ?></p><?php endif; ?>
  <button class="btn" type="submit">შენახვა</button>
</form>
<?php admin_footer();
