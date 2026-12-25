<?php
require_once __DIR__ . '/pronunciation.php';
require_once __DIR__ . '/families.php';
const HEADWORDS = ['arabic','latin','english','msa'];
const PAGE_SIZE = 20;
const FLAGGED_ENTRIES = "e.reviewed=0 AND e.usage_flags <> ''";

function escape($text): string
{
    return htmlspecialchars($text ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function searchKey(string $text): string
{
    $plain = preg_replace('/[\x{0640}\x{064B}-\x{065F}\x{0670}]/u', '', trim($text));
    return strtr(strtolower($plain ?? ''), ['أ'=>'ا', 'إ'=>'ا', 'آ'=>'ا']);
}

function database(): PDO
{
    static $db;
    if ($db) return $db;
    $path = getenv('DARIJA_DB') ?: __DIR__ . '/database/darija.db';
    if ($path !== ':memory:' && !is_dir(dirname($path))) {
        mkdir(dirname($path), 0700, true);
    }
    $db = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 5,
    ]);
    $db->exec('PRAGMA foreign_keys = ON');
    if (!$db->query('PRAGMA user_version')->fetchColumn()) {
        $db->exec('BEGIN IMMEDIATE');
        try {
            if (!$db->query('PRAGMA user_version')->fetchColumn()) {
                $db->sqliteCreateFunction('search_key', 'searchKey', 1);
                foreach (['sample.sql','schema.sql'] as $file) {
                    $sql = file_get_contents(__DIR__ . '/' . $file);
                    if (!$sql) throw new RuntimeException('Missing schema');
                    $db->exec($sql);
                }
                foreach ($db->query('SELECT * FROM entries')->fetchAll() as $entry) {
                    indexTerms($db, $entry['id'], $entry, []);
                }
            }
            $db->exec('COMMIT');
        } catch (Throwable $error) {
            $db->exec('ROLLBACK');
            throw $error;
        }
    }
    if ((int)$db->query('PRAGMA user_version')->fetchColumn() === 1) {
        $db->exec('BEGIN IMMEDIATE');
        try {
            if ((int)$db->query('PRAGMA user_version')->fetchColumn() === 1) {
                $db->exec("ALTER TABLE entries ADD COLUMN ipa_generated INTEGER NOT NULL DEFAULT 0");
                $db->exec('PRAGMA user_version = 2');
            }
            $db->exec('COMMIT');
        } catch (Throwable $error) {
            $db->exec('ROLLBACK');
            throw $error;
        }
    }
    if ((int)$db->query('PRAGMA user_version')->fetchColumn() === 2) {
        $db->exec('BEGIN IMMEDIATE');
        try {
            if ((int)$db->query('PRAGMA user_version')->fetchColumn() === 2) {
                $db->exec("ALTER TABLE entries ADD COLUMN msa_method TEXT NOT NULL DEFAULT ''");
                $db->exec('PRAGMA user_version = 3');
            }
            $db->exec('COMMIT');
        } catch (Throwable $error) {
            $db->exec('ROLLBACK');
            throw $error;
        }
    }
    if ((int)$db->query('PRAGMA user_version')->fetchColumn() === 3) {
        $db->exec('BEGIN IMMEDIATE');
        try {
            if ((int)$db->query('PRAGMA user_version')->fetchColumn() === 3) {
                $db->exec("ALTER TABLE entries ADD COLUMN usage_flags TEXT DEFAULT NULL");
                $db->exec("ALTER TABLE entries ADD COLUMN doda_line INTEGER DEFAULT NULL");
                $db->exec('PRAGMA user_version = 4');
            }
            $db->exec('COMMIT');
        } catch (Throwable $error) {
            $db->exec('ROLLBACK');
            throw $error;
        }
    }
    return $db;
}

function indexTerms(PDO $db, int $id, array $entry, array $variants): void
{
    $insert = $db->prepare('INSERT INTO terms VALUES (?, ?, ?, ?)');
    foreach (HEADWORDS as $field) {
        if ($entry[$field] === '') continue;
        $insert->execute([$id, $field, $entry[$field], searchKey($entry[$field])]);
    }
    foreach ($variants as $variant) {
        $insert->execute([$id, 'variant', $variant, searchKey($variant)]);
    }
}

const ENTRY_SELECT = "SELECT e.*, (SELECT group_concat(spelling, ', ') FROM terms
    WHERE entry_id=e.id AND kind='variant') AS spellings FROM entries e";

function matchingPriorities(string $key, bool $flagged = false): array
{
    $db = database();
    $params = [];
    $join = '';
    $filter = $flagged ? ' WHERE ' . FLAGGED_ENTRIES : '';
    $score = '0';
    if ($key !== '') {
        $matches = 'SELECT entry_id, max((normalized = :key) + (instr(normalized, :key) = 1)) AS priority FROM terms
                    WHERE instr(normalized, :key) > 0 GROUP BY entry_id';
        $params = ['key'=>$key];
        $join = " JOIN ($matches) m ON m.entry_id=e.id";
        $score = 'm.priority';
    }
    $match = $db->prepare("SELECT e.id, $score FROM entries e $join $filter");
    $match->execute($params);
    return $match->fetchAll(PDO::FETCH_KEY_PAIR);
}

function lookup(string $query, int $page = 0, ?int &$total = null, bool $flagged = false): array
{
    $db = database();
    $key = searchKey($query);
    if ($key === '' && trim($query) !== '') {
        $total = 0;
        return [];
    }
    // Rank lightweight IDs first. A family occupies one slot even when its
    // individual forms would otherwise land on opposite sides of a page break.
    $priorities = matchingPriorities($key, $flagged);
    $groups = prepareFamilies(wordFamilies($flagged), $key, $priorities);
    ksort($priorities, SORT_NUMERIC);
    arsort($priorities, SORT_NUMERIC);
    $total = count($priorities);
    $ids = array_keys($priorities);
    if ($page > 0) $ids = array_slice($ids, ($page - 1) * PAGE_SIZE, PAGE_SIZE);
    $singles = array_diff($ids, array_keys($groups));
    if ($singles) {
        $list = implode(',', array_map('intval', $singles));
        foreach ($db->query(ENTRY_SELECT . " WHERE e.id IN ($list)") as $row) {
            $groups[$row['id']] = $row;
        }
    }
    return array_map(fn($id) => $groups[$id], $ids);
}

function saveEntry(array $entry, array $variants, int $id, int $revision): int
{
    $db = database();
    $db->beginTransaction();
    try {
        // Only the editor's fixed field list supplies column names.
        $fields = array_keys($entry);
        if ($id) {
            $assignments = implode('=?, ', $fields) . '=?';
            $update = $db->prepare("UPDATE entries SET $assignments,
                revision=revision+1, updated_at=CURRENT_TIMESTAMP WHERE id=? AND revision=?");
            $update->execute([...array_values($entry), $id, $revision]);
            if (!$update->rowCount()) {
                throw new DomainException('This entry changed in another tab. Reload before editing.');
            }
            $db->prepare('DELETE FROM terms WHERE entry_id=?')->execute([$id]);
        } else {
            $columns = implode(',', $fields);
            $values = implode(',', array_fill(0, count($fields), '?'));
            $db->prepare("INSERT INTO entries ($columns) VALUES ($values)")->execute(array_values($entry));
            $id = (int)$db->lastInsertId();
        }
        indexTerms($db, $id, $entry, $variants);
        $db->commit();
        return $id;
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

function localEditor(): bool
{
    return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true)
        && preg_match('/^(127\.0\.0\.1|localhost|\[::1\])(:\d+)?$/iD', $_SERVER['HTTP_HOST'] ?? '');
}
