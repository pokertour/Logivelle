import { spawn } from 'node:child_process'
import { fileURLToPath } from 'node:url'

export async function send(message, level = 'info', stream) {
  if (stream !== undefined && (typeof stream !== 'string' || !/^[a-z][a-z0-9_]*$/.test(stream))) return false
  const token = process.env['LOGIVELLE_KEY' + (stream ? '_' + stream.toUpperCase() : '')]
  const origin = process.env.LOGIVELLE_URL
  if (!token || !origin || /[\r\n]/.test(token + origin)) return false
  const script = fileURLToPath(new URL('./send.sh', import.meta.url))
  const body = JSON.stringify({message, level, environment: process.env.NODE_ENV || 'production'})
  return new Promise(resolve => {
    const child = spawn('bash', [script, stream ?? '__DEFAULT__'], {timeout: 10000, stdio: ['pipe','ignore','ignore']})
    child.on('error', () => resolve(false))
    child.stdin.on('error', () => resolve(false))
    child.on('close', code => resolve(code === 0))
    child.stdin.end(token + '\n' + origin + '\n' + body)
  })
}
