import assert from 'node:assert/strict'
import { afterEach, beforeEach, describe, it, mock } from 'node:test'
import musicianProfileApi from '../api/user/musicianProfile.js'
import profileApi from '../api/user/profile.js'
import { TYPES_ANNOUNCE_MUSICIAN } from '../constants/types.js'
import { mountComposable, settled } from './mountComposable.testHelper.js'
import { useMemberProfile } from './useMemberProfile.js'

const BASS = { id: 'bass', musician_name: 'Bassiste' }
const BASS_CRITERIA = {
  type: TYPES_ANNOUNCE_MUSICIAN,
  instrumentId: 'bass',
  instrumentName: 'Bassiste'
}
const RENNES = { name: 'Rennes', latitude: 48.11, longitude: -1.68 }
const RENNES_PROFILE = { location: 'Rennes', latitude: 48.11, longitude: -1.68 }
const NO_CITY = { location: null, latitude: null, longitude: null }

const missing = () => Promise.reject(Object.assign(new Error('404'), { response: { status: 404 } }))
const refused = () => Promise.reject(new Error('500'))

describe('useMemberProfile', () => {
  let mounted
  let api

  beforeEach(() => {
    api = {
      getMusician: mock.method(musicianProfileApi, 'getMyMusicianProfile', missing),
      create: mock.method(musicianProfileApi, 'createMusicianProfile', async () => ({})),
      update: mock.method(musicianProfileApi, 'updateMusicianProfile', async () => ({})),
      getProfile: mock.method(profileApi, 'getMyProfile', async () => NO_CITY),
      updateProfile: mock.method(profileApi, 'updateMyProfile', async (data) => data)
    }
  })
  afterEach(() => {
    mounted.unmount()
    mock.restoreAll()
  })

  async function mountRead() {
    mounted = mountComposable(() => useMemberProfile())
    await settled()
    return mounted.result
  }
  const calls = (method) => method.mock.calls.map((call) => call.arguments[0])

  it('knows nothing of a new member, whose missing musician profile is not a failure', async () => {
    const memberProfile = await mountRead()

    assert.deepEqual(memberProfile.data, { criteria: null, city: null })
    assert.equal(memberProfile.failed, false)
  })

  it('reads the instrument and the city of a filled in profile', async () => {
    api.getMusician.mock.mockImplementation(async () => ({
      instruments: [{ instrument_id: 'bass', instrument_name: 'Bassiste', skill_level: 'beginner' }]
    }))
    api.getProfile.mock.mockImplementation(async () => RENNES_PROFILE)
    const memberProfile = await mountRead()

    assert.deepEqual(memberProfile.data, { criteria: BASS_CRITERIA, city: RENNES })
  })

  it('keeps what it holds when a later read says the same, and takes only what changed', async () => {
    api.getProfile.mock.mockImplementation(async () => RENNES_PROFILE)
    const memberProfile = await mountRead()
    const { data } = memberProfile
    const { city } = data

    await memberProfile.read({ quiet: true })
    assert.equal(memberProfile.data, data)

    api.getMusician.mock.mockImplementation(async () => ({
      instruments: [{ instrument_id: 'bass', instrument_name: 'Bassiste', skill_level: 'beginner' }]
    }))
    await memberProfile.read({ quiet: true })
    assert.notEqual(memberProfile.data, data)
    assert.deepEqual(memberProfile.data.criteria, BASS_CRITERIA)
    assert.equal(memberProfile.data.city, city)
  })

  it('fails rather than pass for a member with nothing', async () => {
    api.getProfile.mock.mockImplementation(refused)
    const memberProfile = await mountRead()

    assert.equal(memberProfile.failed, true)
    assert.equal(memberProfile.data, null)
  })

  it('creates the musician profile of a member who has none, and saves the city', async () => {
    const memberProfile = await mountRead()

    const saving = memberProfile.save({ instrument: BASS, skillLevel: 'advanced', city: RENNES })
    assert.equal(memberProfile.isSaving, true)
    assert.equal(await saving, true)

    assert.deepEqual(calls(api.create), [
      { instruments: [{ instrument_id: 'bass', skill_level: 'advanced' }] }
    ])
    assert.equal(api.update.mock.callCount(), 0)
    assert.deepEqual(calls(api.updateProfile), [RENNES_PROFILE])
    assert.deepEqual(memberProfile.data, { criteria: BASS_CRITERIA, city: RENNES })
    assert.equal(memberProfile.isSaving, false)
  })

  it('completes a musician profile filled in on another device since, without dropping anything', async () => {
    const memberProfile = await mountRead()
    api.getMusician.mock.mockImplementation(async () => ({
      instruments: [{ instrument_id: 'drums', instrument_name: 'Batteur', skill_level: 'beginner' }]
    }))

    assert.equal(await memberProfile.save({ instrument: BASS, skillLevel: 'advanced' }), true)

    assert.equal(api.create.mock.callCount(), 0)
    assert.deepEqual(calls(api.update), [
      {
        instruments: [
          { instrument_id: 'bass', skill_level: 'advanced' },
          { instrument_id: 'drums', skill_level: 'beginner' }
        ]
      }
    ])
    assert.equal(api.updateProfile.mock.callCount(), 0)
  })

  it('saves a city alone without touching the musician profile', async () => {
    const memberProfile = await mountRead()

    assert.equal(await memberProfile.save({ city: RENNES }), true)
    assert.equal(api.create.mock.callCount() + api.update.mock.callCount(), 0)
    assert.deepEqual(memberProfile.data, { criteria: null, city: RENNES })
  })

  it('keeps what was saved before a failure, so only the rest is asked again', async () => {
    api.updateProfile.mock.mockImplementation(refused)
    const memberProfile = await mountRead()

    const saved = await memberProfile.save({
      instrument: BASS,
      skillLevel: 'advanced',
      city: RENNES
    })

    assert.equal(saved, false)
    assert.deepEqual(memberProfile.data, { criteria: BASS_CRITERIA, city: null })
    assert.equal(memberProfile.isSaving, false)
  })

  it('changes nothing when the first save fails', async () => {
    api.create.mock.mockImplementation(refused)
    const memberProfile = await mountRead()
    const before = memberProfile.data

    const saved = await memberProfile.save({
      instrument: BASS,
      skillLevel: 'advanced',
      city: RENNES
    })

    assert.equal(saved, false)
    assert.equal(memberProfile.data, before)
    assert.equal(api.updateProfile.mock.callCount(), 0)
  })
})
