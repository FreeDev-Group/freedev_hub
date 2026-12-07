import { readFile, writeFile, mkdir } from 'node:fs/promises'
import path from 'node:path'
import { run } from './process.mjs'

export const ffmpeg = process.env.VIDEO_FFMPEG || 'ffmpeg'
export const ffprobe = process.env.VIDEO_FFPROBE || 'ffprobe'
export const fps = 30

export async function probe(file) {
    return JSON.parse(await run(ffprobe, ['-v', 'error', '-show_streams', '-show_format', '-of', 'json', file]))
}

export function timestamp(seconds) {
    const ms = Math.round(seconds * 1000)
    const pad = (value, width = 2) => String(value).padStart(width, '0')
    return `${pad(Math.floor(ms / 3600000))}:${pad(Math.floor(ms / 60000) % 60)}:${pad(Math.floor(ms / 1000) % 60)},${pad(ms % 1000, 3)}`
}

export function srt(cues) {
    return cues.map((cue, index) => {
        const lines = []
        for (const word of cue.text.split(/\s+/)) {
            if (!lines.length || lines.at(-1).length + word.length > 52) lines.push(word)
            else lines[lines.length - 1] += ` ${word}`
        }
        return `${index + 1}\n${timestamp(cue.start)} --> ${timestamp(cue.end)}\n${lines.join('\n')}\n`
    }).join('\n')
}

export async function validateVideo(file, expectedDuration) {
    const info = await probe(file)
    const video = info.streams.find((s) => s.codec_type === 'video')
    const audio = info.streams.find((s) => s.codec_type === 'audio')
    if (video?.codec_name !== 'h264' || video.width !== 1920 || video.height !== 1080 || audio?.codec_name !== 'aac') {
        throw new Error(`Invalid Full HD H.264/AAC export: ${path.basename(file)}`)
    }
    if (Math.abs(Number(info.format.duration) - expectedDuration) > 0.4 || Math.abs(Number(video.duration) - Number(audio.duration)) > 0.25) {
        throw new Error(`Audio/video timing mismatch: ${path.basename(file)}`)
    }
    // Decode both streams, not just their metadata. Corrupt frames or packets fail the run.
    await run(ffmpeg, ['-v', 'error', '-xerror', '-i', file, '-map', '0:v:0', '-map', '0:a:0', '-f', 'null', '-'])
    return { duration: Number(info.format.duration), video: video.codec_name, audio: audio.codec_name, width: video.width, height: video.height }
}

export async function renderChapter(dir, id) {
    const recording = JSON.parse(await readFile(`${dir}/${id}.recording.json`, 'utf8'))
    const rawDuration = Number((await probe(recording.video)).format.duration)
    const clips = [], cues = []
    let offset = 0
    for (const scene of recording.scenes) {
        // Anchor the clock at the recording's end to exclude initial blank frames and setup.
        const start = Math.max(0, rawDuration - (recording.end - scene.start) / 1000)
        const duration = Math.ceil(scene.duration * fps) / fps
        const target = `${dir}/rendered/${id}-${scene.id}.mp4`
        await mkdir(path.dirname(target), { recursive: true })
        await run(ffmpeg, ['-hide_banner', '-loglevel', 'error', '-y', '-ss', start.toFixed(3), '-i', recording.video, '-i', scene.audio,
            '-filter_complex', `[0:v]fps=${fps},tpad=stop_mode=clone:stop_duration=2,trim=duration=${duration},setpts=PTS-STARTPTS,format=yuv420p,fade=t=in:d=0.18,fade=t=out:st=${duration - 0.18}:d=0.18[v];[1:a]loudnorm=I=-16:TP=-1.5:LRA=11,adelay=300:all=1,apad,atrim=duration=${duration}[a]`,
            '-map', '[v]', '-map', '[a]', '-c:v', 'libx264', '-preset', 'fast', '-crf', '20', '-threads', '2',
            '-c:a', 'aac', '-b:a', '160k', '-ar', '48000', '-ac', '2', '-t', String(duration), '-movflags', '+faststart', target])
        for (const cue of scene.cues) cues.push({ ...cue, start: offset + 0.3 + cue.start, end: offset + 0.3 + cue.end })
        clips.push(target)
        offset += duration
    }
    return { clips, cues, duration: offset }
}

export async function exportVideo({ dir, output, name, chapterIds, rendered, plan, burn }) {
    const target = `${output}/${name}`
    const clips = chapterIds.flatMap((id) => rendered[id].clips)
    const cues = [], chapters = []
    let duration = 0
    for (const id of chapterIds) {
        chapters.push({ title: plan.chapters[id].title, start: duration, end: duration + rendered[id].duration })
        cues.push(...rendered[id].cues.map((cue) => ({ ...cue, start: duration + cue.start, end: duration + cue.end })))
        duration += rendered[id].duration
    }
    const list = `${dir}/concat.txt`, metadata = `${dir}/chapters.txt`
    await writeFile(list, clips.map((file) => `file '${file.replaceAll("'", "'\\''")}'`).join('\n'))
    const escape = (value) => value.replace(/[\\=;#\n]/g, (c) => `\\${c}`)
    await writeFile(metadata, ';FFMETADATA1\n' + chapters.map((c) => `[CHAPTER]\nTIMEBASE=1/1000\nSTART=${Math.round(c.start * 1000)}\nEND=${Math.round(c.end * 1000)}\ntitle=${escape(c.title)}\n`).join(''))
    await writeFile(`${target}.srt`, srt(cues))
    // Also keep the SRT in the private render directory, where the filter path has no special characters.
    await writeFile(`${dir}/subtitles.srt`, srt(cues))
    await run(ffmpeg, ['-hide_banner', '-loglevel', 'error', '-y', '-f', 'concat', '-safe', '0', '-i', list, '-i', metadata,
        '-map_metadata', '1', '-map_chapters', '1', '-map', '0:v:0', '-map', '0:a:0',
        ...(burn ? ['-vf', `subtitles=filename='${dir}/subtitles.srt':force_style='FontName=DejaVu Sans,FontSize=10,Outline=0.7,MarginV=30'`, '-c:v', 'libx264', '-crf', '20', '-preset', 'fast', '-threads', '2', '-c:a', 'copy'] : ['-c', 'copy']),
        '-movflags', '+faststart', `${target}.mp4`])
    const validation = await validateVideo(`${target}.mp4`, duration)
    if (cues.some((cue) => cue.end <= cue.start || cue.end > duration) || cues.some((cue, i) => i && cue.start < cues[i - 1].end)) throw new Error('Invalid subtitle timing')
    await writeFile(`${target}.json`, JSON.stringify({ language: plan.language, chapters, validation, subtitles: cues.length, simulatedServices: chapterIds.includes('ai') ? ['AI'] : [], data: 'synthetic' }, null, 2))
    return validation
}
