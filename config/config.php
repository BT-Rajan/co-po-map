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
        // Leave empty to use the offline keyword engine. DeepSeek uses an OpenAI-compatible API.
        'api_key'  => getenv('DEEPSEEK_API_KEY') ?: '',
        'base_url' => getenv('DEEPSEEK_BASE_URL') ?: 'https://api.deepseek.com',
        'model'    => getenv('OBE_AI_MODEL') ?: 'deepseek-v4-flash',
    ],
    // Uploaded PDFs and the encryption key file. Keep this outside the web root in production.
    'storage_dir' => getenv('OBE_STORAGE_DIR') ?: dirname(__DIR__) . '/storage',
];
