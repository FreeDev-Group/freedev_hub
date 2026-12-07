import { defineConfig } from '@playwright/test'

if (!process.env.VIDEO_RUN_DIR) throw new Error('Use npm run video:demo to create the isolated environment.')

export default defineConfig({
    testDir: './scenarios',
    testMatch: 'record.spec.mjs',
    globalSetup: './scripts/authenticate.mjs',
    outputDir: `${process.env.VIDEO_RUN_DIR}/playwright`,
    workers: 1,
    retries: 0,
    timeout: 240_000,
    reporter: [['line']],
    use: {
        viewport: { width: 1920, height: 1080 },
        trace: 'off',
        screenshot: 'off',
        video: 'off', // Only the explicitly created, authenticated chapter contexts are recorded.
    },
})
