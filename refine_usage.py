"""Retry missed words and overly literal Arabic drafts using the local model."""

import json
import re
from concurrent.futures import ThreadPoolExecutor, as_completed

from draft import complete
from usage import DATA, normalize
from usage_special import CARDS


def tasks(row):
    if (row["english"], row["arabic"]) in CARDS or row["fixed"]:
        return
    fields = row["fields"]
    word = row["arabic"]
    en = row["english"]
    if not row["line"] and (
        normalize(word) not in normalize(fields["example"])
        or normalize(fields["example"]) == normalize(fields["example_msa"])
    ):
        yield (
            "example",
            f"""ترجم الجملة التالية للدارجة المغربية باستعمال كلمة «{word}» بمعنى {en}. اكتب الجملة بالدارجة بالحروف العربية فقط، بلا شرح.
{fields["translation"]}
{fields["example_msa"]}""",
        )
    if normalize(fields["definition_ary"]) == normalize(fields["definition_msa"]):
        yield (
            "definition",
            f"""شرح المعنى ديال «{word}» ({en}) بالدارجة المغربية بلا ما تعاود الكلمة. كتب غير جملة قصيرة بالحروف العربية.
{fields["definition_msa"]}""",
        )


def clean(text):
    return [
        re.sub(r"^[^:]{1,20}: *", "", s).strip(' \t"*')
        for s in text.splitlines()
        if s.strip()
    ]


if __name__ == "__main__":
    path = DATA / "usage-alternatives.jsonl"
    rows = json.loads((DATA / "usage.json").read_text("utf8"))
    done = set()
    if path.exists():
        for line in path.read_text("utf8").splitlines():
            data = json.loads(line)
            done.add((data["id"], data["task"]))
    with path.open("a", encoding="utf8") as out, ThreadPoolExecutor(48) as pool:
        jobs = {
            pool.submit(complete, prompt, row["id"], 38): (row["id"], task)
            for row in rows
            for task, prompt in tasks(row)
            if (row["id"], task) not in done
        }
        print(len(jobs), flush=True)
        for future in as_completed(jobs):
            key, task = jobs[future]
            result = {"id": key, "task": task, "text": clean(future.result())}
            out.write(json.dumps(result, ensure_ascii=False) + "\n")
            out.flush()
