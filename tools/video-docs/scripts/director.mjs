import { expect } from '@playwright/test'
import { readFileSync } from 'node:fs'

export class Director {
    constructor(page, plan, chapter, fixtures) {
        Object.assign(this, { page, plan, chapter, fixtures })
        this.timeline = []
    }

    async goto(path) {
        if (!path.startsWith('/') || path.startsWith('//') || /^\/system\/(mail|integrations|security|general|ai)/.test(path)) {
            throw new Error(`This page is outside the recording allowlist: ${path}`)
        }
        const response = await this.page.goto(path)
        expect(response?.status()).toBe(200)
        await this.page.waitForFunction(() => typeof window.Livewire === 'object')
        await this.page.evaluate(() => document.fonts.ready)
        await this.page.waitForTimeout(350)
    }

    async highlight(locator) {
        await expect(locator).toBeVisible()
        await locator.scrollIntoViewIfNeeded()
        const box = await locator.boundingBox()
        await this.page.mouse.move(box.x + box.width / 2, box.y + box.height / 2, { steps: 25 })
        await locator.evaluate((el) => {
            el.animate([{ outline: '3px solid #2563eb', outlineOffset: '5px' }, { outline: '3px solid transparent', outlineOffset: '9px' }], { duration: 1800 })
        })
        await this.page.waitForTimeout(500)
    }

    async click(locator) {
        await this.highlight(locator)
        await locator.click()
        await this.page.waitForTimeout(450)
    }

    async scroll(pixels = 380) {
        await this.page.mouse.move(1650, 760, { steps: 20 })
        for (let i = 0; i < 20; i++) {
            await this.page.mouse.wheel(0, pixels / 20)
            await this.page.waitForTimeout(25)
        }
    }

    async scene(id, action) {
        const scene = this.chapter.scenes.find((s) => s.id === id)
        if (!scene) throw new Error(`Missing narration for ${id}`)
        const start = Date.now()
        await action()
        const visible = await this.page.locator('body').innerText()
        for (const account of Object.values(this.fixtures.accounts)) {
            if ([account.password, account.secret].filter(Boolean).some((secret) => visible.includes(secret))) {
                throw new Error('Sensitive demonstration credential appeared on screen; refusing export.')
            }
        }
        for (const input of await this.page.locator('input[type="password"]').all()) {
            if (await input.isVisible() && await input.inputValue()) throw new Error('Credential entry is not allowed in a recorded context.')
        }
        const minimum = Math.max(3, scene.audioDuration + 1)
        await this.page.waitForTimeout(Math.max(800, minimum * 1000 - (Date.now() - start)))
        this.timeline.push({ ...scene, start, duration: (Date.now() - start) / 1000 })
    }

    async card(title, closing = false) {
        // Local-only page: existing logo and self-hosted font; no external assets.
        const logo = readFileSync('public/images/email/logo.png').toString('base64')
        const safe = title.replace(/[<&]/g, (s) => ({ '<': '&lt;', '&': '&amp;' }[s]))
        const label = this.plan.language === 'fr' ? 'GUIDE DE LA PLATEFORME' : 'PLATFORM GUIDE'
        const font = this.plan.fontURL ? `@font-face {font-family:Inter;src:url('${this.plan.fontURL}');}` : ''
        await this.page.setContent(`<html lang="${this.plan.language}"><meta charset="utf-8"><style>
            ${font} *{box-sizing:border-box} body{margin:0;background:#0f172a;color:#f8fafc;font-family:Inter,Arial,sans-serif}
            main{height:1080px;display:flex;flex-direction:column;justify-content:center;padding:150px}
            .mark{width:94px;height:94px;object-fit:contain;background:white;border-radius:18px;padding:12px}
            .brand{display:flex;align-items:center;gap:26px;font-size:40px;font-weight:600}
            .label{margin-top:64px;color:#93c5fd;font-size:22px;letter-spacing:5px}
            h1{font-size:70px;line-height:1.15;max-width:1500px;margin:24px 0 36px;font-weight:600}
            .line{width:112px;height:5px;background:#2563eb;animation:reveal 1.1s ease-out both}
            p{font-size:29px;color:#cbd5e1}main>*{animation:enter .8s ease-out both}
            @keyframes enter{from{opacity:0;transform:translateY(18px)}to{opacity:1;transform:translateY(0)}}
            @keyframes reveal{from{width:0}to{width:112px}}
        </style><main><div class="brand"><img class="mark" src="data:image/png;base64,${logo}">FreeDev Hub</div>
        <div class="label">${label}</div><h1>${safe}</h1><div class="line"></div>
        <p>${closing ? 'https://hub.freedev.dev' : this.plan.language === 'fr' ? 'Apprendre · Pratiquer · Valider · Progresser' : 'Learn · Practice · Validate · Progress'}</p></main></html>`)
        await this.page.evaluate(() => document.fonts.ready)
    }
}

export async function decorate(context, french) {
    await context.addInitScript(({ french }) => {
        document.addEventListener('DOMContentLoaded', () => {
            const cursor = document.createElement('div')
            cursor.id = 'video-cursor'
            cursor.style.cssText = 'position:fixed;width:22px;height:22px;border:3px solid #2563eb;border-radius:50%;background:#2563eb22;pointer-events:none;z-index:2147483647;left:-50px;top:-50px;box-shadow:0 0 0 4px #ffffff99'
            document.body.append(cursor)
            document.addEventListener('mousemove', (e) => { cursor.style.left = `${e.clientX - 11}px`; cursor.style.top = `${e.clientY - 11}px` })
            document.addEventListener('mousedown', () => cursor.animate([{ transform: 'scale(1)' }, { transform: 'scale(1.7)' }, { transform: 'scale(1)' }], { duration: 420 }))
            const badge = document.createElement('div')
            badge.textContent = french ? 'DÉMONSTRATION · DONNÉES FICTIVES' : 'DEMONSTRATION · SYNTHETIC DATA'
            badge.style.cssText = 'position:fixed;right:20px;bottom:12px;background:#0f172a;color:#cbd5e1;border:1px solid #334155;padding:5px 10px;border-radius:4px;font:10px Arial;letter-spacing:1px;pointer-events:none;z-index:2147483646'
            document.body.append(badge)
        })
    }, { french })
}
