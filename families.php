<?php

// Keep the editor's individual entries intact. Only the reading view groups them.
function wordFamilies(bool $flagged): array
{
    $families = require __DIR__ . '/word-families.php';
    $names = [];
    foreach ($families as $family) {
        foreach ($family['forms'] as [$english]) $names[searchKey($english)] = true;
    }
    $marks = implode(',', array_fill(0, count($names), '?'));
    $load = database()->prepare(ENTRY_SELECT . " WHERE e.id IN
        (SELECT entry_id FROM terms WHERE kind='english' AND normalized IN ($marks))");
    $load->execute(array_keys($names));
    $entries = [];
    foreach ($load as $entry) {
        $entries[searchKey($entry['english'])][searchKey($entry['arabic'])][] = $entry;
    }
    $result = [];
    foreach ($families as $name => $family) {
        $rows = [];
        $saved = false;
        foreach ($family['forms'] as $form) {
            [$english, $arabic] = $form;
            $matches = $entries[searchKey($english)][searchKey($arabic)] ?? [];
            foreach ($matches as $entry) {
                if ($flagged && ($entry['reviewed'] || !$entry['usage_flags'])) continue;
                $rows[] = $entry + ['label'=>$form[2] ?? ''];
                $saved = true;
            }
            if (!$matches && !$flagged && isset($form[3])) {
                $rows[] = ['english'=>$english, 'arabic'=>$arabic, 'latin'=>$form[3], 'label'=>$form[2]];
            }
        }
        // Never inject unrelated families into a sample or custom dictionary.
        if (!$saved) continue;
        $family['forms'] = $rows;
        $family['family'] = $name;
        if ($flagged) unset($family['pair']);
        $result[$name] = $family;
    }
    return $result;
}

// Extra lookup keys for a base without its own entry and for teaching drafts.
function familyTerms(array $family): Generator
{
    foreach ([$family, ...$family['forms']] as $row) {
        if (isset($row['id'])) continue;
        foreach (['english','latin','arabic'] as $kind) {
            yield [$row[$kind], $kind, $row];
        }
    }
    foreach ($family['aliases'] ?? [] as $alias) {
        yield [$alias, preg_match('/\p{Arabic}/u', $alias) ? 'arabic' : 'variant', $family];
    }
}

function phraseKey(string $text): string
{
    $key = str_replace('’', "'", searchKey(preg_replace('/[.!?؟]+$/u', '', trim($text))));
    return strtr($key, ["he's "=>'he is ', "you're "=>'you are ', "it's "=>'it is ']);
}

function prepareFamilies(array $families, string $key, array &$priorities): array
{
    $groups = [];
    foreach ($families as $family) {
        $rank = -1;
        $exact = [];
        foreach ($family['forms'] as $row) {
            if (!isset($row['id'])) continue;
            $id = $row['id'];
            if (!isset($priorities[$id])) continue;
            $rank = max($rank, $priorities[$id]);
            if ($priorities[$id] === 2) $exact[] = $row['arabic'];
            unset($priorities[$id]);
        }
        if ($key !== '') {
            foreach (familyTerms($family) as [$term, , $row]) {
                $value = searchKey($term);
                if (!str_contains($value, $key)) continue;
                $rank = max($rank, $value === $key ? 2 : (int)str_starts_with($value, $key));
                if ($value === $key && !isset($row['family'])) $exact[] = $row['arabic'];
            }
            foreach ($family['pair'] ?? [] as [$arabic, $english, $latin, $sentence]) {
                if (in_array(phraseKey($key), array_map('phraseKey', [$english, $latin, $sentence]), true)) {
                    $rank = 2;
                    $exact[] = $arabic;
                }
            }
        }
        if ($rank < 0) continue;
        $family['expanded'] = $rank === 2;
        $family['exact'] = $exact;
        $anchor = min(array_column($family['forms'], 'id'));
        $groups[$anchor] = $family;
        $priorities[$anchor] = $rank;
    }
    return $groups;
}
