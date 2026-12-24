<?php
require __DIR__ . '/dictionary.php';
if (PHP_SAPI !== 'cli' || $argc < 3) exit(1);
$version = $argv[1];
$groups = [];
$skipped = 0;
foreach (array_slice($argv, 2) as $file) {
    $name = pathinfo($file, PATHINFO_FILENAME);
    $handle = fopen($file, 'rb');
    $columns = fgetcsv($handle, 0, ',', '"', '');
    if (array_slice($columns, -2) !== ['darija_ar','eng']) {
        throw new RuntimeException("Unexpected columns in $name: " . implode(',', $columns));
    }
    while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
        if (count($row) !== count($columns)) {
            $skipped++;
            continue;
        }
        $english = trim(array_pop($row));
        $arabic = trim(array_pop($row));
        $forms = array_filter(array_map('trim', $row), fn($form) => $form !== '');
        if (!$forms || !preg_match('/\p{Arabic}/u', $arabic) || !preg_match('/[a-z]/i', $english)) {
            $skipped++;
            continue;
        }
        $key = searchKey($arabic) . '|' . searchKey($english);
        $groups[$key] ??= ['arabic'=>$arabic, 'english'=>$english, 'forms'=>[], 'files'=>[]];
        $groups[$key]['forms'] = array_unique(array_merge($groups[$key]['forms'], $forms));
        $groups[$key]['files'][$name] = true;
    }
    fclose($handle);
}
$db = database();
$db->exec('BEGIN IMMEDIATE');
try {
    $db->exec('CREATE TABLE IF NOT EXISTS doda_imports (
        original_key TEXT PRIMARY KEY, entry_id INTEGER REFERENCES entries(id) ON DELETE CASCADE,
        version TEXT NOT NULL, files TEXT NOT NULL)');
    $known = $db->query('SELECT original_key FROM doda_imports')->fetchAll(PDO::FETCH_COLUMN);
    $existing = array_fill_keys($known, true);
    foreach ($db->query('SELECT arabic, english FROM entries') as $row) {
        $existing[searchKey($row['arabic']) . '|' . searchKey($row['english'])] = true;
    }
    $insert = $db->prepare('INSERT INTO entries (arabic, latin, english, msa, grammar, source, darija_ipa, ipa_generated)
                            VALUES (:arabic,:latin,:english,:msa,:grammar,:source,:darija_ipa,1)');
    $record = $db->prepare('INSERT INTO doda_imports VALUES (?, ?, ?, ?)');
    $added = 0;
    $variants = 0;
    $parts = ['nouns'=>'Noun','verbs'=>'Verb','adjectives'=>'Adjective','adverbs'=>'Adverb',
              'prepositions'=>'Preposition','pronouns'=>'Pronoun'];
    foreach ($groups as $key => $group) {
        if (isset($existing[$key])) continue;
        $forms = $group['forms'];
        $files = implode(', ', array_keys($group['files']));
        $entry = [
            'arabic'=>$group['arabic'], 'latin'=>array_shift($forms),
            'english'=>$group['english'], 'msa'=>'',
            'grammar'=>implode(' / ', array_intersect_key($parts, $group['files'])),
            'source'=>'DODa · ' . $files . ' · CC BY-NC 4.0'
        ];
        $entry['darija_ipa'] = estimateIpa($entry['latin'], $entry['arabic'], $forms);
        $insert->execute($entry);
        $id = (int)$db->lastInsertId();
        indexTerms($db, $id, $entry, $forms);
        $record->execute([$key, $id, $version, $files]);
        $added++;
        $variants += count($forms);
    }
    $db->exec('COMMIT');
} catch (Throwable $error) {
    $db->exec('ROLLBACK');
    throw $error;
}
echo "Added $added entries, $variants alternatives. Skipped $skipped incomplete or malformed rows.\n";
echo 'Total entries: ' . $db->query('SELECT count(*) FROM entries')->fetchColumn() . "\n";
