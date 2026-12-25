# Darija Notebook

## Run locally

From this folder, use PHP 8 with pdo_sqlite enabled. Run `php -S 127.0.0.1:8073 -t public` and open http://127.0.0.1:8073/. Stop with Ctrl+C. Restart with the same command.

## Offline pronunciation library

Open [Listen](http://127.0.0.1:8074/listen.php) to search the whole dictionary. Tap one word, compare a row or play the current page. Speed ranges from 0.75× to 1.25×. Press Escape or tap the active control to stop. The same recordings appear on the dictionary cards, including saved word-family forms.

Kore reads Moroccan Darija. [Supertonic 3](https://huggingface.co/Supertone/supertonic-3) F1 reads English and Standard Arabic. Playback is offline and only needs the WAV files, MP3 files and manifest under `public/audio`. Keep that folder with the PHP app and database. All audio is synthetic and may contain pronunciation errors.

Open **Examples** on any entry to hear the three sentences. In [Listen → Examples](http://127.0.0.1:8074/listen.php?examples=1), search by headword or spelling, tap a sentence to replay it or use **Compare** to hear its translations in order. Switching between Words and Examples keeps your search. The two role-switching dialogues also have audio in English and Darija. Definitions remain text-only.

Run `php check-audio.php` to check coverage against the current database. The first 20 entries preserve the preview recordings. Other filenames are derived from the exact headword, with IPA and Latin spelling included for Darija. Shared spellings can reuse audio. Sentence filenames use the complete text and language-specific folder. An edited word or sentence without a matching file appears as pending in Listen. Draft family forms without a saved dictionary entry are excluded.

### Generating audio for new entries

From the project root, use the local Python environment set up for the full library. These commands skip valid files and can be resumed. The database is opened read-only. Run the two batches sequentially to minimize GPU memory use.

```powershell
.\database\kore-env\Scripts\python.exe audio_library.py kore --batch 16
.\database\kore-env\Scripts\python.exe audio_library.py f1 --batch 24
.\database\kore-env\Scripts\python.exe audio_examples.py english
.\database\kore-env\Scripts\python.exe audio_examples.py kore
.\database\kore-env\Scripts\python.exe audio_examples.py msa
php check-audio.php
```

To rebuild the environment on another machine, use Python 3.11 with matching PyTorch and torchaudio builds (tested with 2.8.0). Install `omnivoice==0.2.1`, `transformers==5.8.1`, `scipy`, `soundfile==0.14.0` with MP3 support and `supertonic==1.3.1`. The example scripts use PHP CLI to read the family dialogues. For CUDA support with F1, replace the CPU `onnxruntime` package with `onnxruntime-gpu==1.23.2`. Download the three model folders below once. Python environments and model weights are excluded from the portable ZIP.

### Original preview and model files

```sh
python -c "from huggingface_hub import snapshot_download; snapshot_download('Supertone/supertonic-3',revision='3cadd1ee6394adea1bd021217a0e650ede09a323',allow_patterns=['onnx/*','voice_styles/F*.json','LICENSE','config.json'],local_dir='database/audio-models/supertonic-3')"
```

Review the entry IDs and pronunciation cues in `audio_pilot.py` before running `python audio_pilot.py` offline to replace the pilot clips. No dictionary text is sent to a speech service.

### Comparing Moroccan Darija voices

Open [Darija voices](http://127.0.0.1:8074/listen.php?voices=1) to compare the original 20 words. Each row plays the earlier F1 Darija clip followed by Kore. This comparison is the only place that still uses F1 for Darija.

The new synthetic recordings use [ai-ssam’s Darija OmniVoice Kore v1](https://huggingface.co/ai-ssam/darija-omnivoice-kore-v1) with the Moroccan Arabic language code `ary`. The model author describes [training on 8,400 synthetic Darija recordings](https://epistemicnoise.com/projects/training-a-voice/). The model is licensed under [CC BY-NC 4.0](https://creativecommons.org/licenses/by-nc/4.0/). These clips are for noncommercial evaluation and still need Moroccan speaker review.

Download the pinned speech model and [Higgs audio tokenizer](https://huggingface.co/eustlb/higgs-audio-v2-tokenizer) once. The optional `audio_kore.py` script regenerates only the original 20 Kore clips.

```sh
python -c "from huggingface_hub import snapshot_download; snapshot_download('ai-ssam/darija-omnivoice-kore-v1',revision='c50b31e20529f308970e3c37f5f9270eca870659',local_dir='database/audio-models/kore')"
python -c "from huggingface_hub import snapshot_download; snapshot_download('eustlb/higgs-audio-v2-tokenizer',revision='0e3a9177c2991016b8e5e17d23aa474ee665bef2',local_dir='database/audio-models/kore/audio_tokenizer')"
```

## Word families

Search for **turn** or **beside**, or try a form such as **noubti**, **حداك** or **your turn**. A tree groups related forms for turn, beside, with, have and in. The highlighted Latin endings show what changes. Open a branch for its dictionary entry. **Swap roles** switches between two examples for turn and beside. You can also search for either sentence, such as “He's beside you” or “You're beside him”.

Each family counts as one result before pagination. Review shows only flagged saved forms. A row marked **Draft** is a proposed form missing from the database. In the local editor, **Add entry** prefills its spelling and meaning. Saving the matching entry replaces that draft in the tree.

The catalogue in `word-families.php` matches normalized Arabic spelling and English meaning together. This keeps distinct senses separate. Add a family there to group more entries. The database retains each form and its own review status. Changing its Arabic spelling or English meaning may require updating the catalogue.

## Manage vocabulary

Open http://127.0.0.1:8074/admin.php or select Add word. Enter the Darija word in Arabic and Latin script, the Modern Standard Arabic equivalent and the English meaning. Use commas between alternate spellings. The optional IPA fields accept readings with or without slashes. Save each distinct meaning separately.

Saving makes the word searchable immediately. Use Edit word on its dictionary card to add definitions, parallel examples, source, region or speaker review later. The editor trusts local users and is intended for the loopback server above.

## Bulk vocabulary

Run `./import.ps1` in PowerShell to cache and load 26 vocabulary files from [DODa](https://github.com/darija-open-dataset/dataset/tree/feb88ff23153283c47d83dd677b432fe0cbac15a), © 2024 aissam & hamza, [CC BY-NC 4.0](https://creativecommons.org/licenses/by-nc/4.0/). Noncommercial use only under this license. The importer groups normalized Arabic and English pairs, combines spellings and records the source files and revision. Repeated runs skip previously imported pairs, including edited entries. Standard Arabic is optional. IPA and translations require separate enrichment.

## Offline Standard Arabic enrichment

After importing vocabulary, run `python -X utf8 msa_candidates.py` then `php fill-msa.php`. The first command uses the local models and cached word list in database/msa. The second fills entries where both MSA fields are empty, skipping edits made since generation. The dictionary itself only needs PHP and SQLite.

Candidates use Arabic headwords and pronunciation data adapted from [Wiktionary contributors via Kaikki](https://kaikki.org/dictionary/Arabic/) under [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/), the English–Arabic Argos model, a correction glossary, Shakkala vowel predictions and pronunciation rules. Review the intended sense, vowel marks and IPA before treating a draft as verified.

## Definitions and examples

Each card has definitions and a parallel example in English, Moroccan Darija and Standard Arabic. **Review flagged drafts** filters the current search. A wording flag marks a rule-based Darija adaptation, a sense flag indicates a missing literal Arabic match, and a form flag indicates an English example with a different surface form. Inflection can trigger these checks. Unflagged drafts still need speaker review.

The local batch used Qwen 3.5 4B, [DODa sentences](https://github.com/darija-open-dataset/dataset/tree/feb88ff23153283c47d83dd677b432fe0cbac15a/sentences), [English to Darija](https://huggingface.co/essprod/darija-mt-onnx), [MSA to Darija](https://huggingface.co/oddadmix/50M-Darija-MSA-v1), Argos and local vocabulary corrections. The dictionary serves saved text directly from SQLite.

With the existing local models and Qwen running on loopback port 18741 via llama-server, the batch order is `python -X utf8 draft.py`, `python -X utf8 usage_translate.py`, `python -X utf8 assemble_usage.py`, then `php fill-usage.php`. The assembler also reads usage.tsv for selected entries. Checkpoints in database/msa belong to this database. The final step skips stale revisions and preserves completed fields. Back up the database before running a new batch.

## Storage

The repository includes a populated database/darija.db. Local edits change this tracked file. If it is missing, the first dictionary request creates a smaller database from sample.sql and schema.sql in a transaction. The eight AI-assisted teaching examples and IPA readings await speaker review. Each entry represents one sense. The terms table stores searchable spellings and normalized keys. Search ignores Arabic vowel marks and common alif differences and ranks exact matches first.

The local models, import caches, checkpoints and backups are excluded from Git. They are unnecessary for browsing or editing the saved dictionary.

To back up vocabulary, stop the local server and copy database/darija.db to a separate location. Keep this file when updating the code. Editing sample.sql only affects new databases.

Start typing to see up to six matches from the local dictionary. Choose one by clicking, tapping or using the arrow keys and Enter. Escape closes the list. Enter without a selection searches for the text you typed.

If no word starts with your query, the dictionary checks for close spellings from three characters onward. It allows one change for short words and two for words of six or more characters. Swapping adjacent letters counts as one change. Searches with no results also show suggested corrections when available.

Run `php test.php` for search and suggestion checks using an isolated in-memory database.

Conceptual inspiration came from Yassir El Attar's Linguistic Roadmap to Darija.
