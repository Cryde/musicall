import assert from 'node:assert/strict'
import { afterEach, beforeEach, describe, it, mock } from 'node:test'
import ConfirmationService from 'primevue/confirmationservice'
import ToastEventBus from 'primevue/toasteventbus'
import ToastService from 'primevue/toastservice'
import { i18n } from '../i18n/index.js'
import { mountComposable } from './mountComposable.testHelper.js'
import { useChatMessageActions } from './useChatMessageActions.js'

describe('copying a message', () => {
  let toasts
  let copyText
  let unmount
  let clipboard

  const collect = (toast) => toasts.push(toast.severity)

  beforeEach(() => {
    toasts = []
    ToastEventBus.on('add', collect)
    clipboard = { writeText: mock.fn(async () => {}) }
    // Node's navigator has none.
    Object.defineProperty(navigator, 'clipboard', { value: clipboard, configurable: true })
    const mounted = mountComposable(
      () =>
        useChatMessageActions({
          messages: () => [],
          edit: async () => {},
          remove: async () => {},
          reactionError: () => null
        }),
      { plugins: [i18n, ToastService, ConfirmationService] }
    )
    copyText = mounted.result.copyText
    unmount = mounted.unmount
  })

  afterEach(() => {
    unmount()
    ToastEventBus.off('add', collect)
    delete navigator.clipboard
  })

  it('takes the text as it reads, mentions as names and lines as lines', async () => {
    await copyText({
      content: '<span class="chat-mention">@Léa</span> samedi &amp; dimanche<br />\n14h',
      editable_content: '@[0190] samedi & dimanche\n14h'
    })
    assert.deepEqual(clipboard.writeText.mock.calls[0].arguments, ['@Léa samedi & dimanche\n14h'])
    assert.deepEqual(toasts, ['success'])
  })

  it('says so when the browser refuses', async () => {
    clipboard.writeText = async () => {
      throw new Error('NotAllowedError')
    }
    await copyText({ content: 'samedi' })
    assert.deepEqual(toasts, ['error'])
  })
})
