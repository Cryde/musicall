<template>
  <div>
    <div class="flex items-center gap-1 pr-1">
      <component
        :is="isDeleted ? 'div' : RouterLink"
        v-bind="isDeleted ? {} : { to: announceAuthorRoute(announce) }"
        class="flex min-w-0 flex-1 items-center gap-3 py-3 pl-4"
      >
        <!-- 40px through PrimeVue's avatar tokens: check the size again after a PrimeVue upgrade. -->
        <HomeAnnounceAvatar
          :author="announce.author"
          size="normal"
          class="[--p-avatar-height:2.5rem] [--p-avatar-width:2.5rem]"
        />
        <span class="flex min-w-0 flex-col">
          <span class="line-clamp-2 text-[15px] leading-snug font-semibold text-surface-900 dark:text-surface-0">
            {{ announceHeadline(announce) }}
          </span>
          <span class="line-clamp-2 text-[13px] text-surface-600 dark:text-surface-300">{{ whoAndWhen }}</span>
          <HomeAnnouncePlace
            :location-name="announce.location_name"
            :distance="announce.distance"
            class="text-[13px] text-surface-600 dark:text-surface-300"
          />
        </span>
      </component>
      <Button
        v-if="canContact"
        icon="pi pi-envelope"
        severity="secondary"
        text
        rounded
        class="size-11!"
        :aria-label="t('home.announce_card.contact_author', { name: authorName })"
        @click="$emit('contact', announce)"
      />
    </div>
    <!-- Out of the link: the profile it leads to does not show the note. Lined up with the text above. -->
    <HomeAnnounceNote :note="announce.note" :author-name="authorName" class="-mt-1.5 mr-4 mb-3 ml-[4.25rem]" />
  </div>
</template>

<script setup>
import Button from 'primevue/button'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'
import relativeDate from '../../helper/date/relative-date.js'
import { displayName } from '../../helper/user/displayName.js'
import { useUserSecurityStore } from '../../store/user/security.js'
import {
  announceAuthorRoute,
  announceHeadline,
  announceRowMeta,
  canContactAnnounceAuthor
} from '../../utils/homeSearch.js'
import HomeAnnounceAvatar from './HomeAnnounceAvatar.vue'
import HomeAnnounceNote from './HomeAnnounceNote.vue'
import HomeAnnouncePlace from './HomeAnnouncePlace.vue'

/**
 * An announce as one entry of the homepage list on a phone: what is sought, who and when, where,
 * then what the author wrote.
 * The card's styles and report stay on the search page, one tap away through « Tout voir ».
 */
const props = defineProps({
  announce: { type: Object, required: true }
})

defineEmits(['contact'])

const { t } = useI18n()
const userSecurityStore = useUserSecurityStore()

const authorName = computed(() => displayName(props.announce.author))
const isDeleted = computed(() => !!props.announce.author.deletion_datetime)
const canContact = computed(() =>
  canContactAnnounceAuthor(props.announce, userSecurityStore.userProfile?.id)
)
const whoAndWhen = computed(() =>
  announceRowMeta([
    authorName.value,
    props.announce.creation_datetime
      ? relativeDate(props.announce.creation_datetime, { showHours: false })
      : null
  ])
)
</script>
