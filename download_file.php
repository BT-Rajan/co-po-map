<?php
require __DIR__ . '/includes/common.php';

$user = require_login();

$stmt = db()->prepare(
    'SELECT f.stored_name, f.original_name, c.faculty_id
     FROM course_files f JOIN courses c ON c.id = f.course_id WHERE f.id = ?'
);
$stmt->execute([(int)($_GET['id'] ?? 0)]);
$row = $stmt->fetch();

if (!$row || !can_access_course($user, ['faculty_id' => (int)$row['faculty_id']])) {
    http_response_code(404);
    exit('File not found.');
}

$path = course_files_dir() . '/' . $row['stored_name'] . '.pdf';
if (!is_file($path)) {
    http_response_code(404);
    exit('The file is missing from storage.');
}

$disposition = isset($_GET['inline']) ? 'inline' : 'attachment';
$safeName = str_replace(['"', "\r", "\n"], '', $row['original_name']);

header('Content-Type: application/pdf');
header('Content-Length: ' . filesize($path));
header('Content-Disposition: ' . $disposition . '; filename="' . $safeName . '"');
header('X-Content-Type-Options: nosniff');
readfile($path);
exit;
