export async function send(message, level = 'info', stream) {
  if (stream !== undefined && (typeof stream !== 'string' || !/^[a-z][a-z0-9_]*$/.test(stream))) return false
  const LOGIVELLE_KEY = process.env[stream === undefined ? 'LOGIVELLE_KEY' : 'LOGIVELLE_KEY_' + stream.toUpperCase()]
  const { LOGIVELLE_URL, NODE_ENV = 'production' } = process.env
  if (!LOGIVELLE_URL || !LOGIVELLE_KEY) return false
  try {
    const response = await fetch(LOGIVELLE_URL.replace(/\/+$/, '') + '/api/v1/events', {
      method: 'POST',
      redirect: 'error',
      signal: AbortSignal.timeout(2000),
      headers: {
        Authorization: 'Bearer ' + LOGIVELLE_KEY,
        'Content-Type': 'application/json',
      },
      body: JSON.stringify({ message, level, environment: NODE_ENV }),
    })
    await response.body?.cancel()
    return response.status === 201
  } catch {
    return false
  }
}
