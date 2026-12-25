<?php
// A form is identified by its Arabic spelling AND sense, never by an import ID.
// Each row lists English, Arabic, an optional distinction and (only for gaps)
// a draft transliteration to show until a dictionary entry is available.
return [
    'turn' => [
        'english'=>'turn', 'latin'=>'nouba', 'arabic'=>'نوبة', 'stem'=>'noubt',
        'note'=>'Taking turns · Whose turn is it?',
        'aliases'=>['noba', 'نوبه'],
        'forms'=>[
            ['my turn', 'نوبتي'],
            ['your turn', 'نوبتك', 'singular'],
            ['his turn', 'نوبتو', '', 'noubto'],
            ['her turn', 'نوبتها', '', 'noubtha'],
            ['our turn', 'نوبتنا'],
            ['your turn', 'نوبتكوم', 'plural'],
            ['their turn', 'نوبتهوم'],
        ],
        'pair'=>[
            ['نوبتي', 'It’s my turn.', 'Daba noubti.', 'دابا نوبتي.'],
            ['نوبتك', 'It’s your turn.', 'Daba noubtek.', 'دابا نوبتك.'],
        ],
    ],
    'beside' => [
        'english'=>'beside', 'latin'=>'7da', 'arabic'=>'حدا', 'stem'=>'7da',
        'note'=>'Position · Beside whom?',
        'aliases'=>['hda', 'next to'],
        'forms'=>[
            ['beside', 'حدا', 'base'],
            ['beside me', 'حدايا'],
            ['beside you', 'حداك', 'singular'],
            ['beside him', 'حداه'],
            ['beside her', 'حداها'],
            ['beside us', 'حدانا'],
            ['beside you', 'حداكوم', 'plural', '7dakom'],
            ['beside them', 'حداهوم'],
        ],
        'pair'=>[
            ['حداك', 'He’s beside you.', 'Huwa 7dak.', 'هو حداك.'],
            ['حداه', 'You’re beside him.', 'Nta 7dah.', 'نتا حداه.'],
        ],
    ],
    'with' => [
        'english'=>'with', 'latin'=>'m3a', 'arabic'=>'معا', 'stem'=>'m3a',
        'note'=>'Company · With whom?',
        'forms'=>[
            ['with', 'معا', 'base'],
            ['with me', 'معايا'],
            ['with you', 'معاك', 'singular', 'm3ak'],
            ['with him', 'معاه'],
            ['with her', 'معاها'],
            ['with us', 'معانا'],
            ['with you', 'معاكوم', 'plural', 'm3akom'],
            ['with them', 'معاهوم'],
        ],
    ],
    'have' => [
        'english'=>'have', 'latin'=>'3nd', 'arabic'=>'عند', 'stem'=>'3nd',
        'note'=>'Possession · Who has it?',
        'forms'=>[
            ['I have', 'عندي'],
            ['you have', 'عندك', 'singular'],
            ['he has', 'عندو'],
            ['she has', 'عندها'],
            ['we have', 'عندنا'],
            ['you have', 'عندكوم', 'plural'],
            ['they have', 'عندهوم'],
        ],
    ],
    'in' => [
        'english'=>'in', 'latin'=>'f', 'arabic'=>'ف', 'stem'=>'fi',
        'note'=>'Location · In whom?',
        'forms'=>[
            ['in', 'ف', 'base'],
            ['in me', 'فيا'],
            ['in you', 'فيك', 'singular', 'fik'],
            ['in him', 'فيه'],
            ['in her', 'فيها'],
            ['in us', 'فينا'],
            ['in you', 'فيكوم', 'plural', 'fikom'],
            ['in them', 'فيهوم'],
        ],
    ],
];
