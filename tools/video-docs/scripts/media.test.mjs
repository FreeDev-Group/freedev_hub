import test from 'node:test'
import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import { chapters, selection } from '../config/catalog.mjs'
import { srt, timestamp } from './media.mjs'

test('standard batch contains the six named deliverables without duplicates', () => {
    assert.deepEqual(selection('all', 'all'), [
        { language: 'en', scenario: 'overview' }, { language: 'en', scenario: 'admin' },
        { language: 'en', scenario: 'mentor' }, { language: 'en', scenario: 'mentee' },
        { language: 'en', scenario: 'ai' }, { language: 'fr', scenario: 'overview' },
    ])
    assert.throws(() => selection('de', 'overview'))
    assert.throws(() => selection('en', '../production'))
})

test('SRT timestamps preserve milliseconds, rollover and accented text', () => {
    assert.equal(timestamp(59.9996), '00:01:00,000')
    assert.equal(timestamp(3600.125), '01:00:00,125')
    const output = srt([{ start: 0.3, end: 4.75, text: 'Évaluation publiée : compétences et progrès.' }, { start: 5, end: 7, text: 'Next step.' }])
    assert.match(output, /1\n00:00:00,300 --> 00:00:04,750\nÉvaluation publiée/)
    assert.match(output, /2\n00:00:05,000 --> 00:00:07,000/)
})

test('every browser action has editable English and French narration', async () => {
    for (const lang of ['en', 'fr']) {
        const texts = JSON.parse(await readFile(new URL(`../narration/${lang}/chapters.json`, import.meta.url), 'utf8'))
        for (const [id, chapter] of Object.entries(chapters)) {
            assert.ok(texts[id].title)
            for (const step of chapter.steps) {
                assert.ok(texts[id][step].length)
                assert.ok(texts[id][step].every((line) => typeof line === 'string' && line.length > 0))
            }
        }
        assert.ok(texts.closing.finish.length)
    }
})
