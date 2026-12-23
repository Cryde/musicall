import { computed, toValue } from 'vue'
import bandSpaceApi from '../api/bandSpace/band-space.js'
import bandSpaceSettingsApi from '../api/bandSpace/band-space-settings.js'
import { withInvitation } from '../utils/bandSpaceInvitation.js'
import { isLoneAdmin, offersInvite } from '../utils/inviteOffer.js'
import { useBandSpaceResource } from './useBandSpaceResource.js'

/**
 * Whether an empty band chat offers to invite (#1564), and who is expected already.
 *
 * « Messages » shows the chat out of the band layout, so the space is read here too. Both reads wait for the
 * roster to say the reader is an admin alone in the space: the API refuses the invitations to anyone else.
 *
 * @param {object} options
 * @param {string} options.bandSpaceId
 * @param {import('vue').MaybeRefOrGetter<boolean>} options.isChatEmpty false while the messages load
 * @param {import('vue').MaybeRefOrGetter<{ role: string }[]>} options.members empty while the roster loads
 * @param {import('vue').MaybeRefOrGetter<boolean>} [options.isBusy] holds the live reads
 */
export function useEmptyChatInvite({ bandSpaceId, isChatEmpty, members, isBusy = false }) {
  const enabled = computed(() => toValue(isChatEmpty) && isLoneAdmin(toValue(members)))

  const space = useBandSpaceResource({
    bandSpaceId,
    modules: ['settings'],
    load: (id) => bandSpaceApi.getById(id),
    enabled,
    isBusy
  })
  const invitations = useBandSpaceResource({
    bandSpaceId,
    modules: ['settings'],
    load: (id) => bandSpaceSettingsApi.getInvitations(id),
    enabled,
    isBusy
  })

  const pendingInvitations = computed(() => invitations.data ?? [])

  return {
    isInviteOffered: computed(() =>
      offersInvite({
        space: space.data,
        members: toValue(members),
        invitations: invitations.data
      })
    ),
    isLoadingInvite: computed(() => space.isLoading || invitations.isLoading),
    pendingInvitations,
    addInvitation: (invitation) =>
      invitations.set(withInvitation(pendingInvitations.value, invitation))
  }
}
