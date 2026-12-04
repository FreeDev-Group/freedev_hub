import { test, expect } from '@playwright/test'

// FreeDev AI in a real browser against the production-like server of tests/e2e/serve.sh:
// a real worker on the `ai` queue streams answers from a fake Ollama (tests/e2e/fake-ollama.php)
// and the page renders them progressively through Livewire polling.
const email = 'mentee@e2e.test'
const password = 'e2e-password-123'

test.describe.configure({ mode: 'serial' })

function watchErrors(page) {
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
    await expect(page).toHaveURL(/\/dashboard$/)
}

test('mentee asks a question and sees a progressively rendered, sanitized answer', async ({ page, context }) => {
    const failures = watchErrors(page)
    await context.grantPermissions(['clipboard-read', 'clipboard-write'])
    await logIn(page)

    await page.getByRole('link', { name: 'FreeDev AI' }).first().click()
    await expect(page.getByText('How can I help you learn today?')).toBeVisible()

    // A suggestion fills the prompt box.
    await page.getByRole('button', { name: /Explain a concept/ }).click()
    const prompt = page.getByLabel('Message FreeDev AI')
    await expect(prompt).toHaveValue(/interface and an abstract class/)

    await prompt.fill('Explain closures in PHP')
    await prompt.press('Enter')

    await expect(page).toHaveURL(/\/ai\/\d+$/)
    await expect(page.locator('ol').getByText('Explain closures in PHP')).toBeVisible()

    // Partial output appears before the answer is complete.
    await expect(page.locator('.ai-streaming')).toBeVisible({ timeout: 15_000 })
    await expect(page.getByRole('button', { name: 'Stop' }).first()).toBeVisible()

    // Completed: Markdown, highlighted code with a copy button, model and duration.
    const answer = page.locator('.ai-markdown').last()
    await expect(answer.locator('strong', { hasText: 'example' })).toBeVisible({ timeout: 20_000 })
    await expect(page.locator('.ai-streaming')).toHaveCount(0)
    await expect(answer.locator('pre code.hljs')).toContainText('$add = fn ($a) => $a + 1;')
    await expect(answer.locator('pre .hljs-variable, pre .hljs-keyword').first()).toBeVisible()
    await expect(page.getByText('qwen3:1.7b · 2.8 s')).toBeVisible()

    // Model output never runs as HTML.
    await expect(answer).toContainText('<script>window.__xss = 1</script>')
    expect(await page.evaluate(() => window.__xss)).toBeUndefined()

    await answer.locator('.ai-code-copy').click()
    await expect(answer.locator('.ai-code-copy')).toHaveText('Copied')
    expect(await page.evaluate(() => navigator.clipboard.readText())).toContain('echo $add(1);')

    expect(failures).toEqual([])
})

test('a running answer can be stopped and retried', async ({ page }) => {
    const failures = watchErrors(page)
    await logIn(page)
    await page.goto('/ai')

    const prompt = page.getByLabel('Message FreeDev AI')
    await prompt.fill('Please answer slowly')
    await page.getByRole('button', { name: 'Send' }).click()

    await expect(page.locator('.ai-streaming')).toBeVisible({ timeout: 15_000 })
    await page.getByRole('button', { name: 'Stop' }).first().click()

    await expect(page.getByText('Generation stopped.')).toBeVisible({ timeout: 10_000 })
    await expect(page.locator('.ai-markdown').last()).toContainText('word')
    await expect(prompt).toBeEnabled()

    await page.getByRole('button', { name: 'Retry' }).click()
    await expect(page.getByRole('button', { name: 'Stop' }).first()).toBeVisible()
    await page.getByRole('button', { name: 'Stop' }).first().click()
    await expect(page.getByText('Generation stopped.')).toBeVisible({ timeout: 10_000 })

    expect(failures).toEqual([])
})

test('conversation history works on mobile and in dark mode', async ({ page }) => {
    const failures = watchErrors(page)
    await page.setViewportSize({ width: 390, height: 800 })
    await page.emulateMedia({ colorScheme: 'dark' })
    await logIn(page)
    await page.goto('/ai')

    // No horizontal scroll on small screens.
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)

    await page.getByRole('button', { name: 'Conversation history' }).click()
    const history = page.getByRole('navigation', { name: 'Conversations' }).last()
    await expect(history.getByRole('link', { name: 'Explain closures in PHP' })).toBeVisible()
    await history.getByRole('link', { name: 'Explain closures in PHP' }).click()

    await expect(page).toHaveURL(/\/ai\/\d+$/)
    await expect(page.locator('.ai-markdown pre code.hljs')).toBeVisible()

    expect(failures).toEqual([])
})
