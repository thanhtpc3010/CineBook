import { catalogs } from '../models/master-data.js'
import { ensureCsrfToken } from './auth.service.js'
import { invalidatePublicCache } from './public-cache.js'

const apiBaseUrl = (import.meta.env?.VITE_API_BASE_URL || '/api/v1').replace(/\/$/, '')
const cacheKey = 'cinebook:master-data:v2'
const cacheLifetimeMs = 5 * 60 * 1000
let memoryCache = null
let requestInFlight = null
let cacheVersion = 0

function isValidPayload(data) {
  return Object.keys(catalogs).every(key => Array.isArray(data?.[key]))
}

function readCache() {
  if (memoryCache && Date.now() - memoryCache.savedAt < cacheLifetimeMs) return memoryCache.data
  if (typeof localStorage === 'undefined') return null
  try {
    const cached = JSON.parse(localStorage.getItem(cacheKey))
    if (cached && Date.now() - cached.savedAt < cacheLifetimeMs && isValidPayload(cached.data)) {
      memoryCache = cached
      return cached.data
    }
    localStorage.removeItem(cacheKey)
  } catch {
    localStorage.removeItem(cacheKey)
  }
  return null
}

function writeCache(data) {
  memoryCache = { data, savedAt: Date.now() }
  if (typeof localStorage === 'undefined') return
  try { localStorage.setItem(cacheKey, JSON.stringify(memoryCache)) } catch { /* Cache is optional. */ }
}

export function clearMasterDataCache() {
  cacheVersion += 1
  requestInFlight = null
  memoryCache = null
  if (typeof localStorage !== 'undefined') localStorage.removeItem(cacheKey)
}

export function fetchMasterData({ force = false } = {}) {
  const cached = force ? null : readCache()
  if (cached) return Promise.resolve(cached)
  if (requestInFlight) return requestInFlight
  const request = requestMasterData(cacheVersion).finally(() => { if (requestInFlight === request) requestInFlight = null })
  requestInFlight = request
  return request
}

async function requestMasterData(version) {
  let response
  try {
    response = await fetch(`${apiBaseUrl}/master-data`, {
      headers: { Accept: 'application/json' },
    })
  } catch {
    throw new Error('Không thể kết nối máy chủ. Vui lòng thử lại sau.')
  }

  const payload = await response.json().catch(() => null)
  if (!response.ok || !payload?.data) {
    throw new Error(payload?.message || 'Không tải được dữ liệu từ máy chủ.')
  }

  for (const key of Object.keys(catalogs)) {
    if (!Array.isArray(payload.data[key])) {
      throw new Error('Dữ liệu trả về từ máy chủ không hợp lệ.')
    }
  }

  if (version === cacheVersion) writeCache(payload.data)
  return payload.data
}

async function writeMasterData(method, path, body) {
  let response
  try {
    response = await fetch(`${apiBaseUrl}/master-data/${path}`, {
      method,
      credentials: 'include',
      headers: { Accept: 'application/json', 'X-CSRF-TOKEN': await ensureCsrfToken(), ...(body ? { 'Content-Type': 'application/json' } : {}) },
      ...(body ? { body: JSON.stringify(body) } : {}),
    })
  } catch {
    throw new Error('Không thể kết nối máy chủ. Vui lòng thử lại sau.')
  }
  const payload = await response.json().catch(() => null)
  if (!response.ok || !isValidPayload(payload?.data)) {
    const messages = payload?.errors ? Object.values(payload.errors).flat().join(' ') : ''
    throw new Error(messages || payload?.message || 'Không thể lưu thay đổi.')
  }
  cacheVersion += 1
  requestInFlight = null
  writeCache(payload.data)
  invalidatePublicCache('/movies')
  return payload.data
}

export function createMasterData(catalog, values) { return writeMasterData('POST', catalog, values) }
export function updateMasterData(catalog, id, values) { return writeMasterData('PUT', `${catalog}/${id}`, values) }
export function deleteMasterData(catalog, id) { return writeMasterData('DELETE', `${catalog}/${id}`) }

export function displayValue(key, column, row, data) {
  if (column === 'totalscreens') return data.screens.filter(screen => screen.theaterid === row.theaterid).length
  if (column === 'totalseats') return data.seats.filter(seat => seat.screenid === row.screenid).length
  if (column === 'genreids') return row.genreids.map(id => data.genres.find(genre => genre.genreid === id)?.genrename).filter(Boolean).join(', ') || '—'
  const field = catalogs[key].fields.find(item => item.key === column)
  if (field?.type === 'relation') {
    const relatedCatalog = catalogs[field.source]
    const related = data[field.source].find(item => item[relatedCatalog.id] === row[column])
    const label = related?.[relatedCatalog.name] || '—'
    if (column === 'screenid' && related) return `${data.theaters.find(theater => theater.theaterid === related.theaterid)?.theatername || ''} · ${label}`
    return label
  }
  if (field?.type === 'select' && column !== 'status') return field.options.find(([value]) => value === row[column])?.[1] || (column === 'experience' ? 'Classic Cinema' : '—')
  if (column === 'releasedate') return row[column]?.split('-').reverse().join('/') || '—'
  return row[column] ?? '—'
}
