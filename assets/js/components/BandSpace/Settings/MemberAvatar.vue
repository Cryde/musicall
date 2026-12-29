<template>
  <!-- Decorative: the member's name is always written beside it. -->
  <Avatar
    class="shrink-0"
    :username="member.username"
    :display-name="member.display_name"
    :picture-url="member.profile_picture_url"
    size="lg"
    aria-hidden="true"
  />
</template>

<script setup>
import Avatar from '../../User/Avatar.vue'

/** A member's picture in the settings roster, or their initial. */
defineProps({
  member: { type: Object, required: true }
})
</script>
