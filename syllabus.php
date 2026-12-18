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
    $units = is_array($_POST['units'] ?? null) ? $_POST['units'] : [];
    $saved = 0;
    $pdo->beginTransaction();
    try {
        foreach (range(1, 5) as $no) {
            $row = $units[$no] ?? [];
            $title = trim((string)($row['title'] ?? ''));
            $topics = trim((string)($row['topics'] ?? ''));
            if ($title === '' && $topics === '') {
                $pdo->prepare('DELETE FROM syllabus_units WHERE course_id = ? AND unit_no = ?')->execute([$courseId, $no]);
                continue;
            }
            $pdo->prepare(
                'INSERT INTO syllabus_units (course_id, unit_no, title, topics) VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE title = VALUES(title), topics = VALUES(topics)'
            )->execute([$courseId, $no, mb_substr($title, 0, 200), $topics]);
            $saved++;
        }
        $pdo->commit();
        flash('success', "Syllabus saved for $saved unit(s).");
    } catch (Throwable $e) {
        $pdo->rollBack();
        flash('error', 'Could not save the syllabus: ' . $e->getMessage());
    }
    redirect('syllabus.php?id=' . $courseId);
}

$stmt = $pdo->prepare('SELECT unit_no, title, topics FROM syllabus_units WHERE course_id = ?');
$stmt->execute([$courseId]);
$units = [];
foreach ($stmt->fetchAll() as $row) {
    $units[(int)$row['unit_no']] = $row;
}

render_header($course['code'] . ' · Syllabus', $user);
?>
<h1>Syllabus — <?= e($course['code']) ?></h1>
<p class="muted">Enter each unit's title and its topics, one topic per line. The question bank is generated from these topics.</p>

<div class="toolbar">
    <a class="btn secondary" href="course_view.php?id=<?= $courseId ?>">← Outcomes</a>
    <a class="btn" href="question_bank.php?id=<?= $courseId ?>">Question bank →</a>
</div>

<form method="post" action="syllabus.php?id=<?= $courseId ?>" class="card">
    <?= csrf_field() ?>
    <?php foreach (range(1, 5) as $no):
        $row = $units[$no] ?? ['title' => '', 'topics' => ''];
    ?>
        <fieldset class="unit-fields">
            <legend>Unit <?= $no ?></legend>
            <label>Title
                <input type="text" name="units[<?= $no ?>][title]" value="<?= e($row['title']) ?>" maxlength="200" placeholder="e.g. Cloud Service Management Fundamentals">
            </label>
            <label>Topics (one per line)
                <textarea name="units[<?= $no ?>][topics]" rows="5" placeholder="Cloud ecosystem&#10;Essential characteristics&#10;Cloud service models"><?= e($row['topics']) ?></textarea>
            </label>
        </fieldset>
    <?php endforeach; ?>
    <button class="btn" type="submit">Save syllabus</button>
</form>
<?php
render_footer();
