<?php
require __DIR__ . '/../dictionary.php';
require __DIR__ . '/../layout.php';
if (!localEditor()) {
    http_response_code(403);
    exit('Local access only.');
}
session_name('darija_editor');
session_start(['cookie_httponly'=>true, 'cookie_samesite'=>'Strict']);
$_SESSION['token'] ??= bin2hex(random_bytes(32));
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?? 0;
$entry = [];
if (!$id && is_string($_GET['family'] ?? null) && is_string($_GET['form'] ?? null)) {
    $family = wordFamilies(false)[$_GET['family']] ?? [];
    foreach ($family['forms'] ?? [] as $form) {
        if (!isset($form['id']) && $form['arabic'] === $_GET['form']) {
            $entry = $form;
            break;
        }
    }
}
if (isset($_GET['id'])) {
    $load = database()->prepare(ENTRY_SELECT . ' WHERE e.id=?');
    $load->execute([$id]);
    $entry = $load->fetch();
    if (!$entry) {
        http_response_code(404);
        exit('Entry unavailable.');
    }
}
$groups = [
    'Word and meaning' => [
        'arabic'=>'Darija · Arabic script', 'latin'=>'Darija · Latin script',
        'msa'=>'Modern Standard Arabic', 'english'=>'English meaning',
        'spellings'=>'Other spellings, separated by commas', 'grammar'=>'Grammar or part of speech'
    ],
    'Pronunciation' => ['darija_ipa'=>'Darija IPA', 'msa_ipa'=>'Standard Arabic IPA'],
    'Definitions' => ['definition_ary'=>'Darija definition', 'definition_msa'=>'Standard Arabic definition',
                      'definition_en'=>'English definition'],
    'Example sentence' => ['example'=>'Darija example', 'example_msa'=>'Standard Arabic example',
                           'translation'=>'English translation'],
    'Source and review' => ['source'=>'Source or contributor', 'region'=>'Region or city']
];
$requiredFields = ['arabic','latin','english'];
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['token'] ?? null) || !hash_equals($_SESSION['token'], $_POST['token'])) {
        http_response_code(403);
        exit('Session expired. Reload the editor.');
    }
    $original = $entry;
    $entry = [];
    foreach ($groups as $fields) {
        foreach ($fields as $field => $label) {
            $value = is_string($_POST[$field] ?? null) ? trim($_POST[$field]) : '';
            if (in_array($field, $requiredFields) && searchKey($value) === '') {
                $error = 'Fill in all three required fields.';
            }
            $entry[$field] = str_ends_with($field, '_ipa') ? trim($value, '/ ') : $value;
        }
    }
    $entry['reviewed'] = isset($_POST['reviewed']) ? 1 : 0;
    $entry['msa_method'] = $original['msa_method'] ?? '';
    if ($entry['msa_method'] && $entry['msa'] !== $original['msa'] && $entry['msa_ipa'] === $original['msa_ipa']) {
        $entry['msa_ipa'] = '';
    }
    if ($entry['msa_method'] && $entry['msa'] !== $original['msa']) {
        $entry['msa_method'] = '';
    }
    $entry['ipa_generated'] = 0;
    if (!empty($original['ipa_generated']) && $entry['darija_ipa'] === $original['darija_ipa']) {
        $entry['ipa_generated'] = 1;
        if ($entry['latin'] !== $original['latin'] || $entry['arabic'] !== $original['arabic']) {
            $entry['darija_ipa'] = estimateIpa($entry['latin'], $entry['arabic']);
        }
    }
    $entry['revision'] = (int)($_POST['revision'] ?? 0);
    if (!$error) {
        $data = $entry;
        unset($data['spellings'], $data['revision']);
        $variants = preg_split('/\s*[,،]\s*/u', $entry['spellings'], -1, PREG_SPLIT_NO_EMPTY);
        try {
            $id = saveEntry($data, array_unique($variants), $id, $entry['revision']);
            header("Location: admin.php?id=$id&saved=1", true, 303);
            exit;
        } catch (DomainException $exception) {
            $error = $exception->getMessage();
        } catch (PDOException $exception) {
            $error = str_contains($exception->getMessage(), 'UNIQUE constraint')
                ? 'This entry already exists. Find it in the dictionary to edit it.'
                : 'Could not save the entry. Check database access and try again.';
        }
    }
}
$back = $id ? './?q=' . rawurlencode($entry['latin']) : './';
pageHeader('Word editor', 'editor');
?>
<main class="editor wrap" id="content">
<a class="back" href="<?= $back ?>"><?= icon('arrow-left') ?> Back to dictionary</a>
<h1><?= $id ? 'Edit word' : 'Add a word' ?></h1>
<?php if ($error): ?>
<p role="alert"><?= escape($error) ?></p>
<?php elseif ($id && isset($_GET['saved'])): ?>
<p role="status">Saved. <a href="./?q=<?= rawurlencode($entry['latin']) ?>">View in dictionary</a> · <a href="admin.php">Add another word</a></p>
<?php endif ?>
<p>Fields marked * are required. Save each distinct meaning as a separate entry.</p>
<form method="post" action="admin.php<?= $id ? '?id='.$id : '' ?>">
<input type="hidden" name="token" value="<?= $_SESSION['token'] ?>">
<input type="hidden" name="revision" value="<?= $entry['revision'] ?? 0 ?>">
<?php foreach ($groups as $heading => $fields): ?>
<section class="field-group">
<h2><?= escape($heading) ?></h2>
<div class="fields">
<?php foreach ($fields as $field => $label):
    $required = in_array($field, $requiredFields);
    $rtl = in_array($field, ['arabic','msa','example','example_msa','definition_ary','definition_msa']);
?>
<label class="<?= in_array($field, ['definition_en','translation']) ? 'wide' : '' ?>"><?= escape($label) ?><?= $required ? ' *' : '' ?>
<?php if (str_starts_with($field, 'definition_') || in_array($field, ['example','example_msa','translation'])): ?>
<textarea rows="3" name="<?= $field ?>" dir="<?= $rtl ? 'rtl' : 'auto' ?>"><?= escape($entry[$field] ?? '') ?></textarea>
<?php else: ?>
<input name="<?= $field ?>" dir="<?= $rtl ? 'rtl' : 'auto' ?>" value="<?= escape($entry[$field] ?? '') ?>" <?= $required ? 'required' : '' ?>>
<?php endif ?>
</label>
<?php endforeach ?>
<?php if (isset($fields['source'])): ?>
<label class="wide checkbox"><input type="checkbox" name="reviewed" <?= !empty($entry['reviewed']) ? 'checked' : '' ?>> Reviewed by a speaker</label>
<?php endif ?>
</div>
</section>
<?php endforeach ?>
<footer><a href="<?= $back ?>">Cancel</a><button class="button"><?= icon('check') ?><?= $id ? 'Save changes' : 'Save word' ?></button></footer>
</form>
</main></body></html>
