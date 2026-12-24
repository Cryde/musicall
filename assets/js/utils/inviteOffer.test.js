import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { offersInvite } from './inviteOffer.js'

const ADMIN = { user_id: 'me', role: 'admin' }
const MEMBER = { user_id: 'lea', role: 'user' }
const SPACE = { id: 'space-1', deletion_scheduled_datetime: null }
const PENDING = { id: 'invitation-1', email: 'lea@example.com', status: 'pending' }

const ALONE = { space: SPACE, members: [ADMIN], invitations: [] }

describe('offersInvite', () => {
  it('offers it to an admin alone in the space', () => {
    assert.equal(offersInvite(ALONE), true)
  })

  it('still offers it once an invitation is pending', () => {
    assert.equal(offersInvite({ ...ALONE, invitations: [PENDING] }), true)
  })

  it('stops as soon as there are two members', () => {
    assert.equal(offersInvite({ ...ALONE, members: [ADMIN, MEMBER] }), false)
  })

  it('offers nothing to a member who is not an admin', () => {
    assert.equal(offersInvite({ ...ALONE, members: [MEMBER] }), false)
  })

  it('offers nothing while the space is pending deletion', () => {
    const space = { ...SPACE, deletion_scheduled_datetime: '2027-01-20T10:00:00+00:00' }

    assert.equal(offersInvite({ ...ALONE, space }), false)
  })

  it('offers nothing until the space, the roster and the invitations are all known', () => {
    assert.equal(offersInvite({ ...ALONE, space: null }), false)
    assert.equal(offersInvite({ ...ALONE, members: null }), false)
    assert.equal(offersInvite({ ...ALONE, members: [] }), false)
    assert.equal(offersInvite({ ...ALONE, invitations: null }), false)
  })
})
