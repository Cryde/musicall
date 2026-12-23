import assert from 'node:assert/strict'
import { afterEach, beforeEach, describe, it, mock } from 'node:test'
import { createPinia, setActivePinia } from 'pinia'
import bandSpaceSettingsApi from '../../api/bandSpace/band-space-settings.js'
import { useBandSpaceSettingsStore } from './bandSpaceSettings.js'

const PENDING = { id: 'invitation-1', email: 'lea@example.com' }
const SENT = { id: 'invitation-2', email: 'bob@example.com' }

describe('addInvitation', () => {
  let store

  beforeEach(() => {
    setActivePinia(createPinia())
    store = useBandSpaceSettingsStore()
  })

  afterEach(() => mock.restoreAll())

  async function listed(invitations) {
    mock.method(bandSpaceSettingsApi, 'getInvitations', async () => invitations)
    await store.loadInvitations('space-1')
  }

  it('puts the invitation just sent first', async () => {
    await listed([PENDING])

    store.addInvitation(SENT)

    assert.deepEqual(store.invitations, [SENT, PENDING])
  })

  it('lists it once when a live refetch already brought it', async () => {
    await listed([PENDING, SENT])

    store.addInvitation(SENT)

    assert.deepEqual(store.invitations, [SENT, PENDING])
  })
})
