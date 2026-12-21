import { expect } from '@playwright/test'
import { readFile } from 'node:fs/promises'

// Actions use real routes and components. Text belongs in narration/, not in this automation.
export const walkthroughs = {
    async introduction(d) {
        await d.scene('workspace', async () => { await d.goto('/dashboard'); await d.highlight(d.page.locator('#main-content h1').first()) })
        await d.scene('progress', async () => { await d.goto(`/progress/${d.fixtures.accounts.mentee.id}`); await d.scroll(280) })
    },
    async security(d) {
        await d.scene('login', async () => { await d.goto('/login'); await d.highlight(d.page.locator('input[name="email"]')) })
        await d.scene('twoFactor', async () => {
            const state = JSON.parse(await readFile(`${process.env.VIDEO_RUN_DIR}/root.session.json`, 'utf8'))
            await d.page.context().addCookies(state.cookies)
            await d.goto('/settings/two-factor')
            await expect(d.page.locator('button[wire\\:click="regenerate"]')).toBeVisible()
            await expect(d.page.locator('code, .font-mono')).toHaveCount(0)
        })
    },
    async dashboard(d) {
        await d.scene('overview', async () => { await d.goto('/dashboard'); await d.scroll(240) })
        await d.scene('calendar', async () => { await d.goto('/calendar'); await d.highlight(d.page.locator('#main-content h1').first()) })
    },
    async users(d) {
        await d.scene('directory', async () => { await d.goto('/admin/users'); await d.highlight(d.page.locator('#main-content table').first()) })
        await d.scene('filter', async () => {
            const search = d.page.locator('input[wire\\:model\\.live\\.debounce\\.300ms="search"]')
            await d.highlight(search)
            await search.pressSequentially('Kevin', { delay: 100 })
            await expect(d.page.locator('tbody tr')).toHaveCount(1)
            await expect(d.page.locator('tbody')).toContainText('Kevin Mukendi')
        })
    },
    async mentorship(d) {
        await d.scene('cohorts', async () => { await d.goto('/admin/cohorts'); await d.highlight(d.page.locator('#main-content table').first()) })
        await d.scene('assignments', async () => { await d.goto('/admin/mentorships'); await d.scroll(220) })
    },
    async oversight(d) {
        await d.scene('center', async () => { await d.goto('/notifications'); await d.highlight(d.page.locator('#main-content h1').first()) })
        await d.scene('preferences', async () => { await d.goto('/settings/notifications'); await d.scroll(260) })
    },
    async mentees(d) {
        await d.scene('create', async () => {
            await d.goto('/mentees')
            await d.click(d.page.locator('button[wire\\:click="openCreate"]'))
            const form = d.page.locator('form[wire\\:submit="createMentee"]')
            await expect(form).toBeVisible()
            await form.locator('input[wire\\:model="name"]').pressSequentially('Nadia Kabeya', { delay: 70 })
            await form.locator('input[wire\\:model="email"]').pressSequentially(`nadia.kabeya.${d.plan.language}@video.freedev.test`, { delay: 40 })
            await d.click(form.locator('button[type="submit"]'))
            await expect(form).toBeHidden()
        })
        await d.scene('status', async () => {
            const row = d.page.locator('tbody tr').filter({ hasText: 'Nadia Kabeya' })
            await expect(row).toBeVisible()
            await d.highlight(row.locator('td').nth(2))
        })
        await d.scene('notifications', async () => { await d.goto('/notifications'); await d.highlight(d.page.locator('#main-content h1').first()) })
    },
    async followup(d) {
        await d.scene('meetings', async () => { await d.goto('/meetings'); await d.highlight(d.page.locator('#main-content h1').first()) })
        await d.scene('plans', async () => { await d.goto('/plans'); await d.highlight(d.page.locator('#main-content h1').first()) })
        await d.scene('engagement', async () => { await d.goto('/engagement'); await d.scroll(220) })
    },
    async messages(d) {
        await d.scene('conversation', async () => {
            await d.goto(`/mentees/${d.fixtures.accounts.mentee.id}`)
            await d.click(d.page.locator('button[wire\\:click="message"]'))
            await expect(d.page).toHaveURL(/\/messages\/\d+/)
            await d.highlight(d.page.locator('#msg-composer'))
        })
        await d.scene('send', async () => {
            const text = d.plan.language === 'fr' ? 'Bonjour ! Pouvez-vous partager votre **rapport hebdomadaire** avant notre réunion ?' : 'Hi! Could you share your **weekly report** before our meeting?'
            await d.page.locator('#msg-composer').fill(text)
            await d.click(d.page.locator('form[wire\\:submit="send"] button[type="submit"]'))
            await expect(d.page.locator('.msg-body strong').last()).toBeVisible()
        })
    },
    async projects(d) {
        await d.scene('board', async () => { await d.goto(`/projects/${d.fixtures.project}`); await expect(d.page.getByText('Community website').first()).toBeVisible() })
        await d.scene('list', async () => {
            await d.click(d.page.locator('[role="radio"][value="list"]'))
            await expect(d.page.locator('#main-content table')).toBeVisible()
        })
        await d.scene('milestones', async () => {
            await d.click(d.page.locator('[role="radio"][value="milestones"]'))
            await expect(d.page.getByText('Public launch', { exact: true }).first()).toBeVisible()
        })
    },
    async reviews(d) {
        await d.scene('evidence', async () => { await d.goto(`/reviews/${d.fixtures.review}`); await d.scroll(220) })
        await d.scene('approve', async () => {
            const feedback = d.page.locator('textarea[wire\\:model="feedback"]')
            await d.highlight(feedback)
            await feedback.fill(d.plan.language === 'fr' ? 'Travail clair et complet. Poursuivez avec les relations Eloquent.' : 'Clear, complete work. Continue with Eloquent relationships.')
            await d.click(d.page.locator('[data-flux-modal-trigger][x-on\\:click*="confirm-approve"] button'))
            await d.click(d.page.locator('button[wire\\:click="approve"]'))
            await expect(d.page).toHaveURL(/\/reviews$/)
            await d.goto(`/reviews/${d.fixtures.review}`)
            await expect(d.page.locator('textarea[wire\\:model="feedback"]')).toHaveCount(0)
        })
    },
    async learning(d) {
        await d.scene('training', async () => { await d.goto('/training'); await d.highlight(d.page.getByText('Laravel Bootcamp', { exact: true }).first()) })
        await d.scene('competencies', async () => { await d.goto(`/mentees/${d.fixtures.accounts.mentee.id}?tab=competencies`); await d.scroll(250) })
    },
    async evaluations(d) {
        await d.scene('evaluation', async () => { await d.goto(`/evaluations/${d.fixtures.evaluation}`); await d.scroll(350) })
        await d.scene('reports', async () => { await d.goto('/weekly-reports'); await d.highlight(d.page.locator('#main-content h1').first()) })
    },
    async resources(d) {
        await d.scene('library', async () => { await d.goto('/resources'); await d.highlight(d.page.getByRole('heading', { name: 'Laravel documentation', exact: true })) })
        await d.scene('search', async () => {
            const search = d.page.locator('input[wire\\:model\\.live\\.debounce\\.300ms="search"]')
            await d.highlight(search)
            await search.pressSequentially('Laravel', { delay: 100 })
            await expect(d.page.getByRole('heading', { name: 'Laravel documentation', exact: true })).toBeVisible()
            await expect(d.page.getByRole('heading', { name: 'Livewire documentation', exact: true })).toHaveCount(0)
        })
    },
    async github(d) {
        await d.scene('activity', async () => { await d.goto(`/projects/${d.fixtures.project}?tab=activity`); await d.scroll(240) })
        await d.scene('identity', async () => { await d.goto('/settings/github'); await expect(d.page.locator('#main-content')).toContainText('GitHub') })
    },
    async ai(d) {
        await d.scene('question', async () => {
            await d.goto('/ai')
            const input = d.page.locator('#ai-prompt')
            await d.highlight(input)
            await input.pressSequentially(d.plan.language === 'fr' ? 'Explique les closures en PHP avec un exemple.' : 'Explain PHP closures with a short example.', { delay: 65 })
        })
        await d.scene('answer', async () => {
            await d.click(d.page.locator('form[wire\\:submit="send"] button[type="submit"]'))
            await expect(d.page.locator('.ai-markdown')).toContainText(d.plan.language === 'fr' ? 'Réponse simulée' : 'Simulated response', { timeout: 20000 })
            await expect(d.page.locator('.ai-streaming')).toHaveCount(0, { timeout: 20000 })
            await d.highlight(d.page.locator('.ai-markdown pre'))
        })
    },
    async system(d) {
        await d.scene('overview', async () => { await d.goto('/system'); await d.scroll(180) })
        await d.scene('features', async () => { await d.goto('/system/features'); await d.highlight(d.page.locator('#main-content h1').first()) })
        await d.scene('audit', async () => { await d.goto('/system/audit'); await d.highlight(d.page.locator('#main-content table').first()) })
    },
}
