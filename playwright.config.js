import { defineConfig, devices } from '@playwright/test'

const port = process.env.E2E_PORT ?? '8766'

// Real-browser end-to-end tests (npm run test:e2e). The server is isolated: see tests/e2e/serve.sh.
export default defineConfig({
    testDir: 'tests/e2e',
    fullyParallel: false,
    workers: 1,
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
    use: {
        baseURL: `http://127.0.0.1:${port}`,
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
    webServer: {
        command: 'bash tests/e2e/serve.sh',
        url: `http://127.0.0.1:${port}/up`,
        env: { E2E_PORT: port },
        reuseExistingServer: false,
        stdout: 'ignore',
        timeout: 120_000,
    },
})
