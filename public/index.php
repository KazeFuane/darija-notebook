<?php
require __DIR__ . '/../suggestions.php';
require __DIR__ . '/../layout.php';
require __DIR__ . '/../family-card.php';
$query = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$page = max(1, min(10000000, (int)($_GET['page'] ?? 1)));
$editor = localEditor();
$flagged = $editor && isset($_GET['flagged']);
$words = lookup($query, $page, $total, $flagged);
$alternatives = !$total && $query !== '' ? suggestions($query, $flagged)['items'] : [];
$link = '?q=' . rawurlencode($query) . ($flagged ? '&amp;flagged=1' : '') . '&amp;page=';
$pages = (int) ceil($total / PAGE_SIZE);
$heading = $flagged ? 'Flagged drafts' : ($query !== '' ? 'Search results' : 'All entries');
pageHeader($flagged ? 'Review' : 'Dictionary', $flagged ? 'review' : 'dictionary');
?>
<script src="search.js" defer></script>
<main id="content">
    <div class="hero">
        <h1>Darija <em>Dictionary</em></h1>
        <form class="search" role="search" method="get">
            <?php if ($flagged): ?><input type="hidden" name="flagged" value="1"><?php endif ?>
            <?= icon('search') ?>
            <input id="q" name="q" type="search" dir="auto" value="<?= escape($query) ?>"
                   placeholder="Search in Darija, Arabizi, Arabic or English"
                   aria-label="Search in Darija, Arabizi, Standard Arabic or English" autocomplete="off"
                   autocapitalize="off" spellcheck="false" enterkeyhint="search"
                   role="combobox" aria-autocomplete="list" aria-controls="matches" aria-expanded="false">
            <button type="submit" class="button">Search</button>
            <div class="suggestions" hidden>
                <div id="match-heading"></div>
                <ul role="listbox" aria-labelledby="match-heading" id="matches"></ul>
            </div>
            <span class="search-feedback" role="status" aria-live="polite"></span>
        </form>
        <div class="try">Try
            <?php foreach (['turn','beside','kifach','كتاب'] as $example): ?>
            <a href="?q=<?= rawurlencode($example) ?><?= $flagged ? '&amp;flagged=1' : '' ?>"><bdi><?= $example ?></bdi></a>
            <?php endforeach ?>
        </div>
    </div>

    <div class="wrap">
        <div class="toolbar">
            <h2><?= $heading ?> <span class="count"><?= number_format($total) ?></span></h2>
            <?php if ($query !== '' || $flagged): ?><a class="reset" href="./">Show all</a><?php endif ?>
            <button class="guide" data-dialog="ipa-guide"><?= icon('circle-question-mark') ?> IPA guide</button>
            <div class="views" role="group" aria-label="Reading view">
                <button data-view="full" title="Full entries" aria-label="Full entries" aria-pressed="true"><?= icon('rows-3') ?></button>
                <button data-view="compact" title="Compact list" aria-label="Compact list" aria-pressed="false"><?= icon('list') ?></button>
            </div>
        </div>
        <?php if (!$words): ?>
        <div class="empty">
            <?php if ($alternatives): ?>
            <h3>Did you mean?</h3>
            <div class="corrections">
                <?php foreach ($alternatives as $item): ?>
                <a href="?q=<?= rawurlencode($item['word']) ?><?= $flagged ? '&amp;flagged=1' : '' ?>"><bdi><?= escape($item['word']) ?></bdi></a>
                <?php endforeach ?>
            </div>
            <?php else: ?>
                <h3><?= $total ? 'Page unavailable' : 'No matches' ?></h3>
                <p><?= $total ? 'Go back to the beginning of these results.' : 'Try a shorter spelling or search in another language.' ?></p>
                <a class="button" href="<?= $total ? $link . '1' : './' ?>"><?= $total ? 'First page' : 'Browse all entries' ?></a>
            <?php endif ?>
        </div>
        <?php endif ?>
        <section aria-label="<?= $heading ?>" class="entries">
            <?php foreach ($words as $w): ?>
                <?php if (isset($w['family'])): ?>
                    <?php renderFamily($w, $query, $editor, $flagged); ?>
                <?php else: ?>
                    <?php require __DIR__ . '/../entry.php'; ?>
                <?php endif ?>
            <?php endforeach ?>
        </section>
        <?php if ($pages > 1 && $words): ?>
        <nav class="pages" aria-label="Pages">
            <?php if ($page > 1): ?><a rel="prev" href="<?= $link . ($page-1) ?>"><?= icon('chevron-left') ?> Previous</a><?php endif ?>
            <span>Page <?= $page ?> of <?= $pages ?></span>
            <?php if ($page < $pages): ?><a rel="next" href="<?= $link . ($page+1) ?>">Next <?= icon('chevron-right') ?></a><?php endif ?>
        </nav>
        <?php endif ?>
        <footer class="credits">Includes adapted vocabulary from the <a href="https://github.com/darija-open-dataset/dataset">Darija Open Dataset</a>
            © 2024 aissam &amp; hamza · <a href="https://creativecommons.org/licenses/by-nc/4.0/">CC BY-NC 4.0</a>.
            Drafts include machine-generated definitions, translations and examples awaiting speaker review.
        </footer>
    </div>
</main>
<dialog id="ipa-guide" aria-labelledby="guide-title">
    <form method="dialog"><button aria-label="Close guide"><?= icon('x') ?></button></form>
    <h2 id="guide-title">IPA guide</h2>
    <p>The International Phonetic Alphabet shows pronunciation between slashes. For example, <bdi>kifach</bdi> is written <span class="ipa">/kifaʃ/</span>.</p>
    <dl>
        <dt>ʃ</dt><dd>“sh” in “shoe”</dd>
        <dt>j</dt><dd>“y” in “yes”</dd>
        <dt>ʕ</dt><dd>The sound of <bdi lang="ar">ع</bdi></dd>
        <dt>ː</dt><dd>Lengthens the preceding sound</dd>
    </dl>
    <p>Pronunciation varies by region. Estimated readings are generated from spelling and may need correction.</p>
</dialog>
</body>
</html>
