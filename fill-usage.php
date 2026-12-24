<?php
// Apply the local candidates once. Never replace a definition or example typed in the editor.
require __DIR__ . '/dictionary.php';
$rows = json_decode(file_get_contents(__DIR__ . '/database/msa/usage.json'), true, 512, JSON_THROW_ON_ERROR);
$fields = ['definition_en','definition_msa','definition_ary','translation','example_msa','example'];
$assignments = [];
$missing = [];
foreach ($fields as $field) {
    $assignments[] = "$field = CASE WHEN trim($field)='' THEN :$field ELSE $field END";
    $missing[] = "trim($field)=''";
}
$db = database();
$db->exec('BEGIN IMMEDIATE');
try {
    $save = $db->prepare('UPDATE entries SET ' . implode(', ', $assignments) . ",
        usage_flags=:flags, doda_line=:line, revision=revision+1, reviewed=0, updated_at=CURRENT_TIMESTAMP
        WHERE id=:id AND revision=:revision AND english=:english AND arabic=:arabic AND (" .
        implode(' OR ', $missing) . ')');
    $fix = $db->prepare("UPDATE entries SET msa=?, msa_ipa=?, msa_method='glossary'
        WHERE id=? AND msa_method<>'' AND msa=?");
    $index = $db->prepare("UPDATE terms SET spelling=?, normalized=? WHERE entry_id=? AND kind='msa'");
    $changed = 0;
    $corrected = 0;
    foreach ($rows as $row) {
        $values = [];
        foreach ($fields as $field) {
            $text = trim($row['fields'][$field]);
            $english = in_array($field, ['definition_en','translation'], true);
            if (!preg_match($english ? '/[a-z]/i' : '/\p{Arabic}/u', $text)) {
                throw new RuntimeException("Invalid $field on entry " . $row['id']);
            }
            $values[$field] = $text;
        }
        $save->execute($values + [
            'id'=>$row['id'], 'revision'=>$row['revision'], 'arabic'=>$row['arabic'],
            'english'=>$row['english'], 'flags'=>implode(', ', $row['flags']), 'line'=>$row['line']
        ]);
        if (!$save->rowCount()) continue;
        $changed++;
        if ($row['fixed']) {
            $fix->execute([$row['fixed'], $row['ipa'], $row['id'], $row['original_msa']]);
            if ($fix->rowCount()) {
                $index->execute([$row['fixed'], searchKey($row['fixed']), $row['id']]);
                $corrected++;
            }
        }
    }
    $db->exec('COMMIT');
    echo "Filled $changed entries. Updated $corrected MSA readings.\n";
} catch (Throwable $error) {
    $db->exec('ROLLBACK');
    throw $error;
}
