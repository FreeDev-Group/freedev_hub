import { test, expect } from '@playwright/test'
import { totp } from './totp.js'

// Mandatory 2FA for super administrators, in a real browser against a production-like server
// (APP_DEBUG=false, cached routes, APP_KEY-hashed Livewire endpoints): see tests/e2e/serve.sh.
const email = 'root@e2e.test'
const password = 'e2e-password-123'

test.describe.configure({ mode: 'serial' })

let setupKey
let recoveryCode

// Every Livewire asset and update request must succeed: a stale route cache makes them 404 silently.
function watchLivewire(page) {
    const failures = []
    page.on('response', (response) => {
        if (/\/livewire-[0-9a-f]{8}\//.test(response.url()) && response.status() >= 400) {
            failures.push(`${response.status()} ${response.request().method()} ${response.url()}`)
        }
    })
    page.on('pageerror', (error) => failures.push(`page error: ${error.message}`))
    return failures
}

async function logIn(page) {
    await page.goto('/login')
    await page.getByLabel('Email address').fill(email)
    await page.getByLabel('Password', { exact: true }).fill(password)
    await page.getByRole('button', { name: 'Log in' }).click()
}

test('super administrator enrolls in two-factor authentication', async ({ page }) => {
    const livewireFailures = watchLivewire(page)

    await logIn(page)

    // System Administration requires 2FA: the dashboard sends the super admin to enrollment,
    // which first asks for the password and then returns to the two-factor settings page.
    await expect(page).toHaveURL(/\/user\/confirm-password$/)
    await page.getByLabel('Password', { exact: true }).fill('not-the-password')
    await page.getByRole('button', { name: 'Confirm' }).click()
    await expect(page.getByText(/password.*(incorrect|invalid|match)/i)).toBeVisible()
    await page.getByLabel('Password', { exact: true }).fill(password)
    await page.getByRole('button', { name: 'Confirm' }).click()
    await expect(page).toHaveURL(/\/settings\/two-factor$/)

    // The Livewire script really loaded from the hashed endpoint.
    await expect.poll(() => page.evaluate(() => typeof window.Livewire)).toBe('object')

    await page.getByRole('button', { name: 'Enable two-factor authentication' }).click()
    await expect(page.locator('svg').filter({ has: page.locator('rect, path') }).first()).toBeVisible()
    await expect(page.getByText('Setup key')).toBeVisible()
    setupKey = (await page.locator('code').first().innerText()).trim()
    expect(setupKey).toMatch(/^[A-Z2-7]{16,}$/)

    const codeInput = page.getByLabel('Authentication code')
    const confirmButton = page.getByRole('button', { name: 'Confirm' })

    await codeInput.fill('000000')
    await confirmButton.click()
    await expect(page.getByText('The provided two factor authentication code was invalid.')).toBeVisible()

    await codeInput.fill('12ab')
    await confirmButton.click()
    await expect(page.getByText('Enter the 6-digit code shown in your authenticator app.')).toBeVisible()

    await codeInput.fill(totp(setupKey))
    await confirmButton.click()

    await expect(page.getByText('Enabled', { exact: true })).toBeVisible()
    const codes = page.locator('.font-mono > div')
    await expect(codes).toHaveCount(8)
    recoveryCode = (await codes.first().innerText()).trim()
    expect(recoveryCode).toMatch(/^\S{10}-\S{10}$/)

    await page.getByRole('link', { name: 'Continue to System Administration' }).click()
    await expect(page).toHaveURL(/\/system$/)
    await expect(page.getByRole('heading', { name: 'System Administration' })).toBeVisible()

    expect(livewireFailures).toEqual([])
})

test('enrolled super administrator signs in with an authenticator code', async ({ page }) => {
    const livewireFailures = watchLivewire(page)

    await logIn(page)
    await expect(page).toHaveURL(/\/two-factor-challenge$/)

    await page.getByLabel('Authentication code').fill('000000')
    await page.getByRole('button', { name: 'Continue' }).click()
    await expect(page).toHaveURL(/\/two-factor-challenge$/)
    await expect(page.getByText(/invalid/i)).toBeVisible()

    // Next time step: still accepted (Fortify allows one step of drift) and never the enrollment code reused.
    await page.getByLabel('Authentication code').fill(totp(setupKey, 1))
    await page.getByRole('button', { name: 'Continue' }).click()

    await page.goto('/system')
    if (/\/user\/confirm-password$/.test(page.url())) {
        await page.getByLabel('Password', { exact: true }).fill(password)
        await page.getByRole('button', { name: 'Confirm' }).click()
    }
    await expect(page).toHaveURL(/\/system$/)
    await expect(page.getByRole('heading', { name: 'System Administration' })).toBeVisible()

    expect(livewireFailures).toEqual([])
})

test('enrolled super administrator signs in with a recovery code once', async ({ page }) => {
    await logIn(page)
    await expect(page).toHaveURL(/\/two-factor-challenge$/)

    await page.getByRole('button', { name: 'Use a recovery code' }).click()
    await page.getByLabel('Recovery code').fill(recoveryCode)
    await page.getByRole('button', { name: 'Continue' }).click()
    await expect(page).not.toHaveURL(/\/(two-factor-challenge|login)$/)

    // A used recovery code is consumed.
    await page.context().clearCookies()
    await logIn(page)
    await page.getByRole('button', { name: 'Use a recovery code' }).click()
    await page.getByLabel('Recovery code').fill(recoveryCode)
    await page.getByRole('button', { name: 'Continue' }).click()
    await expect(page).toHaveURL(/\/two-factor-challenge$/)
})
