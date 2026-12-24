import json

import numpy as np
import onnxruntime as ort
import tokenizers

from msa import DATA


class Dialect:
    def __init__(self):
        base = DATA / "dialect"
        config = json.loads((base / "tokenizer.json").read_text("utf8"))
        config["normalizer"] = None
        self.tokenizer = tokenizers.Tokenizer.from_str(json.dumps(config)).compile()
        opts = ort.SessionOptions()
        opts.intra_op_num_threads = 4
        self.encoder = ort.InferenceSession(
            str(base / "encoder_model_quantized.onnx"), opts
        )
        self.decoder = ort.InferenceSession(
            str(base / "decoder_model_merged_quantized.onnx"), opts
        )

    def translate(self, texts):
        encoded = [self.tokenizer.encode(t).ids for t in texts]
        size = len(encoded)
        ids = np.full((size, max(map(len, encoded))), 62801, dtype=np.int64)
        for i, tokens in enumerate(encoded):
            ids[i, : len(tokens)] = tokens
        mask = (ids != 62801).astype(np.int64)
        encoder = self.encoder.run(None, {"input_ids": ids, "attention_mask": mask})[0]
        feed = {
            "encoder_hidden_states": encoder,
            "encoder_attention_mask": mask,
            "input_ids": np.full((size, 1), 62801, dtype=np.int64),
            "use_cache_branch": np.array([False]),
        }
        past = [
            p.name
            for p in self.decoder.get_inputs()
            if p.name.startswith("past_key_values")
        ]
        for key in past:
            feed[key] = np.empty((size, 8, 0, 64), dtype=np.float32)
        outputs = [[] for _ in texts]
        finished = set()
        for step in range(40):
            logits, *cache = self.decoder.run(None, feed)
            for name, tensor in zip(past, cache):
                if not step or ".decoder." in name:
                    feed[name] = tensor
            feed["use_cache_branch"][0] = True
            feed["input_ids"] = (
                logits[:, -1, :].argmax(-1).reshape(size, 1).astype(np.int64)
            )
            for i, word in enumerate(feed["input_ids"][:, 0]):
                if word == 0:
                    finished.add(i)
                if i not in finished:
                    outputs[i].append(int(word))
            if len(finished) == size:
                break
        return [self.tokenizer.decode(seq) for seq in outputs]
