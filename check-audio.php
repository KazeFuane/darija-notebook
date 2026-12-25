<?php
// Run from the command line against the populated, local dictionary.
require __DIR__ . '/dictionary.php';
require __DIR__ . '/audio.php';

$counts = array_fill_keys(array_keys(AUDIO_LABELS), 0);
$sentences = array_fill_keys(array_keys(EXAMPLE_COLUMNS), [0, 0]);
$unique = [];
$recordings = [];
$errors = [];
$total = 0;
$checkSentence = function (string $field, string $text, string $source) use (&$recordings, &$errors): bool {
    $path = recordingPath([$field => $text], $field);
    $voice = $field === 'example' ? 'kore' : EXAMPLE_COLUMNS[$field];
    if (!$path || !str_starts_with($path, "audio/examples/$voice/") ||
        filesize(__DIR__ . '/public/' . $path) < 1000) {
        $errors[] = "$source needs $field audio";
        return false;
    }
    $recordings[$path] = true;
    return true;
};
$rows = database()->query("SELECT id, english, arabic, latin, msa, darija_ipa, translation, example, example_msa FROM entries");
foreach ($rows as $entry) {
    $total++;
    foreach (EXAMPLE_COLUMNS as $field => $language) {
        $text = $entry[$field] ?? '';
        if (trim($text) === '') continue;
        $sentences[$field][1]++;
        if ($checkSentence($field, $text, "Entry {$entry['id']}")) $sentences[$field][0]++;
    }
    foreach (AUDIO_LABELS as $field => $label) {
        $path = recordingPath($entry, $field);
        $voice = $field === 'arabic' ? 'kore' : $field;
        if (!$path || (!str_starts_with($path, "audio/$voice/") && $path !== "audio/{$entry['id']}-$voice.wav")) {
            $errors[] = "Entry {$entry['id']} needs $voice audio";
            continue;
        }
        if (!isset($unique[$path])) {
            $file = __DIR__ . '/public/' . $path;
            $header = file_get_contents($file, false, null, 0, 44);
            if (strlen($header) < 44 || substr($header, 0, 4) !== 'RIFF' ||
                substr($header, 8, 4) !== 'WAVE' || unpack('V', substr($header, 4, 4))[1] + 8 !== filesize($file) ||
                filesize($file) < 10000) {
                $errors[] = "Invalid recording at $path";
                continue;
            }
            $unique[$path] = true;
        }
        $counts[$field]++;
    }
}
foreach (AUDIO_LABELS as $field => $label) {
    echo "$label {$counts[$field]}/$total\n";
}
echo count($unique) . " distinct recordings for " . array_sum($counts) . " entry pronunciations\n";
foreach ($sentences as $field => [$ready, $expected]) {
    echo AUDIO_LABELS[EXAMPLE_COLUMNS[$field]] . " examples $ready/$expected\n";
}
$lines = $ready = 0;
foreach (require __DIR__ . '/word-families.php' as $key => $family) {
    foreach ($family['pair'] ?? [] as [, $en, , $ar]) {
        $lines += 2;
        $ready += (int)$checkSentence('translation', $en, $key) + (int)$checkSentence('example', $ar, $key);
    }
}
echo "Family dialogue lines $ready/$lines\n";
echo count($recordings) . " distinct sentence recordings\n";
if ($errors || !$total) {
    foreach (array_slice($errors, 0, 8) as $error) fwrite(STDERR, "$error\n");
    exit(1);
}
