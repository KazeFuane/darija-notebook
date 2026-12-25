"""Render the Moroccan voice comparison from the original pilot manifest."""
import json
import os
from pathlib import Path

os.environ["HF_HUB_OFFLINE"] = "1"
os.environ["HF_HUB_DISABLE_PROGRESS_BARS"] = "1"

import numpy as np
import soundfile as sf
import torch
from omnivoice import OmniVoice

MODEL = Path("database/audio-models/kore")
AUDIO = Path("public/audio")


def load_model():
    if not (MODEL / "audio_tokenizer/model.safetensors").is_file():
        raise FileNotFoundError("Install the Kore model and its audio decoder first.")
    gpu = torch.cuda.is_available()
    return OmniVoice.from_pretrained(
        str(MODEL), device_map="cuda:0" if gpu else "cpu",
        dtype=torch.float16 if gpu else torch.float32,
    ).eval()


def render(model, prompts, duration, seed):
    torch.manual_seed(seed)
    with torch.inference_mode():
        return model.generate(
            text=prompts, language="ary", duration=duration,
            num_step=32, guidance_scale=2.0, postprocess_output=False,
            pad_duration=0, fade_duration=0,
        )


def shape_clip(audio, rate):
    """Keep quiet consonants and add a short pause at the beginning and end."""
    samples = np.asarray(audio).flatten()
    peak = np.abs(samples).max()
    if not np.isfinite(peak) or peak < 0.005:
        raise ValueError("Empty or invalid audio")
    active = np.flatnonzero(np.abs(samples) > peak * .008)
    samples = samples[max(0, active[0] - rate // 17):active[-1] + rate // 12].copy()
    if len(samples) < rate * .25:
        raise ValueError("Check unusually short clip")
    fade = np.linspace(0, 1, rate // 200)
    samples[:len(fade)] *= fade
    samples[-len(fade):] *= fade[::-1]
    samples *= min(.88 / peak, .12 / np.sqrt(np.mean(samples ** 2)))
    return np.pad(samples, (rate // 16, rate // 10))


def render_pilot(model, entries):
    # Batch order affects seeded sampling. Keep the groups used for the listening test.
    outputs = {}
    for start in range(0, len(entries), 5):
        ids = list(entries)[start:start+5]
        prompts = [entries[key]["arabic"] + "." for key in ids]
        outputs.update(zip(ids, render(model, prompts, 1.0, 240 + start), strict=True))

    # Shorter, explicitly vowelled prompts helped separate the initial consonants.
    prompts = ["زَنْقَة.", "كْتَاب.", "مْدْرَسَة.", "مْدِينَة.", "تْلَاتَة."]
    ids = ["720", "7", "252", "688", "4413"]
    outputs.update(zip(ids, render(model, prompts, .92, 700), strict=True))
    takes = render(model, ["جوج.", "نهار.", "دابا.", "حوتة.", "البارح."], .92, 715)
    outputs["4412"], outputs["303"] = takes[:2]
    return outputs


def match_level(clip, original):
    """Match RMS volume with headroom for peaks."""
    target = np.sqrt(np.mean(original ** 2))
    return clip * min(.92 / np.max(np.abs(clip)), target / np.sqrt(np.mean(clip ** 2)))


def main():
    entries = json.loads((AUDIO / "pilot.json").read_text(encoding="utf-8"))
    model = load_model()
    print("Loaded", model.device, model.sampling_rate, flush=True)
    for key, clip in render_pilot(model, entries).items():
        original, _ = sf.read(AUDIO / f"{key}-arabic.wav")
        output = match_level(shape_clip(clip, model.sampling_rate), original)
        sf.write(AUDIO / f"{key}-kore.wav", output, model.sampling_rate, subtype="PCM_16")
        print(entries[key]["english"], round(len(output) / model.sampling_rate, 2), flush=True)


if __name__ == "__main__":
    main()
