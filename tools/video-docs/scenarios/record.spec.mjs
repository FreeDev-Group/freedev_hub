import { test, expect } from '@playwright/test'
import { readFileSync, writeFileSync } from 'node:fs'
import { Director, decorate } from '../scripts/director.mjs'
import { walkthroughs } from './chapters.mjs'

const dir = process.env.VIDEO_RUN_DIR
const plan = JSON.parse(readFileSync(`${dir}/plan.json`, 'utf8'))
const fixtures = JSON.parse(readFileSync(`${dir}/fixtures.json`, 'utf8'))

for (const [id, chapter] of Object.entries(plan.chapters)) {
    test(`record ${plan.language} ${id}`, async ({ browser }) => {
        const context = await browser.newContext({
            baseURL: plan.baseURL,
            viewport: { width: 1920, height: 1080 },
            recordVideo: { dir: `${dir}/raw`, size: { width: 1920, height: 1080 } },
            storageState: chapter.role && id !== 'security' ? `${dir}/${chapter.role}.session.json` : undefined,
            locale: plan.language === 'fr' ? 'fr-FR' : 'en-US',
            colorScheme: plan.theme,
            serviceWorkers: 'block',
        })
        const errors = []
        await context.route('**/*', (route) => {
            const url = new URL(route.request().url())
            if (url.origin === plan.baseURL) return route.continue()
            errors.push('Blocked external browser request')
            return route.abort()
        })
        await decorate(context, plan.language === 'fr')
        const page = await context.newPage()
        page.on('pageerror', () => errors.push('Unexpected browser script error'))
        page.on('console', (msg) => { if (msg.type() === 'error') errors.push('Unexpected browser console error') })
        page.on('response', (res) => { if (res.status() >= 400) errors.push(`HTTP ${res.status()} ${new URL(res.url()).pathname}`) })
        page.on('requestfailed', () => errors.push('Failed browser request'))
        const director = new Director(page, plan, chapter, fixtures)
        let end
        try {
            await director.scene('title', () => director.card(chapter.title))
            if (id === 'closing') await director.scene('finish', () => director.card(chapter.title, true))
            else await walkthroughs[id](director)
            expect(errors).toEqual([])
            end = Date.now()
        } finally { await context.close() }
        writeFileSync(`${dir}/${id}.recording.json`, JSON.stringify({
            video: await page.video().path(), end, scenes: director.timeline,
        }, null, 2))
    })
}
