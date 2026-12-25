<?php
const AUDIO_LABELS = ['english'=>'English', 'arabic'=>'Moroccan Darija', 'msa'=>'Standard Arabic'];
const EXAMPLE_COLUMNS = ['translation'=>'english', 'example'=>'arabic', 'example_msa'=>'msa'];

function pilotClips(): array
{
    static $clips;
    if ($clips === null) {
        $path = __DIR__ . '/public/audio/pilot.json';
        $clips = is_file($path) ? json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) : [];
    }
    return $clips;
}

// The old F1 Darija clips are retained only for the original comparison page.
function recordingPath(array $entry, string $field, bool $original = false): ?string
{
    if (isset(EXAMPLE_COLUMNS[$field])) {
        $text = $entry[$field] ?? '';
        if ($original || trim($text) === '') return null;
        $voice = $field === 'example' ? 'kore' : EXAMPLE_COLUMNS[$field];
        // Matches audio_examples.py. An edited sentence cannot play an old recording.
        $file = "audio/examples/$voice/" . substr(hash('sha256', $text), 0, 24) . '.mp3';
        return is_file(__DIR__ . '/public/' . $file) ? $file : null;
    }
    if (!isset(AUDIO_LABELS[$field]) || empty($entry[$field])) return null;
    $id = (int)$entry['id'];
    $clip = pilotClips()[$id] ?? null;
    $darija = $field === 'arabic';
    $voice = $darija && !$original ? 'kore' : $field;
    if ($clip && $clip[$field] === $entry[$field] &&
        (!$darija || $clip['latin'] === $entry['latin'])) {
        $file = "audio/$id-$voice.wav";
    } else {
        if ($original) return null;
        // Match audio_library.py exactly. Preserve vowel marks and distinct readings.
        $key = $entry[$field];
        if ($darija) $key .= "\n" . ($entry['darija_ipa'] ?? '') . "\n" . $entry['latin'];
        $file = "audio/$voice/" . substr(hash('sha256', $key), 0, 24) . '.wav';
    }
    return is_file(__DIR__ . '/public/' . $file) ? $file : null;
}

function audioButton(array $entry, string $field, bool $withWord = false, bool $original = false): string
{
    $src = recordingPath($entry, $field, $original);
    $language = EXAMPLE_COLUMNS[$field] ?? $field;
    $sentence = isset(EXAMPLE_COLUMNS[$field]);
    $voice = $language === 'arabic' && !$original ? 'Kore' : 'Supertonic F1';
    $label = AUDIO_LABELS[$language];
    $word = escape($entry[$field] ?? '');
    if ($word === '') return '';
    $name = $word;
    $text = '';
    if ($withWord) {
        $lang = ['english'=>'en', 'arabic'=>'ary', 'msa'=>'ar'][$language];
        $text = "<bdi lang=\"$lang\">$word</bdi>";
        if ($field === 'arabic') {
            $text .= '<span>' . escape($entry['latin']) . '</span>';
            $name .= ' ' . escape($entry['latin']);
        }
    }
    if (!$src) return $withWord ? '<span class="pending-clip">' . $text . ' · Audio pending</span>' : '';
    $action = $sentence ? ' example ' : ' pronunciation of ';
    return '<button type="button" class="hear" data-clip="' . $src . '" ' .
        'aria-label="Play ' . $label . $action . $name . ' with ' . $voice .
        '" title="' . $label . ' · ' . $voice . ' · Synthetic voice">' .
        icon('speaker') . icon('stop') . $text . '</button>';
}
