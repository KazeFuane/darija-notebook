"""Build offline speech for the example sentences, including the family dialogue lines."""
import argparse
import hashlib
import json
import sqlite3
import subprocess
import time

import numpy as np
import soundfile as sf

from audio_library import AUDIO, f1_engine, kore_engine, prepare, valid

ROOT = AUDIO / "examples"
FIELDS = {"english": "translation", "kore": "example", "msa": "example_msa"}


def spoken(text, voice):
    # Preserve question and exclamation intonation. Read dates as words.
    text = text.strip().replace("’", "'")
    if voice == "english":
        text = text.replace("1900s", "nineteen hundreds").replace("2010", "twenty ten")
    elif voice == "kore":
        text = text.replace("2010", "ألفين وعشرة")
    else:
        text = text.replace("2010", "ألفين وعشرة").replace("؟", "?").replace("،", ",")
    return text


def inventory(voice):
    jobs = {}

    def add(idx, text):
        if not text or not text.strip():
            return
        digest = hashlib.sha256(text.encode()).hexdigest()[:24]
        path = ROOT / voice / (digest + ".mp3")
        jobs.setdefault(path, {"id": idx, "prompt": spoken(text, voice)})

    with sqlite3.connect("file:database/darija.db?mode=ro", uri=True) as db:
        for idx, text in db.execute(f"SELECT id, {FIELDS[voice]} FROM entries ORDER BY id"):
            add(idx, text)
    if voice != "msa":
        raw = subprocess.check_output(["php", "-r", 'echo json_encode(require "word-families.php");'])
        for group in json.loads(raw).values():
            for _, english, _, darija in group.get("pair", []):
                add(100000 + len(jobs), english if voice == "english" else darija)
    return jobs


def save(path, samples):
    if len(samples) < 14400 or samples.std() < .012:
        raise ValueError("Short or silent sentence")
    part = path.with_suffix(".part")
    sf.write(part, samples * .94, 24000, format="MP3", compression_level=.42)
    if not valid(part):
        raise ValueError("Invalid output")
    part.replace(path)


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("voice", choices=FIELDS)
    parser.add_argument("--batch", type=int)
    parser.add_argument("--sample", action="store_true")
    args = parser.parse_args()
    voice = args.voice
    jobs = inventory(voice)
    (ROOT / voice).mkdir(parents=True, exist_ok=True)
    work = [(p, row) for p, row in jobs.items() if not valid(p)]
    work.sort(key=lambda job: len(job[1]["prompt"]))
    if args.sample:
        work = [(p, row) for p, row in work if row["id"] in (1, 2, 3, 4, 244, 7, 6, 874, 2567, 4413)]
    print(voice, len(work), "pending of", len(jobs), flush=True)
    if not work:
        return
    render = kore_engine(True) if voice == "kore" else f1_engine(True)
    size = args.batch or (10 if voice == "kore" else 16)
    if size < 1:
        parser.error("Batch size must be positive")
    start = time.monotonic()
    done = 0
    failures = []
    while done < len(work):
        length = len(work[done][1]["prompt"])
        count = max(1, min(size, size * 32 // max(1, length)))
        group = work[done:done + count]
        # Bound padding and match the time budget to each sentence.
        group = [job for job in group if len(job[1]["prompt"]) <= length + 2]
        done += len(group)
        for attempt in range(3):
            retry = []
            for (path, row), wav in zip(group, render(group, voice, attempt), strict=True):
                try:
                    save(path, prepare(wav))
                except ValueError:
                    retry.append((path, row))
            if not retry:
                break
            group = retry
        failures.extend(row["id"] for _, row in retry)
        if done <= size or done % 200 < len(group) or done == len(work):
            print(voice, done, "/", len(work), round(time.monotonic() - start, 1),
                  "seconds, failed", failures, flush=True)
    if failures:
        raise SystemExit("Check failed entries before rerunning.")


if __name__ == "__main__":
    main()
