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
echo (count($cases) + count($suggestionCases)) . " checks passed\n";
