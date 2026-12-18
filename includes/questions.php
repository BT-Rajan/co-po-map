<?php
declare(strict_types=1);

/*
 * Question bank: generates questions for each syllabus unit from the faculty-entered topics.
 * Small requests keep each reply inside the model's output limit:
 *   - MCQs: two calls per unit, each covering half of the unit's topics, 4 questions each.
 *   - Short and long: one call per unit (3 two-mark and 1 thirteen-mark).
 */

/** Syllabus units for a course that have at least one topic, keyed by unit number. */
function qb_units(int $courseId): array
{
    $stmt = db()->prepare('SELECT unit_no, title, topics FROM syllabus_units WHERE course_id = ? ORDER BY unit_no');
    $stmt->execute([$courseId]);
    $units = [];
    foreach ($stmt->fetchAll() as $row) {
        $topics = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)$row['topics'])), fn ($t) => $t !== ''));
        if ($topics !== []) {
            $units[(int)$row['unit_no']] = ['title' => (string)$row['title'], 'topics' => $topics];
        }
    }
    return $units;
}

/** Splits a unit's topics into $parts batches. A unit with fewer topics than parts reuses all of them. */
function qb_topic_batches(array $topics, int $parts): array
{
    if (count($topics) < $parts) {
        return array_fill(0, $parts, $topics);
    }
    return array_values(array_map(fn ($chunk) => array_values($chunk), array_chunk($topics, (int)ceil(count($topics) / $parts))));
}

function qb_prompt(string $kind, string $unitTitle, array $topics): string
{
    $topicList = implode("\n", array_map(fn ($t) => '- ' . $t, $topics));
    $common = "You are an examiner for an engineering course at an Indian university (Anna University style).\n"
        . "Write questions for ONE unit. Unit title: {$unitTitle}\n"
        . "Topics you may use (use each topic name exactly as written in the topic field):\n{$topicList}\n\n"
        . "Rules:\n"
        . "- Stay within these topics. Do not repeat a question or ask the same fact twice.\n"
        . "- Do not put the answer letter or the answer inside the question text.\n"
        . "- Inside any text value, do not use double quote characters. Use single quotes instead.\n"
        . "- Do not write out your working. Go straight to the JSON.\n\n";

    if ($kind === 'mcq') {
        return $common
            . "Write exactly 4 multiple-choice questions. At least 2 must be scenario or calculation questions that need the student to apply a concept.\n"
            . "Each MCQ has exactly 4 options, one correct. Distractors must be plausible. Do not use 'all of the above' or 'none of the above'. "
            . "Do not make the correct option noticeably longer than the others.\n\n"
            . "Output: ONLY a JSON array, starting with '[' and ending with ']', with no text before or after. Each item is shaped like:\n"
            . '{"type":"mcq","topic":"Topic name","question":"...","options":["...","...","...","..."],"correct":"b","answer":"one sentence explaining why"}';
    }

    return $common
        . "Write exactly 3 two-mark short-answer questions (type short) and exactly 1 thirteen-mark descriptive question (type long). "
        . "A short answer is 2 to 4 sentences. A long answer is an outline of 5 to 7 points separated by ' | '.\n\n"
        . "Output: ONLY a JSON array, starting with '[' and ending with ']', with no text before or after. Each item is shaped like:\n"
        . '{"type":"short","topic":"Topic name","question":"...","answer":"..."}';
}

/** Pulls the JSON array out of a model reply. Throws if the reply has none. */
function qb_parse_reply(string $reply): array
{
    $start = strpos($reply, '[');
    $end = strrpos($reply, ']');
    if ($start === false || $end === false || $end < $start) {
        throw new RuntimeException('the reply did not contain a JSON array');
    }
    $decoded = json_decode(substr($reply, $start, $end - $start + 1), true);
    if (!is_array($decoded)) {
        throw new RuntimeException('the reply JSON could not be parsed (' . json_last_error_msg() . ')');
    }
    return $decoded;
}

/**
 * Keeps only well-formed items. MCQ options are shuffled here, so the correct letter is spread over a-d.
 */
function qb_clean_items(array $items, array $topics): array
{
    $clean = [];
    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }
        $type = strtolower(trim((string)($item['type'] ?? '')));
        $question = trim((string)($item['question'] ?? ''));
        $answer = trim((string)($item['answer'] ?? ''));
        $topic = trim((string)($item['topic'] ?? ''));
        if ($question === '' || !in_array($type, ['mcq', 'short', 'long'], true)) {
            continue;
        }
        if (!in_array($topic, $topics, true)) {
            $topic = $topics[0];
        }
        if ($type === 'mcq') {
            $options = array_values(array_map(fn ($o) => trim((string)$o), (array)($item['options'] ?? [])));
            $letter = strtolower(trim((string)($item['correct'] ?? '')));
            if (count($options) !== 4 || in_array('', $options, true) || !in_array($letter, ['a', 'b', 'c', 'd'], true)) {
                continue;
            }
            $clean[] = [
                'qtype' => 'mcq', 'topic' => $topic, 'question' => $question,
                'opt_a' => $options[0], 'opt_b' => $options[1], 'opt_c' => $options[2], 'opt_d' => $options[3],
                'correct' => $letter, 'answer' => $answer,
            ];
        } else {
            $clean[] = ['qtype' => $type, 'topic' => $topic, 'question' => $question,
                'opt_a' => null, 'opt_b' => null, 'opt_c' => null, 'opt_d' => null,
                'correct' => null, 'answer' => $answer];
        }
    }
    return $clean;
}

/**
 * Runs the model calls for one question group of one unit ('mcq' or 'text').
 * Returns [items, error]. A group fails if any of its calls fails or yields nothing.
 */
function qb_generate_group(string $group, string $unitTitle, array $topics): array
{
    $kind = $group === 'mcq' ? 'mcq' : 'short';
    $calls = $group === 'mcq' ? qb_topic_batches($topics, 2) : [$topics];
    $items = [];
    foreach ($calls as $batchTopics) {
        try {
            $decoded = qb_parse_reply(ai_call_llm(qb_prompt($kind, $unitTitle, $batchTopics)));
        } catch (Throwable $e) {
            return [[], $group . ': ' . $e->getMessage()];
        }
        $items = array_merge($items, qb_clean_items($decoded, $topics));
    }
    return $items === [] ? [[], $group . ': no valid questions in the reply'] : [$items, null];
}

/**
 * Moves the correct option to position $target (0 = a ... 3 = d), keeping the other three in order.
 * Returns the reordered four options.
 */
function qb_place_correct(array $options, int $correctIdx, int $target): array
{
    $correctText = $options[$correctIdx];
    $others = [];
    foreach ($options as $i => $text) {
        if ($i !== $correctIdx) {
            $others[] = $text;
        }
    }
    array_splice($others, $target, 0, [$correctText]);
    return $others;
}

/**
 * Spreads the correct answers evenly over a-d. Items get letters in turn across the whole run, so
 * 40 MCQs come out as 10 per letter. $counter carries the position between units.
 */
function qb_balance_mcq(array $items, int &$counter): array
{
    foreach ($items as &$it) {
        $target = $counter % 4;
        $options = [$it['opt_a'], $it['opt_b'], $it['opt_c'], $it['opt_d']];
        $placed = qb_place_correct($options, ord($it['correct']) - ord('a'), $target);
        [$it['opt_a'], $it['opt_b'], $it['opt_c'], $it['opt_d']] = $placed;
        $it['correct'] = chr(97 + $target);
        $counter++;
    }
    unset($it);
    return $items;
}

/**
 * Generates the question bank for a course. For each unit, a group's AI questions are replaced only
 * when that group's new generation fully succeeded. Manual questions are never touched.
 * Returns one report row per unit.
 */
function qb_generate(int $courseId): array
{
    // Many model calls can take longer than the server's default time limit.
    set_time_limit(900);
    $pdo = db();
    $report = [];
    $mcqCounter = 0;
    foreach (qb_units($courseId) as $unitNo => $unit) {
        $title = $unit['title'] !== '' ? $unit['title'] : "Unit {$unitNo}";
        $errors = [];
        $generated = [];
        foreach (['mcq', 'text'] as $group) {
            [$items, $error] = qb_generate_group($group, $title, $unit['topics']);
            if ($error !== null) {
                $errors[] = $error;
                continue;
            }
            $generated[$group] = $items;
        }

        if (isset($generated['mcq'])) {
            $generated['mcq'] = qb_balance_mcq($generated['mcq'], $mcqCounter);
        }

        $saved = 0;
        if ($generated !== []) {
            $pdo->beginTransaction();
            try {
                $insert = $pdo->prepare(
                    "INSERT INTO question_items (course_id, unit_no, topic, qtype, question, opt_a, opt_b, opt_c, opt_d, correct, answer, source)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'ai')"
                );
                foreach ($generated as $group => $items) {
                    $types = $group === 'mcq' ? ['mcq'] : ['short', 'long'];
                    $placeholders = implode(',', array_fill(0, count($types), '?'));
                    $pdo->prepare("DELETE FROM question_items WHERE course_id = ? AND unit_no = ? AND source = 'ai' AND qtype IN ($placeholders)")
                        ->execute([$courseId, $unitNo, ...$types]);
                    foreach ($items as $it) {
                        $insert->execute([$courseId, $unitNo, mb_substr($it['topic'], 0, 200), $it['qtype'], $it['question'],
                            $it['opt_a'], $it['opt_b'], $it['opt_c'], $it['opt_d'], $it['correct'], $it['answer']]);
                        $saved++;
                    }
                }
                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                $errors[] = 'save: ' . $e->getMessage();
                $saved = 0;
            }
        }
        $report[] = ['unit' => $unitNo, 'count' => $saved, 'error' => implode('; ', $errors)];
    }
    return $report;
}

/** Question items for a course, ordered by unit and then by type. */
function qb_items(int $courseId): array
{
    $stmt = db()->prepare(
        "SELECT * FROM question_items WHERE course_id = ?
         ORDER BY unit_no, FIELD(qtype, 'mcq', 'short', 'long'), id"
    );
    $stmt->execute([$courseId]);
    return $stmt->fetchAll();
}
