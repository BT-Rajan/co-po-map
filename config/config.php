<?php
// Central configuration. Values can be overridden with environment variables.
return [
    'app_name' => getenv('OBE_APP_NAME') ?: 'OBE Mapper',
    'db' => [
        'host' => getenv('OBE_DB_HOST') ?: '127.0.0.1',
        'port' => getenv('OBE_DB_PORT') ?: '3306',
        'name' => getenv('OBE_DB_NAME') ?: 'obe_app',
        'user' => getenv('OBE_DB_USER') ?: 'root',
        'pass' => getenv('OBE_DB_PASS') ?: '',
    ],
    'ai' => [
        // Leave empty to use the offline keyword engine instead of Claude.
        'api_key' => getenv('ANTHROPIC_API_KEY') ?: '',
        'model'   => getenv('OBE_AI_MODEL') ?: 'claude-haiku-5-5',
    ],
];
