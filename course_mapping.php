<?php
require __DIR__ . '/includes/common.php';
require __DIR__ . '/includes/ai.php';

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

$coStmt = $pdo->prepare('SELECT id, co_code, description FROM course_outcomes WHERE course_id = ? ORDER BY CAST(SUBSTRING(co_code, 3) AS UNSIGNED)');
$coStmt->execute([$courseId]);
$cos = $coStmt->fetchAll();

$pos = $pdo->query('SELECT id, po_code, description FROM program_outcomes ORDER BY CAST(SUBSTRING(po_code, 3) AS UNSIGNED)')->fetchAll();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'ai') {
        if ($cos === [] || $pos === []) {
            flash('error', 'Add Course Outcomes and Program Outcomes before running the mapping.');
        } else {
            $result = ai_suggest_mapping($cos, $pos);
            $inserted = 0;
            $pdo->beginTransaction();
            try {
                // Replace earlier AI suggestions for this course. Manual cells are never overwritten.
                $pdo->prepare(
                    "DELETE m FROM co_po_mappings m JOIN course_outcomes o ON o.id = m.co_id
                     WHERE o.course_id = ? AND m.source = 'ai'"
                )->execute([$courseId]);

                $insert = $pdo->prepare(
                    "INSERT IGNORE INTO co_po_mappings (co_id, po_id, level, source, reason)
                     VALUES (?, ?, ?, 'ai', ?)"
                );
                foreach ($result['rows'] as $row) {
                    $insert->execute([$row['co_id'], $row['po_id'], $row['level'], $row['reason']]);
                    $inserted += $insert->rowCount();
                }
                $pdo->commit();
                flash('success', "{$result['engine']} saved $inserted mapping(s). Your manual edits were kept.");
                if ($result['warning']) {
                    flash('error', $result['warning']);
                }
            } catch (Throwable $e) {
                $pdo->rollBack();
                flash('error', 'Mapping failed: ' . $e->getMessage());
            }
        }
        redirect('course_mapping.php?id=' . $courseId);
    }

    if ($action === 'save') {
        $submitted = is_array($_POST['levels'] ?? null) ? $_POST['levels'] : [];

        $current = [];
        $existing = $pdo->prepare(
            'SELECT m.co_id, m.po_id, m.level FROM co_po_mappings m
             JOIN course_outcomes o ON o.id = m.co_id WHERE o.course_id = ?'
        );
        $existing->execute([$courseId]);
        foreach ($existing->fetchAll() as $row) {
            $current[(int)$row['co_id']][(int)$row['po_id']] = (int)$row['level'];
        }

        $changed = 0;
        $pdo->beginTransaction();
        try {
            foreach ($cos as $co) {
                foreach ($pos as $po) {
                    $coId = (int)$co['id'];
                    $poId = (int)$po['id'];
                    $new = max(0, min(3, (int)($submitted[$coId][$poId] ?? 0)));
                    $old = $current[$coId][$poId] ?? 0;
                    if ($new === $old) {
                        continue;
                    }
                    if ($new === 0) {
                        $pdo->prepare('DELETE FROM co_po_mappings WHERE co_id = ? AND po_id = ?')->execute([$coId, $poId]);
                    } else {
                        $pdo->prepare(
                            "INSERT INTO co_po_mappings (co_id, po_id, level, source, reason) VALUES (?, ?, ?, 'manual', NULL)
                             ON DUPLICATE KEY UPDATE level = ?, source = 'manual', reason = NULL"
                        )->execute([$coId, $poId, $new, $new]);
                    }
                    $changed++;
                }
            }
            $pdo->commit();
            flash('success', "Saved $changed change(s).");
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash('error', 'Could not save the mapping: ' . $e->getMessage());
        }
        redirect('course_mapping.php?id=' . $courseId);
    }
}

// Current mapping grid (keyed by co_id and po_id).
$grid = [];
$stmt = $pdo->prepare(
    'SELECT m.co_id, m.po_id, m.level, m.source, m.reason FROM co_po_mappings m
     JOIN course_outcomes o ON o.id = m.co_id WHERE o.course_id = ?'
);
$stmt->execute([$courseId]);
foreach ($stmt->fetchAll() as $row) {
    $grid[(int)$row['co_id']][(int)$row['po_id']] = $row;
}

render_header($course['code'] . ' · CO-PO Mapping', $user);
?>
<h1>CO-PO mapping — <?= e($course['code']) ?></h1>
<p class="muted">Engine: <strong><?= e(ai_engine_label()) ?></strong></p>

<div class="toolbar">
    <a class="btn secondary" href="course_view.php?id=<?= $courseId ?>">← Outcomes</a>
    <form method="post" action="course_mapping.php?id=<?= $courseId ?>" class="inline">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="ai">
        <button class="btn" type="submit">✨ Run AI mapping</button>
    </form>
    <a class="btn secondary" href="mapping_pdf.php?id=<?= $courseId ?>">⬇ Download PDF (A4)</a>
    <span class="muted">AI suggestions replace earlier AI suggestions. Manual cells stay as you set them.</span>
</div>

<?php if ($cos === [] || $pos === []): ?>
    <div class="card muted">Add Course Outcomes for this course and Program Outcomes (admin) to build the matrix.</div>
<?php else: ?>
<div class="card">
    <form method="post" action="course_mapping.php?id=<?= $courseId ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <div class="table-wrap">
        <table class="matrix">
            <thead>
                <tr>
                    <th>CO</th>
                    <?php foreach ($pos as $po): ?>
                        <th title="<?= e($po['description']) ?>"><?= e($po['po_code']) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($cos as $co): ?>
                <tr>
                    <th class="co-cell" title="<?= e($co['description']) ?>"><?= e($co['co_code']) ?></th>
                    <?php foreach ($pos as $po):
                        $cell = $grid[(int)$co['id']][(int)$po['id']] ?? null;
                        $level = $cell ? (int)$cell['level'] : 0; ?>
                        <td class="lvl-<?= $level ?>" title="<?= e($cell['reason'] ?? '') ?>">
                            <select name="levels[<?= (int)$co['id'] ?>][<?= (int)$po['id'] ?>]">
                                <option value="0">–</option>
                                <option value="1" <?= $level === 1 ? 'selected' : '' ?>>L</option>
                                <option value="2" <?= $level === 2 ? 'selected' : '' ?>>M</option>
                                <option value="3" <?= $level === 3 ? 'selected' : '' ?>>H</option>
                            </select>
                            <?php if ($cell): ?>
                                <small class="src"><?= $cell['source'] === 'ai' ? 'AI' : 'Manual' ?></small>
                            <?php endif; ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <th class="co-cell">Avg</th>
                    <?php foreach ($pos as $po):
                        $levels = [];
                        foreach ($cos as $co) {
                            if (!empty($grid[(int)$co['id']][(int)$po['id']])) {
                                $levels[] = (int)$grid[(int)$co['id']][(int)$po['id']]['level'];
                            }
                        }
                        $avg = $levels ? round(array_sum($levels) / count($levels), 1) : null; ?>
                        <th><?= $avg === null ? '–' : number_format($avg, 1) ?></th>
                    <?php endforeach; ?>
                </tr>
            </tfoot>
        </table>
        </div>
        <p class="legend muted">
            <span>L = low (1)</span><span>M = medium (2)</span><span>H = high (3)</span><span>– = no contribution</span>
            <span>Hover a cell to see why the AI chose it.</span>
        </p>
        <button class="btn" type="submit">Save changes</button>
    </form>
</div>
<?php endif; ?>
<?php
render_footer();
