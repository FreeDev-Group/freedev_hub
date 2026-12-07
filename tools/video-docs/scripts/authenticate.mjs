import { chromium, expect } from '@playwright/test'
import { readFile, writeFile } from 'node:fs/promises'
import { totp } from '../../../tests/e2e/totp.js'

export default async function authenticate() {
    const dir = process.env.VIDEO_RUN_DIR
    const { accounts } = JSON.parse(await readFile(`${dir}/fixtures.json`, 'utf8'))
    const plan = JSON.parse(await readFile(`${dir}/plan.json`, 'utf8'))
    const browser = await chromium.launch()
    let stage = 'start', currentPage
    try {
        for (const role of new Set(Object.values(plan.chapters).map((c) => c.role).filter(Boolean))) {
            stage = `${role}: login`
            // No recording, trace or screenshots exist in these contexts, including on failure.
            const context = await browser.newContext({ baseURL: plan.baseURL, serviceWorkers: 'block' })
            await context.route('**/*', (route) => new URL(route.request().url()).origin === plan.baseURL ? route.continue() : route.abort())
            const page = await context.newPage()
            currentPage = page
            await page.goto('/login')
            await page.locator('input[name="email"]').fill(accounts[role].email)
            await page.locator('input[name="password"]').fill(accounts[role].password)
            await page.locator('button[type="submit"]').click()
            if (role === 'root') {
                stage = 'root: authenticator challenge'
                await expect(page).toHaveURL(/\/two-factor-challenge$/)
                await page.locator('input[name="code"]').fill(totp(accounts.root.secret))
                await page.locator('button[type="submit"]').click()
                await page.waitForURL((url) => !url.pathname.includes('two-factor-challenge'))
                stage = 'root: password confirmation'
                await page.goto('/system')
                await expect(page).toHaveURL(/\/user\/confirm-password$/)
                await page.locator('input[name="password"]').fill(accounts.root.password)
                await page.locator('button[type="submit"]').click()
                await expect(page).toHaveURL(/\/system$/)
            } else {
                await expect(page).toHaveURL(/\/dashboard$/)
            }
            await writeFile(`${dir}/${role}.session.json`, JSON.stringify(await context.storageState()), { mode: 0o600 })
            await context.close()
        }
    } catch {
        // Playwright action logs may include filled values; never print authentication diagnostics.
        throw new Error(`Off-camera demo authentication failed (${stage}, ${new URL(currentPage?.url() ?? 'about:blank').pathname}). Check the login flow without recording credentials.`)
    } finally { await browser.close() }
}
