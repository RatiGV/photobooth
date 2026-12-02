<?php
require __DIR__ . '/../inc/admin.php';
if (!empty($_SESSION['pb_admin'])) {
    redirect(base_url('admin/'));
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $hash = setting_get('admin_password_hash');
    if ($hash && password_verify((string)($_POST['password'] ?? ''), $hash)) {
        session_regenerate_id(true);
        $_SESSION['pb_admin'] = true;
        redirect(base_url('admin/'));
    }
    usleep(1000000);
    $error = 'პაროლი არასწორია';
}
admin_header('შესვლა');
?>
<form class="card narrow" method="post">
  <h1><span class="orb"></span>ადმინ პანელი</h1>
  <?= csrf_field() ?>
  <label for="password">პაროლი</label>
  <input id="password" name="password" type="password" required autofocus>
  <?php if ($error): ?><p class="err"><?= e($error) ?></p><?php endif; ?>
  <button class="btn" type="submit">შესვლა</button>
</form>
<?php admin_footer();
