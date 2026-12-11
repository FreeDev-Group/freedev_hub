import { test, expect } from '@playwright/test'

// Mentor-managed mentee accounts and role-aware workflow notifications, in a real browser against the
// production-like server of tests/e2e/serve.sh (mail uses the array transport, so the invitation is
// recorded as not delivered and the mentor is told).
const password = 'e2e-password-123'

test.describe.configure({ mode: 'serial' })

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

async function logIn(page, email) {
    await page.goto('/login')
    await page.getByLabel('Email address').fill(email)
    await page.getByLabel('Password', { exact: true }).fill(password)
    await page.getByRole('button', { name: 'Log in' }).click()
    await expect(page).toHaveURL(/\/dashboard$/)
}

test('mentor creates and invites a mentee from the Mentees workspace', async ({ page }) => {
    const livewireFailures = watchLivewire(page)
    await logIn(page, 'mentor@e2e.test')

    await page.goto('/mentees')
    await page.getByRole('button', { name: 'Add mentee' }).click()

    const dialog = page.getByRole('dialog')
    await expect(dialog.getByText('Creates a mentee account assigned to you')).toBeVisible()
    // Neither the role nor the mentor can be chosen.
    await expect(dialog.getByLabel('Role')).toHaveCount(0)

    // An existing account is never taken over.
    await dialog.getByLabel('Full name').fill('Someone Else')
    await dialog.getByLabel('Email address').fill('mentee@e2e.test')
    await dialog.getByRole('button', { name: 'Create and invite' }).click()
    await expect(dialog.getByText('An account already uses this email address')).toBeVisible()

    await dialog.getByLabel('Full name').fill('Grace Browser')
    await dialog.getByLabel('Email address').fill('grace.browser@e2e.test')
    await dialog.getByRole('button', { name: 'Create and invite' }).click()

    await expect(dialog).toBeHidden()
    const row = page.getByRole('row', { name: /Grace Browser/ })
    await expect(row).toBeVisible()
    // No real mail server in this environment: the delivery failure is visible and can be retried.
    await expect(row.getByText('Email delivery failed')).toBeVisible()
    await expect(row.getByRole('button', { name: 'Resend invitation' })).toBeVisible()

    // The mentor is told about the failed invitation (the counter refreshes on navigation or polling).
    await page.reload()
    await page.getByRole('button', { name: /Notifications, \d+ unread/ }).click()
    await expect(page.getByText('Invitation not delivered: Grace Browser')).toBeVisible()
    await expect(page.getByText('Action required').first()).toBeVisible()

    expect(livewireFailures).toEqual([])
})

test('administrator is notified and can filter the notification history', async ({ page }) => {
    const livewireFailures = watchLivewire(page)
    await logIn(page, 'admin@e2e.test')

    const bell = page.getByRole('button', { name: /Notifications, \d+ unread/ })
    await expect(bell).toBeVisible()
    await bell.click()
    await expect(page.getByText('New mentee: Grace Browser')).toBeVisible()

    await page.goto('/notifications?category=account')
    const history = page.locator('#main-content')
    await expect(history.getByText('New mentee: Grace Browser')).toBeVisible()
    await history.getByText('New mentee: Grace Browser').click()
    await expect(page).toHaveURL(/\/mentees\/\d+$/)
    await expect(page.getByRole('heading', { name: 'Grace Browser' })).toBeVisible()

    // Opening it marked it as read.
    await page.goto('/notifications?filter=unread&category=account')
    await expect(page.locator('#main-content').getByText('New mentee: Grace Browser')).toHaveCount(0)

    expect(livewireFailures).toEqual([])
})
