export function remainingSeconds(booking, elapsedMilliseconds = 0) {
  if (!booking || booking.bookingStatus !== 'Held') return 0
  const duration = Date.parse(booking.expiresAt) - Date.parse(booking.serverTime)
  return Number.isFinite(duration) ? Math.max(0, Math.ceil((duration - elapsedMilliseconds) / 1000)) : 0
}

export function formatCountdown(seconds) {
  return String(Math.floor(seconds / 60)).padStart(2, '0') + ':' + String(seconds % 60).padStart(2, '0')
}
