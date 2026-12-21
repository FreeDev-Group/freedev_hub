# Automated video documentation

FreeDev Hub can generate narrated Full HD walkthroughs from its real interface without screen recording
or editing by hand. The overview is the entry point; role guides reuse independently recorded chapters.
This tooling lives entirely in `tools/video-docs/` and is not loaded by production entry points.

## Install

Use PHP 8.4 with the application extensions (including PDO SQLite and GD), Composer, Node 20.19+ or 22,
Python 3.12, FFmpeg/FFprobe with `libx264`, AAC and, for burned subtitles, `libass`.
On Ubuntu 24.04, the FFmpeg package supplies the required codecs and filters:

```bash
sudo apt-get install ffmpeg python3-venv fonts-dejavu-core
composer install
npm ci
npx playwright install --with-deps chromium
npm run build

python3 -m venv .video-docs/venv
.video-docs/venv/bin/pip install -r tools/video-docs/config/requirements.txt
.video-docs/venv/bin/python tools/video-docs/scripts/download-voices.py
export VIDEO_PYTHON="$PWD/.video-docs/venv/bin/python"
npm run video:demo -- --language all --scenario all --check
```

Stop Vite before recording; `public/hot` must not exist. Built assets and fonts are served locally.
Downloads happen during installation only. The voice downloader uses an immutable Hugging Face revision,
downloads model cards and records SHA-256 hashes. Preflight checks these hashes before using a model.
English uses LJSpeech medium; French uses SIWIS medium. See `assets/README.md` and generated `CREDITS.txt`
for attribution and model-card links. No paid API, live model, external font or background music is needed.

Executable overrides: `VIDEO_PYTHON`, `VIDEO_PHP`, `VIDEO_FFMPEG`, `VIDEO_FFPROBE`.
The normal Playwright `PLAYWRIGHT_BROWSERS_PATH` override is supported. Linux is the CI reference platform.

## Commands and deliverables

```bash
npm run video:demo                 # English platform overview
npm run video:demo:en
npm run video:demo:fr
npm run video:demo:admin
npm run video:demo:mentor
npm run video:demo:mentee
npm run video:demo:ai
npm run video:demo -- --language all --scenario all
npm run video:demo -- --language fr --scenario mentor
npm run video:demo -- --chapter introduction --language en
npm run video:demo -- --scenario ai --theme dark --burn-subtitles
```

`--language` accepts `en`, `fr`, or `all`. `--scenario` accepts `overview`, `admin`, `mentor`, `mentee`,
`ai`, or `all`. The combination `all/all` generates these six standard deliverables:

- `freedev-platform-overview-en.mp4`
- `freedev-platform-overview-fr.mp4`
- `freedev-administrator-guide-en.mp4`
- `freedev-mentor-guide-en.mp4`
- `freedev-mentee-guide-en.mp4`
- `freedev-ai-guide-en.mp4`

Every MP4 has a matching UTF-8 SRT and JSON validation/chapter report. Outputs go into a new
`.video-docs/output/run-*/` directory printed at completion; earlier exports are never overwritten.
`manifest.json` records the repository revision, dirty state, source-content hash, tool versions, voice
hashes, fixture date and selected options. `CREDITS.txt` accompanies the exports.
`--chapter NAME` generates one independent chapter plus the closing screen, useful when editing narration.
Use `--check` to validate dependencies without starting Laravel or generating video.

## Coverage

| Chapter | Actual interface and demonstrated behavior |
| --- | --- |
| introduction | Mentee dashboard, validated progress card |
| security | Empty login form, confirmed two-factor status; authentication occurs off camera |
| dashboard | Administrator overview and calendar |
| users | Account directory and live search |
| mentorship | Cohorts and mentor assignments |
| oversight | Administrator notification center (unread/action filters) and preferences grouped by category |
| mentees | Mentor adds a mentee through the real form (role and mentor fixed server-side), invitation status column, notification history |
| messages | Mentor opens a private conversation from the mentee profile and sends a Markdown message rendered in the thread |
| projects | Project board, list and milestone navigation |
| reviews | Evidence, mentor feedback and real approval through the confirmation dialog |
| learning | Training catalog and assessed competency profile |
| evaluations | Published individual evaluation and weekly reports |
| resources | Resource library and live search |
| github | Linked repository's empty activity state and unconfigured identity integration |
| ai | Real chat submission, queued generation, labelled simulated answer and rendered code |
| system | Technical dashboard, optional features and audit log |

No unavailable features are invented. GitHub synchronization and OAuth are not run, so no live activity
or successful integration is claimed. AI uses a fixed local HTTP response labelled in both narration
and the answer itself. Health checks remain unknown until checked; the recording never fabricates health.
The introductory chapter provides common platform context in each role guide.

## Narration, synchronization and design

Edit `narration/{en,fr}/chapters.json` independently of `scenarios/chapters.mjs`. Each chapter has a title
and an array of concise utterances per browser action. Keep an utterance short enough to read in two or
three subtitle lines. Chapter/step IDs must match `config/catalog.mjs`; preflight rejects missing scripts.

Piper synthesizes each utterance separately. Its WAV frame count determines the cue duration, with a
short pause between utterances. The browser holds a scene for at least its measured narration length;
slower actions extend the scene rather than cutting off speech. FFmpeg aligns each scene using recorded
wall-clock boundaries and the source video's measured end, adds a 300 ms narration lead-in, normalizes
speech, pads quiet tails and applies short fades. SRT timestamps use the same scene durations. This is
utterance-level synchronization, not word-level forced alignment. Long waits leave a deliberate quiet tail.

Recording is fixed at 1920 × 1080. Exports are 30 fps H.264/yuv420p MP4 with stereo AAC at 48 kHz and
fast-start metadata. Branded animated chapter cards use the existing FreeDev logo, slate/blue palette
and built Inter font. Cursor movement, brief focus outlines and paced scrolling aid navigation. Videos
end with `https://hub.freedev.dev`. `--theme light|dark` selects the app appearance. Subtitles are separate
by default; `--burn-subtitles` also renders them into the picture.

## Isolation and privacy

- No target URL or database override is accepted. The orchestrator allocates a loopback port and a fresh
  SQLite file under a private `.video-docs/work/run-*` directory.
- The PHP bootstrap rejects any other database/environment, loads an empty private `.env`, and redirects
  config/route caches, storage, logs, sessions and compiled views into that run directory. Developer and
  production credentials are not inherited by PHP processes.
- Reference seeders and existing demo seeders/factories supply all data, with a fixed Faker seed and
  fixture date. Accounts use `.test` addresses and random passwords; the super administrator gets a
  random TOTP secret. Normal policies, CSRF, Fortify, password confirmation and mandatory 2FA remain active.
- All sign-ins and password/TOTP entry occur in contexts without video, screenshots or traces. Only
  authenticated storage state is transferred to recording contexts. The login chapter shows empty fields.
  Recovery codes, secret configuration pages and SMTP settings are excluded. Recording checks reject
  visible generated passwords/secrets and filled password inputs.
- Laravel mail is faked, the mail transport is `array`, the general queue and scheduler never run, and
  Laravel HTTP rejects all requests except the local AI response fixture. Browser requests to any other
  origin fail the recording. No external links are followed or service credentials configured.
- Private state, sessions, raw recordings and database are deleted on success or failure. Failed runs
  are not uploaded by the workflow. A hard host crash can leave a work directory; remove it before sharing
  the checkout. Never upload `.video-docs/work` or the voice model cache as documentation artifacts.

## GitHub Actions

Run **Generate video documentation** manually from Actions. Select language, scenario and optional
burned subtitles. The workflow installs tools, builds assets, downloads pinned voices, runs harness checks,
prepares the isolated environment, records, renders, validates and uploads only exports and attribution.
There are no production secrets or deployment environment references. Release-triggered generation is
not enabled. Video failures fail only this optional workflow and do not affect production CI/deployment.

## Verification and troubleshooting

```bash
node --test tools/video-docs/scripts/*.test.mjs
vendor/bin/pint --test tools/video-docs
npm run video:demo -- --chapter introduction
```

The recorder fails on unexpected browser script errors, console errors, HTTP failures, blocked external
requests or missing expected UI states. Exports are checked with FFprobe for resolution, codecs, track
durations and subtitle bounds, then fully decoded by FFmpeg to detect corruption.

If a selector breaks after a UI change, update the corresponding chapter action and rerun that chapter.
Authentication failures intentionally suppress action logs to avoid printing credentials; verify the real
login flow separately. A missing model or changed checksum requires re-running `download-voices.py`.
If a browser cannot launch, install Playwright's OS dependencies and check the host's browser sandbox policy.

Repeated runs from a revision use identical scripts, model files and synthetic seed data. Runtime scheduling,
relative date labels, browser/OS patch versions and neural synthesis can vary, so MP4 files are not promised
to be byte-identical. Review an exported frame and narration after changing voices or typography; structural
media validation does not replace editorial assessment of pronunciation or visual composition.
