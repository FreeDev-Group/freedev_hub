import { test, expect } from '@playwright/test'

// Phase 14 messaging in a real browser (coach/learner pair of tests/e2e/serve.sh): a mentor starts a
// conversation, Markdown and code render safely, the mentee sees the unread counter, replies, and the
// reply reaches the mentor by polling with a read receipt. Also checks the mobile layout and dark mode.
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
    // Alpine reports invalid expressions (e.g. an uncompiled Blade directive) as console warnings.
    page.on('console', (m) => ['error', 'warning'].includes(m.type()) && failures.push(`console: ${m.text()}`))
    return failures
}

async function logIn(page, email) {
    await page.goto('/login')
    await page.getByLabel('Email address').fill(email)
    await page.getByLabel('Password', { exact: true }).fill(password)
    await page.getByRole('button', { name: 'Log in' }).click()
    await expect(page).toHaveURL(/\/dashboard$/)
}

test('mentor and mentee exchange messages with live delivery and read receipts', async ({ browser }) => {
    const coachContext = await browser.newContext()
    const learnerContext = await browser.newContext()
    const coach = await coachContext.newPage()
    const learner = await learnerContext.newPage()
    const failures = [...watchLivewire(coach), ...watchLivewire(learner)]

    await logIn(coach, 'coach@e2e.test')
    await coach.goto('/messages')
    await coach.getByRole('button', { name: 'New message' }).first().click()
    const dialog = coach.getByRole('dialog')
    await dialog.getByLabel('Search people').fill('Learner')
    await dialog.getByRole('button', { name: /E2E Learner/ }).click()
    await expect(coach).toHaveURL(/\/messages\/\d+/)

    const composer = coach.getByLabel('Write a message')
    await composer.fill('Welcome **aboard**! <img src=x onerror="window.__xss=1">\n\n```php\necho "hi";\n```')
    await composer.press('Enter')
    await expect(coach.locator('.msg-body strong', { hasText: 'aboard' })).toBeVisible()
    await expect(coach.locator('.msg-body pre code.hljs')).toBeVisible()
    expect(await coach.evaluate(() => window.__xss)).toBeUndefined()
    await expect(coach.locator('.msg-body img')).toHaveCount(0)

    await logIn(learner, 'learner@e2e.test')
    await expect(learner.locator('[data-messages-unread]')).toHaveText('1')
    await learner.getByRole('link', { name: /^Messages/ }).first().click()
    await learner.getByRole('link', { name: /E2E Coach/ }).click()
    await expect(learner.locator('.msg-body strong', { hasText: 'aboard' })).toBeVisible()
    await learner.getByLabel('Write a message').fill('Thank you, see you Monday')
    await learner.getByRole('button', { name: 'Send' }).click()
    await expect(learner.locator('.msg-body', { hasText: 'Thank you, see you Monday' })).toBeVisible()

    // Delivered to the open conversation by polling, without reloading.
    await expect(coach.locator('.msg-body', { hasText: 'Thank you, see you Monday' })).toBeVisible({ timeout: 15_000 })
    await expect(learner.getByText('Seen', { exact: true })).toBeVisible({ timeout: 15_000 })

    expect(failures).toEqual([])
    await coachContext.close()
    await learnerContext.close()
})

test('conversation list and thread adapt to mobile screens and dark mode', async ({ browser }) => {
    const context = await browser.newContext({ viewport: { width: 390, height: 844 }, colorScheme: 'dark' })
    const page = await context.newPage()
    const failures = watchLivewire(page)

    await logIn(page, 'learner@e2e.test')
    await page.goto('/messages')
    await expect(page.getByRole('navigation', { name: 'Conversation list' })).toBeVisible()
    await page.getByRole('link', { name: /E2E Coach/ }).click()
    await expect(page.getByRole('navigation', { name: 'Conversation list' })).toBeHidden()
    await expect(page.getByLabel('Write a message')).toBeVisible()
    await page.getByRole('link', { name: 'Back to conversations' }).click()
    await expect(page.getByRole('navigation', { name: 'Conversation list' })).toBeVisible()
    expect(await page.evaluate(() => document.documentElement.classList.contains('dark'))).toBe(true)

    expect(failures).toEqual([])
    await context.close()
})
