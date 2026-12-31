import '../store/browserGlobals.testHelper.js'
import assert from 'node:assert/strict'
import { afterEach, beforeEach, describe, it } from 'node:test'
import { createPinia, setActivePinia } from 'pinia'
import { nextTick, ref } from 'vue'
import { useUserSecurityStore } from '../store/user/security.js'
import { carryDrafts, takeCarriedDrafts } from '../utils/draftsOverReload.js'
import { clearUnsentDrafts, directConversationKey } from '../utils/unsentDrafts.js'
import { mountComposable } from './mountComposable.testHelper.js'
import { useUnsentChatDraft } from './useUnsentChatDraft.js'

const HERE = directConversationKey('here')
const ELSEWHERE = directConversationKey('elsewhere')
const EMPTY = { content: '', attachments: [], image: null, voiceNote: null }
const textDraft = (content) => ({ ...EMPTY, content })
const setlist = { id: 'setlist-1', type: 'setlist', title: 'Concert' }
const task = { id: 'task-1', type: 'task', title: 'Louer la salle' }

describe('the draft of a conversation', () => {
  let isSignedIn
  let open
  let failures

  beforeEach(() => {
    setActivePinia(createPinia())
    clearUnsentDrafts()
    isSignedIn = true
    Object.defineProperty(useUserSecurityStore(), 'isAuthenticated', { get: () => isSignedIn })
    open = []
    failures = []
  })

  afterEach(() => {
    for (const composer of open) composer.leave()
  })

  /** A composer reduced to what it holds. */
  function openComposer(draftKey = HERE) {
    const held = ref(EMPTY)
    const { result, unmount } = mountComposable(() =>
      useUnsentChatDraft({
        draftKey,
        isBlank: () => JSON.stringify(held.value) === JSON.stringify(EMPTY),
        currentDraft: () => held.value,
        putBack: (draft) => {
          held.value = draft
        },
        onFailedAfterLeaving: (error) => failures.push(error.message)
      })
    )
    let hasLeft = false
    const composer = {
      held,
      isSending: result.isSending,
      keepIfLeft: result.keepIfLeft,
      type: (content) => {
        held.value = { ...held.value, content }
      },
      leave: () => {
        if (!hasLeft) unmount()
        hasLeft = true
      },
      /** Starts sending what it holds; the answer comes with the returned functions. */
      send: () => {
        let settle
        const answer = new Promise((resolve, reject) => {
          settle = { resolve, reject }
        })
        const sent = result
          .whileSending(held.value, () => answer)
          .then(
            () => {
              held.value = EMPTY
              return true
            },
            () => false
          )
        return {
          goesOut: () => {
            settle.resolve()
            return sent
          },
          fails: () => {
            settle.reject(new Error('Network Error'))
            return sent
          }
        }
      }
    }
    open.push(composer)
    return composer
  }

  it('comes back whole, once, and to its own conversation only', () => {
    const draft = {
      content: 'Salut',
      attachments: [setlist],
      image: { name: 'a.png' },
      voiceNote: null
    }
    const first = openComposer()
    first.held.value = draft
    first.leave()

    assert.deepEqual(openComposer(ELSEWHERE).held.value, EMPTY)
    const second = openComposer()
    assert.deepEqual(second.held.value, draft)

    second.held.value = EMPTY
    second.leave()
    assert.deepEqual(openComposer().held.value, EMPTY)
  })

  it('comes back after the reload of a stale tab, which no composer leaves before (#1678)', () => {
    const values = new Map()
    const storage = {
      getItem: (key) => values.get(key) ?? null,
      setItem: (key, value) => values.set(key, value),
      removeItem: (key) => values.delete(key)
    }
    openComposer().type('Salut')
    openComposer(ELSEWHERE)
    carryDrafts(storage)
    clearUnsentDrafts()
    takeCarriedDrafts(storage)

    assert.deepEqual(openComposer().held.value, textDraft('Salut'))
    assert.deepEqual(openComposer(ELSEWHERE).held.value, EMPTY)
  })

  it('does not come back when it was on its way and went out', async () => {
    const first = openComposer()
    first.type('Salut')
    const message = first.send()
    first.leave()
    assert.deepEqual(openComposer().held.value, EMPTY)

    await message.goesOut()
    assert.deepEqual(openComposer().held.value, EMPTY)
    assert.deepEqual(failures, [])
  })

  it('comes back when it was on its way and failed, to a reader already returned too', async () => {
    const first = openComposer()
    first.type('Salut')
    const message = first.send()
    first.leave()
    const second = openComposer()

    await message.fails()
    await nextTick()
    assert.deepEqual(second.held.value, textDraft('Salut'))
    assert.deepEqual(failures, ['Network Error'])
  })

  it('stays where it is when it fails under the eyes of its author', async () => {
    const composer = openComposer()
    composer.type('Salut')
    assert.equal(await composer.send().fails(), false)
    assert.deepEqual(composer.held.value, textDraft('Salut'))
    assert.deepEqual(failures, [])
    composer.leave()
    assert.deepEqual(openComposer().held.value, textDraft('Salut'))
  })

  it('waits for what was typed meanwhile to be gone', async () => {
    const first = openComposer()
    first.type('Premier')
    const message = first.send()
    first.leave()
    const second = openComposer()
    second.type('Second')

    await message.fails()
    await nextTick()
    assert.deepEqual(second.held.value, textDraft('Second'))

    await second.send().goesOut()
    await nextTick()
    assert.deepEqual(second.held.value, textDraft('Premier'))
  })

  it('never takes the place of another one left meanwhile', async () => {
    const first = openComposer()
    first.held.value = { ...textDraft('Premier'), attachments: [setlist] }
    const message = first.send()
    first.leave()
    const second = openComposer()
    second.held.value = { ...textDraft('Second'), attachments: [setlist, task] }

    await message.fails()
    second.leave()
    assert.deepEqual(openComposer().held.value, {
      ...textDraft('Premier\nSecond'),
      attachments: [setlist, task]
    })
  })

  it('is locked where it is being sent, and nowhere else (#1683)', async () => {
    const first = openComposer()
    first.type('Salut')
    const message = first.send()
    first.leave()
    const [second, elsewhere] = [openComposer(), openComposer(ELSEWHERE)]
    assert.deepEqual(
      [first, second, elsewhere].map(({ isSending }) => isSending.value),
      [true, false, false]
    )

    await message.fails()
    assert.equal(first.isSending.value, false)
  })

  it('takes in what is only ready once its conversation was left (#1683)', async () => {
    const recorded = (name) => ({ ...EMPTY, voiceNote: { name } })
    const first = openComposer()
    first.type('Salut')
    assert.equal(first.keepIfLeft(recorded('held here')), false)
    first.leave()
    const elsewhere = openComposer(ELSEWHERE)
    assert.equal(first.keepIfLeft(recorded('left')), true)

    assert.deepEqual(elsewhere.held.value, EMPTY)
    assert.deepEqual(openComposer().held.value, { ...recorded('left'), content: 'Salut' })
  })

  it('is forgotten once the session has expired, on its way included', async () => {
    const [typed, sent] = [openComposer(), openComposer(ELSEWHERE)]
    typed.type('Salut')
    sent.type('Salut')
    const message = sent.send()
    sent.leave()

    isSignedIn = false
    typed.leave()
    typed.keepIfLeft(textDraft('Salut'))
    await message.fails()
    isSignedIn = true
    assert.deepEqual(openComposer().held.value, EMPTY)
    assert.deepEqual(openComposer(ELSEWHERE).held.value, EMPTY)
  })
})
