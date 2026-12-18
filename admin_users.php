<?php
require __DIR__ . '/includes/common.php';

$user = require_admin();
$pdo = db();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $name = trim((string)($_POST['name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $department = trim((string)($_POST['department'] ?? '')) ?: null;
        $role = ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'faculty';
        $password = (string)($_POST['password'] ?? '');

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
            flash('error', 'Name, a valid email and a password of at least 8 characters are required.');
        } else {
            try {
                $pdo->prepare('INSERT INTO users (name, email, password_hash, role, department) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role, $department]);
                flash('success', "Account created for $name.");
            } catch (PDOException $e) {
                flash('error', ($e->errorInfo[1] ?? 0) === 1062 ? 'That email is already registered.' : 'Could not create the account.');
            }
        }
    }

    if ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id === $user['id']) {
            flash('error', "You can't deactivate your own account.");
        } else {
            $pdo->prepare('UPDATE users SET active = 1 - active WHERE id = ?')->execute([$id]);
            flash('success', 'Account status updated.');
        }
    }

    if ($action === 'reset') {
        $id = (int)($_POST['id'] ?? 0);
        $password = (string)($_POST['password'] ?? '');
        if (strlen($password) < 8) {
            flash('error', 'New password must be at least 8 characters.');
        } else {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
            flash('success', 'Password reset.');
        }
    }

    redirect('admin_users.php');
}

$users = $pdo->query(
    'SELECT u.id, u.name, u.email, u.role, u.department, u.active,
            (SELECT COUNT(*) FROM courses c WHERE c.faculty_id = u.id) AS course_count
     FROM users u ORDER BY u.role, u.name'
)->fetchAll();

render_header('Faculty', $user);
?>
<h1>Faculty & user management</h1>

<div class="card">
    <h2>Add faculty or admin</h2>
    <form method="post" class="form-row">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <label>Name<input name="name" required maxlength="120"></label>
        <label>Email<input type="email" name="email" required maxlength="190"></label>
        <label>Department<input name="department" maxlength="120"></label>
        <label>Role
            <select name="role">
                <option value="faculty">Faculty</option>
                <option value="admin">Admin</option>
            </select>
        </label>
        <label>Initial password<input type="password" name="password" required minlength="8"></label>
        <button class="btn" type="submit">Create account</button>
    </form>
</div>

<div class="card">
    <h2>All accounts (<?= count($users) ?>)</h2>
    <div class="table-wrap">
    <table>
        <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Department</th><th>Courses</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($users as $u): ?>
            <tr>
                <td><?= e($u['name']) ?></td>
                <td><?= e($u['email']) ?></td>
                <td><?= e(ucfirst($u['role'])) ?></td>
                <td><?= e($u['department'] ?? '—') ?></td>
                <td><?= (int)$u['course_count'] ?></td>
                <td><?= $u['active'] ? '<span class="badge ok">active</span>' : '<span class="badge warn">inactive</span>' ?></td>
                <td class="actions">
                    <?php if ((int)$u['id'] !== $user['id']): ?>
                    <form method="post" class="inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="toggle">
                        <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                        <button class="btn small secondary" type="submit"><?= $u['active'] ? 'Deactivate' : 'Activate' ?></button>
                    </form>
                    <?php endif; ?>
                    <details>
                        <summary>Reset password</summary>
                        <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="reset">
                            <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                            <input type="password" name="password" minlength="8" placeholder="New password" required>
                            <button class="btn small" type="submit">Set password</button>
                        </form>
                    </details>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php
render_footer();
