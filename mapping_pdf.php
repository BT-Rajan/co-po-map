<?php
/**
 * Exports the CO-PO matrix of one course as an A4 PDF: course, faculty, prepared date and time,
 * the matrix with per-PO averages, and the outcome text for reference.
 */
require __DIR__ . '/includes/common.php';
require __DIR__ . '/includes/ai.php';
require __DIR__ . '/includes/pdf.php';

$user = require_login();
$pdo = db();

$courseId = (int)($_GET['id'] ?? 0);
$course = fetch_course($courseId);
if (!$course || !can_access_course($user, $course)) {
    http_response_code(404);
    exit('Course not found or not accessible.');
}

$coStmt = $pdo->prepare(
    'SELECT id, co_code, description, bloom_level FROM course_outcomes
     WHERE course_id = ? ORDER BY CAST(SUBSTRING(co_code, 3) AS UNSIGNED)'
);
$coStmt->execute([$courseId]);
$cos = $coStmt->fetchAll();

$pos = $pdo->query(
    'SELECT id, po_code, description FROM program_outcomes ORDER BY CAST(SUBSTRING(po_code, 3) AS UNSIGNED)'
)->fetchAll();

if ($cos === [] || $pos === []) {
    flash('error', 'Add Course Outcomes and Program Outcomes before exporting the matrix.');
    redirect('course_mapping.php?id=' . $courseId);
}

$facultyStmt = $pdo->prepare('SELECT name FROM users WHERE id = ?');
$facultyStmt->execute([(int)$course['faculty_id']]);
$facultyName = (string)($facultyStmt->fetchColumn() ?: 'Not assigned');

$gridStmt = $pdo->prepare(
    'SELECT m.co_id, m.po_id, m.level FROM co_po_mappings m
     JOIN course_outcomes o ON o.id = m.co_id WHERE o.course_id = ?'
);
$gridStmt->execute([$courseId]);
$grid = [];
foreach ($gridStmt->fetchAll() as $row) {
    $grid[(int)$row['co_id']][(int)$row['po_id']] = (int)$row['level'];
}

// ---- layout -------------------------------------------------------------
$pdf = new MiniPdf();
$margin = 42.0;
$contentW = MiniPdf::PAGE_W - 2 * $margin;
$bottomLimit = MiniPdf::PAGE_H - 56.0;
$navy = [0.106, 0.157, 0.267];
$grey = [0.42, 0.45, 0.52];
$rule = [0.76, 0.79, 0.86];
$panel = [0.964, 0.972, 0.985];
$headFill = [0.90, 0.93, 0.97];
$levelFill = [
    0 => null,
    1 => [0.996, 0.976, 0.765],
    2 => [0.992, 0.902, 0.541],
    3 => [0.992, 0.729, 0.455],
];
$levelLetter = [1 => 'L', 2 => 'M', 3 => 'H'];
$generated = date('d M Y, h:i A') . ' IST';
$pageNo = 0;
$y = 0.0;

$drawFooter = function () use ($pdf, $margin, $contentW, $course, $grey, $rule, &$pageNo) {
    $pdf->line($margin, 800, $margin + $contentW, 800, $rule);
    $pdf->text(
        $margin, 806, 7.5,
        'Outcome-Based Education Mapper · ' . $course['code'] . ' CO-PO map · Page ' . $pageNo,
        false, 'C', $contentW, $grey
    );
};

$newPage = function () use ($pdf, &$pageNo, &$y, $drawFooter) {
    if ($pageNo > 0) {
        $drawFooter();
    }
    $pdf->newPage();
    $pageNo++;
    $y = 44.0;
};

$ensure = function (float $needed) use (&$y, $bottomLimit, $newPage) {
    if ($y + $needed > $bottomLimit) {
        $newPage();
    }
};

$newPage();

// Title and course details panel
$pdf->text($margin, 40, 19, 'CO-PO Mapping Matrix', true, 'L', 0, $navy);
$pdf->text(
    $margin, 64, 9,
    'Outcome-Based Education Mapper · Contribution of course outcomes to program outcomes',
    false, 'L', 0, $grey
);

$panelTop = 84.0;
$panelH = 106.0;
$pdf->rect($margin, $panelTop, $contentW, $panelH, $panel, $rule);
$leftX = $margin + 14;
$rightX = $margin + $contentW / 2 + 10;
$fields = [
    [$leftX, 96, 'COURSE', $course['code'] . ' — ' . $course['title']],
    [$leftX, 128, 'FACULTY', $facultyName],
    [$leftX, 160, 'DEPARTMENT', $course['department'] ?: '—'],
    [$rightX, 96, 'SEMESTER / ACADEMIC YEAR', ($course['semester'] ?: '—') . ' / ' . ($course['academic_year'] ?: '—')],
    [$rightX, 128, 'PREPARED ON', $generated],
    [$rightX, 160, 'MAPPING ENGINE', ai_engine_label()],
];
foreach ($fields as [$x, $fy, $label, $value]) {
    $pdf->text($x, $fy, 7, $label, true, 'L', 0, $grey);
    $pdf->text($x, $fy + 10, 10, $value, false, 'L', 0, [0.0, 0.0, 0.0]);
}

// Matrix
$coW = 50.0;
$poW = ($contentW - $coW) / count($pos);
$headH = 24.0;
$rowH = 30.0;
$avgH = 22.0;
$y = $panelTop + $panelH + 22;

$drawHeader = function () use ($pdf, $margin, $coW, $poW, $headH, $pos, $rule, $navy, $headFill, &$y) {
    $x = $margin;
    $pdf->rect($x, $y, $coW, $headH, $headFill, $rule);
    $pdf->text($x, $y + 7, 9, 'CO', true, 'C', $coW, $navy);
    $x += $coW;
    foreach ($pos as $po) {
        $pdf->rect($x, $y, $poW, $headH, $headFill, $rule);
        $pdf->text($x, $y + 7, 8.5, $po['po_code'], true, 'C', $poW, $navy);
        $x += $poW;
    }
    $y += $headH;
};

$drawHeader();

foreach ($cos as $co) {
    if ($y + $rowH > $bottomLimit) {
        $newPage();
        $drawHeader();
    }
    $x = $margin;
    $pdf->rect($x, $y, $coW, $rowH, [0.97, 0.98, 0.99], $rule);
    $pdf->text($x + 6, $y + 10, 9.5, $co['co_code'], true, 'L', 0, $navy);
    $x += $coW;
    foreach ($pos as $po) {
        $level = $grid[(int)$co['id']][(int)$po['id']] ?? 0;
        $pdf->rect($x, $y, $poW, $rowH, $levelFill[$level], $rule);
        if ($level > 0) {
            $pdf->text($x, $y + 9, 10, $levelLetter[$level], true, 'C', $poW, [0.0, 0.0, 0.0]);
        } else {
            $pdf->text($x, $y + 9, 10, '–', false, 'C', $poW, $grey);
        }
        $x += $poW;
    }
    $y += $rowH;
}

// Average row
if ($y + $avgH > $bottomLimit) {
    $newPage();
    $drawHeader();
}
$x = $margin;
$pdf->rect($x, $y, $coW, $avgH, $headFill, $rule);
$pdf->text($x, $y + 6, 9, 'Avg', true, 'C', $coW, $navy);
$x += $coW;
foreach ($pos as $po) {
    $levels = [];
    foreach ($cos as $co) {
        if (isset($grid[(int)$co['id']][(int)$po['id']])) {
            $levels[] = $grid[(int)$co['id']][(int)$po['id']];
        }
    }
    $avg = $levels ? number_format(array_sum($levels) / count($levels), 1) : '–';
    $pdf->rect($x, $y, $poW, $avgH, $headFill, $rule);
    $pdf->text($x, $y + 6, 9, $avg, true, 'C', $poW, $navy);
    $x += $poW;
}
$y += $avgH + 8;

$pdf->text(
    $margin, $y, 8,
    'L = low (1) · M = medium (2) · H = high (3) · – = no contribution. '
    . 'Avg = mean of the mapped levels in each program outcome column.',
    false, 'L', 0, $grey
);
$y += 26;

// Course outcomes, for reference
$ensure(40);
$pdf->text($margin, $y, 12, 'Course outcomes', true, 'L', 0, $navy);
$y += 20;
$textX = $margin + 46;
$textW = $contentW - 46;
foreach ($cos as $co) {
    $lines = MiniPdf::wrapLines((string)$co['description'], $textW, 9);
    // Room for the code plus the Bloom label under it, even for one-line outcomes.
    $block = max(count($lines) * 12, 24) + 8;
    $ensure($block);
    $pdf->text($margin, $y, 9, $co['co_code'], true, 'L', 0, $navy);
    if (!empty($co['bloom_level'])) {
        $pdf->text($margin, $y + 12, 7.5, (string)$co['bloom_level'], false, 'L', 0, $grey);
    }
    foreach ($lines as $i => $line) {
        $pdf->text($textX, $y + $i * 12, 9, $line);
    }
    $y += $block;
}

// Program outcomes, for reference
$y += 10;
$ensure(40);
$pdf->text($margin, $y, 12, 'Program outcomes', true, 'L', 0, $navy);
$y += 20;
foreach ($pos as $po) {
    $lines = MiniPdf::wrapLines((string)$po['description'], $textW, 9);
    $block = count($lines) * 12 + 8;
    $ensure($block);
    $pdf->text($margin, $y, 9, $po['po_code'], true, 'L', 0, $navy);
    foreach ($lines as $i => $line) {
        $pdf->text($textX, $y + $i * 12, 9, $line);
    }
    $y += $block;
}

$drawFooter();

$data = $pdf->output();
$fileName = 'CO-PO-map-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string)$course['code']) . '.pdf';

header('Content-Type: application/pdf');
header('Content-Length: ' . strlen($data));
$disposition = isset($_GET['inline']) ? 'inline' : 'attachment';
header('Content-Disposition: ' . $disposition . '; filename="' . $fileName . '"');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
echo $data;
exit;
