<?php
putenv('DARIJA_DB=:memory:');
require __DIR__ . '/suggestions.php';
$cases = [
    ['أين', [2]], ['اين', [2]], ['كَيْفَ', [1]], ['بيت', [6]],
    ['كِتَاب', [7]], ['ذَهَبَ', [8]], ['الان', [4]], ['كَثِيرًا', [5]],
    ['لماذا', [3]], ['دَار', [6]], ['HOUSE', [6]],
    ['كيفاش', [1]], [' KIFASH ', [1]], ['how', [1]], ['kifach', [1]],
    ['3lash', [3]], ['دار', [6]], ['book', [7]], ['bza', [5]],
    ['%', []], ["' OR 1=1 --", []], ['xyz', []], [' ', range(1, 8)]
];
foreach ($cases as [$query, $expected]) {
    if (array_column(lookup($query), 'id') !== $expected) {
        fwrite(STDERR, "Unexpected results for '$query'\n");
        exit(1);
    }
}
$suggestionCases = [
    [' A ', false, ['a lot', 'alach']], ['d', false, ['daba', 'dar']],
    ['ki', false, ['kifach']], ['3la', false, ['3lach']], ['bza', false, ['bzaf']],
    ['كِت', false, ['كتاب']], ['اين', false, ['أَيْنَ']],
    ['whree', true, ['where']], ['houze', true, ['house']],
    ['kifch', true, ['kifach']], ['ketba', true, ['ketab']], ['كتبا', true, ['كتاب']],
    ['hh', false, []], ['a*', false, []], [' ', false, []], ['xyz', false, []],
    ['ki', false, [], true], ['whree', false, [], true],
];
foreach ($suggestionCases as $case) {
    [$query, $correction, $words] = $case;
    $result = suggestions($query, $case[3] ?? false);
    if ($result['correction'] !== $correction || array_column($result['items'], 'word') !== $words) {
        fwrite(STDERR, "Unexpected suggestions for '$query'\n");
        exit(1);
    }
}
$checks = count($cases) + count($suggestionCases);
function checkFamily(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    $checks++;
}

// Deliberately place forms on different pages and use IDs unlike the import.
function addTestWord(string $english, string $latin, string $arabic, string $flags = '', array $variants = []): int
{
    return saveEntry(compact('english', 'latin', 'arabic') + ['msa'=>'', 'usage_flags'=>$flags], $variants, 0, 0);
}
$mine = addTestWord('my turn', 'noubti', 'نوبتي', 'wording', ['nobti']);
$verb = addTestWord('turn', 'Dar', 'دار');
for ($i = 0; $i < 13; $i++) addTestWord("other$i", "x$i", "س$i");
$yours = addTestWord('your turn', 'noubtek', 'نوبتك');
$plural = addTestWord('your turn', 'noubtkom', 'نوبتكوم', 'form');
$beside = addTestWord('beside', '7da', 'حدا');
$you = addTestWord('beside you', '7dak', 'حداك', 'wording');
$him = addTestWord('beside him', '7dah', 'حداه', 'sense');
$inside = addTestWord('in him', 'fih', 'فيه');
$otherSense = addTestWord('he can', 'fih', 'فيه');

foreach (['turn','nouba','نُوبَة','MY TURN','your turn','nobti','نوبتك','her turn','نوبتو'] as $key) {
    $family = lookup($key)[0];
    checkFamily($family['family'] === 'turn' && $family['expanded'], "Missing family for $key");
    checkFamily(array_column($family['forms'], 'id') === [$mine, $yours, $plural], "Incomplete tree for $key");
}
checkFamily(array_column(lookup('turn'), 'id') === [$verb], 'Unrelated turn sense was grouped');
checkFamily(array_column(lookup('your turn')[0]['forms'], 'label') === ['', 'singular', '', '', 'plural'], 'Number labels');
checkFamily(array_column(lookup('fih'), 'id') === [$otherSense], 'Homographs must stay separate');
checkFamily(suggestions('turn')['items'][0]['latin'] === 'nouba', 'Missing base suggestion');
checkFamily(suggestions('beside you')['items'][0]['latin'] === '7dak', 'Saved form should outrank a draft');
checkFamily(count(suggestions('beside')['items']) === 1, 'Duplicate suggestions for one family');
foreach (["he's beside you"=>'حداك', 'You’re beside him.'=>'حداه', 'هو حداك'=>'حداك', 'nta 7dah'=>'حداه'] as $q=>$target) {
    checkFamily(lookup($q)[0]['exact'] === [$target], "Wrong role for $q");
}
$review = lookup('turn', 1, $total, true);
checkFamily($total === 1 && array_column($review[0]['forms'], 'id') === [$mine, $plural], 'Review filter');
checkFamily(!isset($review[0]['pair']) && count($review[0]['forms']) === 2, 'Drafts leaked into review');
checkFamily(!lookup('her turn', 1, $total, true), 'Unsaved form in flagged search');
$first = lookup('', 1, $total);
$second = lookup('', 2);
checkFamily($total === count($first) + count($second) && count($first) === PAGE_SIZE, 'Pagination count');
checkFamily(array_column($first, 'family') === ['turn'] && !in_array('turn', array_column($second, 'family')), 'Split family');
$newId = addTestWord('his turn', 'noubto', 'نوبتو');
$updated = lookup('his turn')[0]['forms'];
checkFamily(count($updated) === 5 && $updated[2]['id'] === $newId, 'Saved form must replace the draft');
require __DIR__ . '/audio.php';
require __DIR__ . '/layout.php';
if (count(pilotClips()) !== 20) throw new RuntimeException('Incomplete voice pilot');
foreach (pilotClips() as $id => $recording) {
    $entry = ['id'=>$id] + $recording;
    foreach (array_keys(AUDIO_LABELS) as $field) {
        $voice = $field === 'arabic' ? 'kore' : $field;
        $file = "audio/$id-$voice.wav";
        $header = file_get_contents(__DIR__ . "/public/$file", false, null, 0, 44);
        if (substr($header, 0, 4) !== 'RIFF' || substr($header, 8, 4) !== 'WAVE' ||
            !str_contains(audioButton($entry, $field), $file)) {
            throw new RuntimeException("Missing or invalid recording for $file");
        }
        if (audioButton([$field=>'changed'] + $entry, $field) !== '') {
            throw new RuntimeException("Stale audio for $file");
        }
        $checks += 2;
    }
    $file = "audio/$id-arabic.wav";
    $path = __DIR__ . "/public/$file";
    if (!is_file($path) || filesize($path) < 12044 ||
        file_get_contents($path, false, null, 8, 4) !== 'WAVE' ||
        !str_contains(audioButton($entry, 'arabic', true, true), $file)) {
        throw new RuntimeException("Missing or invalid comparison recording for $file");
    }
    if (recordingPath(['latin'=>'changed'] + $entry, 'arabic') !== null ||
        recordingPath(['latin'=>'changed'] + $entry, 'arabic', true) !== null) {
        throw new RuntimeException("Stale Darija recording for $file");
    }
    $checks += 2;
}
$sample = lookup('how')[0];
foreach (EXAMPLE_COLUMNS as $field => $language) {
    $path = recordingPath($sample, $field);
    $voice = $field === 'example' ? 'kore' : $language;
    if (!$path || !str_starts_with($path, "audio/examples/$voice/") || !str_ends_with($path, '.mp3') ||
        !str_contains(audioButton($sample, $field), $path)) {
        throw new RuntimeException("Incorrect example recording for $field");
    }
    if (recordingPath([$field => 'Changed example.'] + $sample, $field) !== null ||
        audioButton([$field => ''], $field) !== '') {
        throw new RuntimeException("Stale example audio for $field");
    }
    $checks += 2;
}
echo "$checks checks passed\n";
