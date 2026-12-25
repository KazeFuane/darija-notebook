<?php
require_once __DIR__ . '/dictionary.php';

// Compare characters, not UTF-8 bytes. Adjacent transposed letters count as one typo.
function typoDistance(array $query, array $term, int $limit): int
{
    $width = count($query);
    $previous = range(0, $width);
    foreach ($term as $i => $letter) {
        $current = [$i + 1];
        for ($j = 1; $j <= $width; $j++) {
            $current[$j] = min(
                $previous[$j] + 1,
                $current[$j - 1] + 1,
                $previous[$j - 1] + (int)($letter !== $query[$j - 1])
            );
            if ($i && $j > 1 && $term[$i - 1] === $query[$j - 1] && $letter === $query[$j - 2]) {
                $current[$j] = min($current[$j], $beforePrevious[$j - 2] + 1);
            }
        }
        if (min($current) > $limit) return $limit + 1;
        $beforePrevious = $previous;
        $previous = $current;
    }
    return $previous[$width];
}

function uniqueSuggestions(iterable $rows, int $limit): array
{
    $items = [];
    $seen = [];
    foreach ($rows as $row) {
        if (isset($items[$row['id']]) || isset($seen[$row['normalized']])) continue;
        $seen[$row['normalized']] = true;
        $items[$row['id']] = [
            'word' => $row['spelling'],
            'kind' => $row['kind'],
            'english' => $row['english'],
            'latin' => $row['latin'],
            'arabic' => $row['arabic']
        ];
        if (count($items) === $limit) break;
    }
    return array_values($items);
}

// Stream the indexed matches and yield at most one suggestion per family
// through uniqueSuggestions. Exact bases take precedence over homonyms.
function familySuggestions(iterable $prefix, string $key, bool $flagged): Generator
{
    $familyIds = $bases = $drafts = $other = [];
    foreach (wordFamilies($flagged) as $name => $family) {
        foreach (array_column($family['forms'], 'id') as $id) $familyIds[$id] = $name;
        foreach (familyTerms($family) as [$spelling, $kind, $form]) {
            $normalized = searchKey($spelling);
            if (!str_starts_with($normalized, $key)) continue;
            $item = compact('spelling', 'kind', 'normalized') + ['id'=>$name] + $form;
            if (isset($form['family'])) {
                if ($normalized === $key) yield $item;
                else $bases[$name] ??= $item;
            } elseif ($normalized === $key) {
                $drafts[] = $item;
            } else {
                $other[] = $item;
            }
        }
    }
    foreach ($prefix as $row) {
        $row['id'] = $familyIds[$row['id']] ?? $row['id'];
        if ($row['normalized'] !== $key) {
            // The SQL cursor puts all exact saved forms ahead of prefixes.
            yield from $drafts;
            $drafts = [];
            $row = $bases[$row['id']] ?? $row;
        }
        yield $row;
    }
    yield from $drafts;
    yield from $bases;
    yield from $other;
}

function suggestions(string $query, bool $flagged = false): array
{
    $empty = ['correction'=>false, 'items'=>[]];
    $key = searchKey($query);
    if (strlen($key) > 160 || !preg_match('/[\p{L}\p{N}]/u', $key)) return $empty;
    $db = database();
    $select = 'SELECT e.id, e.english, e.latin, e.arabic, t.spelling, t.normalized, t.kind
               FROM terms t JOIN entries e ON e.id=t.entry_id WHERE ';
    if ($flagged) $select .= FLAGGED_ENTRIES . ' AND ';

    // Escape GLOB metacharacters so SQLite can use the normalized prefix index.
    $pattern = strtr($key, ['['=>'[[]', '*'=>'[*]', '?'=>'[?]']) . '*';
    $prefix = $db->prepare($select . "t.normalized GLOB :pattern
        ORDER BY t.normalized = :key DESC, t.kind = 'variant',
                 instr(t.normalized, ' ') > 0, t.normalized GLOB '*[0-9]*', t.normalized, e.id");
    $prefix->execute(['pattern'=>$pattern,'key'=>$key]);
    $items = uniqueSuggestions(familySuggestions($prefix, $key, $flagged), 6);
    if ($items) return ['correction'=>false,'items'=>$items];

    $letters = preg_split('//u', $key, -1, PREG_SPLIT_NO_EMPTY);
    $length = count($letters);
    if ($length < 3 || $length > 40) return $empty;
    $limit = $length >= 6 ? 2 : 1;
    $candidates = $db->prepare($select . 'length(t.normalized) BETWEEN ? AND ?');
    $candidates->bindValue(1, $length - $limit, PDO::PARAM_INT);
    $candidates->bindValue(2, $length + $limit, PDO::PARAM_INT);
    $candidates->execute();
    $ranked = [];
    foreach ($candidates as $row) {
        $term = preg_split('//u', $row['normalized'], -1, PREG_SPLIT_NO_EMPTY);
        $distance = typoDistance($letters, $term, $limit);
        if ($distance > $limit) continue;
        $common = 0;
        while (isset($term[$common], $letters[$common]) && $term[$common] === $letters[$common]) {
            $common++;
        }
        $sameEnd = end($term) === $letters[$length - 1];
        $row['rank'] = [$distance, -($common + (int)$sameEnd), abs(count($term) - $length),
                        $row['kind'] === 'variant', $row['id']];
        $ranked[] = $row;
    }
    usort($ranked, fn($a,$b) => $a['rank'] <=> $b['rank']);
    if ($ranked) {
        $best = $ranked[0]['rank'][0];
        $ranked = array_filter($ranked, fn($row) => $row['rank'][0] === $best);
    }
    return ['correction'=>(bool)$ranked, 'items'=>uniqueSuggestions($ranked, 3)];
}
