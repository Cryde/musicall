import assert from 'node:assert/strict'
import { afterEach, beforeEach, describe, it, mock } from 'node:test'
import { nextTick, ref } from 'vue'
import bandSpaceApi from '../api/bandSpace/band-space.js'
import bandSpaceSettingsApi from '../api/bandSpace/band-space-settings.js'
import { mountComposable, settled } from './mountComposable.testHelper.js'
import { useEmptyChatInvite } from './useEmptyChatInvite.js'

const ADMIN = { user_id: 'me', role: 'admin' }
const LEA = { user_id: 'lea', role: 'user' }
const SPACE = { id: 'space-1', deletion_scheduled_datetime: null }
const PENDING = { id: 'invitation-1', email: 'lea@example.com' }

describe('useEmptyChatInvite', () => {
  let members
  let isChatEmpty
  let getById
  let getInvitations
  let unmount

  beforeEach(() => {
    members = ref([])
    isChatEmpty = ref(true)
    getById = mock.method(bandSpaceApi, 'getById', async () => SPACE)
    getInvitations = mock.method(bandSpaceSettingsApi, 'getInvitations', async () => [PENDING])
  })

  afterEach(() => {
    unmount()
    mock.restoreAll()
  })

  function mountInvite() {
    const mounted = mountComposable(() =>
      useEmptyChatInvite({ bandSpaceId: 'space-1', isChatEmpty, members })
    )
    unmount = mounted.unmount
    return mounted.result
  }

  it('waits for the roster, then offers it to an admin alone and says who is expected', async () => {
    const invite = mountInvite()
    await settled()
    assert.equal(getInvitations.mock.callCount(), 0)
    assert.equal(invite.isInviteOffered.value, false)

    members.value = [ADMIN]
    await settled()
    assert.equal(invite.isInviteOffered.value, true)
    assert.deepEqual(invite.pendingInvitations.value, [PENDING])
  })

  it('asks the API for nothing when the reader is not an admin alone', async () => {
    const invite = mountInvite()

    for (const roster of [[LEA], [ADMIN, LEA]]) {
      members.value = roster
      await settled()
      assert.equal(invite.isInviteOffered.value, false)
    }
    assert.equal(getInvitations.mock.callCount(), 0)
    assert.equal(getById.mock.callCount(), 0)
  })

  it('asks the API for nothing for a chat with messages', async () => {
    isChatEmpty.value = false
    members.value = [ADMIN]
    mountInvite()
    await settled()

    assert.equal(getInvitations.mock.callCount(), 0)
    assert.equal(getById.mock.callCount(), 0)
  })

  it('goes away as soon as somebody joins', async () => {
    members.value = [ADMIN]
    const invite = mountInvite()
    await settled()

    members.value = [ADMIN, LEA]
    assert.equal(invite.isInviteOffered.value, false)
  })

  it('offers nothing when the invitations or the space could not be read', async () => {
    members.value = [ADMIN]
    getInvitations.mock.mockImplementationOnce(() => Promise.reject(new Error('network')))
    const withoutInvitations = mountInvite()
    await settled()
    assert.equal(withoutInvitations.isInviteOffered.value, false)
    assert.equal(withoutInvitations.isLoadingInvite.value, false)
    unmount()

    getById.mock.mockImplementationOnce(() => Promise.reject(new Error('network')))
    const withoutSpace = mountInvite()
    await settled()
    assert.equal(withoutSpace.isInviteOffered.value, false)
    assert.equal(withoutSpace.isLoadingInvite.value, false)
  })

  it('offers nothing while the space is pending deletion', async () => {
    members.value = [ADMIN]
    getById.mock.mockImplementation(async () => ({
      ...SPACE,
      deletion_scheduled_datetime: '2027-01-20T10:00:00+00:00'
    }))
    const invite = mountInvite()
    await settled()

    assert.equal(invite.isInviteOffered.value, false)
  })

  it('is loading from the moment the roster is known, so no other text shows first', async () => {
    const invite = mountInvite()
    await settled()
    assert.equal(invite.isLoadingInvite.value, false)

    getInvitations.mock.mockImplementation(() => new Promise(() => {}))
    members.value = [ADMIN]
    await nextTick()
    assert.equal(invite.isLoadingInvite.value, true)
  })

  it('lists an invitation just sent without waiting for a refetch', async () => {
    getInvitations.mock.mockImplementation(async () => [])
    members.value = [ADMIN]
    const invite = mountInvite()
    await settled()
    assert.deepEqual(invite.pendingInvitations.value, [])

    invite.addInvitation(PENDING)
    assert.deepEqual(invite.pendingInvitations.value, [PENDING])
  })
})
