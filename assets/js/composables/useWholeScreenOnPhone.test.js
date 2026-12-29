import assert from 'node:assert/strict'
import { after, afterEach, before, beforeEach, describe, it, mock } from 'node:test'
import { nextTick, ref } from 'vue'
import { mountComposable } from './mountComposable.testHelper.js'

describe('useWholeScreenOnPhone', () => {
  let useWholeScreenOnPhone
  let useBandLayoutFocus
  let body
  let phone
  let mounted

  // VueUse reads the browser once, as it is imported: it has to be there before.
  before(async () => {
    phone = Object.assign(new EventTarget(), { matches: true })
    body = Object.assign(new EventTarget(), { style: { overflow: '' } })
    globalThis.document = { body, documentElement: {} }
    globalThis.window = Object.assign(new EventTarget(), {
      document: globalThis.document,
      navigator: { userAgent: '' },
      matchMedia: () => phone,
      getComputedStyle: () => ({})
    })
    ;({ useWholeScreenOnPhone } = await import('./useWholeScreenOnPhone.js'))
    ;({ useBandLayoutFocus } = await import('./useBandLayoutFocus.js'))
  })
  after(() => {
    delete globalThis.window
    delete globalThis.document
  })

  beforeEach(() => {
    // No router here: Vue says so, and nothing under test reads the route.
    mock.method(console, 'warn', () => {})
    rotateTo({ isPhone: true })
  })
  afterEach(() => {
    mounted.unmount()
    mock.restoreAll()
  })

  function rotateTo({ isPhone }) {
    phone.matches = isPhone
    phone.dispatchEvent(Object.assign(new Event('change'), { matches: isPhone }))
  }

  function open(isOpen) {
    mounted = mountComposable(() => {
      useWholeScreenOnPhone(isOpen)
      return useBandLayoutFocus().focused
    })
  }

  const state = () => ({
    areBarsHidden: mounted.result.value,
    isPageLocked: body.style.overflow === 'hidden'
  })
  const WHOLE_SCREEN = { areBarsHidden: true, isPageLocked: true }
  const IN_THE_PAGE = { areBarsHidden: false, isPageLocked: false }

  it('follows the conversation as it opens and closes', async () => {
    const isOpen = ref(false)
    open(() => isOpen.value)
    assert.deepEqual(state(), IN_THE_PAGE)

    isOpen.value = true
    await nextTick()
    assert.deepEqual(state(), WHOLE_SCREEN)

    isOpen.value = false
    await nextTick()
    assert.deepEqual(state(), IN_THE_PAGE)
  })

  it('gives the page back when the phone turns wide enough, and takes it again', async () => {
    open()
    assert.deepEqual(state(), WHOLE_SCREEN)

    rotateTo({ isPhone: false })
    await nextTick()
    assert.deepEqual(state(), IN_THE_PAGE)

    rotateTo({ isPhone: true })
    await nextTick()
    assert.deepEqual(state(), WHOLE_SCREEN)
  })

  it('gives the page back when it is left with a conversation open', () => {
    open()
    mounted.unmount()
    assert.deepEqual(state(), IN_THE_PAGE)
  })
})
