"""Select trilingual drafts. Mismatches stay visibly marked for review."""

import json
import re
from collections import Counter
from difflib import SequenceMatcher

from msa import translate
from msa_candidates import ipa
from usage import DATA, FIELDS, corpus, normalize, pending
from usage_special import special
from usage_translate import load

# Common colloquial correspondences for conservative fallback when both
# translators drop the subject or output Latin script.
PHRASES = {
    "شيء ما": "شي حاجة",
    "شخص ما": "شي واحد",
    "في الصباح": "فالصباح",
    "هذا الصباح": "هاد الصباح",
    "كل يوم": "كل نهار",
    "الليلة الماضية": "البارح بالليل",
    "في المساء": "فالعشية",
    "في المنزل": "فالدار",
    "في البيت": "فالدار",
    "في المدرسة": "فالمدرسة",
    "إلى المدرسة": "للمدرسة",
    "إلى المنزل": "للدار",
    "الأسبوع الماضي": "السيمانة اللي فاتت",
    "الأسبوع المقبل": "السيمانة الجاية",
    "من أجل": "باش",
    "على سبيل المثال": "مثلا",
    "على الفور": "دغيا",
    "يجب أن": "خاص",
    "أريد أن": "بغيت",
    "أحتاج إلى": "خاصني",
    "بحاجة إلى": "محتاج ل",
    "أحب أن": "كيعجبني",
    "يمكنك أن": "تقدر",
    "يمكن أن": "يقدر",
    "الذي": "اللي",
    "الذين": "اللي",
    "التي": "اللي",
    "حيث": "فين",
    "جدا": "بزاف",
    "جيد": "مزيان",
    "ماذا": "شنو",
    "كيف": "كيفاش",
    "أين": "فين",
    "لماذا": "علاش",
    "بسرعة": "بالزربة",
    "الكثير": "بزاف",
    "كثيرا": "بزاف",
    "شيء": "شي حاجة",
    "شخص": "واحد",
    "مكان": "بلاصة",
    "نوع": "نوع",
    "أو": "ولا",
    "الآن": "دابا",
    "أمس": "البارح",
    "لدي": "عندي",
    "لديه": "عندو",
    "لديها": "عندها",
    "نحن": "حنا",
    "هل": "واش",
    "عندما": "ملي",
    "قبل": "قبل",
    "بعد": "من بعد",
    "هذا": "هاد",
    "هذه": "هاد",
    "ذلك": "داك",
    "تلك": "ديك",
    "أريد": "بغيت",
    "ذهبت": "مشيت",
    "ذهب": "مشى",
    "السيارة": "الطوموبيل",
    "المنزل": "الدار",
    "البيت": "الدار",
    "الطريق": "الطريق",
    "اشترى": "شرى",
    "اشتريت": "شريت",
    "المتجر": "الحانوت",
    "الماء": "الما",
    "المال": "الفلوس",
    "العمل": "الخدمة",
    "الطعام": "الماكلة",
    "الأطفال": "الدراري",
    "الطفل": "الدرّي",
    "الأشخاص": "الناس",
    "امرأة": "مرا",
    "رجل": "راجل",
    "أعطاني": "عطاني",
    "رأيت": "شفت",
    "يوميا": "كل نهار",
    "صباحا": "فالصباح",
    "مساء": "فالعشية",
    "دائما": "ديما",
    "غالبا": "فالغالب",
    "أحيانا": "شي مرات",
    "كلما": "كل ما",
    "كثير": "بزاف",
    "الأصدقاء": "الصحاب",
    "صديقي": "صاحبي",
    "صديقتي": "صاحبتي",
    "المدينة": "المدينة",
    "ملابس": "حوايج",
    "الملابس": "الحوايج",
    "الناس": "الناس",
    "الرجل": "الراجل",
    "المرأة": "المرا",
    "السماء": "السما",
    "يستطيع": "يقدر",
    "لديهم": "عندهم",
    "جاء": "جا",
    "جاءت": "جات",
    "أخذت": "خديت",
    "بدأت": "بدات",
    "الوقت": "الوقت",
    "يعتبر": "كيتعتبر",
    "يكون": "كيكون",
    "تكون": "كتكون",
    "توجد": "كاينة",
    "يوجد": "كاين",
    "يستعمل": "كيستعمل",
    "ليس": "ماشي",
    "ليست": "ماشي",
    "لأن": "حيت",
    "هنا": "هنا",
    "كيفية": "كيفاش",
    "العديد من": "بزاف ديال",
    "مجموعة من": "مجموعة ديال",
    "شعور": "إحساس",
    "بشكل جيد": "مزيان",
    "يرجى": "عافاك",
    "يستخدم": "كيتستعمل",
    "تعني": "كتعني",
    "يعني": "كيعني",
    "يحتوي": "فيه",
    "تحتوي": "فيها",
    "يشعر": "كيحس",
    "يشير": "كيدل",
    "يتعلق": "كيتعلق",
    "يحدث": "كيوقع",
    "يجعل": "كيخلي",
    "يعمل": "كيخدم",
    "يحتاج": "كيحتاج",
    "يحب": "كيبغي",
    "يعيش": "كيعيش",
    "يساعد": "كيعاون",
    "يسبب": "كيسبب",
    "في": "ف",
    "إلى": "ل",
    "هناك": "كاين",
    "عند": "عند",
    "فقط": "غير",
    "أيضا": "حتى هو",
}
PATTERN = re.compile(
    r"(?<!\w)(" + "|".join(sorted(PHRASES, key=len, reverse=True)) + r")(?!\w)"
)


def strip(text):
    return re.sub("[ً-ْـٰ]", "", text).strip()


def tokens(text):
    return re.findall("[ء-يڭگڤپ]+", normalize(text))


def stems(text):
    return {w.removeprefix("ال") for w in tokens(text) if len(w) > 2}


def matches(head, text):
    key = normalize(head)
    if len(key) < 3:
        return key in tokens(text)
    return key in normalize(text) or (
        key.endswith("ة") and key[:-1] + "ت" in normalize(text)
    )


def transfer(text, row=None):
    text = strip(text)
    if row:
        source, target = strip(row["msa"]), row["arabic"]
        # Keep the actual Darija headword in the same grammatical position.
        if source and len(source) > 1:
            text = re.sub(
                r"(?<!\w)(وال|بال|ال|و|ل|ب)?" + re.escape(source) + r"(?!\w)",
                lambda m: (m[1] or "") + "@" if not target.startswith("ال") else "@",
                text,
            )
    text = PATTERN.sub(lambda m: PHRASES[m[0]], text.removeprefix("لقد "))
    text = re.sub(r"(^| )([فل]) ", r"\1\2", text)
    text = re.sub(r"(^| )هاد ([^ا ])", r"\1هادا \2", text)
    if row:
        text = text.replace("@", row["arabic"])
    return text


def tidy(text):
    value = re.sub(r"\s+", " ", text).strip(" -|")
    value = re.sub(r"(\b\w{2,}\b)(?: \1)+", r"\1", value)
    return value if value.endswith((".", "!", "?", "؟")) else value + "."


def select(msa, candidates, known, row=None):
    fallback = transfer(msa, row)
    reference = stems(msa) | stems(fallback)
    scores = []
    for value in candidates:
        words = tokens(value)
        if (
            len(words) < 2
            or re.search("[A-Za-z<>|]", value)
            or len(words) > 2 * len(tokens(msa)) + 3
        ):
            continue
        if len(set(words)) < 0.68 * len(words):
            continue
        overlap = len(reference & stems(value)) / max(len(reference), 1)
        unknown = sum(w not in known for w in words) / len(words)
        score = overlap - unknown + 0.15
        if row and matches(row["arabic"], value):
            score += 0.7
        scores.append((score, value))
    baseline = 0.28 if fallback != strip(msa) else -0.18
    if row and matches(row["arabic"], fallback):
        baseline += 0.55
    scores.append((baseline, fallback))
    winner = max(scores)[1]
    return tidy(winner), winner == fallback


def local_alternatives():
    path = DATA / "usage-alternatives.jsonl"
    candidates = {}
    if path.exists():
        for line in path.read_text("utf8").splitlines():
            record = json.loads(line)
            if len(record["text"]) == 1:
                candidates[record["id"], record["task"]] = record["text"][0]
    return candidates


def alternative(text, reference, current, known, head=""):
    # Keep additional candidates only when the vocabulary agrees with the source.
    if not text or re.search(r"[^ء-يً-ْڭگپڤآ ،؟!.؛،]", text):
        return current
    if head and (not matches(head, text) or text.startswith(head + "،")):
        return current
    if len(tokens(text)) < 3 or len(tokens(text)) > 2 * len(tokens(reference)) + 2:
        return current
    if normalize(text) == normalize(reference):
        return current
    if len(set(tokens(text))) < len(tokens(text)) * 0.8:
        return current
    anchors = stems(reference) | stems(current) | stems(transfer(reference))
    anchors -= stems(head)
    if not (anchors & stems(text)):
        return current
    if sum(word not in known for word in tokens(text)) > 1:
        return current
    converted = transfer(text)
    if head and not matches(head, converted):
        return current
    return tidy(converted)


def build():
    rows = pending()
    pairs = corpus(rows)
    parallel = translate([pair[2] for pair in pairs.values()])
    drafts = load(DATA / "drafts.jsonl")
    translations = load(DATA / "darija-options.jsonl")
    alternatives = local_alternatives()
    known = Counter(tokens((DATA / "sentences.csv").read_text("utf8")))
    result = []
    for row in rows:
        key = row["id"]
        card, fixed = special(row)
        flags = []
        line = None
        if not card:
            if key not in drafts or key not in translations:
                continue
            draft = drafts[key]
            if row["revision"] != draft["revision"]:
                continue
            en, msa, sentence, example = draft["fields"]
            candidates = translations[key]
            dar, fallback = select(
                msa, [candidates["ar"][0], candidates["en"][0]], known
            )
            dar_example, used_rules = select(
                example, [candidates["ar"][1], candidates["en"][1]], known, row
            )
            pair = pairs.get(key)
            if (
                pair
                and not (
                    matches(row["arabic"], dar_example) and matches(row["msa"], example)
                )
                and matches(row["msa"], parallel[pair[2]])
                and len(tokens(parallel[pair[2]])) >= 2
                and not re.search("[A-Za-z]", parallel[pair[2]])
            ):
                sentence = pair[2]
                example = parallel[sentence]
                dar_example = tidy(pair[3])
                line = pair[1]
                used_rules = False
            elif (
                pair
                and SequenceMatcher(
                    None,
                    normalize(sentence).strip(".?!"),
                    normalize(pair[2]).strip(".?!"),
                ).ratio()
                > 0.94
            ):
                dar_example = tidy(pair[3])
                line = pair[1]
                used_rules = False
            if not line:
                revised = alternative(
                    alternatives.get((key, "example")),
                    example,
                    dar_example,
                    known,
                    row["arabic"],
                )
                if revised != dar_example:
                    dar_example = revised
                    used_rules = True
            if normalize(msa) == normalize(dar):
                dar = alternative(
                    alternatives.get((key, "definition")), msa, dar, known
                )
                fallback = True
            card = [
                tidy(en),
                tidy(msa),
                dar,
                tidy(sentence),
                tidy(example),
                dar_example,
            ]
            if fallback or used_rules:
                flags.append("wording")
            if not matches(row["arabic"], dar_example) or not matches(
                row["msa"], example
            ):
                flags.append("sense")
            if row["english"].lower().removeprefix("to ") not in sentence.lower():
                flags.append("form")
        result.append(
            {
                "id": key,
                "revision": row["revision"],
                "english": row["english"],
                "arabic": row["arabic"],
                "fields": dict(zip(FIELDS, card)),
                "flags": flags,
                "line": line,
                "original_msa": row["msa"],
                "fixed": fixed,
                "ipa": ipa(fixed) if fixed else "",
            }
        )
    print(
        len(result),
        Counter(f for r in result for f in r["flags"]),
        sum(bool(r["line"]) for r in result),
    )
    (DATA / "usage.json").write_text(json.dumps(result, ensure_ascii=False), "utf8")


if __name__ == "__main__":
    build()
