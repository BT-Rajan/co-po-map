<?php
require __DIR__ . '/includes/common.php';

$user = require_login();
$pdo = db();
$isAdmin = $user['role'] === 'admin';

// Courses visible to this user, with CO and mapping counts.
$sql = 'SELECT c.id, c.code, c.title, c.semester, c.academic_year, u.name AS faculty_name,
            (SELECT COUNT(*) FROM course_outcomes o WHERE o.course_id = c.id) AS co_count,
            (SELECT COUNT(*) FROM co_po_mappings m JOIN course_outcomes o ON o.id = m.co_id
                WHERE o.course_id = c.id) AS map_count
        FROM courses c JOIN users u ON u.id = c.faculty_id';
if (!$isAdmin) {
    $sql .= ' WHERE c.faculty_id = ?';
}
$sql .= ' ORDER BY c.code';
$stmt = $pdo->prepare($sql);
$stmt->execute($isAdmin ? [] : [$user['id']]);
$courses = $stmt->fetchAll();

$todoStmt = $pdo->prepare(
    'SELECT COUNT(*) AS pending, SUM(CASE WHEN due_date < CURDATE() THEN 1 ELSE 0 END) AS overdue
     FROM todos WHERE user_id = ? AND is_done = 0'
);
$todoStmt->execute([$user['id']]);
$todo = $todoStmt->fetch();
$pendingTodos = (int)($todo['pending'] ?? 0);
$overdueTodos = (int)($todo['overdue'] ?? 0);

$poCount = (int)$pdo->query('SELECT COUNT(*) FROM program_outcomes')->fetchColumn();
$facultyCount = $isAdmin ? (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'faculty' AND active = 1")->fetchColumn() : null;

// Action items derived from the data (not stored).
$actions = [];
if ($isAdmin && $poCount === 0) {
    $actions[] = ['Add Program Outcomes', 'admin_po.php'];
}
foreach ($courses as $c) {
    if ((int)$c['co_count'] === 0) {
        $actions[] = ['Add Course Outcomes for ' . $c['code'], 'course_view.php?id=' . (int)$c['id']];
    } elseif ((int)$c['map_count'] === 0) {
        $actions[] = ['Run CO-PO mapping for ' . $c['code'], 'course_mapping.php?id=' . (int)$c['id']];
    }
}
if ($overdueTodos > 0) {
    $actions[] = ["$overdueTodos overdue to-do item(s)", 'todo.php?show=pending'];
}

render_header('Dashboard', $user);
?>
<h1>Welcome, <?= e($user['name']) ?></h1>

<div class="grid-stats">
    <div class="stat"><b><?= count($courses) ?></b><span>Courses<?= $isAdmin ? ' (all)' : ' (yours)' ?></span></div>
    <div class="stat"><b><?= $poCount ?></b><span>Program outcomes</span></div>
    <?php if ($isAdmin): ?>
        <div class="stat"><b><?= $facultyCount ?></b><span>Active faculty</span></div>
    <?php endif; ?>
    <div class="stat"><b><?= $pendingTodos ?></b><span>Pending to-do items</span></div>
    <div class="stat"><b><?= $overdueTodos ?></b><span>Overdue</span></div>
</div>

<div class="card">
    <h2>Action items</h2>
    <?php if ($actions === []): ?>
        <p class="muted">Nothing pending. Every course has outcomes and a CO-PO mapping.</p>
    <?php else: ?>
        <ul>
            <?php foreach ($actions as [$label, $href]): ?>
                <li><a href="<?= e($href) ?>"><?= e($label) ?></a></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>

<div class="card">
    <div class="toolbar">
        <h2 style="margin:0; flex:1">Courses</h2>
        <a class="btn" href="courses.php">Manage courses</a>
    </div>
    <?php if ($courses === []): ?>
        <p class="muted">No courses yet. <a href="courses.php">Add your first course</a>.</p>
    <?php else: ?>
        <div class="table-wrap">
        <table>
            <thead><tr><th>Code</th><th>Title</th><?php if ($isAdmin): ?><th>Faculty</th><?php endif; ?><th>Semester</th><th>COs</th><th>Mapping</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($courses as $c): ?>
                <tr>
                    <td><?= e($c['code']) ?></td>
                    <td><?= e($c['title']) ?></td>
                    <?php if ($isAdmin): ?><td><?= e($c['faculty_name']) ?></td><?php endif; ?>
                    <td><?= e($c['semester'] ?: '—') ?> <span class="muted"><?= e($c['academic_year'] ?? '') ?></span></td>
                    <td><?= (int)$c['co_count'] ?></td>
                    <td>
                        <?= (int)$c['map_count'] > 0
                            ? '<span class="badge ok">' . (int)$c['map_count'] . ' mapped cells</span>'
                            : '<span class="badge warn">not mapped</span>' ?>
                    </td>
                    <td><a href="course_view.php?id=<?= (int)$c['id'] ?>">Outcomes</a> · <a href="course_mapping.php?id=<?= (int)$c['id'] ?>">CO-PO map</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>
</div>
<?php
render_footer();
