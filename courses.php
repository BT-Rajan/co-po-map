<?php
require __DIR__ . '/includes/common.php';

$user = require_login();
$pdo = db();
$isAdmin = $user['role'] === 'admin';

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $code = strtoupper(trim((string)($_POST['code'] ?? '')));
        $title = trim((string)($_POST['title'] ?? ''));
        $department = trim((string)($_POST['department'] ?? '')) ?: null;
        $semester = trim((string)($_POST['semester'] ?? '')) ?: null;
        $year = trim((string)($_POST['academic_year'] ?? '')) ?: null;
        $facultyId = $isAdmin ? (int)($_POST['faculty_id'] ?? 0) : $user['id'];

        if ($code === '' || $title === '' || $facultyId === 0) {
            flash('error', 'Course code, title and faculty are required.');
        } else {
            try {
                $pdo->prepare(
                    'INSERT INTO courses (code, title, department, semester, academic_year, faculty_id)
                     VALUES (?, ?, ?, ?, ?, ?)'
                )->execute([$code, $title, $department, $semester, $year, $facultyId]);
                flash('success', "Course $code created.");
            } catch (PDOException $e) {
                flash('error', ($e->errorInfo[1] ?? 0) === 1062
                    ? "A course with code $code already exists."
                    : 'Could not create the course.');
            }
        }
        redirect('courses.php');
    }

    if ($action === 'delete') {
        $course = fetch_course((int)($_POST['id'] ?? 0));
        if ($course && can_access_course($user, $course)) {
            // Remove the course's PDF files from disk before the rows cascade-delete.
            $files = $pdo->prepare('SELECT stored_name FROM course_files WHERE course_id = ?');
            $files->execute([(int)$course['id']]);
            foreach ($files->fetchAll() as $f) {
                @unlink(course_files_dir() . '/' . $f['stored_name'] . '.pdf');
            }
            $pdo->prepare('DELETE FROM courses WHERE id = ?')->execute([(int)$course['id']]);
            flash('success', "Course {$course['code']} deleted, with its outcomes and mappings.");
        } else {
            flash('error', 'Course not found or not allowed.');
        }
        redirect('courses.php');
    }
}

$sql = 'SELECT c.*, u.name AS faculty_name,
            (SELECT COUNT(*) FROM course_outcomes o WHERE o.course_id = c.id) AS co_count
        FROM courses c JOIN users u ON u.id = c.faculty_id';
if (!$isAdmin) {
    $sql .= ' WHERE c.faculty_id = ?';
}
$sql .= ' ORDER BY c.code';
$stmt = $pdo->prepare($sql);
$stmt->execute($isAdmin ? [] : [$user['id']]);
$courses = $stmt->fetchAll();

$facultyOptions = $isAdmin
    ? $pdo->query("SELECT id, name FROM users WHERE role = 'faculty' AND active = 1 ORDER BY name")->fetchAll()
    : [];

render_header('Courses', $user);
?>
<h1>Courses</h1>

<div class="card">
    <h2>Add a course</h2>
    <form method="post" class="form-row">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <label>Code<input name="code" required placeholder="CS301" maxlength="20"></label>
        <label>Title<input name="title" required placeholder="Database Management Systems" style="min-width:260px"></label>
        <label>Department<input name="department" placeholder="Computer Science"></label>
        <label>Semester<input name="semester" placeholder="5" size="6"></label>
        <label>Academic year<input name="academic_year" placeholder="2026-27" size="9"></label>
        <?php if ($isAdmin): ?>
            <label>Faculty
                <select name="faculty_id" required>
                    <option value="">Select faculty…</option>
                    <?php foreach ($facultyOptions as $f): ?>
                        <option value="<?= (int)$f['id'] ?>"><?= e($f['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        <?php endif; ?>
        <button class="btn" type="submit">Create course</button>
    </form>
</div>

<div class="card">
    <h2><?= $isAdmin ? 'All courses' : 'My courses' ?></h2>
    <?php if ($courses === []): ?>
        <p class="muted">No courses yet.</p>
    <?php else: ?>
    <div class="table-wrap">
    <table>
        <thead><tr><th>Code</th><th>Title</th><?php if ($isAdmin): ?><th>Faculty</th><?php endif; ?><th>Dept</th><th>Sem / Year</th><th>COs</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($courses as $c): ?>
            <tr>
                <td><b><?= e($c['code']) ?></b></td>
                <td><?= e($c['title']) ?></td>
                <?php if ($isAdmin): ?><td><?= e($c['faculty_name']) ?></td><?php endif; ?>
                <td><?= e($c['department'] ?? '—') ?></td>
                <td class="nowrap"><?= e($c['semester'] ?? '—') ?> / <?= e($c['academic_year'] ?? '—') ?></td>
                <td><?= (int)$c['co_count'] ?></td>
                <td class="actions">
                    <a href="course_view.php?id=<?= (int)$c['id'] ?>">Outcomes</a>
                    <a href="course_mapping.php?id=<?= (int)$c['id'] ?>">CO-PO map</a>
                    <form method="post" class="inline" onsubmit="return confirm('Delete this course and all its outcomes and mappings?');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                        <button class="btn small danger" type="submit">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>
<?php
render_footer();
