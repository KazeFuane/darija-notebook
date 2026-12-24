<?php
// Broad DODa Arabizi estimates. Keep letter case for emphatic consonants.
function estimateIpa(string $latin, string $arabic, array $variants = []): string
{
    $exceptions = [
        'pc'=>'bisi', 'application'=>'aplikasjun', 'commission'=>'kumisjun',
        'race'=>'ras', 'carriere'=>'karjɛr', 'classe'=>'klas', 'couple'=>'kupl',
        'piscine'=>'pisin', 'automatic'=>'otomatik', 'cash'=>'kaʃ',
        'allah'=>'aɫɫah', '9ahwa'=>'qəhwa', '9hwa'=>'qəhwa',
    ];
    // Prefer an attested spelling with explicit schwas over a consonant skeleton.
    foreach ($variants as $variant) {
        if (str_contains($variant, 'e') && str_replace('e', '', $variant) === $latin) {
            $latin = $variant;
            break;
        }
    }
    $words = preg_split('/\s+/', trim($latin));
    $script = preg_split('/\s+/u', trim($arabic));
    $sounds = [];
    foreach ($words as $i => $word) {
        if (isset($exceptions[$word])) {
            $sounds[] = $exceptions[$word];
            continue;
        }
        $letters = count($script) === count($words) ? $script[$i] : '';
        foreach (['ض'=>['د','d'], 'ص'=>['س','s'], 'ط'=>['ت','t']] as $emphatic => [$plain, $latinLetter]) {
            if (str_contains($letters, $emphatic) && !str_contains($letters, $plain)) {
                $word = str_replace($latinLetter, strtoupper($latinLetter), $word);
            }
        }
        $word = preg_replace('/[^a-zA-Z2-9]/', '', $word);
        $tokens = [];
        preg_match_all('/tch|ch|sh|kh|gh|ou|aa|ii|uu|ci|ce|./', $word, $matches);
        $map = [
            '2'=>'ʔ','3'=>'ʕ','5'=>'x','7'=>'ħ','8'=>'h','9'=>'q',
            'ch'=>'ʃ','sh'=>'ʃ','tch'=>'tʃ','kh'=>'x','gh'=>'ɣ',
            'c'=>'k','ci'=>'si','ce'=>'sə','g'=>'ɡ','j'=>'ʒ','y'=>'j',
            'S'=>'sˤ','T'=>'tˤ','D'=>'dˤ','R'=>'rˤ','L'=>'l','B'=>'b',
            'ou'=>'u','aa'=>'aː','ii'=>'iː','uu'=>'uː','e'=>'ə',
        ];
        foreach ($matches[0] as $token) {
            $tokens[] = $map[$token] ?? $token;
        }
        // Approximate missing short vowels, keeping a doubled final consonant together.
        if (count($tokens) >= 2 && !preg_match('/[aeiou]/', $word)) {
            $position = count($tokens) - 1;
            if ($position > 1 && $tokens[$position] === $tokens[$position-1]) {
                $position--;
            }
            array_splice($tokens, $position, 0, ['ə']);
        }
        $sounds[] = implode('', $tokens);
    }
    return trim(implode(' ', $sounds));
}
