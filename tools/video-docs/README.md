# FreeDev Hub video documentation

An offline recording pipeline, separate from the application's functional tests and production services.
Start with the platform overview:

```bash
npm run video:demo
```

See [installation, commands, architecture and troubleshooting](../../docs/VIDEO_DOCUMENTATION.md).

- `config/`: chapter/guide catalog, pinned Python dependencies and voice revisions.
- `narration/en/` and `narration/fr/`: editable narration and chapter titles.
- `scenarios/`: real browser actions and recording assertions.
- `scripts/`: isolated Laravel boot/seeding, off-camera authentication, local speech synthesis and rendering.
- `assets/`: branding and voice attribution notes. Branding is reused directly from the application.
- `playwright.config.mjs`: dedicated single-worker recording configuration; no traces or credential screenshots.

Generated state and videos live under ignored `.video-docs/` at the repository root.
