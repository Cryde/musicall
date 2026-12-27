import assert from 'node:assert/strict'
import { afterEach, beforeEach, describe, it } from 'node:test'
import { mountComposable } from './mountComposable.testHelper.js'
import { useLeftFieldCheck } from './useLeftFieldCheck.js'

const originalWindow = globalThis.window

describe('useLeftFieldCheck', () => {
  let validated
  let unmount

  beforeEach(() => {
    validated = []
    globalThis.window = new EventTarget()
  })
  afterEach(() => {
    unmount()
    globalThis.window = originalWindow
  })

  function mountCheck(values, errors = {}) {
    const mounted = mountComposable(() =>
      useLeftFieldCheck({ values, errors, validateField: (field) => validated.push(field) })
    )
    unmount = mounted.unmount
    return mounted.result
  }

  it('checks a field left with something in it', () => {
    const checkLeftField = mountCheck({ password: 'abc' })

    checkLeftField('password')

    assert.deepEqual(validated, ['password'])
  })

  it('says nothing of a field left empty', () => {
    const checkLeftField = mountCheck({ username: '   ', password: '' })

    checkLeftField('username')
    checkLeftField('password')

    assert.deepEqual(validated, [])
  })

  it('leaves an error already shown as it is', () => {
    const checkLeftField = mountCheck({ password: 'abc' }, { password: 'Trop court' })

    checkLeftField('password')

    assert.deepEqual(validated, [])
  })

  it('waits for the end of the click that left the field', async () => {
    const checkLeftField = mountCheck({ password: 'abc' })

    window.dispatchEvent(Object.assign(new Event('mousedown'), { button: 0 }))
    checkLeftField('password')
    window.dispatchEvent(new Event('mouseup'))
    assert.deepEqual(validated, [])

    await new Promise((resolve) => setTimeout(resolve, 0))
    assert.deepEqual(validated, ['password'])
  })
})
