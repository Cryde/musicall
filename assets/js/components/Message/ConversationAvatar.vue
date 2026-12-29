<template>
  <Avatar v-bind="picture" shape="circle" class="shrink-0" aria-hidden="true" />
</template>

<script setup>
import Avatar from 'primevue/avatar'
import { computed } from 'vue'
import { getAvatarStyle } from '../../utils/avatar.js'

/** The picture of a conversation: its band, or the other person. The name beside it says who it is. */
const props = defineProps({
  name: { type: String, required: true },
  /** The other person of a direct conversation; none once their account is gone. */
  participant: { type: Object, default: null },
  isBand: { type: Boolean, default: false }
})

const picture = computed(() => {
  if (props.isBand) return { icon: 'pi pi-users', style: getAvatarStyle(props.name) }

  const photo = props.participant?.profile_picture?.small
  if (photo && !props.participant.deletion_datetime) {
    return { image: photo, pt: { image: { alt: '' } } }
  }

  return {
    label: props.name.charAt(0).toUpperCase(),
    style: getAvatarStyle(props.participant?.username ?? props.name)
  }
})
</script>
