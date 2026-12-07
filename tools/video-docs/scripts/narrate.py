"""One measured utterance per subtitle cue; load the local Piper voice only once."""
import json
import sys
import wave
from pathlib import Path
from piper import PiperVoice

plan_path, voice_path = map(Path, sys.argv[1:])
plan = json.loads(plan_path.read_text())
voice = PiperVoice.load(str(voice_path))
for chapter in plan['chapters'].values():
    for scene in chapter['scenes']:
        cues, frames, cursor = [], [], 0.0
        output = Path(scene['audio'])
        output.parent.mkdir(parents=True, exist_ok=True)
        for index, text in enumerate(scene['text']):
            part = output.with_suffix(f'.{index}.wav')
            with wave.open(str(part), 'wb') as wav:
                voice.synthesize_wav(text, wav)
            with wave.open(str(part), 'rb') as wav:
                channels, width, rate, count, _, _ = wav.getparams()
                duration = count / rate
                cues.append({'start': cursor, 'end': cursor + duration, 'text': text})
                frames.append(wav.readframes(count))
                frames.append(bytes(round(rate * 0.22) * width * channels))
                cursor += duration + 0.22
            part.unlink()
        with wave.open(str(output), 'wb') as wav:
            wav.setnchannels(channels)
            wav.setsampwidth(width)
            wav.setframerate(rate)
            wav.writeframes(b''.join(frames))
        scene.update(audioDuration=cursor, cues=cues)
plan_path.write_text(json.dumps(plan, ensure_ascii=False, indent=2))
