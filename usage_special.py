"""Checked patterns for quantities and places with ambiguous English labels."""

import re

from usage import ROOT, csv

with (ROOT / "usage.tsv").open(encoding="utf8") as handle:
    CARDS = {
        (r["english"], r["arabic"]): list(r.values())[2:]
        for r in csv.DictReader(handle, delimiter="\t")
    }

COUNTRIES = {
    "france": ("فَرَنْسَا", "Paris", "باريس"),
    "spain": ("إِسْبَانِيَا", "Madrid", "مدريد"),
    "tunisia": ("تُونِس", "Tunis", "تونس"),
    "china": ("الصِّين", "Beijing", "بكين"),
    "emirates": ("الإِمَارَات العَرَبِيَّة المُتَّحِدَة", "Abu Dhabi", "أبو ظبي"),
    "saudi arabia": ("المَمْلَكَة العَرَبِيَّة السُّعُودِيَّة", "Riyadh", "الرياض"),
    "belgium": ("بَلْجِيكَا", "Brussels", "بروكسيل"),
    "palestine": ("فِلَسْطِين", "", ""),
    "morocco": ("المَغْرِب", "Rabat", "الرباط"),
    "switzerland": ("سُوِيسْرَا", "Bern", "برن"),
    "japan": ("اليَابَان", "Tokyo", "طوكيو"),
    "egypt": ("مِصْر", "Cairo", "القاهرة"),
    "germany": ("أَلْمَانِيَا", "Berlin", "برلين"),
    "portugal": ("البُرْتُغَال", "Lisbon", "لشبونة"),
    "italy": ("إِيطَالِيَا", "Rome", "روما"),
    "algeria": ("الجَزَائِر", "Algiers", "الجزائر"),
    "mauritania": ("مُورِيتَانِيَا", "Nouakchott", "نواكشوط"),
    "greece": ("اليُونَان", "Athens", "أثينا"),
    "united states": ("الوِلَايَات المُتَّحِدَة", "Washington, D.C.", "واشنطن"),
    "united kingdom": ("المَمْلَكَة المُتَّحِدَة", "London", "لندن"),
    "qatar": ("قَطَر", "Doha", "الدوحة"),
}
UNITS = [
    "zero",
    "one",
    "two",
    "three",
    "four",
    "five",
    "six",
    "seven",
    "eight",
    "nine",
    "ten",
    "eleven",
    "twelve",
    "thirteen",
    "fourteen",
    "fifteen",
    "sixteen",
    "seventeen",
    "eighteen",
    "nineteen",
]
NUMBERS = dict(zip(UNITS, range(20)))
for n, tens in enumerate(
    ["twenty", "thirty", "forty", "fifty", "sixty", "seventy", "eighty", "ninety"], 2
):
    NUMBERS[tens] = 10 * n
    for k in range(1, 10):
        NUMBERS[tens + " " + UNITS[k]] = 10 * n + k
NUMBERS.update(hundred=100, thousand=1000, million=1000000, billion=1000000000)
FRACTIONS = dict(
    zip(
        ["third", "fourth", "fifth", "sixth", "seventh", "eighth", "ninth", "tenth"],
        ["ثُلُث", "رُبْع", "خُمُس", "سُدُس", "سُبُع", "ثُمُن", "تُسْع", "عُشْر"],
    )
)


def special(r):
    en, dar = r["english"], r["arabic"]
    ar = re.sub("[ً-ْٰـ]", "", r["msa"])
    if (en, dar) in CARDS:
        corrections = {
            "شكون": "مَنْ",
            "وقتاش": "مَتَى",
            "فوقاش": "مَتَى",
            "إمتا": "مَتَى",
            "هادا": "هَذَا",
            "داك": "ذَلِكَ",
            "هاداك": "ذَلِكَ",
            "هاديك": "تِلْكَ",
            "لالة": "السَّيِّدَة",
            "عقباليك": "أَتَمَنَّى لَكَ مِثْلَ ذَلِكَ",
            "لا": "لَا",
            "غير": "غَيْر",
            "إلا أخره": "إِلَى آخِرِهِ",
            "طبلة": "طَاوِلَة",
            "دبّانة": "ذُبَابَة",
            "ليمن": "يَمِين",
            "صحيح": "صَحِيح",
        }
        return CARDS[en, dar], corrections.get(dar, "")
    if en in COUNTRIES:
        fixed, city, arabic_city = COUNTRIES[en]
        ar = re.sub("[ً-ْٰـ]", "", fixed)
        title = en.title()
        if en in ("emirates", "united states", "united kingdom"):
            title = "the " + title
        if city:
            meaning = [
                f"The country whose capital is {city}.",
                f"الدولة التي عاصمتها {arabic_city}.",
                f"البلاد اللي العاصمة ديالها هي {arabic_city}.",
            ]
            if en == "switzerland":
                meaning = [
                    "A country in central Europe where the federal government sits in Bern.",
                    "بلد في وسط أوروبا مقر حكومته الفدرالية في برن.",
                    "بلاد فوسط أوروبا، الحكومة الفدرالية ديالها كاينة فبرن.",
                ]
        else:
            meaning = [
                "A land in the eastern Mediterranean that includes Jerusalem and Gaza.",
                "أرض في شرق البحر المتوسط تضم القدس وغزة.",
                "أرض فشرق البحر المتوسط فيها القدس وغزة.",
            ]
        return meaning + [
            f"We learned about {title} in geography class.",
            f"تعلّمنا عن {ar} في درس الجغرافيا.",
            f"قرينا على {dar} فدرس الجغرافيا.",
        ], fixed
    if en in NUMBERS and "numbers" in r["source"]:
        n = NUMBERS[en]
        fixed = ""
        if 91 <= n <= 99:
            fixed = [
                "وَاحِد",
                "اِثْنَان",
                "ثَلَاثَة",
                "أَرْبَعَة",
                "خَمْسَة",
                "سِتَّة",
                "سَبْعَة",
                "ثَمَانِيَة",
                "تِسْعَة",
            ][n - 91] + " وَتِسْعُون"
            ar = re.sub("[ً-ْٰـ]", "", fixed)
        return [
            f"The number {n}, just before {n + 1}.",
            f"العدد {n} الذي يسبق {n + 1} مباشرة.",
            f"العدد {n} اللي كيجي قبل {n + 1} مباشرة.",
            f"The answer is {en}.",
            f"الجواب هو {ar}.",
            f"الجواب هو {dar}.",
        ], fixed
    if en.startswith("one-") and en[4:] in FRACTIONS:
        n = list(FRACTIONS).index(en[4:]) + 3
        fixed = FRACTIONS[en[4:]]
        ar = re.sub("[ً-ْٰـ]", "", fixed)
        return [
            f"One of {n} equal parts.",
            f"جزء واحد من {n} أجزاء متساوية.",
            f"طرف واحد من {n} طراف قد قد.",
            f"I ate {en} of the cake.",
            f"أكلت {ar} الكعكة.",
            f"كليت {dar} ديال الكيكة.",
        ], fixed
    return None, ""
