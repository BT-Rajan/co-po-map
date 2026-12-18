<?php
declare(strict_types=1);

/*
 * Persistent app settings and AI key handling.
 * The Claude API key is encrypted (AES-256-CBC) before it is stored in app_settings.
 * The encryption secret lives in storage/app.key, not in the database.
 */

const AI_KEY_SETTING = 'anthropic_api_key';
const AI_MODEL_SETTING = 'ai_model';
const AI_MODELS = ['claude-haiku-5-5', 'claude-sonnet-5-5', 'claude-opus-5-5', 'claude-fable-5-2'];

function setting_get(string $name): ?string
{
    $stmt = db()->prepare('SELECT value FROM app_settings WHERE name = ?');
    $stmt->execute([$name]);
    $value = $stmt->fetchColumn();
    return $value === false ? null : (string)$value;
}

function setting_set(string $name, ?string $value): void
{
    if ($value === null) {
        db()->prepare('DELETE FROM app_settings WHERE name = ?')->execute([$name]);
        return;
    }
    db()->prepare('INSERT INTO app_settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = ?')
        ->execute([$name, $value, $value]);
}

function secret_key(): string
{
    $dir = cfg()['storage_dir'];
    $path = $dir . '/app.key';
    if (!is_file($path)) {
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents($path, base64_encode(random_bytes(32)), LOCK_EX);
    }
    return base64_decode(trim((string)file_get_contents($path)), true) ?: '';
}

function encrypt_secret(string $plain): string
{
    $iv = random_bytes(16);
    $cipher = openssl_encrypt($plain, 'aes-256-cbc', secret_key(), OPENSSL_RAW_DATA, $iv);
    if ($cipher === false) {
        throw new RuntimeException('Could not encrypt the key.');
    }
    return base64_encode($iv . $cipher);
}

function decrypt_secret(string $blob): ?string
{
    $raw = base64_decode($blob, true);
    if ($raw === false || strlen($raw) <= 16) {
        return null;
    }
    $plain = openssl_decrypt(substr($raw, 16), 'aes-256-cbc', secret_key(), OPENSSL_RAW_DATA, substr($raw, 0, 16));
    return $plain === false ? null : $plain;
}

/** Environment variable wins over the key saved by the admin. */
function ai_api_key(): string
{
    $env = cfg()['ai']['api_key'];
    if ($env !== '') {
        return $env;
    }
    $blob = setting_get(AI_KEY_SETTING);
    return $blob === null ? '' : (decrypt_secret($blob) ?? '');
}

/** Where the active key comes from: 'environment', 'saved' or 'none'. */
function ai_key_source(): string
{
    if (cfg()['ai']['api_key'] !== '') {
        return 'environment';
    }
    return setting_get(AI_KEY_SETTING) !== null ? 'saved' : 'none';
}

function ai_model(): string
{
    $saved = setting_get(AI_MODEL_SETTING);
    return ($saved !== null && in_array($saved, AI_MODELS, true)) ? $saved : cfg()['ai']['model'];
}

function course_files_dir(): string
{
    $dir = cfg()['storage_dir'] . '/course_files';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    return $dir;
}
