import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { emailVerificationVisit, secondsLeft, verifyEmailRoute } from './emailVerificationVisit.js'

const SENT_AT = 1_798_000_000_000

describe('verifyEmailRoute', () => {
  it('keeps the way back in the address, and the email out of it', () => {
    assert.deepEqual(verifyEmailRoute('lea@example.com', '/forum/topic', SENT_AT), {
      name: 'app_verify_email',
      query: { return_url: '/forum/topic' },
      state: { email: 'lea@example.com', codeSentAt: SENT_AT }
    })
  })

  it('drops an unsafe way back', () => {
    assert.deepEqual(verifyEmailRoute('lea@example.com', '//evil.example', SENT_AT), {
      name: 'app_verify_email',
      state: { email: 'lea@example.com', codeSentAt: SENT_AT }
    })
  })

  it('says that no code has gone out yet after a refused login', () => {
    assert.deepEqual(verifyEmailRoute('lea@example.com', '/forum/topic'), {
      name: 'app_verify_email',
      query: { return_url: '/forum/topic' },
      state: { email: 'lea@example.com', codeSentAt: null }
    })
  })
})

describe('emailVerificationVisit', () => {
  it('knows the code of the sign-up that led here, reloaded or not', () => {
    const { state } = verifyEmailRoute('lea@example.com', null, SENT_AT)

    assert.deepEqual(emailVerificationVisit({}, state), {
      email: 'lea@example.com',
      codeSentAt: SENT_AT
    })
  })

  it('has no code yet after a refused login or from the reminder email', () => {
    const { state } = verifyEmailRoute('lea@example.com', null)
    const expected = { email: 'lea@example.com', codeSentAt: null }

    assert.deepEqual(emailVerificationVisit({}, state), expected)
    assert.deepEqual(emailVerificationVisit({ email: 'lea@example.com' }, null), expected)
    assert.deepEqual(
      emailVerificationVisit({ email: 'lea@example.com' }, { back: '/login', position: 3 }),
      expected
    )
  })

  it('remembers on a reload the code such a visit asked for', () => {
    assert.deepEqual(
      emailVerificationVisit(
        { email: 'lea@example.com' },
        { email: 'lea@example.com', codeSentAt: SENT_AT }
      ),
      { email: 'lea@example.com', codeSentAt: SENT_AT }
    )
  })

  it('ignores the code sent to another address', () => {
    assert.deepEqual(
      emailVerificationVisit(
        { email: 'bob@example.com' },
        { email: 'lea@example.com', codeSentAt: SENT_AT }
      ),
      { email: 'bob@example.com', codeSentAt: null }
    )
  })

  it('has no email when opened from nowhere', () => {
    assert.deepEqual(emailVerificationVisit({}, null), { email: '', codeSentAt: null })
  })
})

describe('secondsLeft', () => {
  it('counts down from the moment it started', () => {
    assert.equal(secondsLeft(SENT_AT, 60, SENT_AT), 60)
    assert.equal(secondsLeft(SENT_AT, 60, SENT_AT + 12_900), 48)
  })

  it('stops at zero', () => {
    assert.equal(secondsLeft(SENT_AT, 60, SENT_AT + 3_600_000), 0)
  })

  it('never exceeds the delay when the clock reads a little behind', () => {
    assert.equal(secondsLeft(SENT_AT, 60, SENT_AT - 900), 60)
  })
})
