"""Generate reviewable MSA candidates locally, without modifying the dictionary."""
from pathlib import Path
import json
import re
import sqlite3
import sys
from collections import defaultdict

ROOT = Path(__file__).resolve().parent
DATA = ROOT / "database" / "msa"
sys.path.insert(0, str(DATA / "lib"))
import ctranslate2
import sentencepiece
import numpy as np
import onnxruntime

MARKS = re.compile("[ً-ْٰـ]")
def plain(text):
    return MARKS.sub("", text)

def read_lexicon():
    cache = DATA / "headwords.json"
    if cache.exists():
        return json.loads(cache.read_text("utf8"))
    records = []
    with (DATA / "arabic.jsonl").open(encoding="utf8") as lines:
        for line in lines:
            item = json.loads(line)
            word = item["word"]
            if item.get("lang_code") != "ar" or not re.fullmatch("[ء-ي ]+", word):
                continue
            heads = item.get("head_templates", [])
            if not heads or "form" in heads[0]["name"]:
                continue
            head = heads[0]["expansion"].split(" •")[0].strip()
            if plain(head) != word or head == word:
                continue
            glosses = []
            for sense in item["senses"]:
                if set(sense.get("tags", [])) & {"archaic","obsolete","rare","dialectal","form-of"}:
                    continue
                for gloss in sense.get("glosses", []):
                    for part in re.split("[,;]", gloss.lower()):
                        value = re.sub(r"\s*\([^)]*\)", "", part).strip().removeprefix("to ")
                        if value and len(value) <= 42:
                            glosses.append(value)
            if glosses:
                ipa = next((s["ipa"].strip("/").replace(".", "") for s in item.get("sounds", [])
                            if re.fullmatch(r"/[^/()]+/", s.get("ipa","")) and not s.get("tags") and not s.get("note")), "")
                records.append([word, head, item["pos"], ipa, glosses])
    cache.write_text(json.dumps(records, ensure_ascii=False), "utf8")
    return records

def translate(glosses):
    cache = DATA / "translations.json"
    translations = json.loads(cache.read_text("utf8")) if cache.exists() else {}
    missing = sorted(set(glosses) - translations.keys())
    if missing:
        model = DATA / "en_ar"
        tokenizer = sentencepiece.SentencePieceProcessor(model_file=str(model/"sentencepiece.model"))
        translator = ctranslate2.Translator(str(model/"model"), intra_threads=5)
        for i in range(0,len(missing),128):
            batch = missing[i:i+128]
            results = translator.translate_batch(tokenizer.encode(batch, out_type=str),
                beam_size=2, max_decoding_length=16, no_repeat_ngram_size=3)
            for text, result in zip(batch, results):
                translations[text] = tokenizer.decode(result.hypotheses[0])
        cache.write_text(json.dumps(translations, ensure_ascii=False), "utf8")
    return translations

def entries():
    db = sqlite3.connect((ROOT / "database/darija.db").as_uri()+"?mode=ro", uri=True)
    db.row_factory = sqlite3.Row
    return db.execute("SELECT id, revision, english, arabic, grammar FROM entries WHERE trim(msa)='' AND trim(msa_ipa)=''").fetchall()

if __name__ == "__main__":
    rows = entries()
    lexicon = read_lexicon()
    print(len(lexicon), "lexical records", flush=True)
    translations = translate([r["english"].strip().lower() for r in rows])
    print(len(translations), "glosses", flush=True)
