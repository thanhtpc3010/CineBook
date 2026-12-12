// Public catalog data only. Seat availability and user-specific data must stay live.
const entries = new Map()
const pending = new Map()
const versions = new Map()
const lifetime = 5 * 60 * 1000

export function invalidatePublicCache(key) {
  entries.delete(key)
  versions.set(key, (versions.get(key) || 0) + 1)
  pending.delete(key)
}

export function cachedPublicData(key, loader) {
  const cached = entries.get(key)
  if (cached && Date.now() - cached.savedAt < lifetime) return Promise.resolve(cached.data)
  if (pending.has(key)) return pending.get(key)
  const version = versions.get(key) || 0
  const request = Promise.resolve().then(loader).then(data => {
    if ((versions.get(key) || 0) === version) entries.set(key, { data, savedAt: Date.now() })
    return data
  }).finally(() => { if (pending.get(key) === request) pending.delete(key) })
  pending.set(key, request)
  return request
}

const base = (import.meta.env?.VITE_API_BASE_URL || '/api/v1').replace(/\/$/, '')
export function fetchPublicData(path, valid) {
  return cachedPublicData(path, async () => {
    const response = await fetch(base + path, { headers: { Accept: 'application/json' } })
    if (!response.ok) throw new Error('Không tải được dữ liệu. Vui lòng thử lại.')
    const payload = await response.json()
    if (!valid(payload?.data)) throw new Error('Dữ liệu trả về không hợp lệ.')
    return payload.data
  })
}
