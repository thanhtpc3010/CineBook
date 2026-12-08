const base = (import.meta.env.VITE_API_BASE_URL || '/api/v1').replace(/\/$/, '')

export async function fetchFnbMenu() {
  const response = await fetch(`${base}/fnb/menu`, { headers: { Accept: 'application/json' } })
  if (!response.ok) throw new Error('Không tải được thực đơn. Vui lòng thử lại.')
  const payload = await response.json()
  if (!Array.isArray(payload?.data?.items) || !Array.isArray(payload?.data?.combos)) throw new Error('Dữ liệu thực đơn không hợp lệ.')
  return payload.data
}
