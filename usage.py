"""Build and validate local drafts for the dictionary's six usage fields."""

import csv
import re
import sqlite3
from collections import defaultdict
from pathlib import Path

ROOT = Path(__file__).resolve().parent
DATA = ROOT / "database" / "msa"
DB = ROOT / "database" / "darija.db"
FIELDS = (
    "definition_en",
    "definition_msa",
    "definition_ary",
    "translation",
    "example_msa",
    "example",
)


def normalize(text):
    return re.sub("[ً-ْـٰ]", "", text).translate(str.maketrans("أإآ", "ااا")).lower()


def pending():
    with sqlite3.connect(DB) as db:
        db.row_factory = sqlite3.Row
        missing = " OR ".join(f"trim({f})=''" for f in FIELDS)
        return [
            dict(r)
            for r in db.execute(f"SELECT * FROM entries WHERE {missing} ORDER BY id")
        ]


def corpus(rows):
    by_word = defaultdict(list)
    for row in rows:
        by_word[normalize(row["arabic"])].append(row)
    examples = {}
    with (DATA / "sentences.csv").open(encoding="utf-8-sig", newline="") as f:
        for line, pair in enumerate(csv.DictReader(f), 2):
            eng = (pair.get("eng") or "").strip()
            ary = (pair.get("darija_ar") or "").strip()
            if not (4 <= len(eng.split()) <= 10 and 3 <= len(ary.split()) <= 12):
                continue
            if re.search(r"[A-Za-z|<>]", ary) or re.search(r"[^a-zA-Z ,.!?'-]", eng):
                continue
            words = re.findall("[ء-يڭگپڤ]+", normalize(ary))
            for word in set(words):
                for key in {word, word.removeprefix("ال")}:
                    for row in by_word.get(key, []):
                        gloss = row["english"].lower()
                        if len(gloss) <= 2 or not re.search(
                            r"\b" + re.escape(gloss) + r"\b", eng.lower()
                        ):
                            continue
                        rank = abs(len(eng.split()) - 6) + int(key != word)
                        if row["id"] not in examples or rank < examples[row["id"]][0]:
                            examples[row["id"]] = (
                                rank,
                                line,
                                eng[0].upper() + eng[1:],
                                ary,
                            )
    return examples
