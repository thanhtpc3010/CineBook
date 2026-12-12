import test from 'node:test'
import assert from 'node:assert/strict'
import { bookingService } from './booking.service.js'
import { resetCsrfToken } from './auth.service.js'

test('expired CSRF is refreshed while preserving the hold idempotency key', async () => {
  const originalFetch = globalThis.fetch
  const calls = []
  const replies = [
    { status: 200, body: { csrfToken: 'old' } }, { status: 419, body: {} },
    { status: 200, body: { csrfToken: 'fresh' } },
    { status: 201, body: { data: { bookingCode: 'test-hold', bookingStatus: 'Held' } } },
  ]
  resetCsrfToken()
  globalThis.fetch = async (url, options = {}) => {
    calls.push({ url, ...options })
    const reply = replies.shift()
    return new Response(JSON.stringify(reply.body), { status: reply.status })
  }
  try {
    const result = await bookingService.hold({ showtimeId: 1, seatIds: [1], fnbItems: [] }, null, 'stable-key')
    assert.equal(result.bookingCode, 'test-hold')
    const writes = calls.filter(call => call.method === 'POST')
    assert.equal(writes.length, 2)
    assert.deepEqual(writes.map(call => call.headers['Idempotency-Key']), ['stable-key', 'stable-key'])
    assert.deepEqual(writes.map(call => call.headers['X-CSRF-TOKEN']), ['old', 'fresh'])
    assert.equal(writes[0].credentials, 'include')
    assert.equal(writes[0].body, writes[1].body)
  } finally { globalThis.fetch = originalFetch; resetCsrfToken() }
})

test('unknown network outcome is distinguishable from a rejected request', async () => {
  const originalFetch = globalThis.fetch
  resetCsrfToken()
  globalThis.fetch = async () => { throw new TypeError('offline') }
  try {
    await assert.rejects(bookingService.hold({ showtimeId: 1, seatIds: [1], fnbItems: [] }, null, 'retry-key'), error => error.status === 0)
  } finally { globalThis.fetch = originalFetch; resetCsrfToken() }
})

test('database exception details are not shown to the customer', async () => {
  const originalFetch = globalThis.fetch
  globalThis.fetch = async () => new Response(JSON.stringify({ message: 'SQLSTATE internal database detail' }), { status: 500 })
  try {
    await assert.rejects(bookingService.catalog(), error => error.status === 500 && !error.message.includes('SQLSTATE'))
  } finally { globalThis.fetch = originalFetch }
})
