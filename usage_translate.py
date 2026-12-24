"""Cache alternative Arabic-script translations from independent local models."""

import json

from dialect import Dialect
from moroccan import Moroccan
from usage import DATA


def load(path):
    if not path.exists():
        return {}
    rows = {}
    with path.open(encoding="utf8") as f:
        for line in f:
            if line.endswith("\n"):
                value = json.loads(line)
                rows[value["id"]] = value
    return rows


def run():
    path = DATA / "darija-options.jsonl"
    done = load(path)
    en_model = Dialect()
    ar_model = Moroccan()
    with path.open("a", encoding="utf8") as out:
        while True:
            jobs = load(DATA / "drafts.jsonl")
            batch = [j for key, j in jobs.items() if key not in done][:32]
            if not batch:
                break
            en = en_model.translate([s for job in batch for s in job["fields"][::2]])
            ar = ar_model.translate([s for job in batch for s in job["fields"][1::2]])
            for i, job in enumerate(batch):
                result = {
                    "id": job["id"],
                    "en": en[2 * i : 2 * i + 2],
                    "ar": ar[2 * i : 2 * i + 2],
                }
                out.write(json.dumps(result, ensure_ascii=False) + "\n")
                done[job["id"]] = result
            out.flush()
            if len(done) % 320 == 0:
                print(len(done), flush=True)


if __name__ == "__main__":
    run()
