import assert from 'node:assert/strict'
import { describe, it, mock } from 'node:test'
import { goBackOr } from './goBack.js'

const DASHBOARD = { name: 'app_band_dashboard' }

describe('goBackOr', () => {
  const routerDouble = () => ({ back: mock.fn(), push: mock.fn() })

  it('goes back to the page that led here', () => {
    const router = routerDouble()
    goBackOr(router, DASHBOARD, { back: '/messages/42' })
    assert.equal(router.back.mock.callCount(), 1)
    assert.equal(router.push.mock.callCount(), 0)
  })

  it('goes to the fallback after a direct link, rather than out of the site', () => {
    for (const historyState of [null, {}, { back: null }]) {
      const router = routerDouble()
      goBackOr(router, DASHBOARD, historyState)
      assert.equal(router.back.mock.callCount(), 0)
      assert.deepEqual(router.push.mock.calls[0].arguments, [DASHBOARD])
    }
  })
})
