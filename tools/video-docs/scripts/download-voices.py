"""Download immutable model revisions and their license cards. Never downloads at recording time."""
import argparse
import hashlib
import json
from pathlib import Path
from urllib.request import urlopen

parser = argparse.ArgumentParser()
parser.add_argument('--language', choices=['en', 'fr', 'all'], default='all')
args = parser.parse_args()
root = Path(__file__).resolve().parents[3]
config = json.loads((root / 'tools/video-docs/config/voices.json').read_text())
target = root / '.video-docs/voices'
target.mkdir(parents=True, exist_ok=True)
for lang in (['en', 'fr'] if args.language == 'all' else [args.language]):
    model = config[lang]
    hashes = {}
    for suffix in ['.onnx', '.onnx.json', '/MODEL_CARD']:
        source = model.rsplit('/', 1)[0] + '/MODEL_CARD' if suffix.startswith('/') else model + suffix
        dest = target / (lang + ('.MODEL_CARD' if suffix.startswith('/') else suffix))
        url = f'https://huggingface.co/rhasspy/piper-voices/resolve/{config["revision"]}/{source}'
        with urlopen(url, timeout=180) as response:
            data = response.read()
        dest.write_bytes(data)
        hashes[dest.name] = hashlib.sha256(data).hexdigest()
    (target / f'{lang}.sha256.json').write_text(json.dumps(hashes, indent=2) + '\n')
    print(f'{lang}: downloaded voice, configuration and license card at {config["revision"]}')
