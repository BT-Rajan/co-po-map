<?php
require __DIR__ . '/includes/common.php';
require __DIR__ . '/includes/ai.php';

$user = require_admin();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $newKey = trim((string)($_POST['api_key'] ?? ''));
    $model = trim((string)($_POST['model'] ?? ''));
    $modelValid = $model !== '' && preg_match('/^[A-Za-z0-9._-]{3,64}$/', $model) === 1;

    if ($action === 'save') {
        if ($model !== '' && !$modelValid) {
            flash('error', 'Model names may only contain letters, digits, dots, dashes and underscores.');
            redirect('admin_settings.php');
        }
        if ($newKey !== '' && (!str_starts_with($newKey, 'sk-') || strlen($newKey) < 20)) {
            flash('error', 'That does not look like a DeepSeek API key (it should start with sk-).');
            redirect('admin_settings.php');
        }
        if ($modelValid) {
            setting_set(AI_MODEL_SETTING, $model);
        }
        if ($newKey !== '') {
            setting_set(AI_KEY_SETTING, encrypt_secret($newKey));
        }
        flash('success', 'Settings saved. Model: ' . ai_model() . ($newKey !== '' ? '. API key saved (encrypted).' : '.'));
    }

    if ($action === 'models') {
        $key = $newKey !== '' ? $newKey : ai_api_key();
        try {
            $_SESSION['model_list'] = ai_list_models($key);
            flash('success', 'Loaded ' . count($_SESSION['model_list']) . ' models for this key. Pick one from the Model box.');
        } catch (Throwable $e) {
            flash('error', 'Could not load models: ' . $e->getMessage());
        }
    }

    if ($action === 'test') {
        $key = $newKey !== '' ? $newKey : ai_api_key();
        $useModel = $modelValid ? $model : ai_model();
        if ($key === '') {
            flash('error', 'Enter a key to test, or save one first.');
        } else {
            try {
                $reply = trim(ai_call_llm('Reply with the single word OK.', $key, $useModel));
                flash('success', 'Connection works with ' . $useModel . '. Reply: "' . mb_substr($reply, 0, 60) . '"');
            } catch (Throwable $e) {
                flash('error', 'Connection failed: ' . $e->getMessage());
            }
        }
    }

    if ($action === 'clear') {
        setting_set(AI_KEY_SETTING, null);
        flash('success', 'Saved API key removed. The offline engine will be used.');
    }

    redirect('admin_settings.php');
}

$source = ai_key_source();
$savedBlob = setting_get(AI_KEY_SETTING);
$savedPlain = $savedBlob !== null ? decrypt_secret($savedBlob) : null;
$currentModel = ai_model();
$modelList = $_SESSION['model_list'] ?? [];
unset($_SESSION['model_list']);

render_header('AI Settings', $user);
?>
<h1>AI settings</h1>

<div class="card">
    <h2>DeepSeek API</h2>
    <p>
        Status:
        <?php if ($source === 'environment'): ?>
            <span class="badge ok">active</span> from the <code>DEEPSEEK_API_KEY</code> environment variable
            (this overrides the key saved below).
        <?php elseif ($source === 'saved'): ?>
            <span class="badge ok">active</span> saved in the app
            <?= $savedPlain ? '(ends in ••••' . e(substr($savedPlain, -4)) . ')' : '' ?>
        <?php else: ?>
            <span class="badge warn">not set</span> CO-PO mapping uses the offline keyword engine.
        <?php endif; ?>
    </p>
    <p class="muted">Model in use: <strong><?= e($currentModel) ?></strong>.
        The key is encrypted before it is stored, and it is never shown in full after saving.</p>

    <form method="post" style="display:grid; gap:14px; max-width:560px">
        <?= csrf_field() ?>
        <label>DeepSeek API key
            <input type="password" name="api_key" autocomplete="off" placeholder="sk-… (leave blank to keep the saved key)">
        </label>
        <label>Model
            <input name="model" value="<?= e($currentModel) ?>" list="model-options" maxlength="64">
            <datalist id="model-options">
                <?php foreach ($modelList as $m): ?>
                    <option value="<?= e($m) ?>"></option>
                <?php endforeach; ?>
            </datalist>
        </label>
        <div class="toolbar">
            <button class="btn" type="submit" name="action" value="save">Save settings</button>
            <button class="btn secondary" type="submit" name="action" value="test">Test connection</button>
            <button class="btn secondary" type="submit" name="action" value="models">Load model list</button>
        </div>
    </form>

    <?php if ($modelList !== []): ?>
        <p class="muted" style="margin-top:12px">Models available to this key:
            <?= e(implode(', ', $modelList)) ?></p>
    <?php endif; ?>

    <?php if ($source === 'saved'): ?>
    <form method="post" onsubmit="return confirm('Remove the saved API key?');" style="margin-top:14px">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="clear">
        <button class="btn small danger" type="submit">Remove saved key</button>
    </form>
    <?php endif; ?>
</div>

<div class="card muted">
    Data use: each CO-PO mapping run sends the course outcome and program outcome text to DeepSeek
    (<?= e(cfg()['ai']['base_url']) ?>). Do not send confidential material unless your institution allows it.
</div>
<?php
render_footer();
