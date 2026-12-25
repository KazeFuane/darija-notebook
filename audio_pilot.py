"""Render the 20-word pilot with local Supertonic 3 weights. Run from the project root."""
import json
from pathlib import Path
import sqlite3

import numpy as np
import soundfile as sf
from supertonic import TTS

# Entry ID, English sense, and synthesis spellings with explicit vowels.
# Keep these independent of the dictionary's display spellings.
WORDS = [
    (244, "coffee", "قَهْوَا", "قَهْوَة"),
    (720, "street", "زَنْقَا", "شَارِعْ"),
    (303, "day", "نْهَارْ", "يَوْمْ"),
    (111, "hello", "أَهْلًا", "مَرْحَبًا"),
    (874, "fish", "حُوتَا", "سَمَكَة"),
    (1, "how", "كِيفَاشْ", "كَيْفَ"),
    (2, "where", "فِينْ", "أَيْنَ"),
    (3, "why", "عْلَاشْ", "لِمَاذَا"),
    (4, "now", "دَابَا", "الْآنْ"),
    (276, "yesterday", "لْبَارَحْ", "أَمْسْ"),
    (6, "house", "دَارْ", "بَيْتْ"),
    (7, "book", "كْتَابْ", "كِتَابْ"),
    (252, "school", "مْدْرَسَا", "مَدْرَسَة"),
    (688, "city", "مْدِينَة", "مَدِينَة"),
    (640, "money", "فْلُوسْ", "مَالْ"),
    (911, "eye", "عِينْ", "عَيْنْ"),
    (2567, "big", "كْبِيرْ", "كَبِيرْ"),
    (2577, "beautiful", "زْوِينْ", "جَمِيلْ"),
    (4412, "two", "جُوجْ", "اِثْنَانْ"),
    (4413, "three", "تْلَاتَا", "ثَلَاثَة"),
]

OUT = Path("public/audio")


def prepare(audio, rate):
    """Trim long pauses, retain unvoiced consonants, and leave headroom."""
    samples = audio.flatten()
    peak = np.max(np.abs(samples))
    if not np.isfinite(peak) or peak < 0.01:
        raise ValueError("Empty or invalid waveform")
    active = np.flatnonzero(np.abs(samples) > peak * 0.007)
    start = max(0, active[0] - int(rate * 0.075))
    end = active[-1] + int(rate * 0.115)
    samples = samples[start:end]
    if len(samples) < rate * 0.20:
        raise ValueError("Unexpectedly short pronunciation")
    return np.pad(samples * (0.83 / peak), (int(rate * 0.04), int(rate * 0.08)))


def main():
    engine = TTS(model_dir="database/audio-models/supertonic-3", auto_download=False,
                 intra_op_num_threads=4)
    voice = engine.get_voice_style("F1")
    db = sqlite3.connect("file:database/darija.db?mode=ro", uri=True)
    db.row_factory = sqlite3.Row
    OUT.mkdir(parents=True, exist_ok=True)
    manifest = {}
    for entry_id, english, darija, msa in WORDS:
        row = db.execute("SELECT english, latin, arabic, msa FROM entries WHERE id=?", (entry_id,)).fetchone()
        if not row or row["english"] != english:
            raise ValueError(f"Check the entry for {english} before rendering.")
        manifest[entry_id] = dict(row)
        for field, text, lang in (("english", english, "en"), ("arabic", darija, "ar"), ("msa", msa, "ar")):
            np.random.seed(entry_id)
            audio, _ = engine.synthesize(text + ".", voice, lang=lang, total_steps=12, speed=0.94)
            samples = prepare(audio, engine.sample_rate)
            sf.write(OUT / f"{entry_id}-{field}.wav", samples, engine.sample_rate, subtype="PCM_16")
        print(english, flush=True)
    db.close()
    (OUT / "pilot.json").write_text(json.dumps(manifest, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
