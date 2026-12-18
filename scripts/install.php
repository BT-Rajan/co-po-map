<?php
// Usage: php scripts/install.php
// Creates the database, tables and demo data. Safe to re-run: demo data is only inserted into an empty database.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("Run this from the command line: php scripts/install.php\n");
}

require __DIR__ . '/../includes/common.php';

$c = cfg()['db'];
$server = new PDO(
    "mysql:host={$c['host']};port={$c['port']};charset=utf8mb4",
    $c['user'],
    $c['pass'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$server->exec(file_get_contents(__DIR__ . '/../sql/schema.sql'));
echo "Schema ready.\n";

$pdo = db();
if ((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
    echo "Database already has users; demo data skipped.\n";
    exit(0);
}

$pdo->beginTransaction();

$userInsert = $pdo->prepare(
    'INSERT INTO users (name, email, password_hash, role, department) VALUES (?, ?, ?, ?, ?)'
);
$userInsert->execute(['Administrator', 'admin@obe.local', password_hash('Admin@123', PASSWORD_DEFAULT), 'admin', 'Administration']);
$userInsert->execute(['Dr. Asha Menon', 'faculty@obe.local', password_hash('Faculty@123', PASSWORD_DEFAULT), 'faculty', 'Computer Science']);
$userInsert->execute(['Prof. Ravi Kumar', 'ravi@obe.local', password_hash('Faculty@123', PASSWORD_DEFAULT), 'faculty', 'Mechanical Engineering']);

$facultyId = (int)$pdo->query("SELECT id FROM users WHERE email = 'faculty@obe.local'")->fetchColumn();

// Sample PO wording (NBA graduate attributes, paraphrased). Editable from the admin screen.
$pos = [
    ['PO1', 'Engineering knowledge: apply knowledge of mathematics, science, engineering fundamentals and an engineering specialization to solve complex engineering problems.'],
    ['PO2', 'Problem analysis: identify, formulate, review research literature and analyse complex engineering problems using first principles of mathematics and natural sciences.'],
    ['PO3', 'Design and development of solutions: design solutions for complex engineering problems and system components or processes that meet specified needs with appropriate consideration for public health, safety and environment.'],
    ['PO4', 'Conduct investigations of complex problems: use research-based knowledge and methods including design of experiments, analysis and interpretation of data, and synthesis of information.'],
    ['PO5', 'Modern tool usage: create, select and apply appropriate techniques, resources and modern engineering and IT tools, with an understanding of their limitations.'],
    ['PO6', 'The engineer and society: apply reasoning informed by contextual knowledge to assess societal, health, safety, legal and cultural issues.'],
    ['PO7', 'Environment and sustainability: understand the impact of engineering solutions in societal and environmental contexts and demonstrate knowledge of sustainable development.'],
    ['PO8', 'Ethics: apply ethical principles and commit to professional ethics and responsibilities and norms of engineering practice.'],
    ['PO9', 'Individual and team work: function effectively as an individual, and as a member or leader in diverse teams.'],
    ['PO10', 'Communication: communicate effectively on complex engineering activities, including writing reports, documentation and presentations.'],
    ['PO11', 'Project management and finance: demonstrate knowledge of engineering and management principles and apply them to one\'s own work and projects.'],
    ['PO12', 'Life-long learning: recognize the need for, and have the ability to engage in, independent and life-long learning.'],
];
$poInsert = $pdo->prepare('INSERT INTO program_outcomes (po_code, description) VALUES (?, ?)');
foreach ($pos as $po) {
    $poInsert->execute($po);
}

$pdo->prepare(
    'INSERT INTO courses (code, title, department, semester, academic_year, faculty_id) VALUES (?, ?, ?, ?, ?, ?)'
)->execute(['CS301', 'Database Management Systems', 'Computer Science', '5', '2026-27', $facultyId]);
$courseId = (int)$pdo->lastInsertId();

$cos = [
    ['CO1', 'Explain the fundamentals of database systems, data models and the relational model.', 'Understand'],
    ['CO2', 'Design normalized relational schemas using ER modelling and normalization techniques.', 'Apply'],
    ['CO3', 'Write SQL queries using joins, subqueries and aggregate functions.', 'Apply'],
    ['CO4', 'Analyse transaction processing, concurrency control and recovery mechanisms.', 'Analyze'],
    ['CO5', 'Develop a small database application using a modern tool and document it professionally.', 'Create'],
];
$coInsert = $pdo->prepare('INSERT INTO course_outcomes (course_id, co_code, description, bloom_level) VALUES (?, ?, ?, ?)');
foreach ($cos as [$code, $desc, $bloom]) {
    $coInsert->execute([$courseId, $code, $desc, $bloom]);
}

$todoInsert = $pdo->prepare('INSERT INTO todos (user_id, course_id, title, due_date, is_done) VALUES (?, ?, ?, ?, ?)');
$todoInsert->execute([$facultyId, $courseId, 'Review CO list for CS301 with the syllabus', date('Y-m-d', strtotime('+3 days')), 0]);
$todoInsert->execute([$facultyId, $courseId, 'Run CO-PO mapping and verify each level', date('Y-m-d', strtotime('+7 days')), 0]);
$todoInsert->execute([$facultyId, $courseId, 'Prepare lab question bank for CO3 and CO5', date('Y-m-d', strtotime('+14 days')), 0]);
$todoInsert->execute([$facultyId, null, 'Submit department timetable preferences', date('Y-m-d', strtotime('+21 days')), 1]);

$pdo->commit();

echo "Demo data inserted.\n";
echo "Admin login:   admin@obe.local / Admin@123\n";
echo "Faculty login: faculty@obe.local / Faculty@123\n";
