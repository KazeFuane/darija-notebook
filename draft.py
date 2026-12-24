import json
import random
import re
import time
import urllib.request
from concurrent.futures import ThreadPoolExecutor, as_completed

from usage import DATA, corpus, pending


def draft(row, pair, attempt):
    en = row["english"]
    ar = re.sub("[ً-ْـٰ]", "", row["msa"])
    hint = f"Example idea: {pair[2]}" if pair else ""
    task = f"""Dictionary: {en} ({row["grammar"]}) = {ar}. Four lines only, no labels:
Short clear English definition (4-9 words)
Translate definition to Standard Arabic
Everyday sentence using "{en}" (5-8 words)
Translate sentence to Standard Arabic using "{ar}"
{hint}"""
    return complete(task, row["id"] + attempt, 105, 0.25 + attempt * 0.12)


def complete(task, seed, limit, temperature=0.25):
    prompt = (
        "<|im_start|>user\n"
        + task
        + "<|im_end|>\n<|im_start|>assistant\n<think>\n\n</think>\n\n"
    )
    req = urllib.request.Request(
        "http://127.0.0.1:18741/completion",
        data=json.dumps(
            {
                "prompt": prompt,
                "temperature": temperature,
                "seed": seed,
                "n_predict": limit,
                "stop": ["<|im_end|>", "\n\n"],
            }
        ).encode(),
        headers={"Content-Type": "application/json"},
    )
    with urllib.request.urlopen(req, timeout=240) as res:
        return json.load(res)["content"]


def parse(raw):
    lines = [
        re.sub(r"^(?:[-*0-9. ]+|[^:]{1,25}: )", "", s.strip()).strip(' "*')
        for s in raw.splitlines()
        if s.strip()
    ]
    if len(lines) < 4:
        return
    for i, s in enumerate(lines[:4]):
        if len(s.split()) < 2 or len(s) > 210:
            return
        if i % 2:
            if re.search("[A-Za-z]", s) or not re.search("[ء-ي]", s):
                return
        elif re.search("[ء-ي]", s) or not re.search("[A-Za-z]", s):
            return
    return lines[:4]


if __name__ == "__main__":
    rows = pending()
    pairs = corpus(rows)
    path = DATA / "drafts.jsonl"
    done = set()
    if path.exists():
        for line in path.read_text("utf8").splitlines():
            done.add(json.loads(line)["id"])
    random.Random(81).shuffle(rows)
    start = time.time()
    with path.open("a", encoding="utf8") as out, ThreadPoolExecutor(48) as pool:
        for attempt in range(4):
            todo = [r for r in rows if r["id"] not in done]
            if not todo:
                break
            print(attempt, len(todo), flush=True)
            jobs = {
                pool.submit(
                    draft, r, pairs.get(r["id"]) if attempt == 0 else None, attempt
                ): r
                for r in todo
            }
            for i, f in enumerate(as_completed(jobs)):
                r = jobs[f]
                try:
                    lines = parse(f.result())
                except (OSError, json.JSONDecodeError) as e:
                    print(e, flush=True)
                    continue
                if lines:
                    out.write(
                        json.dumps(
                            {"id": r["id"], "revision": r["revision"], "fields": lines},
                            ensure_ascii=False,
                        )
                        + "\n"
                    )
                    out.flush()
                    done.add(r["id"])
                if i % 200 == 99:
                    print(len(done), round(time.time() - start), flush=True)
    print(len(done), flush=True)
