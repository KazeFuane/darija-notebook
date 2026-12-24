<?php
require __DIR__ . '/dictionary.php';
$db = database();
$db->exec('BEGIN IMMEDIATE');
try {
    $rows = $db->query(ENTRY_SELECT . " WHERE trim(e.darija_ipa) = ''")->fetchAll();
    $save = $db->prepare("UPDATE entries SET darija_ipa=?, ipa_generated=1,
        revision=revision+1, updated_at=CURRENT_TIMESTAMP WHERE id=?");
    foreach ($rows as $entry) {
        $ipa = estimateIpa($entry['latin'], $entry['arabic'], explode(', ', $entry['spellings'] ?? ''));
        if ($ipa === '' || preg_match('/[0-9A-Z]/', $ipa)) {
            throw new RuntimeException('Check entry ' . $entry['id']);
        }
        $save->execute([$ipa, $entry['id']]);
    }
    $db->exec('COMMIT');
    echo count($rows) . " missing Darija IPA readings filled.\n";
} catch (Throwable $error) {
    $db->exec('ROLLBACK');
    throw $error;
}
