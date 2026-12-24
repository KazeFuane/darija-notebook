CREATE TABLE entries (
    id INTEGER PRIMARY KEY,
    arabic TEXT NOT NULL,
    latin TEXT NOT NULL,
    english TEXT NOT NULL,
    msa TEXT NOT NULL,
    grammar TEXT DEFAULT '',
    darija_ipa TEXT DEFAULT '',
    msa_ipa TEXT DEFAULT '',
    definition_en TEXT DEFAULT '',
    definition_ary TEXT DEFAULT '',
    definition_msa TEXT DEFAULT '',
    example TEXT DEFAULT '',
    example_msa TEXT DEFAULT '',
    translation TEXT DEFAULT '',
    source TEXT DEFAULT '',
    region TEXT DEFAULT '',
    reviewed INTEGER NOT NULL DEFAULT 0 CHECK(reviewed IN (0,1)),
    revision INTEGER NOT NULL DEFAULT 1,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(arabic, latin, english COLLATE NOCASE, msa)
);
CREATE TABLE terms (
    entry_id INTEGER NOT NULL REFERENCES entries(id) ON DELETE CASCADE,
    kind TEXT NOT NULL,
    spelling TEXT NOT NULL,
    normalized TEXT NOT NULL,
    PRIMARY KEY(entry_id, kind, spelling)
);
CREATE INDEX terms_lookup ON terms(normalized, entry_id);
INSERT INTO entries(id, arabic, latin, english, msa, grammar, darija_ipa, msa_ipa,
    definition_en, definition_ary, definition_msa, example, example_msa, translation, source)
SELECT w.id, arabic, latin, english, msa, grammar, darija_ipa, msa_ipa,
    definition_en, definition_ary, definition_msa, example, example_msa, translation, 'Notebook teaching sample'
FROM words w JOIN readings r ON r.word_id=w.id;
INSERT INTO terms SELECT word_id, 'variant', spelling, search_key(spelling) FROM variants;
DROP TABLE variants;
DROP TABLE readings;
DROP TABLE words;
PRAGMA user_version = 1;
