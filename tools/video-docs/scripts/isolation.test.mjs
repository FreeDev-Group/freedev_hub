import test from 'node:test'
import assert from 'node:assert/strict'
import { mkdtemp, mkdir, writeFile, rm } from 'node:fs/promises'
import { spawnSync } from 'node:child_process'
import path from 'node:path'

test('PHP refuses arbitrary environments and databases before Laravel boots', async () => {
    const parent = path.resolve('.video-docs/work')
    await mkdir(parent, { recursive: true })
    const dir = await mkdtemp(`${parent}/guard-`)
    try {
        await writeFile(`${dir}/.video-docs-run`, 'test')
        for (const overrides of [
            { APP_ENV: 'production', DB_CONNECTION: 'sqlite', DB_DATABASE: `${dir}/demo.sqlite` },
            { APP_ENV: 'video-docs', DB_CONNECTION: 'mysql', DB_DATABASE: 'production' },
            { APP_ENV: 'video-docs', DB_CONNECTION: 'sqlite', DB_DATABASE: path.resolve('database/database.sqlite') },
        ]) {
            const result = spawnSync(process.env.VIDEO_PHP || 'php', ['tools/video-docs/scripts/console.php', 'about'], {
                encoding: 'utf8', env: { PATH: process.env.PATH, VIDEO_RUN_DIR: dir, ...overrides },
            })
            assert.notEqual(result.status, 0)
            assert.match(result.stderr, /Refusing to boot outside the isolated video database/)
        }
    } finally { await rm(dir, { recursive: true, force: true }) }
})
