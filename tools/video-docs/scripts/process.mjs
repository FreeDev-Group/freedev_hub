import { spawn } from 'node:child_process'

export function run(command, args, options = {}) {
    return new Promise((resolve, reject) => {
        const child = spawn(command, args, { stdio: ['ignore', 'pipe', 'pipe'], ...options })
        let stdout = '', stderr = ''
        child.stdout?.on('data', (data) => { stdout += data })
        child.stderr?.on('data', (data) => { stderr = (stderr + data).slice(-12000) })
        child.on('error', reject)
        child.on('close', (code) => code === 0 ? resolve(stdout) : reject(new Error(`${command} exited ${code}\n${stderr || stdout.slice(-12000)}`)))
    })
}
