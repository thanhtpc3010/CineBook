import test from 'node:test'
import assert from 'node:assert/strict'
import { cachedPublicData, invalidatePublicCache, fetchPublicData } from './public-cache.js'

test('reuses concurrent and completed catalog requests', async () => {
  let calls = 0
  const load = async () => { calls++; return ['popcorn'] }
  assert.deepEqual(await Promise.all([cachedPublicData('menu-test', load), cachedPublicData('menu-test', load)]), [['popcorn'], ['popcorn']])
  assert.deepEqual(await cachedPublicData('menu-test', load), ['popcorn'])
  assert.equal(calls, 1)
  invalidatePublicCache('menu-test')
  await cachedPublicData('menu-test', load)
  assert.equal(calls, 2)
})

test('a request started before invalidation cannot replace newer data', async () => {
  let finish
  const old = cachedPublicData('race-test', () => new Promise(resolve => { finish = resolve }))
  await Promise.resolve()
  invalidatePublicCache('race-test')
  assert.equal(await cachedPublicData('race-test', async () => 'new'), 'new')
  finish('old')
  assert.equal(await old, 'old')
  assert.equal(await cachedPublicData('race-test', async () => 'unexpected'), 'new')
})

test('failed or invalid responses can be retried', async () => {
  const original = globalThis.fetch
  let calls = 0
  globalThis.fetch = async () => new Response(JSON.stringify({ data: ++calls === 1 ? null : [] }), { status: 200 })
  try {
    await assert.rejects(fetchPublicData('/test', Array.isArray), /không hợp lệ/)
    assert.deepEqual(await fetchPublicData('/test', Array.isArray), [])
    assert.equal(calls, 2)
  } finally { globalThis.fetch = original; invalidatePublicCache('/test') }
})
