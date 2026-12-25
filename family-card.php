<?php
function renderFamily(array $family, string $query, bool $editor, bool $flagged): void
{
    $inFamily = true;
    $stem = $family['stem'];
    $name = $family['family'];
    $count = count($family['forms']);
    $pair = $family['pair'] ?? [];
    $active = $pair && in_array($pair[1][0], $family['exact'], true) ? 1 : 0;
    $countLabel = $count . ($flagged ? ' flagged' : ($count === 1 ? ' form' : ' forms'));
?>
<article class="entry family" aria-label="<?= escape($family['english']) ?> word family">
    <button class="preview" aria-expanded="<?= $family['expanded'] ? 'true' : 'false' ?>" aria-controls="family-<?= $name ?>">
        <bdi><?= escape($family['english']) ?></bdi>
        <span><?= escape($family['latin']) ?></span>
        <bdi lang="ary" dir="rtl"><?= escape($family['arabic']) ?></bdi>
        <small><?= $countLabel ?></small>
        <?= icon('chevron-down') ?>
    </button>
    <div class="card" id="family-<?= $name ?>">
        <header class="family-head">
            <div>
                <div class="family-label">
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                        <circle cx="6" cy="5" r="2.5"/><circle cx="18" cy="11" r="2.5"/>
                        <circle cx="18" cy="19" r="2.5"/><path d="M6 7.5v8a3.5 3.5 0 0 0 3.5 3.5h6M6 8q0 3 4 3h5.5"/>
                    </svg>
                    Word family <span><?= $countLabel ?></span>
                </div>
                <h3 class="headword">
                    <bdi><?= escape($family['english']) ?></bdi>
                    <bdi lang="ary" dir="rtl"><?= escape($family['arabic']) ?></bdi>
                    <bdi class="latin"><?= escape($family['latin']) ?></bdi>
                </h3>
                <p><?= escape($family['note']) ?></p>
            </div>
            <?php if ($pair): ?>
            <div class="role-pair">
                <div aria-live="polite" aria-atomic="true" id="pair-<?= $name ?>">
                    <?php foreach ($pair as $i => [$target, $en, $lat, $ar]): ?>
                    <div data-target="<?= escape($target) ?>" <?= $i === $active ? '' : 'hidden' ?>>
                        <div class="dialogue-line"><strong><?= escape($en) ?></strong><?= audioButton(['translation'=>$en], 'translation') ?></div>
                        <div class="dialogue-line"><bdi lang="ary" dir="rtl"><?= escape($ar) ?></bdi><?= audioButton(['example'=>$ar], 'example') ?></div>
                        <span><?= escape($lat) ?></span>
                    </div>
                    <?php endforeach ?>
                </div>
                <button type="button" class="swap" aria-controls="pair-<?= $name ?>">
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h17l-4-4m5 14H4l4 4"/></svg>
                    Swap roles
                </button>
            </div>
            <?php endif ?>
        </header>
        <div class="branches">
            <?php foreach ($family['forms'] as $w):
                $match = in_array($w['arabic'], $family['exact'], true);
                $current = $pair && $pair[$active][0] === $w['arabic']
                    && (!$family['exact'] || $match || in_array($family['arabic'], $family['exact'], true));
                $suffix = str_starts_with($w['latin'], $stem) ? substr($w['latin'], strlen($stem)) : '';
            ?>
            <details class="branch<?= $match ? ' matched' : '' ?><?= $current ? ' current' : '' ?>"
                     data-form="<?= escape($w['arabic']) ?>">
                <summary>
                    <span class="gloss"><?= escape($w['english']) ?>
                        <?php if ($w['label']): ?><small><?= escape($w['label']) ?></small><?php endif ?>
                    </span>
                    <bdi class="word-form"><?php if ($suffix !== ''): ?><?= escape($stem) ?><strong><?= escape($suffix) ?></strong><?php else: ?><?= escape($w['latin']) ?><?php endif ?></bdi>
                    <bdi lang="ary" dir="rtl"><?= escape($w['arabic']) ?></bdi>
                    <span class="form-status">
                        <?php if (!isset($w['id'])): ?>Draft
                        <?php elseif ($flagged): ?><?= icon('flag') ?><span>Check</span>
                        <?php elseif ($w['reviewed']): ?><?= icon('circle-check') ?><span>Reviewed</span>
                        <?php endif ?>
                    </span>
                    <?= icon('chevron-down') ?>
                </summary>
                <?php if (isset($w['id'])): ?>
                    <?php require __DIR__ . '/entry.php'; ?>
                <?php else: ?>
                    <div class="draft-form">
                        Suggested form awaiting speaker review.
                        <?php if ($editor): ?>
                        <a href="admin.php?family=<?= $name ?>&amp;form=<?= rawurlencode($w['arabic']) ?>">Add entry</a>
                        <?php endif ?>
                    </div>
                <?php endif ?>
            </details>
            <?php endforeach ?>
        </div>
    </div>
</article>
<?php
}
