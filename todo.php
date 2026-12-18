<?php
require __DIR__ . '/includes/common.php';

$user = require_login();
$pdo = db();

$allowedFilters = ['all', 'pending', 'done'];

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $show = in_array($_POST['show'] ?? '', $allowedFilters, true) ? $_POST['show'] : 'all';

    if ($action === 'add') {
        $title = trim((string)($_POST['title'] ?? ''));
        $due = trim((string)($_POST['due_date'] ?? ''));
        $courseId = (int)($_POST['course_id'] ?? 0);
        $dueValue = preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) ? $due : null;

        if ($title === '') {
            flash('error', 'Enter a task title.');
        } else {
            $course = $courseId ? fetch_course($courseId) : null;
            $courseValue = ($course && can_access_course($user, $course)) ? $courseId : null;
            $pdo->prepare('INSERT INTO todos (user_id, course_id, title, due_date) VALUES (?, ?, ?, ?)')
                ->execute([$user['id'], $courseValue, mb_substr($title, 0, 200), $dueValue]);
            flash('success', 'Task added.');
        }
    }

    if ($action === 'toggle') {
        $pdo->prepare('UPDATE todos SET is_done = 1 - is_done WHERE id = ? AND user_id = ?')
            ->execute([(int)($_POST['id'] ?? 0), $user['id']]);
    }

    if ($action === 'delete') {
        $pdo->prepare('DELETE FROM todos WHERE id = ? AND user_id = ?')
            ->execute([(int)($_POST['id'] ?? 0), $user['id']]);
        flash('success', 'Task deleted.');
    }

    redirect('todo.php?show=' . $show);
}

$show = in_array($_GET['show'] ?? '', $allowedFilters, true) ? $_GET['show'] : 'all';
$filterSql = match ($show) {
    'pending' => ' AND t.is_done = 0',
    'done' => ' AND t.is_done = 1',
    default => '',
};

$stmt = $pdo->prepare(
    "SELECT t.*, c.code AS course_code,
            (t.is_done = 0 AND t.due_date IS NOT NULL AND t.due_date < CURDATE()) AS is_overdue
     FROM todos t LEFT JOIN courses c ON c.id = t.course_id
     WHERE t.user_id = ?$filterSql
     ORDER BY t.is_done ASC, t.due_date IS NULL, t.due_date ASC, t.id DESC"
);
$stmt->execute([$user['id']]);
$todos = $stmt->fetchAll();

$coursesStmt = $user['role'] === 'admin'
    ? $pdo->query('SELECT id, code FROM courses ORDER BY code')
    : null;
if ($coursesStmt) {
    $courseOptions = $coursesStmt->fetchAll();
} else {
    $stmt = $pdo->prepare('SELECT id, code FROM courses WHERE faculty_id = ? ORDER BY code');
    $stmt->execute([$user['id']]);
    $courseOptions = $stmt->fetchAll();
}

render_header('My To-Do', $user);
?>
<h1>My To-Do list</h1>

<div class="card">
    <h2>Add a task</h2>
    <form method="post" class="form-row">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add">
        <input type="hidden" name="show" value="<?= e($show) ?>">
        <label style="flex:1; min-width:260px">Task<input name="title" required maxlength="200" style="width:100%" placeholder="e.g. Upload CO attainment sheet"></label>
        <label>Due date<input type="date" name="due_date"></label>
        <label>Course
            <select name="course_id">
                <option value="0">General</option>
                <?php foreach ($courseOptions as $c): ?>
                    <option value="<?= (int)$c['id'] ?>"><?= e($c['code']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button class="btn" type="submit">Add task</button>
    </form>
</div>

<div class="card">
    <div class="toolbar">
        <a class="btn <?= $show === 'all' ? '' : 'secondary' ?>" href="todo.php?show=all">All</a>
        <a class="btn <?= $show === 'pending' ? '' : 'secondary' ?>" href="todo.php?show=pending">Pending</a>
        <a class="btn <?= $show === 'done' ? '' : 'secondary' ?>" href="todo.php?show=done">Done</a>
    </div>

    <?php if ($todos === []): ?>
        <p class="muted">Nothing here. Add a task above.</p>
    <?php else: ?>
    <table>
        <thead><tr><th></th><th>Task</th><th>Course</th><th>Due</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($todos as $t): ?>
            <tr>
                <td>
                    <form method="post" class="inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="toggle">
                        <input type="hidden" name="show" value="<?= e($show) ?>">
                        <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                        <button class="btn small secondary" type="submit" title="Toggle done"><?= $t['is_done'] ? '↺' : '✓' ?></button>
                    </form>
                </td>
                <td class="<?= $t['is_done'] ? 'done' : '' ?>"><?= e($t['title']) ?></td>
                <td><?= e($t['course_code'] ?? '—') ?></td>
                <td>
                    <?php if ($t['due_date']): ?>
                        <?= e($t['due_date']) ?>
                        <?php if ($t['is_overdue']): ?><span class="badge warn">overdue</span><?php endif; ?>
                    <?php else: ?>—<?php endif; ?>
                </td>
                <td>
                    <form method="post" class="inline" onsubmit="return confirm('Delete this task?');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="show" value="<?= e($show) ?>">
                        <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                        <button class="btn small danger" type="submit">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>
<?php
render_footer();
