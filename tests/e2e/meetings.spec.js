import { test, expect } from '@playwright/test'

// Phase 11 mentorship meetings in a real browser: a mentor schedules a one-on-one meeting from the
// quick-action URL, conflicts are refused, and the mentee sees the meeting on the dashboard and the
// meeting page (production-like server of tests/e2e/serve.sh, coach/learner pair).
const password = 'e2e-password-123'
const day = new Date(Date.now() + 3 * 86_400_000).toISOString().slice(0, 10)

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

async function fillMeeting(dialog, title, start, end) {
    await dialog.getByLabel('Title').fill(title)
    await dialog.getByLabel('Starts').fill(`${day}T${start}`)
    await dialog.getByLabel('Ends').fill(`${day}T${end}`)
    await dialog.getByLabel(/E2E Learner/).check()
}

test('mentor schedules a meeting and conflicting slots are refused', async ({ page }) => {
    const livewireFailures = watchLivewire(page)
    await logIn(page, 'coach@e2e.test')

    await page.goto('/meetings?new=1')
    const dialog = page.getByRole('dialog')
    await expect(dialog.getByText('Schedule a meeting')).toBeVisible()
    await fillMeeting(dialog, 'Kick-off with Learner', '10:00', '11:00')
    await dialog.getByRole('button', { name: 'Schedule', exact: true }).click()

    // Scheduling opens the new meeting.
    await expect(page).toHaveURL(/\/meetings\/\d+$/)
    await expect(page.getByRole('heading', { name: 'Kick-off with Learner' })).toBeVisible()

    // Same participant, overlapping slot.
    await page.goto('/meetings')
    await expect(page.getByRole('link', { name: 'Kick-off with Learner' })).toBeVisible()
    await page.getByRole('button', { name: 'Schedule meeting' }).first().click()
    await fillMeeting(dialog, 'Overlapping meeting', '10:30', '11:30')
    await dialog.getByRole('button', { name: 'Schedule', exact: true }).click()
    await expect(dialog.getByText(/Scheduling conflict/)).toBeVisible()

    expect(livewireFailures).toEqual([])
})

test('mentee sees the meeting on the dashboard and the meeting page', async ({ page }) => {
    const livewireFailures = watchLivewire(page)
    await logIn(page, 'learner@e2e.test')

    await expect(page.getByText('My onboarding')).toBeVisible()
    await page.getByRole('link', { name: 'Kick-off with Learner' }).first().click()
    await expect(page).toHaveURL(/\/meetings\/\d+$/)
    await expect(page.getByRole('heading', { name: 'Kick-off with Learner' })).toBeVisible()
    await expect(page.getByText('Organized by E2E Coach')).toBeVisible()
    // Mentees cannot manage the meeting or write private notes.
    await expect(page.getByRole('button', { name: 'Cancel meeting' })).toHaveCount(0)
    await expect(page.getByText('My private notes')).toHaveCount(0)

    expect(livewireFailures).toEqual([])
})
