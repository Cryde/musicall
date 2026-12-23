import assert from 'node:assert/strict'
import { beforeEach, describe, it, mock } from 'node:test'
import { createPinia, setActivePinia } from 'pinia'
import searchApi from '../../api/search/musician.js'
import { useMusicianSearchStore } from './musician.js'

const GOTHENBURG = { latitude: 57.7, longitude: 11.97, location: 'Göteborg' }
const LYON = { latitude: 45.76, longitude: 4.84, location: 'Lyon' }

describe('what the list on screen was searched with', () => {
  let answers

  beforeEach(() => {
    setActivePinia(createPinia())
    answers = []
    mock.restoreAll()
    mock.method(
      searchApi,
      'searchAnnounces',
      () =>
        new Promise((resolve) =>
          answers.push((ids) => resolve({ member: ids.map((id) => ({ id })) }))
        )
    )
  })

  it('changes with the list, not when a search starts', async () => {
    const store = useMusicianSearchStore()
    const first = store.searchAnnounces({ type: 2, instrument: 'drums', ...GOTHENBURG })
    assert.deepEqual(store.searched, { type: null, instrument: null, location: null })
    answers[0](['far'])
    await first
    assert.deepEqual(store.searched, { type: 2, instrument: 'drums', location: 'Göteborg' })

    const second = store.searchAnnounces({ type: 1, ...LYON })
    assert.equal(store.searched.location, 'Göteborg')
    answers[1](['near'])
    await second
    assert.deepEqual(store.searched, { type: 1, instrument: null, location: 'Lyon' })
  })

  it('ignores the late answer of a search another one replaced', async () => {
    const store = useMusicianSearchStore()
    const replaced = store.searchAnnounces({ ...GOTHENBURG })
    const latest = store.searchAnnounces({ ...LYON })
    answers[1](['near'])
    await latest
    answers[0](['far'])

    assert.equal(await replaced, false)
    assert.equal(store.searched.location, 'Lyon')
    assert.deepEqual(store.announces, [{ id: 'near' }])
  })
})
