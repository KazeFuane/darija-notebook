<?php
require __DIR__ . '/../dictionary.php';
require __DIR__ . '/../layout.php';
require __DIR__ . '/../audio.php';

$voices = isset($_GET['voices']);
$examples = !$voices && isset($_GET['examples']);
$query = !$voices && is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$page = $voices ? 1 : max(1, min(10000000, (int)($_GET['page'] ?? 1)));
$base = $examples ? 'listen.php?examples=1' : 'listen.php';
$search = $query !== '' ? 'q=' . rawurlencode($query) : '';
$link = $base . ($examples ? '&amp;' : '?') . ($search ? $search . '&amp;' : '') . 'page=';
$offset = ($page - 1) * PAGE_SIZE;
$pilot = pilotClips();
// Every saved form has its own track, including members of a word family.
if ($voices) {
    $ids = array_keys($pilot);
} else {
    $key = searchKey($query);
    $rank = $query !== '' && $key === '' ? [] : matchingPriorities($key);
    if ($examples) {
        $available = database()->query("SELECT id FROM entries WHERE trim(translation)<>'' OR trim(example)<>'' OR trim(example_msa)<>''");
        $rank = array_intersect_key($rank, array_flip($available->fetchAll(PDO::FETCH_COLUMN)));
    }
    ksort($rank, SORT_NUMERIC);
    arsort($rank, SORT_NUMERIC);
    if ($query === '') {
        $rank = array_intersect_key($pilot, $rank) + $rank;
    }
    $ids = array_keys($rank);
}
$total = count($ids);
$pages = (int)ceil($total / PAGE_SIZE);
$rows = [];
$find = database()->prepare('SELECT id, english, latin, arabic, msa, darija_ipa, translation, example, example_msa FROM entries WHERE id=?');
foreach (array_slice($ids, $offset, PAGE_SIZE) as $id) {
    $find->execute([$id]);
    $entry = $find->fetch();
    if ($entry && (!$voices || !array_diff_assoc($pilot[$id], $entry))) $rows[] = $entry;
}
pageHeader('Listen', 'listen');
?>
<main id="content" class="wrap listening<?= $voices ? ' voice-comparison' : ($examples ? ' sentence-library' : '') ?>">
    <div class="listen-intro">
        <p class="eyebrow"><?= $voices ? 'Voice comparison' : 'Pronunciation library' ?> · <?= number_format($voices ? count($rows) : $total) ?> <?= $total === 1 ? 'entry' : 'entries' ?></p>
        <?php if ($voices): ?>
        <h1>Darija <em>voices</em></h1>
        <p>Compare plays the original voice first, then Kore. Tap either pronunciation to hear it again.</p>
        <p class="voice-note">Both voices are synthetic. Kore was fine-tuned on 8,400 Moroccan Darija examples. Listen for the vowels and consonants in words like <bdi>kifach</bdi> and <bdi>jouj</bdi>.</p>
        <?php else: ?>
        <h1><?= $examples ? 'Example <em>sentences</em>' : 'Listen <em>&amp; compare</em>' ?></h1>
        <p><?= $examples ? 'Search for a word and tap a sentence to hear it.' : 'Tap a word to hear it.' ?> Compare plays English, Darija and Standard Arabic in order.</p>
        <p class="voice-note">Kore reads Moroccan Darija. Supertonic F1 reads English and Standard Arabic. Both voices are synthetic.</p>
        <?php endif ?>
        <nav class="listen-tabs" aria-label="Listening modes">
            <a href="listen.php<?= $search ? '?' . $search : '' ?>" <?= !$voices && !$examples ? 'aria-current="page"' : '' ?>>Words</a>
            <a href="listen.php?examples=1<?= $search ? '&amp;' . $search : '' ?>" <?= $examples ? 'aria-current="page"' : '' ?>>Examples</a>
            <a href="listen.php?voices=1" <?= $voices ? 'aria-current="page"' : '' ?>>Darija voices</a>
        </nav>
        <?php if (!$voices): ?>
        <div class="listen-search">
            <?php searchForm($query, false, $examples) ?>
            <?php if ($query !== ''): ?><a href="<?= $base ?>">Clear search</a><?php endif ?>
        </div>
        <?php endif ?>
    </div>
    <?php if ($rows): ?>
    <div class="listen-controls">
        <button type="button" class="button" id="play-all"><?= icon('speaker') ?><span><?= $pages > 1 ? 'Play page' : 'Play all' ?></span></button>
        <span id="progress" role="status"></span>
        <label>Speed <select id="speed" aria-label="Playback speed">
            <option value="0.75">0.75×</option>
            <option value="1" selected>1×</option>
            <option value="1.25">1.25×</option>
        </select></label>
    </div>
    <div class="playlist">
        <div class="listen-labels" aria-hidden="true">
            <span><?= $examples ? 'Word' : '#' ?></span>
            <?php foreach ($voices ? ['Word', 'Original · F1', 'Darija · Kore'] : AUDIO_LABELS as $label): ?><span><?= $label ?></span><?php endforeach ?>
        </div>
        <?php foreach ($rows as $i => $row): ?>
        <div class="listen-row" role="group" aria-label="<?= escape($row['english']) ?>">
            <?php if ($examples): ?>
                <a class="sentence-word" href="./?q=<?= rawurlencode($row['english']) ?>"><?= escape($row['english']) ?></a>
            <?php else: ?>
                <span class="track-number"><?= sprintf('%02d', $offset + $i + 1) ?></span>
            <?php endif ?>
            <?php if ($voices): ?>
                <span class="voice-word"><?= escape($row['english']) ?></span>
                <div class="track"><span>Original · F1</span><?= audioButton($row, 'arabic', true, true) ?></div>
                <div class="track"><span>Darija · Kore</span><?= audioButton($row, 'arabic', true) ?></div>
            <?php elseif ($examples): ?>
                <?php foreach (EXAMPLE_COLUMNS as $field => $language): ?>
                <div class="track"><span><?= AUDIO_LABELS[$language] ?></span><?= audioButton($row, $field, true) ?></div>
                <?php endforeach ?>
            <?php else: ?>
                <?php foreach (AUDIO_LABELS as $key => $label): ?>
                <div class="track"><span><?= $label ?></span><?= audioButton($row, $key, true) ?></div>
                <?php endforeach ?>
            <?php endif ?>
            <button type="button" class="compare" aria-label="Compare <?= $voices ? 'both Darija voices' : ($examples ? 'sentences' : 'all three pronunciations') ?> for <?= escape($row['english']) ?>">Compare</button>
        </div>
        <?php endforeach ?>
    </div>
    <?php if ($pages > 1): ?>
    <nav class="pages" aria-label="Listening pages">
        <?php if ($page > 1): ?><a rel="prev" href="<?= $link . ($page-1) ?>"><?= icon('chevron-left') ?> Previous</a><?php endif ?>
        <span>Page <?= $page ?> of <?= $pages ?></span>
        <?php if ($page < $pages): ?><a rel="next" href="<?= $link . ($page+1) ?>">Next <?= icon('chevron-right') ?></a><?php endif ?>
    </nav>
    <?php endif ?>
    <?php else: ?>
    <p>No entries found. <a href="<?= $base ?>">Browse the pronunciation library</a></p>
    <?php endif ?>
</main>
</body>
</html>
