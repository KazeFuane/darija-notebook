"""Offline Arabic-to-Darija batch inference with oddadmix/50M-Darija-MSA-v1."""

import tokenizers

from msa import DATA, json, np
from msa import ctranslate2 as ct


def convert(target):
    # Use numeric token names so the local tokenizer owns all text processing.
    with (DATA / "model.safetensors").open("rb") as f:
        header = json.loads(f.read(int.from_bytes(f.read(8), "little")))
        raw = f.read()

    def weight(key):
        info = header["model." + key + ".weight"]
        start, end = info["data_offsets"]
        assert info["dtype"] == "BF16"
        data = np.frombuffer(raw[start:end], dtype="<u2").astype(np.uint32)
        return (data << 16).view(np.float32).reshape(info["shape"])

    spec = ct.specs.TransformerDecoderModelSpec.from_config(
        12,
        8,
        activation=ct.specs.Activation.SWISH,
        pre_norm=True,
        ffn_glu=True,
        rms_norm=True,
        rotary_dim=0,
        rotary_interleave=False,
        rotary_base=10000,
        num_heads_kv=4,
    )
    spec.config.bos_token = "0"
    spec.config.eos_token = "32001"
    spec.config.unk_token = "2"
    spec.config.layer_norm_epsilon = 1e-6
    spec.register_vocabulary(list(map(str, range(32002))))
    decoder = spec.decoder
    decoder.scale_embeddings = False
    decoder.embeddings.weight = weight("embed_tokens")
    decoder.projection.weight = decoder.embeddings.weight
    decoder.layer_norm.gamma = weight("norm")
    for i, layer in enumerate(decoder.layer):
        prefix = f"layers.{i}."
        attn = layer.self_attention
        attn.layer_norm.gamma = weight(prefix + "input_layernorm")
        attn.linear[0].weight = np.concatenate(
            [weight(prefix + "self_attn." + k + "_proj") for k in "qkv"]
        )
        attn.linear[1].weight = weight(prefix + "self_attn.o_proj")
        layer.ffn.layer_norm.gamma = weight(prefix + "post_attention_layernorm")
        layer.ffn.linear_0.weight = weight(prefix + "mlp.gate_proj")
        layer.ffn.linear_0_noact.weight = weight(prefix + "mlp.up_proj")
        layer.ffn.linear_1.weight = weight(prefix + "mlp.down_proj")
    spec.validate()
    spec.optimize(quantization="int8")
    spec.save(str(target))


class Moroccan:
    def __init__(self):
        target = DATA / "moroccan"
        if not (target / "model.bin").exists():
            target.mkdir(exist_ok=True)
            convert(target)
        self.model = ct.Generator(str(target), intra_threads=4)
        self.tokenizer = tokenizers.Tokenizer.from_file(
            str(DATA / "tokenizer.json")
        ).compile()

    def translate(self, texts):
        prompts = []
        for text in texts:
            prompt = (
                "<|im_start|>system\nأنت مترجم محترف. ترجم النص من اللغة العربية الفصحى إلى الدارجة المغربية.<|im_end|>\n"
                f"<|im_start|>user\n{text.strip()}<|im_end|>\n<|im_start|>assistant\n"
            )
            prompts.append(
                ["0"]
                + list(
                    map(
                        str, self.tokenizer.encode(prompt, add_special_tokens=False).ids
                    )
                )
            )
        results = self.model.generate_batch(
            prompts, beam_size=1, max_length=42, include_prompt_in_result=False
        )
        return [self.tokenizer.decode(r.sequences_ids[0]) for r in results]
