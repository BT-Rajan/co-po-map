<?php
declare(strict_types=1);

/*
 * CO-PO mapping engine.
 *  - With a DeepSeek API key set: asks the model to map each CO to the POs it supports (levels 1-3).
 *  - Without a key, or if the API call fails: an offline keyword/concept engine.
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
        ? 'DeepSeek (' . ai_model() . ')'
        : 'Offline keyword engine (an admin can add the DeepSeek key under AI Settings)';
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
                'rows' => ai_map_with_llm($cos, $pos),
                'warning' => null,
            ];
        } catch (Throwable $e) {
            return [
                'engine' => 'Offline keyword engine',
                'rows' => ai_map_offline($cos, $pos),
                'warning' => 'DeepSeek call failed (' . $e->getMessage() . '). Used the offline engine instead.',
            ];
        }
    }
    return [
        'engine' => 'Offline keyword engine',
        'rows' => ai_map_offline($cos, $pos),
        'warning' => null,
    ];
}

function ai_map_with_llm(array $cos, array $pos): array
{
    $poLines = implode("\n", array_map(fn ($p) => $p['po_code'] . ': ' . $p['description'], $pos));
    $poIds = [];
    foreach ($pos as $p) {
        $poIds[strtoupper($p['po_code'])] = (int)$p['id'];
    }

    // One short request per CO. A single request for the whole matrix left the model no room to answer.
    $rows = [];
    foreach ($cos as $co) {
        $coCode = strtoupper($co['co_code']);
        $prompt = "You are an accreditation expert for Outcome-Based Education (NBA style).\n"
            . "Task: find the Program Outcomes (PO) that this ONE Course Outcome (CO) actually develops.\n"
            . "Work from the wording of this CO only. Do not write out your working; go straight to the answer.\n\n"
            . "Levels: 3 = the CO's main purpose is this PO; 2 = the CO clearly develops it; 1 = the CO touches it lightly.\n\n"
            . "Include a link when:\n"
            . "- the CO asks the student to design, build, configure or apply something (PO3, PO5 when tools or platforms are named);\n"
            . "- the CO asks for analysis of data, cost, risk or a problem (PO2);\n"
            . "- the CO asks for investigation or comparison by experiment or benchmarking (PO4);\n"
            . "- the CO involves a decision about money, budget, cost, value, or running a project or service (PO11);\n"
            . "- the CO involves regulation, data protection, accountability or professional responsibility (PO6, PO8);\n"
            . "- the CO involves a team, group roles or collaboration (PO9);\n"
            . "- the CO requires documenting, reporting, or defining metrics or policies that others must read (PO10);\n"
            . "- the CO requires keeping up with fast-changing technology or new models (PO12).\n\n"
            . "Avoid:\n"
            . "- linking a PO only because the subject is loosely related;\n"
            . "- PO5 for a CO that does not name tools, platforms or techniques to apply;\n"
            . "- PO6 or PO8 for a purely technical CO;\n"
            . "- PO9 unless teams or collaboration are in the CO's wording;\n"
            . "- more than three level-3 links for this CO;\n"
            . "- duplicate CO-PO pairs.\n\n"
            . "Output: return ONLY a JSON array, starting with '[' and ending with ']', with no text before or after. Each item is shaped like:\n"
            . '{"co":"' . $coCode . '","po":"PO2","level":3,"reason":"one short sentence"}' . "\n\n"
            . "Course Outcome:\n{$coCode}: {$co['description']}\n\nProgram Outcomes:\n{$poLines}\n";

        $items = ai_parse_json_array(ai_call_llm($prompt));
        foreach ($items as $item) {
            $po = strtoupper(trim((string)($item['po'] ?? '')));
            if (!isset($poIds[$po])) {
                continue;
            }
            $level = max(1, min(3, (int)($item['level'] ?? 0)));
            $rows[(int)$co['id'] . '-' . $poIds[$po]] = [
                'co_id' => (int)$co['id'],
                'po_id' => $poIds[$po],
                'level' => $level,
                'reason' => mb_substr(trim((string)($item['reason'] ?? 'Suggested by the AI')), 0, 500),
            ];
        }
    }
    return array_values($rows);
}

/** Pulls the JSON array out of a model reply, ignoring any text around it. */
function ai_parse_json_array(string $text): array
{
    $start = strpos($text, '[');
    $end = strrpos($text, ']');
    if ($start === false || $end === false || $end < $start) {
        throw new RuntimeException('the AI reply did not contain a JSON array');
    }
    $items = json_decode(substr($text, $start, $end - $start + 1), true);
    if (!is_array($items)) {
        throw new RuntimeException('the AI reply JSON could not be parsed');
    }
    return $items;
}

/**
 * Calls DeepSeek's OpenAI-compatible chat endpoint: POST {base_url}/chat/completions.
 */
function ai_call_llm(string $prompt, ?string $apiKey = null, ?string $model = null): string
{
    $apiKey ??= ai_api_key();
    $model ??= ai_model();
    $payload = json_encode([
        'model' => $model,
        'messages' => [
            ['role' => 'system', 'content' => 'You are an accreditation expert. Answer exactly in the format requested.'],
            ['role' => 'user', 'content' => $prompt],
        ],
        'max_tokens' => 4096,
        'temperature' => 0.2,
        'stream' => false,
    ], JSON_THROW_ON_ERROR);

    $json = ai_http_json('POST', cfg()['ai']['base_url'] . '/chat/completions', $apiKey, $payload);
    $text = $json['choices'][0]['message']['content'] ?? '';
    if (!is_string($text) || trim($text) === '') {
        throw new RuntimeException('the AI returned an empty reply');
    }
    return $text;
}

/** Returns the model ids this key can use, from GET {base_url}/models. */
function ai_list_models(?string $apiKey = null): array
{
    $json = ai_http_json('GET', cfg()['ai']['base_url'] . '/models', $apiKey ?? ai_api_key(), null);
    $ids = [];
    foreach ($json['data'] ?? [] as $m) {
        if (!empty($m['id']) && is_string($m['id'])) {
            $ids[] = $m['id'];
        }
    }
    sort($ids);
    return $ids;
}

function ai_http_json(string $method, string $url, string $apiKey, ?string $body): array
{
    if ($apiKey === '') {
        throw new RuntimeException('no API key is set');
    }
    $ch = curl_init($url);
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 90,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey,
        ],
    ];
    if ($method === 'POST') {
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = $body;
    }
    curl_setopt_array($ch, $options);
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        throw new RuntimeException('network error: ' . $error);
    }
    $json = json_decode((string)$raw, true);
    if ($status !== 200) {
        $message = $json['error']['message'] ?? 'unknown error';
        throw new RuntimeException('HTTP ' . $status . ': ' . $message);
    }
    return is_array($json) ? $json : [];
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
