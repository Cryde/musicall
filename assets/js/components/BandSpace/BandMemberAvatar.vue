<template>
  <Avatar :username="username" :display-name="displayName" :picture-url="pictureUrl" size="sm" />
</template>

<script setup>
import { computed } from 'vue'
import { useBandSpaceSettingsStore } from '../../store/bandSpace/bandSpaceSettings.js'
import Avatar from '../User/Avatar.vue'

/**
 * A member the API gives by id and name only (a vote, an assignee, an absence): the roster has the
 * username their colour comes from everywhere else. A former member's comes from the name.
 */
const props = defineProps({
  /** Their user id or their membership id, whichever is known. */
  memberId: { type: String, required: true },
  displayName: { type: String, required: true },
  pictureUrl: { type: String, default: null }
})

const settingsStore = useBandSpaceSettingsStore()

const username = computed(
  () =>
    settingsStore.members.find(
      ({ id, user_id: userId }) => id === props.memberId || userId === props.memberId
    )?.username ?? props.displayName
)
</script>
