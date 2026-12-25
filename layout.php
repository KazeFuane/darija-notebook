<?php
function icon(string $name): string
{
    return '<svg class="icon" aria-hidden="true"><use href="assets/icons.svg#' . escape($name) . '"></use></svg>';
}

function searchForm(string $query, bool $flagged = false, bool $examples = false): void
{
?>
    <script src="search.js" defer></script>
    <form class="search" role="search" method="get">
        <?php if ($flagged): ?><input type="hidden" name="flagged" value="1"><?php endif ?>
        <?php if ($examples): ?><input type="hidden" name="examples" value="1"><?php endif ?>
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
<?php
}

function pageHeader(string $title, string $active): void
{
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<title><?= escape($title) ?> · Darija Notebook</title>
<link rel="icon" type="image/png" sizes="32x32" href="assets/favicon.png">
<link rel="icon" type="image/svg+xml" sizes="any" href="assets/favicon.svg">
<script src="reader.js?v=2"></script>
<link rel="stylesheet" href="style.css?v=10">
<link rel="stylesheet" href="listen.css?v=3">
<script src="listen.js?v=3" defer></script>
</head>
<body>
<a class="skip" href="#content">Skip to content</a>
<header class="masthead">
    <div class="bar">
        <a href="./" class="brand"><span class="tile" aria-hidden="true"></span>Darija Notebook</a>
        <nav class="sections" aria-label="Main">
            <a href="./" <?= $active === 'dictionary' ? 'aria-current="page"' : '' ?>><?= icon('book-open') ?>Dictionary</a>
            <a href="listen.php" <?= $active === 'listen' ? 'aria-current="page"' : '' ?>><?= icon('speaker') ?>Listen</a>
            <?php if (localEditor()): ?>
            <a href="./?flagged=1" <?= $active === 'review' ? 'aria-current="page"' : '' ?>><?= icon('flag') ?>Review</a>
            <?php endif ?>
        </nav>
        <div class="tools">
            <div class="size-control">
                <button type="button" id="size-toggle" aria-expanded="false" aria-controls="sizes" title="Text size" aria-label="Text size">Aa</button>
                <div id="sizes" role="group" aria-label="Text size" hidden>
                    <strong>Text size</strong>
                    <?php foreach (['regular'=>'Default','large'=>'Large','larger'=>'Extra large'] as $key=>$name): ?>
                    <button type="button" aria-pressed="false" data-size="<?= $key ?>"><?= $name ?><?= icon('check') ?></button>
                    <?php endforeach ?>
                </div>
            </div>
            <button type="button" id="theme-toggle" aria-label="Switch theme">
                <?= icon('moon') . icon('sun') ?>
            </button>
        </div>
        <?php if (localEditor() && $active !== 'editor'): ?>
        <a href="admin.php" class="button add" aria-label="Add word"><?= icon('plus') ?><span>Add word</span></a>
        <?php endif ?>
    </div>
</header>
<?php
}
