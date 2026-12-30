import '../../store/browserGlobals.testHelper.js'
import assert from 'node:assert/strict'
import { afterEach, beforeEach, describe, it } from 'node:test'
import ToastEventBus from 'primevue/toasteventbus'
import ToastService from 'primevue/toastservice'
import { createRenderer, h, nextTick, ref } from 'vue'
import { settled } from '../../composables/mountComposable.testHelper.js'
import { i18n } from '../../i18n/index.js'
import { windowOnDemand } from './windowOnDemand.js'

const { createApp } = createRenderer({
  createComment: () => ({}),
  insert: () => {},
  remove: () => {},
  parentNode: () => ({}),
  nextSibling: () => null
})

describe('a window downloaded the first time it opens', () => {
  let downloads
  let isOpen
  let shown
  let toasts
  let app
  const keepToast = (toast) => toasts.push(toast.summary)

  /** Each download waits for the next of `answers`: the window, or an error. */
  function mountButtonWith(answers) {
    const LazyWindow = windowOnDemand(() => {
      downloads++
      const answer = answers.shift()
      return answer instanceof Error ? Promise.reject(answer) : Promise.resolve(answer)
    })
    app = createApp({
      render: () =>
        isOpen.value === null
          ? null
          : h(LazyWindow, {
              visible: isOpen.value,
              'onUpdate:visible': (visible) => {
                isOpen.value = visible
              },
              poll: { id: 'poll-1' }
            })
    })
    app.config.errorHandler = () => {}
    app.config.warnHandler = () => {}
    app.use(ToastService).use(i18n).mount({})
  }

  async function open() {
    isOpen.value = true
    await nextTick()
    await settled()
    await nextTick()
  }

  const PollWindow = {
    props: ['visible', 'poll'],
    setup: (props) => () => {
      shown.push([props.visible, props.poll.id])
      return null
    }
  }

  beforeEach(() => {
    downloads = 0
    isOpen = ref(null)
    shown = []
    toasts = []
    ToastEventBus.on('add', keepToast)
  })

  afterEach(() => {
    ToastEventBus.off('add', keepToast)
    app.unmount()
  })

  it('is downloaded on its first opening only, and opens at once', async () => {
    mountButtonWith([PollWindow])
    await settled()
    assert.equal(downloads, 0)

    await open()
    isOpen.value = false
    await open()

    assert.equal(downloads, 1)
    assert.deepEqual(shown[0], [true, 'poll-1'])
    assert.deepEqual(toasts, [])
  })

  it('says why when it cannot be downloaded, and the next click tries again', async () => {
    mountButtonWith([new Error('Failed to fetch dynamically imported module'), PollWindow])

    await open()
    assert.deepEqual(toasts, [i18n.global.t('errors.connection')])
    assert.equal(isOpen.value, null)

    await open()
    assert.equal(downloads, 2)
    assert.deepEqual(shown, [[true, 'poll-1']])
    assert.equal(toasts.length, 1)
  })
})
