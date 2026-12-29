<template>
  <Dialog
    v-model:visible="visible"
    modal
    dismissable-mask
    :header="t('band_space_chat.poll_voters.header')"
    v-bind="sheetDialog"
  >
    <div class="flex flex-col gap-3.5">
      <section v-for="group in groups" :key="group.key">
        <h3 class="m-0 mb-1.5 flex gap-2 text-sm font-semibold">
          <span class="min-w-0 [overflow-wrap:anywhere]">{{ group.title }}</span>
          <span class="ml-auto shrink-0 font-normal text-surface-600 tabular-nums dark:text-surface-300">{{ group.count }}</span>
        </h3>
        <ul class="m-0 list-none p-0">
          <li v-for="member in group.members" :key="member.id" class="flex items-center gap-2 py-1 text-sm">
            <BandMemberAvatar :member-id="member.id" :display-name="member.display_name" :picture-url="member.profile_picture_url" aria-hidden="true" />
            <span class="min-w-0 truncate">{{ reactorName(member, viewerId) }}</span>
          </li>
        </ul>
      </section>
    </div>
  </Dialog>
</template>

<script setup>
import Dialog from 'primevue/dialog'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useSheetDialog } from '../../../composables/useSheetDialog.js'
import { optionsByVotes, optionText } from '../../../utils/chatPoll.js'
import { reactorName } from '../../../utils/chatReactors.js'
import BandMemberAvatar from '../BandMemberAvatar.vue'

/** « Qui a voté » (#1644): by answer, or only who has answered while the results are hidden. */
const props = defineProps({
  poll: { type: Object, required: true },
  viewerId: { type: String, default: null }
})

const visible = defineModel('visible', { type: Boolean, default: false })

const { t } = useI18n()
const sheetDialog = useSheetDialog('28rem')

const groups = computed(() =>
  [
    ...(props.poll.are_results_hidden
      ? [memberGroup('answered', t('band_space_chat.poll_voters.answered'), props.poll.answered)]
      : optionsByVotes(props.poll).map((option) => ({
          key: option.id,
          title: optionText(option),
          count: t('band_space_chat.poll.votes', option.vote_count),
          members: option.voters
        }))),
    memberGroup(
      'not_answered',
      t('band_space_chat.poll_voters.not_answered'),
      props.poll.not_answered
    )
  ].filter((group) => group.members.length > 0)
)

function memberGroup(key, title, members) {
  return { key, title, count: members.length, members }
}
</script>
