import { parseArgs } from 'node:util'
import { fileURLToPath } from 'node:url'
import path from 'node:path'
import { readFile, writeFile, mkdir, mkdtemp, rm, readdir, access } from 'node:fs/promises'
import { randomBytes, createHash } from 'node:crypto'
import { spawn } from 'node:child_process'
import net from 'node:net'
import { chromium } from '@playwright/test'
import { chapters, scenarios, selection } from '../config/catalog.mjs'
import { run } from './process.mjs'
import { ffmpeg, ffprobe, renderChapter, exportVideo } from './media.mjs'

const root = path.resolve(fileURLToPath(new URL('../../../', import.meta.url)))
process.chdir(root)
const { values } = parseArgs({ options: {
    language: { type: 'string', default: 'en' }, scenario: { type: 'string', default: 'overview' },
    chapter: { type: 'string' }, theme: { type: 'string', default: 'light' },
    'burn-subtitles': { type: 'boolean', default: false }, check: { type: 'boolean', default: false },
    help: { type: 'boolean', default: false },
} })
if (values.help) {
    console.log('video:demo [--language en|fr|all] [--scenario overview|admin|mentor|mentee|ai|all] [--chapter NAME] [--theme light|dark] [--burn-subtitles] [--check]')
    process.exit(0)
}

const python = process.env.VIDEO_PYTHON || 'python3'
const php = process.env.VIDEO_PHP || 'php'
const cache = `${root}/.video-docs`
const selected = selection(values.language, values.scenario)
if (values.chapter && !chapters[values.chapter]) throw new Error('Unknown chapter. See config/catalog.mjs.')
if (!['light', 'dark'].includes(values.theme)) throw new Error('Theme must be light or dark.')

async function preflight() {
    if (Number(process.versions.node.split('.')[0]) < 20) throw new Error('Node 20.19+ is required.')
    await access('vendor/autoload.php')
    await access('public/build/manifest.json')
    try { await access('public/hot'); throw new Error('Stop the Vite dev server and remove public/hot before recording.') }
    catch (error) { if (error.code !== 'ENOENT') throw error }
    const phpVersion = await run(php, ['-r', 'if (PHP_VERSION_ID < 80400 || !extension_loaded("pdo_sqlite")) exit(1); echo PHP_VERSION;'])
    const piperVersion = (await run(python, ['-c', 'from piper import PiperVoice; import importlib.metadata; print(importlib.metadata.version("piper-tts"))'])).trim()
    if (piperVersion !== '1.3.0') throw new Error('Install config/requirements.txt (Piper 1.3.0).')
    const encoderList = await run(ffmpeg, ['-hide_banner', '-encoders'])
    if (!encoderList.includes('libx264') || !encoderList.includes(' aac ')) throw new Error('FFmpeg needs libx264 and AAC encoders.')
    const ffmpegVersion = (await run(ffmpeg, ['-version'])).split('\n')[0]
    if (values['burn-subtitles'] && !(await run(ffmpeg, ['-hide_banner', '-filters'])).includes('subtitles')) throw new Error('Subtitle burning requires FFmpeg with libass.')
    await run(ffprobe, ['-version'])
    for (const lang of new Set(selected.map((item) => item.language))) {
        const hashes = JSON.parse(await readFile(`${cache}/voices/${lang}.sha256.json`, 'utf8'))
        for (const [file, hash] of Object.entries(hashes)) {
            const actual = createHash('sha256').update(await readFile(`${cache}/voices/${file}`)).digest('hex')
            if (actual !== hash) throw new Error(`Voice checksum mismatch: ${file}`)
        }
        const texts = JSON.parse(await readFile(`tools/video-docs/narration/${lang}/chapters.json`, 'utf8'))
        for (const [id, chapter] of Object.entries(chapters)) {
            if (!texts[id]?.title || chapter.steps.some((s) => !Array.isArray(texts[id][s]) || !texts[id][s].length)) throw new Error(`Incomplete ${lang} narration: ${id}`)
        }
    }
    const browser = await chromium.launch()
    await browser.close()
    console.log('Dependencies, voices, narration and Chromium verified.')
    return { php: phpVersion, piper: piperVersion, ffmpeg: ffmpegVersion, node: process.versions.node, playwright: JSON.parse(await readFile('node_modules/@playwright/test/package.json', 'utf8')).version }
}

function environment(dir, language, port) {
    // Inherit only tool/runtime essentials. Never propagate DB, mail, cloud or integration credentials.
    const env = Object.fromEntries(['PATH', 'HOME', 'TMPDIR', 'LD_LIBRARY_PATH', 'PLAYWRIGHT_BROWSERS_PATH', 'CI'].filter((k) => process.env[k]).map((k) => [k, process.env[k]]))
    return { ...env, VIDEO_RUN_DIR: dir, VIDEO_LANGUAGE: language,
        APP_ENV: 'video-docs', APP_DEBUG: 'false', APP_NAME: 'FreeDev Hub', APP_URL: `http://127.0.0.1:${port}`,
        APP_KEY: `base64:${randomBytes(32).toString('base64')}`, APP_LOCALE: language, APP_FALLBACK_LOCALE: 'en',
        APP_CONFIG_CACHE: `${dir}/config.php`, APP_ROUTES_CACHE: `${dir}/routes.php`, APP_EVENTS_CACHE: `${dir}/events.php`,
        APP_SERVICES_CACHE: `${dir}/services.php`, APP_PACKAGES_CACHE: `${dir}/packages.php`,
        DB_CONNECTION: 'sqlite', DB_DATABASE: `${dir}/demo.sqlite`, DB_URL: '',
        SESSION_DRIVER: 'database', SESSION_DOMAIN: '', SESSION_SECURE_COOKIE: 'false', CACHE_STORE: 'database',
        QUEUE_CONNECTION: 'database', MAIL_MAILER: 'array', BROADCAST_CONNECTION: 'null', FILESYSTEM_DISK: 'local',
        AI_ENABLED: 'true', AI_BASE_URL: 'http://127.0.0.1:11434', AI_QUEUE_CONNECTION: 'ai',
        LOG_CHANNEL: 'single', VIEW_COMPILED_PATH: `${dir}/storage/framework/views`,
    }
}

async function availablePort() {
    const server = net.createServer()
    await new Promise((resolve, reject) => { server.once('error', reject); server.listen(0, '127.0.0.1', resolve) })
    const port = server.address().port
    await new Promise((resolve) => server.close(resolve))
    return port
}

async function startServer(env, dir, port) {
    const child = spawn(php, ['-S', `127.0.0.1:${port}`, '-t', 'public', 'tools/video-docs/scripts/router.php'], { env, stdio: 'ignore' })
    const worker = spawn(php, ['tools/video-docs/scripts/console.php', 'queue:work', 'ai', '--queue=ai', '--sleep=1', '--tries=1', '--quiet'], { env, stdio: 'ignore' })
    const children = [child, worker]
    const stop = async () => {
        await Promise.all(children.map((c) => new Promise((resolve) => {
            if (c.exitCode !== null) return resolve()
            const timer = setTimeout(() => c.kill('SIGKILL'), 3000)
            c.once('exit', () => { clearTimeout(timer); resolve() })
            c.kill('SIGTERM')
        })))
    }
    try {
        for (let attempt = 0; attempt < 60; attempt++) {
            if (children.some((c) => c.exitCode !== null)) throw new Error('Isolated server or worker exited during startup.')
            try {
                const res = await fetch(`${env.APP_URL}/up`, { signal: AbortSignal.timeout(1000) })
                if (res.ok) return stop
            } catch { /* Wait for PHP to bind the reserved loopback port. */ }
            await new Promise((resolve) => setTimeout(resolve, 250))
        }
        throw new Error('Isolated server did not become healthy.')
    } catch (error) { await stop(); throw error }
}

let stopServer, activeDir
let interrupted = false
async function cleanup() {
    if (stopServer) { const stop = stopServer; stopServer = null; await stop() }
    if (activeDir) { const dir = activeDir; activeDir = null; await rm(dir, { recursive: true, force: true }) }
}
for (const signal of ['SIGINT', 'SIGTERM']) process.on(signal, async () => {
    if (interrupted) return
    interrupted = true
    await cleanup()
    process.exit(130)
})

try {
    const versions = await preflight()
    if (values.check) process.exit(0)
    await mkdir(`${cache}/work`, { recursive: true, mode: 0o700 })
    await mkdir(`${cache}/output`, { recursive: true })
    const output = await mkdtemp(`${cache}/output/run-`)
    const revision = (await run('git', ['rev-parse', 'HEAD'])).trim()
    const dirty = Boolean((await run('git', ['status', '--porcelain'])).trim())
    const sourceHash = createHash('sha256')
    const sourceFiles = (await run('git', ['ls-files', '-co', '--exclude-standard', '-z'])).split('\0').filter(Boolean)
    for (const file of [...new Set(sourceFiles)].sort()) {
        sourceHash.update(file)
        try { sourceHash.update(await readFile(file)) } catch (error) { if (error.code !== 'ENOENT') throw error }
    }
    const voiceHashes = {}
    for (const language of new Set(selected.map((item) => item.language))) {
        const dir = await mkdtemp(`${cache}/work/run-`)
        activeDir = dir
        await writeFile(`${dir}/.video-docs-run`, 'isolated\n', { mode: 0o600 })
        await writeFile(`${dir}/.env`, '', { mode: 0o600 })
        await writeFile(`${dir}/demo.sqlite`, '', { mode: 0o600 })
        for (const folder of ['framework/views', 'framework/cache/data', 'framework/sessions', 'logs', 'app/private']) await mkdir(`${dir}/storage/${folder}`, { recursive: true })
        const port = await availablePort()
        const env = environment(dir, language, port)
        console.log(`${language}: preparing isolated demo database`)
        await run(php, ['tools/video-docs/scripts/console.php', 'migrate', '--force', '--no-interaction', '--quiet'], { env })
        await run(php, ['tools/video-docs/scripts/seed.php'], { env })
        await run(php, ['tools/video-docs/scripts/verify-isolation.php'], { env })
        const texts = JSON.parse(await readFile(`tools/video-docs/narration/${language}/chapters.json`, 'utf8'))
        const chapterIds = values.chapter ? [values.chapter] : [...new Set(selected.filter((item) => item.language === language).flatMap((item) => scenarios[item.scenario].chapters))]
        chapterIds.push('closing')
        const assets = await readdir('public/build/assets')
        const font = assets.find((file) => /inter.*latin.*400.*woff2/i.test(file)) ?? assets.find((file) => file.endsWith('.woff2'))
        const plan = { language, theme: values.theme, baseURL: env.APP_URL, fontURL: font ? `data:font/woff2;base64,${(await readFile(`public/build/assets/${font}`)).toString('base64')}` : null, chapters: {} }
        for (const id of chapterIds) {
            const definition = chapters[id]
            plan.chapters[id] = { role: definition?.role, title: texts[id].title,
                scenes: ['title', ...(definition?.steps ?? ['finish'])].map((step) => ({ id: step, text: step === 'title' ? [texts[id].title] : texts[id][step], audio: `${dir}/audio/${id}-${step}.wav` })) }
        }
        await writeFile(`${dir}/plan.json`, JSON.stringify(plan))
        console.log(`${language}: synthesizing local narration`)
        await run(python, ['tools/video-docs/scripts/narrate.py', `${dir}/plan.json`, `${cache}/voices/${language}.onnx`])
        stopServer = await startServer(env, dir, port)
        console.log(`${language}: recording ${chapterIds.length - 1} chapters at 1920 × 1080`)
        await run(process.execPath, ['node_modules/@playwright/test/cli.js', 'test', '--config=tools/video-docs/playwright.config.mjs'], { env: { ...process.env, VIDEO_RUN_DIR: dir }, stdio: ['ignore', 'inherit', 'inherit'] })
        await stopServer(); stopServer = null
        const rendered = {}
        for (const id of chapterIds) {
            console.log(`${language}: rendering ${id}`)
            rendered[id] = await renderChapter(dir, id)
        }
        const spokenPlan = JSON.parse(await readFile(`${dir}/plan.json`, 'utf8'))
        for (const item of selected.filter((item) => item.language === language)) {
            const name = `freedev-${values.chapter ?? scenarios[item.scenario].file}-${language}`
            const ids = [...(values.chapter ? [values.chapter] : scenarios[item.scenario].chapters), 'closing']
            await exportVideo({ dir, output, name, chapterIds: ids, rendered, plan: spokenPlan, burn: values['burn-subtitles'] })
            console.log(`Validated: ${name}.mp4`)
            if (values.chapter) break
        }
        voiceHashes[language] = JSON.parse(await readFile(`${cache}/voices/${language}.sha256.json`, 'utf8'))
        await cleanup()
    }
    await writeFile(`${output}/manifest.json`, JSON.stringify({ revision, dirty, sourceSha256: sourceHash.digest('hex'), versions, voiceHashes, options: values, recordedAt: new Date().toISOString(), fixtureDate: '2026-12-07', data: 'synthetic' }, null, 2))
    const cards = await Promise.all(Object.keys(voiceHashes).map(async (lang) => `${lang.toUpperCase()} VOICE\n${await readFile(`${cache}/voices/${lang}.MODEL_CARD`, 'utf8')}`))
    await writeFile(`${output}/CREDITS.txt`, `FreeDev Hub documentation. Synthetic demonstration data.\nNarration generated locally with Piper TTS 1.3.0 (GPL-3.0).\nModels: rhasspy/piper-voices, revision b145f2ac26522d6a2ccde0164b7b0e48b1e3199c.\nFrench SIWIS corpus: University of Edinburgh, CC-BY 4.0, https://datashare.ed.ac.uk/handle/10283/2353\nEnglish LJSpeech corpus: Keith Ito and Linda Johnson, public domain, https://keithito.com/LJ-Speech-Dataset/\nNo music. Logo and interface: FreeDev Hub repository.\n\n${cards.join('\n')}`)
    console.log(`Videos and subtitles: ${output}`)
} catch (error) {
    console.error(error.message)
    process.exitCode = 1
} finally { await cleanup() }
