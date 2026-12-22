import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { parseInvitees, sendInvitations } from './sendInvitations.js'

const LIMIT_REACHED = 'Limite atteinte'
const FAILED = 'Une erreur est survenue'
const UNKNOWN_USERNAME = 'Aucun utilisateur trouvé'

/** Records who was asked for, and refuses the invitees it is given an error for. */
function fakeServer(refusals = {}) {
  const asked = []
  return {
    asked,
    send: async (invitee) => {
      asked.push(invitee)
      if (refusals[invitee]) throw Object.assign(new Error(), refusals[invitee])
    }
  }
}

function invite(typed, server) {
  return sendInvitations(typed, server.send, {
    limitReachedReason: LIMIT_REACHED,
    failedReason: FAILED
  })
}

describe('parseInvitees', () => {
  it('reads a single invitee', () => {
    assert.deepEqual(parseInvitees('  lea  '), ['lea'])
  })

  it('separates on a comma or a semicolon, ignoring the empty parts', () => {
    assert.deepEqual(parseInvitees('lea, bob@example.com;zed,, '), [
      'lea',
      'bob@example.com',
      'zed'
    ])
  })

  it('separates emails on a space, as pasted from a list', () => {
    assert.deepEqual(parseInvitees('lea@example.com bob@example.com'), [
      'lea@example.com',
      'bob@example.com'
    ])
  })

  it('keeps the space of an old username', () => {
    assert.deepEqual(parseInvitees('Jean Paul, lea@example.com'), ['Jean Paul', 'lea@example.com'])
  })

  it('takes the address alone from a name pasted with it', () => {
    assert.deepEqual(parseInvitees('Jean Dupont <jean@example.com>'), ['jean@example.com'])
  })

  it('takes the addresses alone from a list pasted with names', () => {
    assert.deepEqual(
      parseInvitees('Jean Dupont <jean@example.com>, lea; Marie Curie <marie@example.com>'),
      ['jean@example.com', 'lea', 'marie@example.com']
    )
  })

  it('does not separate on the comma of a quoted name', () => {
    assert.deepEqual(parseInvitees('"Dupont, Jean" <jean@example.com>, lea'), [
      'jean@example.com',
      'lea'
    ])
  })

  it('invites once an address whose name is that address', () => {
    assert.deepEqual(parseInvitees('jean@example.com <jean@example.com>'), ['jean@example.com'])
  })

  // Whole, it is refused with a reason. In pieces, it would invite whoever is called « Marie ».
  it('does not separate on a space what is not only emails', () => {
    assert.deepEqual(parseInvitees('jean@example.com Marie Curie'), [
      'jean@example.com Marie Curie'
    ])
    assert.deepEqual(parseInvitees('jean@example.com Marie <marie@example.com>'), [
      'jean@example.com Marie <marie@example.com>'
    ])
  })

  it('keeps an invitee once, whatever its case', () => {
    assert.deepEqual(parseInvitees('Lea@example.com, lea@example.com'), ['Lea@example.com'])
  })

  it('finds nobody in a blank field', () => {
    assert.deepEqual(parseInvitees(' , ; '), [])
  })
})

describe('sendInvitations', () => {
  it('invites everyone typed, in order, and leaves the field empty', async () => {
    const server = fakeServer()

    assert.deepEqual(await invite('lea, bob@example.com', server), {
      sent: ['lea', 'bob@example.com'],
      refused: [],
      left: ''
    })
    assert.deepEqual(server.asked, ['lea', 'bob@example.com'])
  })

  it('sends one invitation at a time', async () => {
    let inFlight = 0
    let mostInFlight = 0
    const send = async () => {
      inFlight++
      mostInFlight = Math.max(mostInFlight, inFlight)
      await Promise.resolve()
      inFlight--
    }

    await sendInvitations('lea, bob, zed', send, { limitReachedReason: LIMIT_REACHED })

    assert.equal(mostInFlight, 1)
  })

  it('gives the reason of a refusal with its invitee, and still invites the others', async () => {
    const server = fakeServer({ bob: { status: 422, message: UNKNOWN_USERNAME } })

    assert.deepEqual(await invite('lea, bob, zed', server), {
      sent: ['lea', 'zed'],
      refused: [{ invitee: 'bob', reason: UNKNOWN_USERNAME }],
      left: 'bob'
    })
  })

  it('never shows the technical message of a failed request', async () => {
    const server = fakeServer({
      lea: { message: 'Network Error' },
      bob: { status: 500, message: 'Internal Server Error' }
    })

    assert.deepEqual((await invite('lea, bob', server)).refused, [
      { invitee: 'lea', reason: FAILED },
      { invitee: 'bob', reason: FAILED }
    ])
  })

  it('leaves out the invitees already sent when trying again with what is left', async () => {
    const refusals = {
      bob: { status: 422, message: UNKNOWN_USERNAME },
      zed: { status: 409, message: 'Une invitation est déjà en attente' }
    }
    const first = await invite('lea, bob, zed', fakeServer(refusals))
    const retried = fakeServer()

    assert.deepEqual(await invite(first.left, retried), {
      sent: ['bob', 'zed'],
      refused: [],
      left: ''
    })
    assert.deepEqual(retried.asked, ['bob', 'zed'])
  })

  // Each request the limiter refuses is one more the server answers for nothing.
  it('stops asking once the hourly limit is reached, and keeps everyone left for later', async () => {
    const server = fakeServer({ bob: { status: 429, message: 'Rate Limit Exceeded' } })

    assert.deepEqual(await invite('lea, bob, zed', server), {
      sent: ['lea'],
      refused: [
        { invitee: 'bob', reason: LIMIT_REACHED },
        { invitee: 'zed', reason: LIMIT_REACHED }
      ],
      left: 'bob, zed'
    })
    assert.deepEqual(server.asked, ['lea', 'bob'])
  })
})
