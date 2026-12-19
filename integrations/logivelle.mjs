export async function send(message, level = 'info') {
  const { LOGIVELLE_URL, LOGIVELLE_KEY, NODE_ENV = 'production' } = process.env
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
