import { ensureCsrfToken } from './auth.service'
import { fetchPublicData, invalidatePublicCache } from './public-cache.js'
const base = (import.meta.env.VITE_API_BASE_URL || '/api/v1').replace(/\/$/, '')

async function adminRequest(path = '', method = 'GET', values) {
  const token = method === 'GET' ? null : await ensureCsrfToken()
  const response = await fetch(`${base}/admin/fnb${path}`, { method, credentials: 'include', headers: { Accept: 'application/json', ...(token ? { 'X-CSRF-TOKEN': token } : {}), ...(values ? { 'Content-Type': 'application/json' } : {}) }, ...(values ? { body: JSON.stringify(values) } : {}) })
  const payload = await response.json().catch(() => null)
  if (!response.ok) throw new Error(payload?.errors ? Object.values(payload.errors).flat().join(' ') : payload?.message || 'Không thể xử lý yêu cầu.')
  if (method !== 'GET') invalidatePublicCache('/fnb/menu')
  return payload.data
}
export const fnbAdminService = { list: () => adminRequest(), create: (type, values) => adminRequest(`/${type}`, 'POST', values), update: (type, id, values) => adminRequest(`/${type}/${id}`, 'PUT', values), remove: (type, id) => adminRequest(`/${type}/${id}`, 'DELETE') }

export async function fetchFnbMenu() {
  return fetchPublicData('/fnb/menu', data => Array.isArray(data?.items) && Array.isArray(data?.combos))
}
