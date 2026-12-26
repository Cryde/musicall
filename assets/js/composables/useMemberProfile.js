import musicianProfileApi from '../api/user/musicianProfile.js'
import profileApi from '../api/user/profile.js'
import { announceCriteriaFor } from '../utils/memberHome.js'
import { criteriaForInstrument, instrumentsWithPicked } from '../utils/memberStart.js'
import { nullWhenMissing } from '../utils/nullWhenMissing.js'
import { profileCity, profileLocationPayload } from '../utils/profileLocation.js'
import { useResource } from './useResource.js'

// A new object that says the same would search the ads again, and overwrite a city being typed in the search.
function unlessSame(read, held) {
  return JSON.stringify(read) === JSON.stringify(held) ? held : read
}

/**
 * What the home goes by to search for the member (#1608): `data` is `{ criteria, city }`, each null until
 * their profile has it. One read for the whole page: its questions, its search and its ads all use it.
 *
 * @returns {ReturnType<typeof useResource> & { isSaving: boolean, save: (answers: { instrument?: object, skillLevel?: string, city?: object }) => Promise<boolean> }} reactive
 */
export function useMemberProfile() {
  const memberProfile = useResource(async () => {
    const [musicianProfile, profile] = await Promise.all([
      // None yet for a member who never filled it in.
      nullWhenMissing(musicianProfileApi.getMyMusicianProfile()),
      profileApi.getMyProfile()
    ])
    const held = memberProfile.data
    const known = {
      criteria: unlessSame(announceCriteriaFor(musicianProfile), held?.criteria),
      city: unlessSame(profileCity(profile), held?.city)
    }
    return unlessSame(known, held)
  })

  async function saveInstrument(instrument, skillLevel) {
    // Read again: the member may have filled it in on another device since the page opened.
    const stored = await nullWhenMissing(musicianProfileApi.getMyMusicianProfile())
    const payload = { instruments: instrumentsWithPicked(stored, { instrument, skillLevel }) }
    await (stored
      ? musicianProfileApi.updateMusicianProfile(payload)
      : musicianProfileApi.createMusicianProfile(payload))
  }

  /** Whether everything was saved. What was, before a failure, is kept: only the rest is asked again. */
  async function save({ instrument = null, skillLevel = null, city = null }) {
    memberProfile.isSaving = true
    const saved = {}
    let failed = false
    try {
      if (instrument) {
        await saveInstrument(instrument, skillLevel)
        saved.criteria = criteriaForInstrument(instrument)
      }
      if (city) {
        saved.city = profileCity(await profileApi.updateMyProfile(profileLocationPayload(city)))
      }
    } catch {
      failed = true
    }
    // In one go, so that the ads are searched once.
    if (Object.keys(saved).length > 0) memberProfile.set({ ...memberProfile.data, ...saved })
    memberProfile.isSaving = false
    return !failed
  }

  return Object.assign(memberProfile, { isSaving: false, save })
}
