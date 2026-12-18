<?php
require __DIR__ . '/includes/common.php';

if (current_user()) {
    redirect('dashboard.php');
}

$error = '';
if (is_post()) {
    require_csrf();
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');

    $stmt = db()->prepare('SELECT id, password_hash, active FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $row = $stmt->fetch();

    if ($row && $row['active'] && password_verify($password, $row['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$row['id'];
        redirect('dashboard.php');
    }
    $error = 'Invalid email or password, or the account is inactive.';
}

render_header('Login');
?>
<div class="card login-box">
    <h2>Sign in</h2>
    <?php if ($error): ?><div class="flash error"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
        <?= csrf_field() ?>
        <p><label>Email<br><input type="email" name="email" required autofocus style="width:100%"></label></p>
        <p><label>Password<br><input type="password" name="password" required style="width:100%"></label></p>
        <button class="btn" type="submit">Sign in</button>
    </form>
    <p class="muted">Demo: admin@obe.local / Admin@123 · faculty@obe.local / Faculty@123</p>
</div>
<?php
render_footer();
