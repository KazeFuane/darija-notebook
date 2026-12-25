"""Build local dictionary pronunciations. Existing WAVs are resumable checkpoints."""
import argparse
import hashlib
import json
from pathlib import Path
import sqlite3
import time
import re

import numpy as np
import soundfile as sf

AUDIO = Path("public/audio")
PILOT = json.loads((AUDIO / "pilot.json").read_text(encoding="utf-8"))
COLUMNS = {"english": "english", "msa": "msa", "kore": "arabic"}


def inventory(voice):
    column = COLUMNS[voice]
    db = sqlite3.connect("file:database/darija.db?mode=ro", uri=True)
    db.row_factory = sqlite3.Row
    jobs = {}
    for row in db.execute("SELECT id, english, msa, arabic, darija_ipa, latin FROM entries ORDER BY id"):
        pilot = PILOT.get(str(row["id"]), {})
        text = row[column]
        if not text.strip():
            continue
        if pilot.get(column) == text and (voice != "kore" or pilot.get("latin") == row["latin"]):
            continue
        key = text if voice != "kore" else text + "\n" + (row["darija_ipa"] or "") + "\n" + row["latin"]
        digest = hashlib.sha256(key.encode()).hexdigest()[:24]
        jobs.setdefault(AUDIO / voice / (digest + ".wav"), row)
    db.close()
    return jobs


def valid(path):
    if not path.is_file():
        return False
    try:
        meta = sf.info(path)
        return meta.channels == 1 and meta.samplerate == 24000 and .24 < meta.duration < 15
    except RuntimeError:
        return False


def save(path, samples):
    if len(samples) < 5760 or not np.isfinite(samples).all() or samples.std() < .012:
        raise ValueError("Empty or short audio")
    part = path.with_suffix(".part")
    sf.write(part, samples, 24000, format="WAV", subtype="PCM_16")
    part.replace(path)


def darija_prompt(row):
    """Use Darija spelling, adding short-vowel cues when IPA and consonants align."""
    text = row["arabic"].rstrip("!+")
    ipa = (row["darija_ipa"] or "").replace("ː", "")
    overrides = {
        ("دار", "dˤar"): "دَار",
        ("غدا", "ɣədda"): "غَدّا",
        ("غير", "ɣir"): "غِير",
        ("غير", "ɣajr"): "غَيْر",
        ("غدا", "ɣda"): "غْدَا",
        ("ملك", "mlək"): "مْلَك",
        ("خدمة", "xədma"): "خَدْمَة",
        ("خدمة", "xidma"): "خِدْمَة",
        ("شعر", "ʃʕər"): "شْعَر",
        ("جمع", "ʒəmʕ"): "جَمْع",
        ("جمع", "ʒməʕ"): "جْمَع",
        ("قسم", "qsəm"): "قْسَم",
        ("حكم", "ħkəm"): "حْكَم",
        ("حبس", "ħbəs"): "حْبَس",
        ("حبس", "ħəbs"): "حَبْس",
        ("دخل", "dxəl"): "دْخَل",
        ("دخل", "daxl"): "دَخْل",
    }
    if (text, ipa) in overrides:
        return overrides[text, ipa]
    if len(text) == 1:
        return {"ف": "فْ", "ل": "لْ", "ب": "بْ"}.get(text, text)
    # Never infer vowels by position when a long vowel, affix or loanword
    # prevents a one-to-one consonant alignment.
    sounds = dict(zip("بتجحخدذرزسشصضطظعغفقكلمنه", "btʒħxdðrzsʃsdtðʕɣfqklmnh", strict=True))
    tokens = re.findall(r"([^aeiouə])([aeiouə]?)", ipa.replace("ˤ", ""))
    if (len(text) in (2, 3, 4) and len(tokens) == len(text)
            and all(sounds.get(ch) == con for ch, (con, _) in zip(text, tokens))
            and any(v in ("i", "u", "a", "o") for _, v in tokens)):
        marks = {"a": "َ", "i": "ِ", "u": "ُ", "o": "ُ", "ə": "", "": "ْ"}
        return "".join(ch + marks[v] for ch, (_, v) in zip(text, tokens))
    return text


def kore_engine(sentences=False):
    import torch
    from audio_kore import load_model
    from omnivoice.models.omnivoice import OmniVoiceGenerationConfig

    model = load_model()
    config = OmniVoiceGenerationConfig(num_step=24 if sentences else 32, guidance_scale=2.0)
    print("Kore", model.device, flush=True)

    @torch.inference_mode()
    def render(group, field, attempt):
        if sentences:
            prompts = [row["prompt"] for _, row in group]
            # Give short questions time for intonation and scale longer examples with text length.
            length = max(len(text) for text in prompts)
            duration = max(1.55, .56 + length * .09) * (1 + attempt * .08)
        else:
            prompts = [darija_prompt(row) + "." for _, row in group]
            length = max(len(row["arabic"]) for _, row in group)
            duration = .92 + max(0, length - 4) * .105 + attempt * .15
        torch.manual_seed(group[0][1]["id"] + 5000 * attempt)
        # The standard API decodes each item serially. Equal-duration batches
        # allow the same decoder to process all of the audio in one GPU call.
        task = model._preprocess_all(text=prompts, language="ary", duration=duration)
        tokens = model._generate_iterative(task, config)
        waves = model.audio_tokenizer.decode(torch.stack(tokens)).audio_values
        return waves[:, 0].float().cpu().numpy()

    return render


def f1_engine(sentences=False):
    import torch  # Load the matching CUDA libraries before ONNX Runtime.
    import onnxruntime as ort
    from supertonic import TTS, loader
    from supertonic.core import Style
    from scipy.signal import resample_poly

    ort.set_default_logger_severity(3)
    if torch.cuda.is_available() and "CUDAExecutionProvider" in ort.get_available_providers():
        loader.DEFAULT_ONNX_PROVIDERS = ["CUDAExecutionProvider", "CPUExecutionProvider"]
    tts = TTS(model_dir="database/audio-models/supertonic-3", auto_download=False, intra_op_num_threads=2)
    voice = tts.get_voice_style("F1")
    print("F1", tts.model.vector_est_ort.get_providers(), flush=True)

    def render(group, field, attempt):
        n = len(group)
        style = Style(np.repeat(voice.ttl, n, axis=0), np.repeat(voice.dp, n, axis=0))
        prompts = [row["prompt"] if sentences else row[field].strip().rstrip(".!") + "." for _, row in group]
        np.random.seed(group[0][1]["id"] + 5000 * attempt)
        waves, durations = tts.model(prompts, style, 8 if sentences else 12, .94, "en" if field == "english" else "ar")
        for wav, duration in zip(waves, durations, strict=True):
            yield resample_poly(wav[:int(duration * 44100)], 80, 147)

    return render


def prepare(wav):
    samples = np.asarray(wav).flatten()
    peak = np.max(np.abs(samples))
    if not np.isfinite(peak) or peak < .005:
        raise ValueError("Invalid peak")
    active = np.flatnonzero(np.abs(samples) > peak * .007)
    samples = samples[max(0, active[0] - 1700):active[-1] + 2400].copy()
    if len(samples) < 3600:
        raise ValueError("Unusually short word")
    fade = np.linspace(0, 1, 120)
    samples[:120] *= fade
    samples[-120:] *= fade[::-1]
    samples *= min(.87 / peak, .16 / np.sqrt(np.mean(samples ** 2)))
    return np.pad(samples, (1100, 1800))


def run(voice, render, size):
    jobs = inventory(voice)
    (AUDIO / voice).mkdir(exist_ok=True)
    work = [(p, r) for p, r in jobs.items() if not valid(p)]
    field = COLUMNS[voice]
    work.sort(key=lambda job: len(job[1][field]))
    print(voice, len(work), "pending of", len(jobs), flush=True)
    started = time.monotonic()
    failures = []
    for start in range(0, len(work), size):
        group = work[start:start + size]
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
        if start % (size * 10) == 0 or start + size >= len(work):
            print(voice, min(start + size, len(work)), "/", len(work), round(time.monotonic()-started,1),
                  "seconds, failed", failures, flush=True)
    return failures


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("voice", choices=["f1", "kore", "english", "msa"])
    parser.add_argument("--batch", type=int, default=24)
    args = parser.parse_args()
    if args.batch < 1:
        parser.error("Batch size must be positive")
    render = kore_engine() if args.voice == "kore" else f1_engine()
    voices = ("english", "msa") if args.voice == "f1" else (args.voice,)
    if sum(len(run(voice, render, args.batch)) for voice in voices):
        raise SystemExit("Some words need review")


if __name__ == "__main__":
    main()
