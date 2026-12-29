import { computed, toValue } from 'vue'
import bandSpaceSettingsApi from '../api/bandSpace/band-space-settings.js'
import { withInvitation } from '../utils/bandSpaceInvitation.js'
import { isLoneAdmin, offersInvite } from '../utils/inviteOffer.js'
import { useBandSpaceResource } from './useBandSpaceResource.js'

/**
 * Whether an empty band chat offers to invite (#1564), and who is expected already.
 *
 * The invitations wait for the roster to say the reader is an admin alone in the space: the API refuses them to
 * anyone else.
 *
 * @param {object} options
 * @param {string} options.bandSpaceId
 * @param {import('vue').MaybeRefOrGetter<object|null>} options.space null until it is known
 * @param {import('vue').MaybeRefOrGetter<boolean>} options.isLoadingSpace
 * @param {import('vue').MaybeRefOrGetter<boolean>} options.isChatEmpty false while the messages load
 * @param {import('vue').MaybeRefOrGetter<{ role: string }[]>} options.members empty while the roster loads
 * @param {import('vue').MaybeRefOrGetter<boolean>} [options.isBusy] holds the live reads
 */
export function useEmptyChatInvite({
  bandSpaceId,
  space,
  isLoadingSpace,
  isChatEmpty,
  members,
  isBusy = false
}) {
  const enabled = computed(() => toValue(isChatEmpty) && isLoneAdmin(toValue(members)))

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
        space: toValue(space),
        members: toValue(members),
        invitations: invitations.data
      })
    ),
    isLoadingInvite: computed(
      () => enabled.value && (toValue(isLoadingSpace) || invitations.isLoading)
    ),
    pendingInvitations,
    addInvitation: (invitation) =>
      invitations.set(withInvitation(pendingInvitations.value, invitation))
  }
}
