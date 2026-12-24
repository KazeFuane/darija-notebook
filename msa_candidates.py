from msa import DATA, entries, plain, read_lexicon, translate
from collections import defaultdict
import json
import re
import numpy as np
import onnxruntime

def clean(value):
    value = " ".join(plain(value).strip("؟!،:()\". -").split())
    if not re.fullmatch("[ء-ي ]+", value):
        return ""
    return " ".join(dict.fromkeys(value.split()))

def vocalize(words):
    if not words:
        return {}
    vocab, symbols = [json.loads((DATA / (name+".json")).read_text("utf8"))
                      for name in ("input_vocab_to_int","output_int_to_vocab")]
    opts = onnxruntime.SessionOptions()
    opts.intra_op_num_threads = 4
    model = onnxruntime.InferenceSession(str(DATA/"shakkala_v3.onnx"), opts)
    results = {}
    for start in range(0,len(words),64):
        batch = words[start:start+64]
        x = np.zeros((len(batch),315), np.float32)
        for i, w in enumerate(batch):
            x[i,:len(w)] = [vocab.get(c,1) for c in w]
        labels = model.run(None, {"input":x})[0].argmax(-1)
        for word, output in zip(batch,labels):
            text = ""
            for c, label in zip(word,output):
                mark = symbols[str(label)]
                text += c
                if not mark.startswith("<") and mark != "ـ" and c != " ":
                    text += mark
            results[word] = re.sub(r"[ًٌٍَُِْ]+(?= |$)", "", text.replace("ّّ","ّ"))
    return results

def ipa(text):
    consonants = dict(zip("بتثجحخدذرزسشصضطظعغفقكلمنهوي", "b t θ d͡ʒ ħ x d ð r z s ʃ sˤ dˤ tˤ ðˤ ʕ ɣ f q k l m n h w j".split()))
    vowels = {"َ":"a","ِ":"i","ُ":"u","ً":"an","ٌ":"un","ٍ":"in","ٰ":"aː"}
    parts = []
    for word in text.split():
        units = re.findall(r"([ء-ي])([ً-ْٰ]*)", word)
        sounds = []
        if plain(word).startswith("ال") and len(units)>2:
            sun = units[2][0] in "تثدذرزسشصضطظلن"
            sounds.append("ʔa" if sun else "ʔal")
            units = units[2:]
            if sun and "ّ" not in units[0][1]:
                units[0] = (units[0][0],units[0][1]+"ّ")
        for i,(letter,marks) in enumerate(units):
            vowel = "".join(vowels.get(s,"") for s in marks)
            if letter in "اى" and i:
                if sounds[-1].endswith("an"):
                    continue
                sounds[-1] = sounds[-1].removesuffix("a")+"aː"
                continue
            if letter in "وي" and i and not marks.strip("ْ"):
                short = "i" if letter=="ي" else "u"
                if sounds[-1].endswith(short):
                    sounds[-1] += "ː"
                    continue
            if letter == "ة":
                if i and not sounds[-1].endswith(("a", "aː")):
                    sounds.append("a")
                continue
            if letter == "آ":
                sounds.append("ʔaː")
                continue
            sound = consonants.get(letter,"ʔ")
            if not i and letter in "اأإ" and not vowel:
                vowel = "i" if letter in "اإ" else "a"
            sounds.append(sound * (2 if "ّ" in marks else 1) + vowel)
        parts.append("".join(sounds))
    return " ".join(parts)

def build():
    rows = entries()
    if not rows:
        return []
    by_gloss = defaultdict(list)
    by_word = defaultdict(list)
    for record in read_lexicon():
        by_word[record[0]].append(record)
        for key in set(record[4]):
            by_gloss[key].append(record)
    glossary = {r["english"].strip().lower() for r in rows}
    translations = translate(glossary)
    overrides = json.loads((DATA.parent.parent/"msa-fixes.json").read_text("utf8"))
    output = []
    for row in rows:
        key = row["english"].strip().lower()
        pos = row["grammar"].split(" / ")[0].lower().replace("adjective","adj").replace("adverb","adv")
        guess = clean(translations[key])
        local = plain(row["arabic"])
        fixed = overrides.get(local+"|"+key, overrides.get(key))
        choices = [r for r in by_gloss[key.removeprefix("to ")] if not pos or r[2] == pos]
        if fixed:
            guess = plain(fixed)
            choices = [r for r in by_word[guess] if key in r[4] and (not pos or r[2]==pos)
                       and (fixed == guess or fixed == r[1])]
        def score(record):
            word, head, tag, reading, glosses = record
            return (12*(word == local) + 10*(word in (guess,guess.removeprefix("ال"))) +
                    3*(glosses[0]==key) + 2*bool(reading) + (tag=="noun"))
        method = "model"
        reading = ""
        if choices:
            word, head, tag, reading, glosses = max(choices,key=score)
            method = "lexicon"
        else:
            head = fixed or guess
            if fixed:
                method = "glossary"
            if not head:
                print("unresolved", key, local)
                continue
        output.append(dict(row, msa=head, msa_ipa=reading, method=method))
    needed = sorted({r["msa"] for r in output if r["msa"] == plain(r["msa"])})
    marked = vocalize(needed)
    for r in output:
        r["msa"] = marked.get(r["msa"],r["msa"])
        estimated = ipa(r["msa"])
        # A dictionary pronunciation can belong to a different vowel pattern.
        reference = r["msa_ipa"]
        if not reference or re.sub("[aiu]", "", reference) == re.sub("[aiu]", "", estimated):
            r["msa_ipa"] = estimated
    return output

if __name__ == "__main__":
    from collections import Counter
    candidates = build()
    print(Counter(r["method"] for r in candidates))
    (DATA/"candidates.json").write_text(json.dumps(candidates,ensure_ascii=False), "utf8")
