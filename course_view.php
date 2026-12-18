<?php
require __DIR__ . '/includes/common.php';

$user = require_login();
$pdo = db();

$courseId = (int)($_GET['id'] ?? 0);
$course = fetch_course($courseId);
if (!$course || !can_access_course($user, $course)) {
    render_header('Not found', $user);
    echo '<div class="card">Course not found or not accessible.</div>';
    render_footer();
    exit;
}

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add_co' || $action === 'update_co') {
        $coId = (int)($_POST['co_id'] ?? 0);
        $code = strtoupper(trim((string)($_POST['co_code'] ?? '')));
        $desc = trim((string)($_POST['description'] ?? ''));
        $bloom = (string)($_POST['bloom_level'] ?? '');
        $bloom = in_array($bloom, BLOOM_LEVELS, true) ? $bloom : null;

        if (!preg_match('/^CO\d{1,2}$/', $code) || $desc === '') {
            flash('error', 'CO code must look like CO1 to CO99, and the description is required.');
        } else {
            try {
                if ($action === 'add_co') {
                    $pdo->prepare('INSERT INTO course_outcomes (course_id, co_code, description, bloom_level) VALUES (?, ?, ?, ?)')
                        ->execute([$courseId, $code, $desc, $bloom]);
                    flash('success', "Added $code.");
                } else {
                    $pdo->prepare('UPDATE course_outcomes SET co_code = ?, description = ?, bloom_level = ? WHERE id = ? AND course_id = ?')
                        ->execute([$code, $desc, $bloom, $coId, $courseId]);
                    flash('success', "Updated $code.");
                }
            } catch (PDOException $e) {
                flash('error', ($e->errorInfo[1] ?? 0) === 1062
                    ? "$code already exists in this course."
                    : 'Could not save the outcome.');
            }
        }
    }

    if ($action === 'delete_co') {
        $pdo->prepare('DELETE FROM course_outcomes WHERE id = ? AND course_id = ?')
            ->execute([(int)($_POST['co_id'] ?? 0), $courseId]);
        flash('success', 'Outcome deleted, along with its PO mappings.');
    }

    redirect('course_view.php?id=' . $courseId);
}

$stmt = $pdo->prepare('SELECT id, co_code, description, bloom_level FROM course_outcomes WHERE course_id = ? ORDER BY CAST(SUBSTRING(co_code, 3) AS UNSIGNED)');
$stmt->execute([$courseId]);
$cos = $stmt->fetchAll();

render_header($course['code'] . ' · Outcomes', $user);
?>
<h1><?= e($course['code']) ?> — <?= e($course['title']) ?></h1>
<p class="muted">
    <?= e($course['department'] ?? '') ?>
    <?= $course['semester'] ? ' · Semester ' . e($course['semester']) : '' ?>
    <?= $course['academic_year'] ? ' · ' . e($course['academic_year']) : '' ?>
</p>
<div class="toolbar">
    <a class="btn secondary" href="courses.php">← Courses</a>
    <a class="btn" href="course_mapping.php?id=<?= $courseId ?>">Open CO-PO mapping →</a>
</div>

<div class="card">
    <h2>Course Outcomes (<?= count($cos) ?>)</h2>
    <?php if ($cos === []): ?>
        <p class="muted">No course outcomes yet. Add them below.</p>
    <?php else: ?>
    <div class="table-wrap">
    <table>
        <thead><tr><th>CO</th><th>Description</th><th>Bloom level</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($cos as $co): ?>
            <tr>
                <td><b><?= e($co['co_code']) ?></b></td>
                <td><?= e($co['description']) ?></td>
                <td><?= e($co['bloom_level'] ?? '—') ?></td>
                <td class="actions">
                    <details>
                        <summary>Edit</summary>
                        <form method="post" action="course_view.php?id=<?= $courseId ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="update_co">
                            <input type="hidden" name="co_id" value="<?= (int)$co['id'] ?>">
                            <input name="co_code" value="<?= e($co['co_code']) ?>" maxlength="10" required>
                            <textarea name="description" required><?= e($co['description']) ?></textarea>
                            <?= bloom_select('bloom_level', $co['bloom_level']) ?>
                            <button class="btn small" type="submit">Save</button>
                        </form>
                    </details>
                    <form method="post" action="course_view.php?id=<?= $courseId ?>" class="inline"
                          onsubmit="return confirm('Delete this outcome and its PO mappings?');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_co">
                        <input type="hidden" name="co_id" value="<?= (int)$co['id'] ?>">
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

<div class="card">
    <h2>Add a Course Outcome</h2>
    <form method="post" action="course_view.php?id=<?= $courseId ?>" class="form-row">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_co">
        <label>Code<input name="co_code" placeholder="CO6" size="6" maxlength="10" required></label>
        <label style="flex:1; min-width:300px">Description<input name="description" required style="width:100%"></label>
        <label>Bloom level<?= bloom_select('bloom_level', null) ?></label>
        <button class="btn" type="submit">Add outcome</button>
    </form>
</div>
<?php
render_footer();
