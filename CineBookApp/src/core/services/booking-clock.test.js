import test from 'node:test'
import assert from 'node:assert/strict'
import { remainingSeconds, formatCountdown } from './booking-clock.js'

const held = { bookingStatus: 'Held', serverTime: '2026-12-11T00:00:00Z', expiresAt: '2026-12-11T00:10:00Z' }
test('countdown uses server duration and elapsed time, including reload', () => {
  assert.equal(remainingSeconds(held), 600)
  assert.equal(remainingSeconds(held, 123000), 477)
  assert.equal(remainingSeconds({ ...held, serverTime: '2026-12-11T00:03:00Z' }), 420)
  assert.equal(remainingSeconds(held, 601000), 0)
  assert.equal(remainingSeconds({ ...held, bookingStatus: 'Cancelled' }), 0)
  assert.equal(formatCountdown(600), '10:00')
  assert.equal(formatCountdown(9), '00:09')
})
