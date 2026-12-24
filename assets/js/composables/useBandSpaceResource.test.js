import assert from 'node:assert/strict'
import { afterEach, describe, it, mock } from 'node:test'
import { nextTick, ref } from 'vue'
import { announceBandSpaceChange } from '../utils/bandSpaceLiveRefresh.js'
import { mountComposable, settled } from './mountComposable.testHelper.js'
import { useBandSpaceResource } from './useBandSpaceResource.js'

let unmount = null
afterEach(() => unmount())

function mountResource(options) {
  const mounted = mountComposable(() =>
    useBandSpaceResource({ bandSpaceId: 'space-1', modules: ['settings'], ...options })
  )
  unmount = mounted.unmount
  return mounted.result
}

describe('useBandSpaceResource, when `enabled` changes', () => {
  it('asks for nothing until it is enabled, then reads', async () => {
    const enabled = ref(false)
    const asked = []
    let answer = null
    const resource = mountResource({
      enabled,
      load: (id) => {
        asked.push(id)
        return new Promise((resolve) => {
          answer = resolve
        })
      }
    })
    await settled()
    assert.deepEqual(asked, [])
    assert.equal(resource.isLoading, false)

    enabled.value = true
    await nextTick()
    assert.deepEqual(asked, ['space-1'])
    assert.equal(resource.isLoading, true)

    answer(['invitation'])
    await settled()
    assert.deepEqual(resource.data, ['invitation'])
    assert.equal(resource.isLoading, false)
  })

  it('forgets what it held once disabled', async () => {
    const enabled = ref(true)
    const resource = mountResource({ enabled, load: async () => ['invitation'] })
    await settled()
    assert.deepEqual(resource.data, ['invitation'])

    enabled.value = false
    await settled()
    assert.equal(resource.data, null)
    assert.equal(resource.isLoading, false)
  })

  it('forgets a failed read once disabled', async () => {
    const enabled = ref(true)
    const resource = mountResource({ enabled, load: () => Promise.reject(new Error('network')) })
    await settled()
    assert.equal(resource.failed, true)

    enabled.value = false
    await settled()
    assert.equal(resource.failed, false)
  })

  it('drops a read still on its way when it is disabled', async () => {
    const enabled = ref(true)
    let answer = null
    const resource = mountResource({
      enabled,
      load: () =>
        new Promise((resolve) => {
          answer = resolve
        })
    })

    enabled.value = false
    await nextTick()
    answer(['invitation'])
    await settled()
    assert.equal(resource.data, null)
  })
})

describe('useBandSpaceResource, on a live change', () => {
  afterEach(() => mock.timers.reset())

  it('waits for the screen to be free before it reads again', async () => {
    mock.timers.enable({ apis: ['setTimeout'] })
    const isBusy = ref(true)
    let reads = 0
    mountResource({
      isBusy,
      load: async () => {
        reads++
      }
    })
    await settled()

    announceBandSpaceChange({ bandSpaceId: 'space-1', module: 'settings' })
    mock.timers.tick(5000)
    assert.equal(reads, 1)

    isBusy.value = false
    await nextTick()
    mock.timers.tick(5000)
    assert.equal(reads, 2)
  })
})
