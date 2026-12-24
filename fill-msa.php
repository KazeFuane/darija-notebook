<?php
require __DIR__ . '/dictionary.php';
$file = __DIR__ . '/database/msa/candidates.json';
$rows = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
$db = database();
$db->exec('BEGIN IMMEDIATE');
try {
    $save = $db->prepare("UPDATE entries SET msa=?, msa_ipa=?, msa_method=?, reviewed=0,
        revision=revision+1, updated_at=CURRENT_TIMESTAMP
        WHERE id=? AND revision=? AND english=? AND arabic=? AND trim(msa)='' AND trim(msa_ipa)=''");
    $remove = $db->prepare("DELETE FROM terms WHERE entry_id=? AND kind='msa'");
    $add = $db->prepare("INSERT INTO terms VALUES (?, 'msa', ?, ?)");
    $count = 0;
    foreach ($rows as $r) {
        $key = searchKey($r['msa']);
        if (!preg_match('/[ء-ي]/u', $key) || trim($r['msa_ipa']) === '') {
            throw new RuntimeException('Invalid candidate for entry ' . $r['id']);
        }
        $save->execute([$r['msa'], $r['msa_ipa'], $r['method'], $r['id'],
                        $r['revision'], $r['english'], $r['arabic']]);
        if (!$save->rowCount()) continue;
        $remove->execute([$r['id']]);
        $add->execute([$r['id'], $r['msa'], $key]);
        $count++;
    }
    $db->exec('COMMIT');
    echo "Added $count MSA translations and pronunciations.\n";
} catch (Throwable $error) {
    $db->exec('ROLLBACK');
    throw $error;
}
