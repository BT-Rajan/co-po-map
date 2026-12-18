<?php
require __DIR__ . '/includes/common.php';
require __DIR__ . '/includes/ai.php';

$user = require_admin();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $model = in_array($_POST['model'] ?? '', AI_MODELS, true) ? (string)$_POST['model'] : ai_model();
    $newKey = trim((string)($_POST['api_key'] ?? ''));

    if ($action === 'save') {
        setting_set(AI_MODEL_SETTING, $model);
        if ($newKey !== '') {
            if (!str_starts_with($newKey, 'sk-ant-') || strlen($newKey) < 20) {
                flash('error', 'That does not look like an Anthropic API key (it should start with sk-ant-).');
                redirect('admin_settings.php');
            }
            setting_set(AI_KEY_SETTING, encrypt_secret($newKey));
            flash('success', 'API key saved (encrypted) and model set to ' . $model . '.');
        } else {
            flash('success', 'Model set to ' . $model . '.');
        }
    }

    if ($action === 'clear') {
        setting_set(AI_KEY_SETTING, null);
        flash('success', 'Saved API key removed. The offline engine will be used.');
    }

    if ($action === 'test') {
        $key = $newKey !== '' ? $newKey : ai_api_key();
        if ($key === '') {
            flash('error', 'Enter a key to test, or save one first.');
        } else {
            try {
                $reply = trim(ai_call_anthropic('Reply with the single word OK.', $key, $model));
                flash('success', 'Connection works. Claude replied: "' . mb_substr($reply, 0, 60) . '".');
            } catch (Throwable $e) {
                flash('error', 'Connection failed: ' . $e->getMessage());
            }
        }
    }

    redirect('admin_settings.php');
}

$source = ai_key_source();
$savedPlain = setting_get(AI_KEY_SETTING) !== null ? decrypt_secret(setting_get(AI_KEY_SETTING)) : null;
$currentModel = ai_model();

render_header('AI Settings', $user);
?>
<h1>AI settings</h1>

<div class="card">
    <h2>Claude API key</h2>
    <p>
        Status:
        <?php if ($source === 'environment'): ?>
            <span class="badge ok">active</span> from the <code>ANTHROPIC_API_KEY</code> environment variable
            (this overrides the key saved below).
        <?php elseif ($source === 'saved'): ?>
            <span class="badge ok">active</span> saved in the app
            <?= $savedPlain ? '(ends in ••••' . e(substr($savedPlain, -4)) . ')' : '' ?>
        <?php else: ?>
            <span class="badge warn">not set</span> AI mapping uses the offline keyword engine.
        <?php endif; ?>
    </p>
    <p class="muted">Model in use: <strong><?= e($currentModel) ?></strong>.
        The key is encrypted before it is stored, and it is never shown in full after saving.</p>

    <form method="post" class="form-row" style="flex-direction:column; align-items:stretch; max-width:560px">
        <?= csrf_field() ?>
        <label>Anthropic API key
            <input type="password" name="api_key" autocomplete="off" placeholder="sk-ant-… (leave blank to keep the saved key)">
        </label>
        <label>Model
            <select name="model">
                <?php foreach (AI_MODELS as $m): ?>
                    <option value="<?= e($m) ?>" <?= $m === $currentModel ? 'selected' : '' ?>><?= e($m) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="toolbar">
            <button class="btn" type="submit" name="action" value="save">Save settings</button>
            <button class="btn secondary" type="submit" name="action" value="test">Test connection</button>
        </div>
    </form>

    <?php if ($source === 'saved'): ?>
    <form method="post" onsubmit="return confirm('Remove the saved API key?');">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="clear">
        <button class="btn small danger" type="submit">Remove saved key</button>
    </form>
    <?php endif; ?>
</div>

<div class="card muted">
    Key usage: each CO-PO mapping run sends the course outcomes and program outcomes text to Anthropic.
    Do not upload confidential material unless your institution allows it.
</div>
<?php
render_footer();
