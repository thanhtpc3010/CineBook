import { ApiError, ensureCsrfToken, resetCsrfToken } from './auth.service.js'

const base = (import.meta.env?.VITE_API_BASE_URL || '/api/v1').replace(/\/$/, '')

async function request(path, { method = 'GET', data, key, signal } = {}, retried = false) {
  let response
  try {
    const csrf = method === 'GET' ? null : await ensureCsrfToken()
    response = await fetch(base + path, {
      method, credentials: 'include', signal,
      headers: { Accept: 'application/json', ...(data ? { 'Content-Type': 'application/json' } : {}),
        ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}), ...(key ? { 'Idempotency-Key': key } : {}) },
      ...(data ? { body: JSON.stringify(data) } : {}),
    })
  } catch (error) {
    if (error.name === 'AbortError') throw error
    throw new ApiError('Mất kết nối. Hãy kiểm tra lại yêu cầu trước khi đổi ghế.', 0)
  }
  if (response.status === 419 && !retried) {
    resetCsrfToken()
    return request(path, { method, data, key, signal }, true)
  }
  const payload = await response.json().catch(() => null)
  if (!response.ok) throw new ApiError(response.status >= 500 ? 'Chưa thể xử lý đặt vé. Vui lòng thử lại.' : payload?.message || 'Yêu cầu không thành công.', response.status, payload?.errors)
  if (!payload || !Object.hasOwn(payload, 'data')) throw new ApiError('Phản hồi đặt vé không hợp lệ. Hãy kiểm tra lại yêu cầu.', 0)
  return payload.data
}

export const bookingService = {
  catalog: signal => request('/booking/catalog', { signal }),
  seats: (id, signal) => request('/showtimes/' + id + '/seats', { signal }),
  active: signal => request('/bookings/active', { signal }),
  get: (code, signal) => request('/bookings/' + encodeURIComponent(code), { signal }),
  hold: (data, code, key) => request('/bookings' + (code ? '/' + encodeURIComponent(code) : ''), { method: code ? 'PUT' : 'POST', data, key }),
  cancel: code => request('/bookings/' + encodeURIComponent(code) + '/cancel', { method: 'POST' }),
  confirm: code => request('/bookings/' + encodeURIComponent(code) + '/confirm', { method: 'POST' }),
  confirmed: signal => request('/bookings', { signal }),
  createShowtime: data => request('/showtimes', { method: 'POST', data }),
}
