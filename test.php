<?php
putenv('DARIJA_DB=:memory:');
require __DIR__ . '/dictionary.php';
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
echo count($cases) . " checks passed\n";
