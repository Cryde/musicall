import assert from 'node:assert/strict'
import { afterEach, describe, it } from 'node:test'
import { mountComposable, settled } from './mountComposable.testHelper.js'
import { useResource } from './useResource.js'

let unmount = null
afterEach(() => unmount())

/** A resource whose answers are given by hand, one per read, in any order. */
function mountResource() {
  const reads = []
  const mounted = mountComposable(() =>
    useResource(
      () =>
        new Promise((resolve, reject) => {
          reads.push({ answer: resolve, fail: () => reject(new Error('network')) })
        })
    )
  )
  unmount = mounted.unmount
  return { resource: mounted.result, reads }
}

function stateOf({ data, isLoading, failed }) {
  return { data, isLoading, failed }
}

const LOADING = { data: null, isLoading: true, failed: false }
const FAILED = { data: null, isLoading: false, failed: true }
const shown = (data) => ({ data, isLoading: false, failed: false })

describe('useResource', () => {
  it('reads on mount', async () => {
    const { resource, reads } = mountResource()
    assert.deepEqual(stateOf(resource), LOADING)

    reads[0].answer(['a'])
    await settled()
    assert.deepEqual(stateOf(resource), shown(['a']))
  })

  it('says a read failed, then starts over on a retry', async () => {
    const { resource, reads } = mountResource()
    reads[0].fail()
    await settled()
    assert.deepEqual(stateOf(resource), FAILED)

    resource.read()
    assert.deepEqual(stateOf(resource), LOADING)
    reads[1].answer([])
    await settled()
    assert.deepEqual(stateOf(resource), shown([]))
  })

  it('shows nothing of the previous read while it starts over', async () => {
    const { resource, reads } = mountResource()
    reads[0].answer(['a'])
    await settled()

    resource.read()
    assert.deepEqual(stateOf(resource), LOADING)
    reads[1].fail()
    await settled()
    assert.deepEqual(stateOf(resource), FAILED)
  })

  it('keeps only the newest of two reads, whichever answers last', async () => {
    const { resource, reads } = mountResource()
    resource.read()
    reads[1].answer(['new'])
    await settled()
    reads[0].answer(['old'])
    await settled()
    assert.deepEqual(stateOf(resource), shown(['new']))
  })

  it('leaves the failure of an older read out', async () => {
    const { resource, reads } = mountResource()
    resource.read()
    reads[0].fail()
    await settled()
    assert.deepEqual(stateOf(resource), LOADING)

    reads[1].answer(['new'])
    await settled()
    assert.deepEqual(stateOf(resource), shown(['new']))
  })
})

describe('useResource, on a quiet read', () => {
  it('keeps the screen until the answer, and on a failure', async () => {
    const { resource, reads } = mountResource()
    reads[0].answer(['a'])
    await settled()

    resource.read({ quiet: true })
    assert.deepEqual(stateOf(resource), shown(['a']))
    reads[1].fail()
    await settled()
    assert.deepEqual(stateOf(resource), shown(['a']))

    resource.read({ quiet: true })
    reads[2].answer(['b'])
    await settled()
    assert.deepEqual(stateOf(resource), shown(['b']))
  })

  it('leaves a failure on screen until a read succeeds', async () => {
    const { resource, reads } = mountResource()
    reads[0].fail()
    await settled()

    resource.read({ quiet: true })
    reads[1].fail()
    await settled()
    assert.deepEqual(stateOf(resource), FAILED)

    resource.read({ quiet: true })
    reads[2].answer(['a'])
    await settled()
    assert.deepEqual(stateOf(resource), shown(['a']))
  })

  it('counts as a failure when it overtook the first read, rather than reading as nothing', async () => {
    const { resource, reads } = mountResource()
    resource.read({ quiet: true })
    reads[0].answer(['old'])
    reads[1].fail()
    await settled()
    assert.deepEqual(stateOf(resource), FAILED)
  })
})

describe('useResource, given data', () => {
  it('shows it and drops the read still on its way', async () => {
    const { resource, reads } = mountResource()
    resource.set(['given'])
    reads[0].answer(['old'])
    await settled()
    assert.deepEqual(stateOf(resource), shown(['given']))
  })

  it('shows it in place of a failure', async () => {
    const { resource, reads } = mountResource()
    reads[0].fail()
    await settled()
    resource.set(['given'])
    assert.deepEqual(stateOf(resource), shown(['given']))
  })
})
