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

    if ($action === 'upload_pdf') {
        $file = $_FILES['pdf'] ?? null;
        $maxBytes = 20 * 1024 * 1024;

        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            flash('error', 'Choose a PDF file to upload. The server limit is 20 MB per file.');
        } elseif ($file['size'] > $maxBytes) {
            flash('error', 'That file is larger than 20 MB.');
        } elseif (strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION)) !== 'pdf'
            || file_get_contents($file['tmp_name'], false, null, 0, 5) !== '%PDF-') {
            flash('error', 'Only PDF files are accepted.');
        } else {
            $stored = bin2hex(random_bytes(16));
            $target = course_files_dir() . '/' . $stored . '.pdf';
            if (move_uploaded_file($file['tmp_name'], $target)) {
                try {
                    $pdo->prepare(
                        'INSERT INTO course_files (course_id, uploaded_by, original_name, stored_name, size_bytes)
                         VALUES (?, ?, ?, ?, ?)'
                    )->execute([$courseId, $user['id'], mb_substr(basename((string)$file['name']), 0, 255), $stored, (int)$file['size']]);
                    flash('success', 'PDF uploaded.');
                } catch (Throwable $e) {
                    @unlink($target);
                    flash('error', 'Could not record the upload.');
                }
            } else {
                flash('error', 'The server could not save the file.');
            }
        }
    }

    if ($action === 'delete_pdf') {
        $stmt = $pdo->prepare('SELECT stored_name FROM course_files WHERE id = ? AND course_id = ?');
        $stmt->execute([(int)($_POST['file_id'] ?? 0), $courseId]);
        if ($row = $stmt->fetch()) {
            @unlink(course_files_dir() . '/' . $row['stored_name'] . '.pdf');
            $pdo->prepare('DELETE FROM course_files WHERE id = ?')->execute([(int)($_POST['file_id'] ?? 0)]);
            flash('success', 'PDF deleted.');
        }
    }

    redirect('course_view.php?id=' . $courseId);
}

$stmt = $pdo->prepare('SELECT id, co_code, description, bloom_level FROM course_outcomes WHERE course_id = ? ORDER BY CAST(SUBSTRING(co_code, 3) AS UNSIGNED)');
$stmt->execute([$courseId]);
$cos = $stmt->fetchAll();

$fileStmt = $pdo->prepare(
    'SELECT f.id, f.original_name, f.size_bytes, f.created_at, u.name AS uploaded_by_name
     FROM course_files f JOIN users u ON u.id = f.uploaded_by
     WHERE f.course_id = ? ORDER BY f.created_at DESC'
);
$fileStmt->execute([$courseId]);
$files = $fileStmt->fetchAll();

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
    <a class="btn secondary" href="syllabus.php?id=<?= $courseId ?>">Syllabus &amp; question bank →</a>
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
    <h2>Course PDFs (<?= count($files) ?>)</h2>
    <?php if ($files === []): ?>
        <p class="muted">No PDFs uploaded yet. Syllabus, question papers or course plans can go here (PDF, max 20 MB).</p>
    <?php else: ?>
    <div class="table-wrap">
    <table>
        <thead><tr><th>File</th><th>Size</th><th>Uploaded by</th><th>Date</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($files as $f): ?>
            <tr>
                <td><?= e($f['original_name']) ?></td>
                <td><?= e(number_format(((int)$f['size_bytes']) / 1024, 0)) ?> KB</td>
                <td><?= e($f['uploaded_by_name']) ?></td>
                <td><?= e(substr((string)$f['created_at'], 0, 16)) ?></td>
                <td class="actions">
                    <a href="download_file.php?id=<?= (int)$f['id'] ?>&inline=1" target="_blank" rel="noopener">View</a>
                    <a href="download_file.php?id=<?= (int)$f['id'] ?>">Download</a>
                    <form method="post" action="course_view.php?id=<?= $courseId ?>" class="inline"
                          onsubmit="return confirm('Delete this PDF?');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_pdf">
                        <input type="hidden" name="file_id" value="<?= (int)$f['id'] ?>">
                        <button class="btn small danger" type="submit">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
    <form method="post" action="course_view.php?id=<?= $courseId ?>" enctype="multipart/form-data" class="form-row" style="margin-top:14px">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="upload_pdf">
        <label>PDF file<input type="file" name="pdf" accept="application/pdf,.pdf" required></label>
        <button class="btn" type="submit">Upload PDF</button>
    </form>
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
