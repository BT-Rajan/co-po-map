<?php
require __DIR__ . '/includes/common.php';
require __DIR__ . '/includes/ai.php';
require __DIR__ . '/includes/questions.php';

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

$typeLabels = ['mcq' => 'MCQ', 'short' => '2-mark', 'long' => '13-mark'];

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'generate') {
        if (qb_units($courseId) === []) {
            flash('error', 'Enter the syllabus topics first.');
        } elseif (ai_api_key() === '') {
            flash('error', 'Question generation needs the DeepSeek key (Administration → AI settings).');
        } else {
            $report = qb_generate($courseId);
            foreach ($report as $r) {
                if ($r['count'] > 0) {
                    flash('success', "Unit {$r['unit']}: {$r['count']} question(s) generated." . ($r['error'] ? " Some parts failed: {$r['error']}" : ''));
                } else {
                    flash('error', "Unit {$r['unit']}: nothing generated ({$r['error']}). Earlier questions for this unit are kept.");
                }
            }
        }
        redirect('question_bank.php?id=' . $courseId);
    }

    if ($action === 'save') {
        $edits = is_array($_POST['items'] ?? null) ? $_POST['items'] : [];
        $deletes = is_array($_POST['delete'] ?? null) ? array_map('intval', $_POST['delete']) : [];
        $changed = 0;
        $pdo->beginTransaction();
        try {
            foreach ($edits as $id => $row) {
                $id = (int)$id;
                if (in_array($id, $deletes, true)) {
                    continue;
                }
                $question = trim((string)($row['question'] ?? ''));
                if ($question === '') {
                    continue;
                }
                $isMcq = ($row['qtype'] ?? '') === 'mcq';
                $correct = strtolower(trim((string)($row['correct'] ?? '')));
                $pdo->prepare(
                    "UPDATE question_items SET topic = ?, question = ?, opt_a = ?, opt_b = ?, opt_c = ?, opt_d = ?,
                     correct = ?, answer = ? WHERE id = ? AND course_id = ?"
                )->execute([
                    mb_substr(trim((string)($row['topic'] ?? '')), 0, 200),
                    $question,
                    $isMcq ? trim((string)($row['opt_a'] ?? '')) : null,
                    $isMcq ? trim((string)($row['opt_b'] ?? '')) : null,
                    $isMcq ? trim((string)($row['opt_c'] ?? '')) : null,
                    $isMcq ? trim((string)($row['opt_d'] ?? '')) : null,
                    $isMcq && in_array($correct, ['a', 'b', 'c', 'd'], true) ? $correct : null,
                    trim((string)($row['answer'] ?? '')),
                    $id, $courseId,
                ]);
                $changed++;
            }
            if ($deletes !== []) {
                $in = implode(',', array_fill(0, count($deletes), '?'));
                $pdo->prepare("DELETE FROM question_items WHERE course_id = ? AND id IN ($in)")
                    ->execute([$courseId, ...$deletes]);
            }
            $pdo->commit();
            flash('success', "Saved $changed question(s)." . ($deletes ? ' Deleted ' . count($deletes) . '.' : ''));
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash('error', 'Could not save: ' . $e->getMessage());
        }
        redirect('question_bank.php?id=' . $courseId);
    }

    if ($action === 'add') {
        $unitNo = (int)($_POST['unit_no'] ?? 0);
        $qtype = (string)($_POST['qtype'] ?? '');
        $question = trim((string)($_POST['question'] ?? ''));
        $isMcq = $qtype === 'mcq';
        $correct = strtolower(trim((string)($_POST['correct'] ?? '')));
        if ($unitNo < 1 || $unitNo > 5 || !in_array($qtype, ['mcq', 'short', 'long'], true) || $question === '') {
            flash('error', 'Choose a unit and a type, and enter the question.');
        } elseif ($isMcq && (!in_array($correct, ['a', 'b', 'c', 'd'], true)
                || trim((string)($_POST['opt_a'] ?? '')) === '' || trim((string)($_POST['opt_b'] ?? '')) === ''
                || trim((string)($_POST['opt_c'] ?? '')) === '' || trim((string)($_POST['opt_d'] ?? '')) === '')) {
            flash('error', 'An MCQ needs four options and the correct letter.');
        } else {
            $pdo->prepare(
                "INSERT INTO question_items (course_id, unit_no, topic, qtype, question, opt_a, opt_b, opt_c, opt_d, correct, answer, source)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'manual')"
            )->execute([
                $courseId, $unitNo, mb_substr(trim((string)($_POST['topic'] ?? '')), 0, 200), $qtype, $question,
                $isMcq ? trim((string)$_POST['opt_a']) : null,
                $isMcq ? trim((string)$_POST['opt_b']) : null,
                $isMcq ? trim((string)$_POST['opt_c']) : null,
                $isMcq ? trim((string)$_POST['opt_d']) : null,
                $isMcq ? $correct : null,
                trim((string)($_POST['answer'] ?? '')) ?: null,
            ]);
            flash('success', 'Question added.');
        }
        redirect('question_bank.php?id=' . $courseId);
    }
}

$units = qb_units($courseId);
$items = qb_items($courseId);
$byUnit = [];
foreach ($items as $it) {
    $byUnit[(int)$it['unit_no']][] = $it;
}
$counts = array_count_values(array_column($items, 'qtype'));

render_header($course['code'] . ' · Question bank', $user);
?>
<h1>Question bank — <?= e($course['code']) ?></h1>
<p class="muted">
    <?= count($items) ?> question(s):
    <?= (int)($counts['mcq'] ?? 0) ?> MCQ, <?= (int)($counts['short'] ?? 0) ?> two-mark, <?= (int)($counts['long'] ?? 0) ?> thirteen-mark.
    Edit any row and press Save. Generated questions are marked AI; your own are marked Manual.
</p>

<div class="toolbar">
    <a class="btn secondary" href="syllabus.php?id=<?= $courseId ?>">← Syllabus</a>
    <form method="post" action="question_bank.php?id=<?= $courseId ?>" class="inline">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="generate">
        <button class="btn" type="submit" <?= $units === [] ? 'disabled' : '' ?>>✨ Generate from syllabus</button>
    </form>
    <a class="btn secondary" href="question_export.php?id=<?= $courseId ?>&amp;format=xlsx">Download .xlsx</a>
    <a class="btn secondary" href="question_export.php?id=<?= $courseId ?>&amp;format=pdf">Download PDF (A4)</a>
</div>

<?php if ($units === []): ?>
    <div class="card muted">Enter the unit topics on the Syllabus page first.</div>
<?php endif; ?>

<form method="post" action="question_bank.php?id=<?= $courseId ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <?php foreach ($byUnit as $unitNo => $list): ?>
        <div class="card">
            <h2>Unit <?= (int)$unitNo ?><?= isset($units[$unitNo]) && $units[$unitNo]['title'] !== '' ? ' — ' . e($units[$unitNo]['title']) : '' ?></h2>
            <?php foreach ($list as $it): $id = (int)$it['id']; $isMcq = $it['qtype'] === 'mcq'; ?>
                <fieldset class="qb-item">
                    <legend>
                        <?= e($typeLabels[$it['qtype']]) ?> · <?= $it['source'] === 'ai' ? 'AI' : 'Manual' ?>
                    </legend>
                    <input type="hidden" name="items[<?= $id ?>][qtype]" value="<?= e($it['qtype']) ?>">
                    <label>Topic
                        <input type="text" name="items[<?= $id ?>][topic]" value="<?= e($it['topic']) ?>" maxlength="200">
                    </label>
                    <label>Question
                        <textarea name="items[<?= $id ?>][question]" rows="2"><?= e($it['question']) ?></textarea>
                    </label>
                    <?php if ($isMcq): ?>
                        <?php foreach (['a', 'b', 'c', 'd'] as $letter): ?>
                            <label>Option <?= strtoupper($letter) ?>
                                <input type="text" name="items[<?= $id ?>][opt_<?= $letter ?>]" value="<?= e($it['opt_' . $letter]) ?>">
                            </label>
                        <?php endforeach; ?>
                        <label>Correct
                            <select name="items[<?= $id ?>][correct]">
                                <?php foreach (['a', 'b', 'c', 'd'] as $letter): ?>
                                    <option value="<?= $letter ?>" <?= $it['correct'] === $letter ? 'selected' : '' ?>><?= strtoupper($letter) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    <?php endif; ?>
                    <label><?= $isMcq ? 'Explanation' : 'Answer / outline' ?>
                        <textarea name="items[<?= $id ?>][answer]" rows="2"><?= e($it['answer']) ?></textarea>
                    </label>
                    <label class="inline"><input type="checkbox" name="delete[]" value="<?= $id ?>"> Delete this question</label>
                </fieldset>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>
    <?php if ($items !== []): ?>
        <button class="btn" type="submit">Save changes</button>
    <?php endif; ?>
</form>

<?php if ($units !== []): ?>
<details class="card">
    <summary><strong>Add a question yourself</strong></summary>
    <form method="post" action="question_bank.php?id=<?= $courseId ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add">
        <label>Unit
            <select name="unit_no">
                <?php foreach ($units as $no => $u): ?>
                    <option value="<?= $no ?>">Unit <?= $no ?><?= $u['title'] !== '' ? ' — ' . e($u['title']) : '' ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Type
            <select name="qtype">
                <option value="mcq">MCQ</option>
                <option value="short">2-mark</option>
                <option value="long">13-mark</option>
            </select>
        </label>
        <label>Topic <input type="text" name="topic" maxlength="200"></label>
        <label>Question <textarea name="question" rows="2"></textarea></label>
        <label>Option A <input type="text" name="opt_a"></label>
        <label>Option B <input type="text" name="opt_b"></label>
        <label>Option C <input type="text" name="opt_c"></label>
        <label>Option D <input type="text" name="opt_d"></label>
        <label>Correct (MCQ)
            <select name="correct">
                <option value="">—</option>
                <option value="a">A</option><option value="b">B</option><option value="c">C</option><option value="d">D</option>
            </select>
        </label>
        <label>Answer / outline <textarea name="answer" rows="2"></textarea></label>
        <button class="btn" type="submit">Add question</button>
    </form>
</details>
<?php endif; ?>
<?php
render_footer();
