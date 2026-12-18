<?php
declare(strict_types=1);

/*
 * CO-PO mapping engine.
 *  - With ANTHROPIC_API_KEY set: asks Claude to map each CO to the POs it supports (levels 1-3).
 *  - Without a key, or if the API call fails: an offline keyword-overlap engine.
 */

const AI_STOPWORDS = [
    'the' => true, 'and' => true, 'for' => true, 'with' => true, 'that' => true, 'from' => true,
    'this' => true, 'their' => true, 'them' => true, 'they' => true, 'using' => true, 'use' => true,
    'into' => true, 'such' => true, 'its' => true, 'each' => true, 'also' => true, 'based' => true,
    'which' => true, 'through' => true, 'over' => true, 'what' => true, 'when' => true, 'where' => true,
    'will' => true, 'can' => true, 'have' => true, 'been' => true, 'being' => true, 'more' => true,
    'than' => true, 'other' => true, 'between' => true, 'within' => true, 'student' => true,
    'students' => true, 'course' => true, 'outcome' => true, 'outcomes' => true, 'able' => true,
    'ability' => true, 'appropriate' => true, 'including' => true, 'related' => true, 'some' => true,
];

function ai_engine_label(): string
{
    return ai_api_key() !== ''
        ? 'Claude (' . ai_model() . ')'
        : 'Offline keyword engine (an admin can add the Claude key under AI Settings)';
}

/**
 * @param array $cos ['id','co_code','description'] rows
 * @param array $pos ['id','po_code','description'] rows
 * @return array{engine:string, rows:array<int,array{co_id:int,po_id:int,level:int,reason:string}>, warning:?string}
 */
function ai_suggest_mapping(array $cos, array $pos): array
{
    if (ai_api_key() !== '') {
        try {
            return [
                'engine' => ai_engine_label(),
                'rows' => ai_map_with_claude($cos, $pos),
                'warning' => null,
            ];
        } catch (Throwable $e) {
            return [
                'engine' => 'Offline keyword engine',
                'rows' => ai_map_offline($cos, $pos),
                'warning' => 'Claude call failed (' . $e->getMessage() . '). Used the offline engine instead.',
            ];
        }
    }
    return [
        'engine' => 'Offline keyword engine',
        'rows' => ai_map_offline($cos, $pos),
        'warning' => null,
    ];
}

function ai_map_with_claude(array $cos, array $pos): array
{
    $coLines = implode("\n", array_map(fn ($c) => $c['co_code'] . ': ' . $c['description'], $cos));
    $poLines = implode("\n", array_map(fn ($p) => $p['po_code'] . ': ' . $p['description'], $pos));

    $prompt = "You are an accreditation expert for Outcome-Based Education (NBA style).\n"
        . "Map each Course Outcome (CO) to the Program Outcomes (PO) it contributes to.\n"
        . "Level 3 = high contribution, 2 = medium, 1 = low. Omit pairs with no real relationship.\n"
        . "Respond with ONLY a JSON array, no prose, of objects shaped like:\n"
        . '{"co":"CO1","po":"PO2","level":3,"reason":"one short sentence"}' . "\n\n"
        . "Course Outcomes:\n{$coLines}\n\nProgram Outcomes:\n{$poLines}\n";

    $text = ai_call_anthropic($prompt);

    $start = strpos($text, '[');
    $end = strrpos($text, ']');
    if ($start === false || $end === false || $end < $start) {
        throw new RuntimeException('AI response did not contain a JSON array.');
    }
    $items = json_decode(substr($text, $start, $end - $start + 1), true);
    if (!is_array($items)) {
        throw new RuntimeException('AI response JSON could not be parsed.');
    }

    $coIds = [];
    foreach ($cos as $c) {
        $coIds[strtoupper($c['co_code'])] = (int)$c['id'];
    }
    $poIds = [];
    foreach ($pos as $p) {
        $poIds[strtoupper($p['po_code'])] = (int)$p['id'];
    }

    $rows = [];
    foreach ($items as $item) {
        $co = strtoupper(trim((string)($item['co'] ?? '')));
        $po = strtoupper(trim((string)($item['po'] ?? '')));
        if (!isset($coIds[$co], $poIds[$po])) {
            continue;
        }
        $level = max(1, min(3, (int)($item['level'] ?? 0)));
        $rows[$coIds[$co] . '-' . $poIds[$po]] = [
            'co_id' => $coIds[$co],
            'po_id' => $poIds[$po],
            'level' => $level,
            'reason' => mb_substr(trim((string)($item['reason'] ?? 'Suggested by Claude')), 0, 500),
        ];
    }
    return array_values($rows);
}

function ai_call_anthropic(string $prompt, ?string $apiKey = null, ?string $model = null): string
{
    $apiKey ??= ai_api_key();
    $model ??= ai_model();
    $payload = json_encode([
        'model' => $model,
        'max_tokens' => 4096,
        'messages' => [['role' => 'user', 'content' => $prompt]],
    ], JSON_THROW_ON_ERROR);

    $ch = curl_init('https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_TIMEOUT => 90,
        CURLOPT_HTTPHEADER => [
            'content-type: application/json',
            'x-api-key: ' . $apiKey,
            'anthropic-version: 2023-06-01',
        ],
    ]);
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        throw new RuntimeException('network error: ' . $error);
    }
    $json = json_decode((string)$raw, true);
    if ($status !== 200) {
        throw new RuntimeException('HTTP ' . $status . ': ' . ($json['error']['message'] ?? 'unknown error'));
    }
    $text = '';
    foreach ($json['content'] ?? [] as $block) {
        if (($block['type'] ?? '') === 'text') {
            $text .= $block['text'];
        }
    }
    return $text;
}

/**
 * Offline engine: counts shared concepts between a CO and each PO.
 * 3+ shared concepts = level 3, 2 = level 2, 1 = level 1. The best 3 POs per CO are kept.
 */
function ai_map_offline(array $cos, array $pos): array
{
    $poTokens = [];
    foreach ($pos as $p) {
        $poTokens[(int)$p['id']] = ai_tokenize($p['po_code'] . ' ' . $p['description']);
    }

    $rows = [];
    foreach ($cos as $co) {
        $coTokens = ai_tokenize($co['description']);
        if ($coTokens === []) {
            continue;
        }
        $candidates = [];
        foreach ($pos as $p) {
            $pid = (int)$p['id'];
            $common = array_values(array_intersect($coTokens, $poTokens[$pid]));
            $shared = count($common);
            if ($shared === 0) {
                continue;
            }
            $candidates[] = [
                'po_id' => $pid,
                'shared' => $shared,
                'level' => min(3, $shared),
                'reason' => 'Shared concepts with ' . $p['po_code'] . ': ' . implode(', ', $common)
                    . ' (offline keyword match)',
            ];
        }
        usort($candidates, fn ($a, $b) => $b['shared'] <=> $a['shared']);
        foreach (array_slice($candidates, 0, 3) as $c) {
            $rows[] = [
                'co_id' => (int)$co['id'],
                'po_id' => $c['po_id'],
                'level' => $c['level'],
                'reason' => $c['reason'],
            ];
        }
    }
    return $rows;
}

/** Words that share a prefix are treated as one concept, e.g. analyse/analysis -> "analy". */
const AI_CONCEPTS = [
    'analy', 'design', 'data', 'tool', 'software', 'sql', 'query', 'database', 'relational',
    'team', 'communicat', 'document', 'present', 'report', 'ethic', 'environment', 'sustainab',
    'societ', 'safety', 'legal', 'health', 'project', 'manag', 'lifelong', 'learn', 'research',
    'investigat', 'experiment', 'model', 'solution', 'problem', 'mathemat', 'scien', 'system',
    'implement', 'develop', 'modern', 'normali', 'transaction', 'concurren', 'recover',
    'applicat', 'explain', 'fundament', 'engineer', 'process', 'schema', 'financ', 'cultur',
];

function ai_tokenize(string $text): array
{
    preg_match_all('/[a-z]+/', strtolower($text), $matches);
    $tokens = [];
    foreach ($matches[0] as $word) {
        if (strlen($word) < 3 || isset(AI_STOPWORDS[$word])) {
            continue;
        }
        $concept = null;
        foreach (AI_CONCEPTS as $prefix) {
            if (str_starts_with($word, $prefix)) {
                $concept = $prefix;
                break;
            }
        }
        $tokens[] = $concept ?? ai_stem($word);
    }
    return array_values(array_unique($tokens));
}

function ai_stem(string $word): string
{
    foreach (['ing', 'ed', 'es', 's'] as $suffix) {
        if (str_ends_with($word, $suffix) && strlen($word) - strlen($suffix) >= 4) {
            return substr($word, 0, -strlen($suffix));
        }
    }
    return $word;
}
