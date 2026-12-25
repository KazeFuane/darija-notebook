<?php
$id = (int)$w['id'];
$hasMsa = $w['msa'] || $w['msa_ipa'] || $w['definition_msa'] || $w['example_msa'];
$hasExample = $w['example'] || $w['example_msa'] || $w['translation'];
$grammar = explode(' · ', $w['grammar'] ?? '', 2);
$pending = !$w['reviewed'];
$check = str_replace(['form','sense','wording'], ['English form','word sense','Darija wording'], $w['usage_flags'] ?? '');
?>
<?php if (empty($inFamily)): ?>
<article class="entry">
    <button class="preview" aria-expanded="false" aria-controls="entry-<?= $id ?>">
        <bdi><?= escape($w['english']) ?></bdi>
        <span><?= escape($w['latin']) ?></span>
        <bdi lang="ary" dir="rtl"><?= escape($w['arabic']) ?></bdi>
        <bdi lang="ar" dir="rtl"><?= escape($w['msa']) ?></bdi>
        <?= icon('chevron-down') ?>
    </button>
<?php endif ?>
    <div class="card" id="entry-<?= $id ?>">
        <div class="columns <?= $hasMsa ? '' : 'two' ?>">
            <section class="language english">
                <h3>English</h3>
                <div class="headword"><bdi><?= escape($w['english']) ?></bdi><?= audioButton($w, 'english') ?></div>
                <?php if ($grammar[0]): ?><div class="grammar"><?= escape($grammar[0]) ?></div><?php endif ?>
                <p><?= escape($w['definition_en']) ?></p>
            </section>
            <section class="language darija">
                <h3>Moroccan Darija</h3>
                <div class="headword">
                    <bdi lang="ary" dir="rtl"><?= escape($w['arabic']) ?></bdi>
                    <bdi class="latin"><?= escape($w['latin']) ?></bdi>
                    <?= audioButton($w, 'arabic') ?>
                </div>
                <?php if ($w['darija_ipa']): ?>
                <div class="ipa"><span>IPA</span> /<?= escape($w['darija_ipa']) ?>/<?= $w['ipa_generated'] && $pending ? '<small>est.</small>' : '' ?></div>
                <?php endif ?>
                <p dir="rtl" lang="ary"><?= escape($w['definition_ary']) ?></p>
                <?php if ($w['spellings']): ?><div class="variants">Also written <bdi><?= escape($w['spellings']) ?></bdi></div><?php endif ?>
            </section>
            <?php if ($hasMsa): ?>
            <section class="language msa">
                <h3>Standard Arabic</h3>
                <div class="headword"><bdi lang="ar" dir="rtl"><?= escape($w['msa']) ?></bdi><?= audioButton($w, 'msa') ?></div>
                <?php if ($w['msa_ipa']): ?>
                <div class="ipa"><span>IPA</span> /<?= escape($w['msa_ipa']) ?>/<?= $w['msa_method'] && $pending ? '<small>est.</small>' : '' ?></div>
                <?php endif ?>
                <p dir="rtl" lang="ar"><?= escape($w['definition_msa']) ?></p>
            </section>
            <?php endif ?>
        </div>
        <?php if ($flagged && $pending && $check): ?><p class="warning">Check <?= escape($check) ?></p><?php endif ?>
        <footer class="entry-actions">
            <?php if ($hasExample): ?>
            <button class="examples-toggle" aria-controls="examples-<?= $id ?>" aria-expanded="<?= $query !== '' ? 'true' : 'false' ?>">
                <?= icon('message-square-quote') ?>Examples<?= icon('chevron-down') ?>
            </button>
            <?php endif ?>
            <button class="status" data-dialog="info-<?= $id ?>" aria-label="Entry details and review status">
                <i class="<?= $pending ? 'pending' : 'reviewed' ?>"></i>
                <?= $pending ? 'Pending review' : 'Reviewed' ?><?= icon('info') ?>
            </button>
            <?php if ($editor): ?>
            <a href="admin.php?id=<?= $id ?>" class="edit" aria-label="Edit <?= escape($w['english']) ?>"><?= icon('pencil') ?><span>Edit</span></a>
            <?php endif ?>
        </footer>
        <?php if ($hasExample): ?>
        <div class="examples" id="examples-<?= $id ?>" <?= $query !== '' ? '' : 'hidden' ?>>
            <?php foreach (EXAMPLE_COLUMNS as $field => $language):
                $lang = ['english'=>'en', 'arabic'=>'ary', 'msa'=>'ar'][$language]; ?>
            <?php if ($w[$field]): ?>
            <div>
                <div class="example-heading"><span><?= AUDIO_LABELS[$language] ?></span><?= audioButton($w, $field) ?></div>
                <p lang="<?= $lang ?>" dir="<?= $lang==='en' ? 'ltr' : 'rtl' ?>"><?= escape($w[$field]) ?></p>
            </div>
            <?php endif ?>
            <?php endforeach ?>
        </div>
        <?php endif ?>
    </div>
    <dialog id="info-<?= $id ?>" aria-labelledby="title-<?= $id ?>">
        <form method="dialog"><button aria-label="Close details"><?= icon('x') ?></button></form>
        <h2 id="title-<?= $id ?>"><?= escape($w['english']) ?></h2>
        <?php if ($w['grammar']): ?><p><?= escape($w['grammar']) ?></p><?php endif ?>
        <?php if ($w['region']): ?><p>Region · <?= escape($w['region']) ?></p><?php endif ?>
        <p><?= $pending ? 'This draft is awaiting speaker review.' : 'Reviewed by a speaker.' ?>
        <?php if ($pending && $w['usage_flags'] !== null): ?>Definitions and examples may contain machine-generated text.<?php endif ?>
        <?php if ($pending && $check): ?>Check <?= escape($check) ?>.<?php endif ?></p>
        <?php if ($w['source']): ?><p>Source · <?= escape($w['source']) ?></p><?php endif ?>
        <?php if ($w['doda_line']): ?><p>DODa sentence <?= (int)$w['doda_line'] ?></p><?php endif ?>
        <?php if ($w['msa_method'] === 'lexicon'): ?>
        <p>Arabic adapted from <a href="https://en.wiktionary.org/wiki/<?= rawurlencode(preg_replace('/[ً-ْٰـ]/u', '', $w['msa'])) ?>#Arabic">Wiktionary contributors</a> via <a href="https://kaikki.org/dictionary/Arabic/">Kaikki</a> · <a href="https://creativecommons.org/licenses/by-sa/4.0/">CC BY-SA 4.0</a></p>
        <?php endif ?>
    </dialog>
<?php if (empty($inFamily)): ?>
</article>
<?php endif ?>
