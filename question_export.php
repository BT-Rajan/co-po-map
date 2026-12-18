<?php
/**
 * Exports the course question bank as .xlsx (one sheet) or as an A4 PDF (questions, then an answer key).
 */
require __DIR__ . '/includes/common.php';
require __DIR__ . '/includes/questions.php';
require __DIR__ . '/includes/pdf.php';
require __DIR__ . '/includes/xlsx.php';

$user = require_login();

$courseId = (int)($_GET['id'] ?? 0);
$course = fetch_course($courseId);
if (!$course || !can_access_course($user, $course)) {
    http_response_code(404);
    exit('Course not found or not accessible.');
}

$items = qb_items($courseId);
if ($items === []) {
    flash('error', 'The question bank is empty. Generate or add questions first.');
    redirect('question_bank.php?id=' . $courseId);
}

$units = qb_units($courseId);
$typeLabel = ['mcq' => 'MCQ', 'short' => '2-mark', 'long' => '13-mark'];
$baseName = 'QuestionBank-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string)$course['code']);
$format = $_GET['format'] ?? 'xlsx';

if ($format === 'xlsx') {
    $header = ['Unit', 'Unit title', 'Topic', 'Type', 'Question', 'Option A', 'Option B', 'Option C', 'Option D', 'Correct', 'Answer / explanation'];
    $rows = [];
    foreach ($items as $it) {
        $unitNo = (int)$it['unit_no'];
        $rows[] = [
            'Unit ' . $unitNo,
            $units[$unitNo]['title'] ?? '',
            $it['topic'],
            $typeLabel[$it['qtype']],
            $it['question'],
            $it['opt_a'], $it['opt_b'], $it['opt_c'], $it['opt_d'],
            $it['correct'] !== null ? strtoupper($it['correct']) : '',
            $it['answer'],
        ];
    }
    $bytes = MiniXlsx::build($header, $rows, 'Question bank');
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Length: ' . strlen($bytes));
    header('Content-Disposition: attachment; filename="' . $baseName . '.xlsx"');
    header('Cache-Control: private, no-store');
    echo $bytes;
    exit;
}

if ($format !== 'pdf') {
    http_response_code(400);
    exit('Unknown format.');
}

// ---- PDF -----------------------------------------------------------------
$pdf = new MiniPdf();
$margin = 42.0;
$contentW = MiniPdf::PAGE_W - 2 * $margin;
$bottomLimit = MiniPdf::PAGE_H - 56.0;
$navy = [0.106, 0.157, 0.267];
$grey = [0.42, 0.45, 0.52];
$rule = [0.76, 0.79, 0.86];
$pageNo = 0;
$y = 0.0;

$drawFooter = function () use ($pdf, $margin, $contentW, $course, $grey, $rule, &$pageNo) {
    $pdf->line($margin, 800, $margin + $contentW, 800, $rule);
    $pdf->text($margin, 806, 7.5, 'Outcome-Based Education Mapper · ' . $course['code'] . ' question bank · Page ' . $pageNo,
        false, 'C', $contentW, $grey);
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
/** Writes wrapped text at x with the given width; returns nothing, advances $y. */
$para = function (float $x, float $width, string $text, float $size, bool $bold, array $rgb, float $gapAfter = 4.0)
    use ($pdf, &$y, $ensure) {
    $lineH = $size + 3.5;
    foreach (MiniPdf::wrapLines($text, $width, $size, $bold) as $line) {
        $ensure($lineH);
        $pdf->text($x, $y, $size, $line, $bold, 'L', 0, $rgb);
        $y += $lineH;
    }
    $y += $gapAfter;
};

$newPage();
$pdf->text($margin, 40, 18, 'Question Bank', true, 'L', 0, $navy);
$pdf->text($margin, 62, 9, $course['code'] . ' — ' . $course['title'] . ' · ' . ($course['semester'] ?: '') . ' ' . ($course['academic_year'] ?: ''),
    false, 'L', 0, $grey);
$pdf->text($margin, 76, 9, 'Prepared on ' . date('d M Y, h:i A') . ' IST', false, 'L', 0, $grey);
$y = 100.0;

// Part 1: questions (no answers)
$questionNo = 0;
$answerKeyMcq = [];
$answerTexts = [];
foreach ($units as $unitNo => $u) {
    $unitItems = array_values(array_filter($items, fn ($it) => (int)$it['unit_no'] === $unitNo));
    if ($unitItems === []) {
        continue;
    }
    $ensure(40);
    $pdf->text($margin, $y, 12, 'Unit ' . $unitNo . ($u['title'] !== '' ? ' — ' . $u['title'] : ''), true, 'L', 0, $navy);
    $y += 20;
    foreach ($unitItems as $it) {
        $questionNo++;
        $label = 'Q' . $questionNo . '. [' . $typeLabel[$it['qtype']] . '] ' . $it['topic'];
        $para($margin, $contentW, $label, 8.5, false, $grey, 1);
        $para($margin, $contentW, $it['question'], 10, false, [0, 0, 0], 3);
        if ($it['qtype'] === 'mcq') {
            foreach (['a', 'b', 'c', 'd'] as $letter) {
                $para($margin + 18, $contentW - 18, strtoupper($letter) . ') ' . $it['opt_' . $letter], 9.5, false, [0, 0, 0], 1);
            }
            $y += 2;
            $answerKeyMcq[$unitNo][] = [$questionNo, (string)$it['correct'], (string)$it['answer']];
        } else {
            $answerTexts[] = [$questionNo, $typeLabel[$it['qtype']], (string)$it['answer']];
            $y += 6;
        }
    }
    $y += 8;
}

// Part 2: answer key
$ensure(60);
$pdf->text($margin, $y, 12, 'Answer key', true, 'L', 0, $navy);
$y += 22;
foreach ($answerKeyMcq as $unitNo => $list) {
    $para($margin, $contentW, 'Unit ' . $unitNo . ' (MCQ)', 9.5, true, [0, 0, 0], 1);
    $cells = array_map(fn ($r) => $r[0] . '. ' . strtoupper($r[1]), $list);
    $para($margin, $contentW, implode('   ', $cells), 9.5, false, [0, 0, 0], 2);
    foreach ($list as [$no, $letter, $explain]) {
        if ($explain !== '') {
            $para($margin, $contentW, 'Q' . $no . ': ' . $explain, 8.5, false, $grey, 1);
        }
    }
    $y += 4;
}
foreach ($answerTexts as [$no, $label, $answer]) {
    $para($margin, $contentW, 'Q' . $no . ' [' . $label . ']: ' . $answer, 9, false, [0, 0, 0], 4);
}

$drawFooter();
$data = $pdf->output();
header('Content-Type: application/pdf');
header('Content-Length: ' . strlen($data));
header('Content-Disposition: attachment; filename="' . $baseName . '.pdf"');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
echo $data;
exit;
