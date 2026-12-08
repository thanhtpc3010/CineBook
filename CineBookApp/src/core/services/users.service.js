import { ensureCsrfToken } from './auth.service'

const base = (import.meta.env.VITE_API_BASE_URL || '/api/v1').replace(/\/$/, '')
async function request(path = '', method = 'GET', values) {
  const token = method === 'GET' ? null : await ensureCsrfToken()
  const response = await fetch(`${base}/users${path}`, { method, credentials: 'include', headers: { Accept: 'application/json', ...(token ? { 'X-CSRF-TOKEN': token } : {}), ...(values ? { 'Content-Type': 'application/json' } : {}) }, ...(values ? { body: JSON.stringify(values) } : {}) })
  const payload = await response.json().catch(() => null)
  if (!response.ok) throw new Error(payload?.errors ? Object.values(payload.errors).flat().join(' ') : payload?.message || 'Không thể xử lý yêu cầu.')
  return payload.data
}
export const usersService = { list: () => request(), create: values => request('', 'POST', values), update: (id, values) => request(`/${id}`, 'PUT', values), remove: id => request(`/${id}`, 'DELETE') }
