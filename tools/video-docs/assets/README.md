The title cards reuse `public/images/email/logo.png`, the repository's FreeDev mark.
Colours follow `resources/css/app.css`: slate background, blue #2563eb accent.
Browser cards use the application's built, self-hosted Inter font when available.
No stock imagery, external fonts, music or third-party brand assets are downloaded during recording.

Piper is GPL-3.0. Voice models have separate licenses. The pinned model cards are downloaded
beside the voices by `scripts/download-voices.py` and must accompany redistributed models:

- English LJSpeech medium: https://huggingface.co/rhasspy/piper-voices/blob/b145f2ac26522d6a2ccde0164b7b0e48b1e3199c/en/en_US/ljspeech/medium/MODEL_CARD
- French siwis medium: https://huggingface.co/rhasspy/piper-voices/blob/b145f2ac26522d6a2ccde0164b7b0e48b1e3199c/fr/fr_FR/siwis/medium/MODEL_CARD

No background music is included, so a generated guide has no additional music licensing dependency.
