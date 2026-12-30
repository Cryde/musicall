import '../browserGlobals.testHelper.js'
import assert from 'node:assert/strict'
import { beforeEach, describe, it, mock } from 'node:test'
import { createPinia, setActivePinia } from 'pinia'
import notificationApi from '../../api/notification/notification.js'
import { settled } from '../../composables/mountComposable.testHelper.js'
import { useNotificationStore } from './notification.js'

describe('the badges', () => {
  let answers
  let store

  beforeEach(() => {
    setActivePinia(createPinia())
    mock.restoreAll()
    answers = []
    mock.method(notificationApi, 'getNotifications', () => {
      const answer = Promise.withResolvers()
      answers.push(answer)
      return answer.promise
    })
    store = useNotificationStore()
  })

  it('are read twice for a burst of signals, and end on what the second read says (#1678)', async () => {
    const asked = Array.from({ length: 5 }, () => store.loadNotifications())
    assert.equal(answers.length, 1)
    answers[0].resolve({ unread_messages: 1 })
    await settled()
    assert.equal(answers.length, 2)
    answers[1].resolve({ unread_messages: 5, band_space_chat_unread: { space: 2 } })
    await Promise.all(asked)

    assert.equal(store.unreadMessages, 5)
    assert.equal(store.chatUnreadFor('space'), 2)
    assert.equal(answers.length, 2)
  })

  it('are not put back by a read that hung, once the next one answered', async () => {
    mock.timers.enable({ apis: ['setTimeout'] })
    store.loadNotifications()
    const asked = store.loadNotifications()
    mock.timers.runAll()
    await settled()
    answers[1].resolve({ unread_messages: 0 })
    await asked
    answers[0].resolve({ unread_messages: 3 })
    await settled()
    assert.equal(store.unreadMessages, 0)
    mock.timers.reset()
  })
})
