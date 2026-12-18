<?php
require __DIR__ . '/includes/common.php';

$user = require_admin();
$pdo = db();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $code = strtoupper(trim((string)($_POST['po_code'] ?? '')));
    $desc = trim((string)($_POST['description'] ?? ''));

    if ($action === 'create' || $action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        if (!preg_match('/^PO\d{1,2}$/', $code) || $desc === '') {
            flash('error', 'PO code must look like PO1 to PO99, and the description is required.');
        } else {
            try {
                if ($action === 'create') {
                    $pdo->prepare('INSERT INTO program_outcomes (po_code, description) VALUES (?, ?)')->execute([$code, $desc]);
                    flash('success', "Added $code.");
                } else {
                    $pdo->prepare('UPDATE program_outcomes SET po_code = ?, description = ? WHERE id = ?')->execute([$code, $desc, $id]);
                    flash('success', "Updated $code.");
                }
            } catch (PDOException $e) {
                flash('error', ($e->errorInfo[1] ?? 0) === 1062 ? "$code already exists." : 'Could not save the outcome.');
            }
        }
    }

    if ($action === 'delete') {
        $pdo->prepare('DELETE FROM program_outcomes WHERE id = ?')->execute([(int)($_POST['id'] ?? 0)]);
        flash('success', 'Program outcome deleted, along with its mappings.');
    }

    redirect('admin_po.php');
}

$pos = $pdo->query('SELECT * FROM program_outcomes ORDER BY CAST(SUBSTRING(po_code, 3) AS UNSIGNED)')->fetchAll();

render_header('Program Outcomes', $user);
?>
<h1>Program Outcomes</h1>

<div class="card">
    <h2>Add a Program Outcome</h2>
    <form method="post" class="form-row">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <label>Code<input name="po_code" placeholder="PO13" size="6" maxlength="10" required></label>
        <label style="flex:1; min-width:300px">Description<input name="description" required style="width:100%"></label>
        <button class="btn" type="submit">Add</button>
    </form>
</div>

<div class="card">
    <h2>Program Outcomes (<?= count($pos) ?>)</h2>
    <table>
        <thead><tr><th>PO</th><th>Description</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($pos as $po): ?>
            <tr>
                <td><b><?= e($po['po_code']) ?></b></td>
                <td><?= e($po['description']) ?></td>
                <td class="actions">
                    <details>
                        <summary>Edit</summary>
                        <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="update">
                            <input type="hidden" name="id" value="<?= (int)$po['id'] ?>">
                            <input name="po_code" value="<?= e($po['po_code']) ?>" maxlength="10" required>
                            <textarea name="description" required><?= e($po['description']) ?></textarea>
                            <button class="btn small" type="submit">Save</button>
                        </form>
                    </details>
                    <form method="post" class="inline" onsubmit="return confirm('Delete this PO and every CO mapping to it?');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= (int)$po['id'] ?>">
                        <button class="btn small danger" type="submit">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php
render_footer();
